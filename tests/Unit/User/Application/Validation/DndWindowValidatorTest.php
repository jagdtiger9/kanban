<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application\Validation;

use App\User\Application\Message\Command\UpdateNotificationSettingsCommand;
use App\User\Application\Validation\DndWindow;
use App\User\Application\Validation\DndWindowValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<DndWindowValidator>
 */
final class DndWindowValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): ConstraintValidatorInterface
    {
        return new DndWindowValidator();
    }

    #[DataProvider('validCommands')]
    public function testValidCommandsPass(UpdateNotificationSettingsCommand $command): void
    {
        $this->validator->validate($command, new DndWindow());

        $this->assertNoViolation();
    }

    /**
     * @return iterable<string, array{UpdateNotificationSettingsCommand}>
     */
    public static function validCommands(): iterable
    {
        yield 'off without times' => [new UpdateNotificationSettingsCommand(dndMode: 'off')];
        yield 'always_on without times' => [new UpdateNotificationSettingsCommand(dndMode: 'always_on')];
        yield 'window with two different times' => [new UpdateNotificationSettingsCommand(
            dndMode: 'window',
            dndFrom: '22:00',
            dndTo: '08:00',
        )];
        yield 'null mode without times' => [new UpdateNotificationSettingsCommand(dndMode: null)];
    }

    #[DataProvider('invalidCommands')]
    public function testWindowWithoutTwoDifferentTimesIsRejected(UpdateNotificationSettingsCommand $command): void
    {
        $this->validator->validate($command, new DndWindow());

        $this->buildViolation('A DND window needs two different times')
            ->assertRaised();
    }

    /**
     * @return iterable<string, array{UpdateNotificationSettingsCommand}>
     */
    public static function invalidCommands(): iterable
    {
        yield 'window without both times' => [new UpdateNotificationSettingsCommand(dndMode: 'window')];
        yield 'window without from' => [new UpdateNotificationSettingsCommand(
            dndMode: 'window',
            dndFrom: null,
            dndTo: '08:00',
        )];
        yield 'window without to' => [new UpdateNotificationSettingsCommand(
            dndMode: 'window',
            dndFrom: '22:00',
            dndTo: null,
        )];
        yield 'window with equal times' => [new UpdateNotificationSettingsCommand(
            dndMode: 'window',
            dndFrom: '22:00',
            dndTo: '22:00',
        )];
    }

    public function testNonCommandValueIsRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate('window', new DndWindow());
    }
}
