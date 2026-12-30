<?php

declare(strict_types=1);

namespace App\Tests\Unit\Chat\Domain;

use App\Chat\Domain\Entity\ChatBoardSettings;
use App\Chat\Domain\Entity\ChatReadMark;
use App\Chat\Domain\Entity\ChatSettings;
use App\Chat\Domain\Exception\InvalidChatSettingsException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class ChatSettingsTest extends TestCase
{
    public function testDefaults(): void
    {
        $settings = ChatSettings::createDefault();

        self::assertSame(60, $settings->maxRetentionDays());
        self::assertSame(100, $settings->maxFileMegabytes());
        self::assertSame(100 * 1024 * 1024, $settings->maxFileBytes());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'zero retention' => [0, 10];
        yield 'retention above the limit' => [ChatSettings::MAX_RETENTION_DAYS_LIMIT + 1, 10];
        yield 'zero file size' => [30, 0];
        yield 'file size above the site limit' => [30, ChatSettings::MAX_FILE_MEGABYTES_LIMIT + 1];
    }

    #[DataProvider('invalidSettings')]
    public function testRejectsOutOfRangeValues(int $days, int $megabytes): void
    {
        $this->expectException(InvalidChatSettingsException::class);

        ChatSettings::createDefault()->update($days, $megabytes);
    }

    public function testEffectiveRetentionIsTheSmallerOfBoardAndMaximum(): void
    {
        $settings = ChatSettings::createDefault();
        $board = ChatBoardSettings::create(Uuid::uuid4(), 30, 60);

        self::assertSame(60, $settings->effectiveRetentionDays(null));
        self::assertSame(30, $settings->effectiveRetentionDays($board));

        $settings->update(10, 100);
        self::assertSame(10, $settings->effectiveRetentionDays($board));
    }

    public function testBoardRetentionMustFitTheMaximum(): void
    {
        $this->expectException(InvalidChatSettingsException::class);

        ChatBoardSettings::create(Uuid::uuid4(), 61, 60);
    }

    public function testReadMarkOnlyMovesForward(): void
    {
        $mark = ChatReadMark::create(Uuid::uuid4(), Uuid::uuid4(), Uuid::uuid4(), new \DateTimeImmutable('2026-12-30 12:00'));

        $mark->markReadUntil(new \DateTimeImmutable('2026-12-30 11:00'));
        self::assertSame('2026-12-30 12:00', $mark->lastReadAt()->format('Y-m-d H:i'));

        $mark->markReadUntil(new \DateTimeImmutable('2026-12-30 13:00'));
        self::assertSame('2026-12-30 13:00', $mark->lastReadAt()->format('Y-m-d H:i'));
    }
}
