<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\ValueObject;

use App\User\Domain\ValueObject\UserPreferences;
use PHPUnit\Framework\TestCase;

final class UserPreferencesTest extends TestCase
{
    public function testEmptyDataGivesDefaults(): void
    {
        self::assertFalse(UserPreferences::fromArray([])->notificationsKeepOpen);
    }

    public function testRoundTripsThroughArray(): void
    {
        $preferences = new UserPreferences(notificationsKeepOpen: true);

        self::assertSame(['notificationsKeepOpen' => true], $preferences->toArray());
        self::assertTrue(UserPreferences::fromArray($preferences->toArray())->notificationsKeepOpen);
    }

    public function testNonBooleanValueFallsBackToDefault(): void
    {
        self::assertFalse(UserPreferences::fromArray(['notificationsKeepOpen' => 'yes'])->notificationsKeepOpen);
    }

    public function testUnknownKeysAreIgnored(): void
    {
        self::assertSame(
            ['notificationsKeepOpen' => false],
            UserPreferences::fromArray(['somethingOld' => 1])->toArray(),
        );
    }
}
