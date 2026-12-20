<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\Entity;

use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserAvatarChanged;
use App\User\Domain\Event\UserDisplayNameChanged;
use App\User\Domain\Event\UserAvatarRemoved;
use App\User\Domain\Exception\ConfirmationTokenExpiredException;
use App\User\Domain\Exception\ConfirmationTokenInvalidException;
use App\User\Domain\Exception\UserAlreadyConfirmedException;
use App\User\Domain\ValueObject\DndMode;
use App\User\Domain\ValueObject\UserPreferences;
use App\User\Domain\ValueObject\UserRole;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class UserTest extends TestCase
{
    public function testCreateNormalizesEmailAndDisplayName(): void
    {
        $user = User::create(Uuid::uuid4(), '  Alice@Example.COM ', 'hash', '  Alice  ');

        self::assertSame('alice@example.com', $user->email());
        self::assertSame('Alice', $user->displayName());
        self::assertFalse($user->isGlobalAdmin());
    }

    public function testCreateRejectsEmptyValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        User::create(Uuid::uuid4(), ' ', 'hash', 'Alice');
    }

    public function testChangeDisplayNameRejectsEmpty(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeDisplayName('  ');
    }

    public function testChangeDisplayNameRecordsEvent(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->releaseEvents();

        $user->changeDisplayName('  Alice Smith ');

        self::assertSame('Alice Smith', $user->displayName());
        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserDisplayNameChanged::class, $events[0]);
        self::assertSame('Alice', $events[0]->oldName);
        self::assertSame('Alice Smith', $events[0]->newName);
        self::assertSame($user->id()->toString(), $events[0]->getActorId());
    }

    public function testChangeDisplayNameToTheSameNameIsSilent(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->releaseEvents();

        $user->changeDisplayName(' Alice ');

        self::assertCount(0, $user->releaseEvents());
    }

    public function testGlobalAdminPromotionAndDemotion(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->promoteToGlobalAdmin();
        self::assertTrue($user->isGlobalAdmin());

        $user->demoteFromGlobalAdmin();
        self::assertFalse($user->isGlobalAdmin());
    }

    public function testRolesIncludeGlobalAdminAfterPromotion(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertSame(['ROLE_USER'], $user->roles());

        $user->promoteToGlobalAdmin();
        self::assertSame(['ROLE_USER', 'ROLE_GLOBAL_ADMIN'], $user->roles());
    }

    public function testNewsMakerPromotionAndDemotion(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertFalse($user->isNewsMaker());

        $user->promoteToNewsMaker();
        self::assertTrue($user->isNewsMaker());
        self::assertSame(['ROLE_USER', 'ROLE_NEWS_MAKER'], $user->roles());

        $user->demoteFromNewsMaker();
        self::assertFalse($user->isNewsMaker());
        self::assertSame(['ROLE_USER'], $user->roles());
    }

    public function testRolesCombineGlobalAdminAndNewsMaker(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->promoteToGlobalAdmin();
        $user->promoteToNewsMaker();

        self::assertSame(['ROLE_USER', 'ROLE_GLOBAL_ADMIN', 'ROLE_NEWS_MAKER'], $user->roles());
    }

    public function testNewUserHasDefaultRoleUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertSame(UserRole::ROLE_USER, $user->role());
        self::assertFalse($user->isAdmin());
        self::assertFalse($user->isModerator());
        self::assertFalse($user->isAdminTier());
    }

    public function testAssignRoleAdmin(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->assignRole(UserRole::ROLE_ADMIN);

        self::assertSame(UserRole::ROLE_ADMIN, $user->role());
        self::assertTrue($user->isAdmin());
        self::assertTrue($user->isAdminTier());
        self::assertFalse($user->isGlobalAdmin());
        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->roles());
    }

    public function testAssignRoleModerator(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->assignRole(UserRole::ROLE_MODERATOR);

        self::assertSame(UserRole::ROLE_MODERATOR, $user->role());
        self::assertTrue($user->isModerator());
        self::assertFalse($user->isAdminTier());
        self::assertSame(['ROLE_USER', 'ROLE_MODERATOR'], $user->roles());
    }

    public function testAssignRoleBackToUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->assignRole(UserRole::ROLE_ADMIN);

        $user->assignRole(UserRole::ROLE_USER);

        self::assertSame(UserRole::ROLE_USER, $user->role());
        self::assertFalse($user->isAdminTier());
        self::assertSame(['ROLE_USER'], $user->roles());
    }

    public function testAssignRoleRejectsGlobalAdmin(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\DomainException::class);
        $user->assignRole(UserRole::ROLE_GLOBAL_ADMIN);
    }

    public function testAssignRoleRejectsNewsMaker(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\DomainException::class);
        $user->assignRole(UserRole::ROLE_NEWS_MAKER);
    }

    public function testDemoteFromGlobalAdminLandsOnUserRole(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->promoteToGlobalAdmin();

        $user->demoteFromGlobalAdmin();

        self::assertSame(UserRole::ROLE_USER, $user->role());
        self::assertFalse($user->isGlobalAdmin());
        self::assertSame(['ROLE_USER'], $user->roles());
    }

    public function testIdReturnsId(): void
    {
        $id = Uuid::uuid4();
        $user = User::create($id, 'alice@example.com', 'hash', 'Alice');

        self::assertTrue($user->id()->equals($id));
    }

    public function testNewUserIsNotConfirmed(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertFalse($user->isConfirmed());
        self::assertNull($user->confirmedAt());
        self::assertNull($user->confirmationTokenHash());
        self::assertNull($user->confirmationTokenExpiresAt());
    }

    public function testBeginEmailConfirmationStoresTokenAndExpiry(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $expiresAt = new \DateTimeImmutable('+24 hours');

        $user->beginEmailConfirmation(str_repeat('a', 64), $expiresAt);

        self::assertFalse($user->isConfirmed());
        self::assertSame(str_repeat('a', 64), $user->confirmationTokenHash());
        self::assertEquals($expiresAt, $user->confirmationTokenExpiresAt());
    }

    public function testBeginEmailConfirmationRejectsConfirmedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->confirmAccount();

        $this->expectException(UserAlreadyConfirmedException::class);
        $user->beginEmailConfirmation(str_repeat('a', 64), new \DateTimeImmutable('+24 hours'));
    }

    public function testConfirmWithTokenConfirmsUserAndClearsToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginEmailConfirmation(str_repeat('a', 64), new \DateTimeImmutable('+24 hours'));
        $now = new \DateTimeImmutable();

        $user->confirmWithToken(str_repeat('a', 64), $now);

        self::assertTrue($user->isConfirmed());
        self::assertEquals($now, $user->confirmedAt());
        self::assertNull($user->confirmationTokenHash());
        self::assertNull($user->confirmationTokenExpiresAt());
    }

    public function testConfirmWithTokenRejectsInvalidToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginEmailConfirmation(str_repeat('a', 64), new \DateTimeImmutable('+24 hours'));

        $this->expectException(ConfirmationTokenInvalidException::class);
        $user->confirmWithToken(str_repeat('b', 64), new \DateTimeImmutable());
    }

    public function testConfirmWithTokenRejectsMissingToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(ConfirmationTokenInvalidException::class);
        $user->confirmWithToken(str_repeat('a', 64), new \DateTimeImmutable());
    }

    public function testConfirmWithTokenRejectsExpiredToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginEmailConfirmation(str_repeat('a', 64), new \DateTimeImmutable('-1 second'));

        $this->expectException(ConfirmationTokenExpiredException::class);
        $user->confirmWithToken(str_repeat('a', 64), new \DateTimeImmutable());
    }

    public function testConfirmWithTokenRejectsAlreadyConfirmedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->confirmAccount();

        $this->expectException(UserAlreadyConfirmedException::class);
        $user->confirmWithToken(str_repeat('a', 64), new \DateTimeImmutable());
    }

    public function testConfirmAccountConfirmsAndClearsPendingToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginEmailConfirmation(str_repeat('a', 64), new \DateTimeImmutable('+24 hours'));
        $before = new \DateTimeImmutable();

        $user->confirmAccount();

        self::assertTrue($user->isConfirmed());
        self::assertNotNull($user->confirmedAt());
        self::assertGreaterThanOrEqual($before, $user->confirmedAt());
        self::assertNull($user->confirmationTokenHash());
        self::assertNull($user->confirmationTokenExpiresAt());
    }

    public function testConfirmAccountRejectsAlreadyConfirmedUser(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->confirmAccount();

        $this->expectException(UserAlreadyConfirmedException::class);
        $user->confirmAccount();
    }

    public function testNewUserHasNoAvatar(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertNull($user->avatarStorageKey());
        self::assertNull($user->avatarUpdatedAt());
        self::assertNull($user->avatarVersion());
    }

    public function testNewUserHasNoAvatarColor(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertNull($user->avatarColor());
    }

    public function testChangeAvatarColorStoresNormalizedColor(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->changeAvatarColor('  #AABBCC  ');

        self::assertSame('#aabbcc', $user->avatarColor());
        self::assertCount(0, $user->releaseEvents());
    }

    public function testChangeAvatarColorCanBeResetToAuto(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatarColor('#112233');

        $user->changeAvatarColor(null);

        self::assertNull($user->avatarColor());
    }

    public function testChangeAvatarColorTreatsBlankAsResetToAuto(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatarColor('#112233');

        $user->changeAvatarColor('   ');

        self::assertNull($user->avatarColor());
    }

    public function testChangeAvatarColorIsANoOpWhenUnchanged(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatarColor('#112233');

        $user->changeAvatarColor('#112233');

        self::assertSame('#112233', $user->avatarColor());
        self::assertCount(0, $user->releaseEvents());
    }

    public function testChangeAvatarColorRejectsInvalidValue(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeAvatarColor('red');
    }

    public function testChangeAvatarStoresKeyAndRecordsEvent(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->changeAvatar('avatars/user-id/avatar.webp');

        self::assertSame('avatars/user-id/avatar.webp', $user->avatarStorageKey());
        self::assertNotNull($user->avatarUpdatedAt());
        self::assertNotNull($user->avatarVersion());

        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserAvatarChanged::class, $events[0]);
        self::assertSame($user->id()->toString(), $events[0]->userId);
        self::assertNull($events[0]->previousStorageKey);
        self::assertSame('avatars/user-id/avatar.webp', $events[0]->storageKey);
    }

    public function testChangeAvatarReportsPreviousKeyWhenReplacing(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatar('avatars/one/old.webp');
        $previousVersion = $user->avatarVersion();
        $user->releaseEvents();
        usleep(2000);

        $user->changeAvatar('avatars/two/new.webp');

        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserAvatarChanged::class, $events[0]);
        self::assertSame('avatars/one/old.webp', $events[0]->previousStorageKey);
        self::assertSame('avatars/two/new.webp', $events[0]->storageKey);
        self::assertNotSame($previousVersion, $user->avatarVersion());
    }

    public function testChangeAvatarTrimsTheKey(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->changeAvatar('  avatars/user-id/avatar.webp  ');

        self::assertSame('avatars/user-id/avatar.webp', $user->avatarStorageKey());
    }

    public function testChangeAvatarRejectsEmptyKey(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeAvatar('   ');
    }

    public function testChangeAvatarRejectsOverlongKey(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeAvatar(str_repeat('a', 256));
    }

    public function testRemoveAvatarClearsTheKeyAndRecordsEvent(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatar('avatars/user-id/avatar.webp');
        $user->releaseEvents();

        $user->removeAvatar();

        self::assertNull($user->avatarStorageKey());
        self::assertNull($user->avatarUpdatedAt());
        self::assertNull($user->avatarVersion());

        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserAvatarRemoved::class, $events[0]);
        self::assertSame($user->id()->toString(), $events[0]->userId);
        self::assertSame('avatars/user-id/avatar.webp', $events[0]->storageKey);
    }

    public function testRemoveAvatarWithoutAvatarIsANoOp(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->removeAvatar();

        self::assertNull($user->avatarStorageKey());
        self::assertSame([], $user->releaseEvents());
    }

    public function testNewUserHasDefaultNotificationSettings(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertNull($user->timezone());
        self::assertSame(DndMode::Off, $user->dndMode());
        self::assertNull($user->dndFrom());
        self::assertNull($user->dndTo());
        self::assertNull($user->telegramLinkTokenHash());
        self::assertNull($user->telegramLinkTokenExpiresAt());
    }

    public function testChangeNotificationSettingsStoresNormalizedValues(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->changeNotificationSettings(' Europe/Paris ', ' window ', ' 22:00 ', ' 07:00 ');

        self::assertSame('Europe/Paris', $user->timezone());
        self::assertSame(DndMode::Window, $user->dndMode());
        self::assertSame('22:00', $user->dndFrom());
        self::assertSame('07:00', $user->dndTo());
        self::assertCount(0, $user->releaseEvents());
    }

    public function testChangeNotificationSettingsTreatsNullModeAsOff(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->changeNotificationSettings(null, null, null, null);

        self::assertSame(DndMode::Off, $user->dndMode());
    }

    public function testChangeNotificationSettingsClearsTimesOutsideWindowMode(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings(null, 'window', '22:00', '07:00');

        $user->changeNotificationSettings(null, 'always_on', '22:00', '07:00');

        self::assertSame(DndMode::AlwaysOn, $user->dndMode());
        self::assertNull($user->dndFrom());
        self::assertNull($user->dndTo());
    }

    public function testChangeNotificationSettingsIsANoOpWhenUnchanged(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings('Europe/Paris', 'window', '22:00', '07:00');

        $user->changeNotificationSettings('Europe/Paris', 'window', '22:00', '07:00');

        self::assertSame('Europe/Paris', $user->timezone());
        self::assertSame(DndMode::Window, $user->dndMode());
        self::assertSame('22:00', $user->dndFrom());
        self::assertSame('07:00', $user->dndTo());
        self::assertCount(0, $user->releaseEvents());
    }

    public function testChangeNotificationSettingsRejectsUnknownMode(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeNotificationSettings(null, 'sometimes', null, null);
    }

    public function testChangeNotificationSettingsRejectsInvalidTimezone(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeNotificationSettings('Mars/Olympus', 'off', null, null);
    }

    public function testChangeNotificationSettingsRejectsWindowMissingStart(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeNotificationSettings(null, 'window', null, '07:00');
    }

    public function testChangeNotificationSettingsRejectsWindowMissingEnd(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeNotificationSettings(null, 'window', '22:00', null);
    }

    public function testChangeNotificationSettingsRejectsEqualWindowTimes(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->changeNotificationSettings(null, 'window', '22:00', '22:00');
    }

    public function testChangeNotificationSettingsRejectsBadTimeFormats(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $rejections = 0;

        foreach (['8:00', '24:00', '08:60', '8am'] as $badTime) {
            try {
                $user->changeNotificationSettings(null, 'window', $badTime, '22:00');
                self::fail("Expected InvalidArgumentException for time '$badTime'");
            } catch (\InvalidArgumentException) {
                $rejections++;
            }

            try {
                $user->changeNotificationSettings(null, 'window', '22:00', $badTime);
                self::fail("Expected InvalidArgumentException for time '$badTime'");
            } catch (\InvalidArgumentException) {
                $rejections++;
            }
        }

        self::assertSame(8, $rejections);
    }

    public function testDndSuppressesAtOffAndAlwaysOn(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $now = new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'));

        self::assertFalse($user->dndSuppressesAt($now));

        $user->changeNotificationSettings(null, 'always_on', null, null);

        self::assertTrue($user->dndSuppressesAt($now));
    }

    public function testDndSuppressesAtWithinDayWindow(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings(null, 'window', '08:00', '22:00');

        $at = static fn(string $time): \DateTimeImmutable =>
            new \DateTimeImmutable("2026-12-10 $time", new \DateTimeZone('UTC'));

        self::assertFalse($user->dndSuppressesAt($at('07:59:00')));
        self::assertTrue($user->dndSuppressesAt($at('08:00:00')));
        self::assertTrue($user->dndSuppressesAt($at('21:59:59')));
        self::assertFalse($user->dndSuppressesAt($at('22:00:00')));
    }

    public function testDndSuppressesAtCrossMidnightWindow(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings(null, 'window', '22:00', '07:00');

        $at = static fn(string $time): \DateTimeImmutable =>
            new \DateTimeImmutable("2026-12-10 $time", new \DateTimeZone('UTC'));

        self::assertFalse($user->dndSuppressesAt($at('21:59:59')));
        self::assertTrue($user->dndSuppressesAt($at('22:00:00')));
        self::assertTrue($user->dndSuppressesAt($at('23:30:00')));
        self::assertTrue($user->dndSuppressesAt($at('03:00:00')));
        self::assertTrue($user->dndSuppressesAt($at('06:59:59')));
        self::assertFalse($user->dndSuppressesAt($at('07:00:00')));
        self::assertFalse($user->dndSuppressesAt($at('12:00:00')));
    }

    public function testDndSuppressesAtRespectsUserTimezone(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings('Europe/Moscow', 'window', '00:00', '08:00');

        $atUtc = static fn(string $time): \DateTimeImmutable =>
            new \DateTimeImmutable("2026-12-10 $time", new \DateTimeZone('UTC'));

        // 20:00 UTC = 23:00 MSK — outside; 21:00 UTC = 00:00 MSK — inside
        self::assertFalse($user->dndSuppressesAt($atUtc('20:00:00')));
        self::assertTrue($user->dndSuppressesAt($atUtc('21:00:00')));
        // 04:59 UTC = 07:59 MSK — inside; 05:00 UTC = 08:00 MSK — outside
        self::assertTrue($user->dndSuppressesAt($atUtc('04:59:59')));
        self::assertFalse($user->dndSuppressesAt($atUtc('05:00:00')));
    }

    public function testDndSuppressesAtNullTimezoneUsesUtc(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings(null, 'window', '00:00', '08:00');

        self::assertTrue(
            $user->dndSuppressesAt(new \DateTimeImmutable('2026-12-10 05:00:00', new \DateTimeZone('UTC')))
        );
        self::assertFalse(
            $user->dndSuppressesAt(new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC')))
        );
    }

    public function testBeginTelegramLinkTokenStoresHashAndExpiry(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $expiresAt = new \DateTimeImmutable('+24 hours');

        $user->beginTelegramLinkToken(str_repeat('a', 64), $expiresAt);

        self::assertSame(str_repeat('a', 64), $user->telegramLinkTokenHash());
        self::assertEquals($expiresAt, $user->telegramLinkTokenExpiresAt());
        self::assertCount(0, $user->releaseEvents());
    }

    public function testBeginTelegramLinkTokenRejectsEmptyHash(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $this->expectException(\InvalidArgumentException::class);
        $user->beginTelegramLinkToken('', new \DateTimeImmutable('+24 hours'));
    }

    public function testBeginTelegramLinkTokenOverwritesPrevious(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginTelegramLinkToken(str_repeat('a', 64), new \DateTimeImmutable('+24 hours'));

        $user->beginTelegramLinkToken(str_repeat('b', 64), new \DateTimeImmutable('+48 hours'));

        self::assertSame(str_repeat('b', 64), $user->telegramLinkTokenHash());
        self::assertGreaterThan(new \DateTimeImmutable('+36 hours'), $user->telegramLinkTokenExpiresAt());
    }

    public function testRemoveTelegramLinkClearsToken(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginTelegramLinkToken(str_repeat('a', 64), new \DateTimeImmutable('+24 hours'));

        $user->removeTelegramLink();

        self::assertNull($user->telegramLinkTokenHash());
        self::assertNull($user->telegramLinkTokenExpiresAt());
    }

    public function testRemoveTelegramLinkIsNoOpWhenNothingStored(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->removeTelegramLink();

        self::assertNull($user->telegramLinkTokenHash());
        self::assertNull($user->telegramLinkTokenExpiresAt());
    }

    public function testIsNotDeletedByDefault(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertFalse($user->isDeleted());
        self::assertNull($user->deletedAt());
    }

    public function testDeleteMarksUserAsDeleted(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->delete();

        self::assertTrue($user->isDeleted());
        self::assertNotNull($user->deletedAt());
    }

    public function testDeleteIsIdempotent(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->delete();
        $deletedAt = $user->deletedAt();

        $user->delete();

        self::assertSame($deletedAt, $user->deletedAt());
    }

    public function testPreferencesDefaultToClosingNotificationsOnClick(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        self::assertFalse($user->preferences()->notificationsKeepOpen);
    }

    public function testChangePreferencesStoresThem(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');

        $user->changePreferences(new UserPreferences(notificationsKeepOpen: true));

        self::assertTrue($user->preferences()->notificationsKeepOpen);
    }
}
