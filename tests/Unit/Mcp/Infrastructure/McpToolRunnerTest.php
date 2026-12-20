<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Infrastructure;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\Board\Application\Message\Command\AddCardAttachmentCommand;
use App\Board\Domain\Exception\AttachmentLimitException;
use App\Board\Domain\Exception\ChecklistLimitException;
use App\Mcp\Infrastructure\Tool\McpFiles;
use App\Mcp\Infrastructure\Tool\McpToolRunner;
use App\Shared\Application\Media\AttachmentFileValidator;
use App\Shared\Application\Media\MediaPolicy;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

/**
 * What the agent reads when the core refuses a file: a ToolCallException carries the text
 * to the agent; anything else becomes an internal error the client shows as "unavailable".
 */
final class McpToolRunnerTest extends TestCase
{
    private McpFiles $files;

    protected function setUp(): void
    {
        $this->files = new McpFiles(new MediaPolicy());
    }

    protected function tearDown(): void
    {
        $this->files->cleanup();
    }

    public function testAttachmentLimitReachesTheAgentAsText(): void
    {
        $runner = $this->runner(new AttachmentLimitException('This card has reached its attachment limit'));

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('This card has reached its attachment limit');
        $runner->command($this->attachment('report.pdf', "%PDF-1.4\n%%EOF\n"));
    }

    public function testChecklistLimitReachesTheAgentAsText(): void
    {
        $runner = $this->runner(new ChecklistLimitException('A card cannot have more than 100 checklist items'));

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('A card cannot have more than 100 checklist items');
        $runner->command($this->attachment('report.pdf', "%PDF-1.4\n%%EOF\n"));
    }

    public function testDisallowedFileTypeReachesTheAgentAsText(): void
    {
        $runner = $this->runner();

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Invalid input — file: This file type is not allowed.');
        $runner->command($this->attachment('tool.exe', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xff\xff\x00\x00" . str_repeat("\x00", 64)));
    }

    private function attachment(string $name, string $bytes): AddCardAttachmentCommand
    {
        return new AddCardAttachmentCommand(
            Uuid::uuid4()->toString(),
            $this->files->upload($name, base64_encode($bytes)),
            Uuid::uuid4()->toString(),
        );
    }

    private function runner(?\Throwable $thrown = null): McpToolRunner
    {
        $bus = $this->createStub(CommandBus::class);
        $bus->method('dispatch')->willReturnCallback(
            static function (Command $command) use ($thrown): mixed {
                if ($thrown !== null) {
                    throw $thrown;
                }

                return null;
            },
        );

        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                AttachmentFileValidator::class => new AttachmentFileValidator(new MediaPolicy()),
            ]))
            ->getValidator();

        return new McpToolRunner(
            $bus,
            $this->createStub(QueryBus::class),
            $validator,
            $this->createStub(Security::class),
            'https://kanban.local',
        );
    }
}
