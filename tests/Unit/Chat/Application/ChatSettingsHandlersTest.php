<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Application;

use App\Chat\Application\Message\Command\UpdateChatBoardSettingsCommand;
use App\Chat\Application\Message\Command\UpdateChatSettingsCommand;
use App\Chat\Application\Message\Query\GetChatBoardSettingsQuery;
use App\Chat\Application\Message\Query\GetChatSettingsQuery;
use App\Chat\Application\MessageHandler\GetChatBoardSettingsQueryHandler;
use App\Chat\Application\MessageHandler\GetChatSettingsQueryHandler;
use App\Chat\Application\MessageHandler\UpdateChatBoardSettingsCommandHandler;
use App\Chat\Application\MessageHandler\UpdateChatSettingsCommandHandler;
use App\Chat\Domain\Exception\InvalidChatSettingsException;
use App\Project\Domain\Exception\ProjectForbiddenException;
use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Service\GlobalAdminGuard;

final class ChatSettingsHandlersTest extends ChatFixture
{
    public function testBoardWithoutSettingsKeepsTheMaximum(): void
    {
        $result = (new GetChatBoardSettingsQueryHandler($this->access, $this->boardSettings, $this->settings))(
            new GetChatBoardSettingsQuery($this->projectId(), $this->id($this->alice)),
        );

        self::assertSame(['retentionDays' => 60, 'maxRetentionDays' => 60], $result);
    }

    public function testBoardAdminSetsRetention(): void
    {
        $result = $this->updateBoard(30, $this->id($this->alice));

        self::assertSame(['retentionDays' => 30, 'maxRetentionDays' => 60], $result);
        self::assertSame(30, $this->boardSettings->findByProject($this->project->id())?->retentionDays());
    }

    public function testBoardRetentionCannotExceedTheMaximum(): void
    {
        $this->expectException(InvalidChatSettingsException::class);

        $this->updateBoard(61, $this->id($this->alice));
    }

    public function testMemberCannotChangeBoardSettings(): void
    {
        $this->expectException(ProjectForbiddenException::class);

        $this->updateBoard(30, $this->id($this->bob));
    }

    public function testLoweredMaximumCutsBoardRetention(): void
    {
        $this->updateBoard(50, $this->id($this->alice));
        $this->alice->promoteToGlobalAdmin();
        (new UpdateChatSettingsCommandHandler(new GlobalAdminGuard($this->userRepository), $this->settings))(
            new UpdateChatSettingsCommand(20, 100, $this->id($this->alice)),
        );

        $result = (new GetChatBoardSettingsQueryHandler($this->access, $this->boardSettings, $this->settings))(
            new GetChatBoardSettingsQuery($this->projectId(), $this->id($this->alice)),
        );

        self::assertSame(['retentionDays' => 20, 'maxRetentionDays' => 20], $result);
    }

    public function testOnlyGlobalAdminReadsSiteSettings(): void
    {
        $this->expectException(AccessForbiddenException::class);

        (new GetChatSettingsQueryHandler(new GlobalAdminGuard($this->userRepository), $this->settings))(
            new GetChatSettingsQuery($this->id($this->alice)),
        );
    }

    public function testGlobalAdminUpdatesSiteSettings(): void
    {
        $this->alice->promoteToGlobalAdmin();
        $guard = new GlobalAdminGuard($this->userRepository);

        (new UpdateChatSettingsCommandHandler($guard, $this->settings))(
            new UpdateChatSettingsCommand(90, 25, $this->id($this->alice)),
        );

        self::assertSame(
            ['maxRetentionDays' => 90, 'maxFileMegabytes' => 25],
            (new GetChatSettingsQueryHandler($guard, $this->settings))(new GetChatSettingsQuery($this->id($this->alice))),
        );
    }

    /**
     * @return array{retentionDays: int, maxRetentionDays: int}
     */
    private function updateBoard(int $days, string $actorId): array
    {
        return (new UpdateChatBoardSettingsCommandHandler($this->access, $this->boardSettings, $this->settings))(
            new UpdateChatBoardSettingsCommand($this->projectId(), $days, $actorId),
        );
    }
}
