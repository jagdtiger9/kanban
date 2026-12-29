<?php

declare(strict_types=1);

namespace App\Tests\Integration\User\Infrastructure;

use App\Tests\Integration\DatabaseTestCase;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\DndMode;
use Ramsey\Uuid\Uuid;

final class DoctrineUserRepositoryTest extends DatabaseTestCase
{
    private UserRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = $this->repo(UserRepository::class);
    }

    public function testSaveAndFindById(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->repo->save($user);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findById($user->id());

        self::assertNotNull($found);
        self::assertSame('Alice', $found->displayName());
    }

    public function testEmailIsStoredNormalizedAndFindable(): void
    {
        $user = User::create(Uuid::uuid4(), '  Bob@Example.COM ', 'hash', 'Bob');
        $this->repo->save($user);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findByEmail('bob@example.com');

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($user->id()));
    }

    public function testFindMissingReturnsNull(): void
    {
        self::assertNull($this->repo->findById(Uuid::uuid4()));
        self::assertNull($this->repo->findByEmail('nobody@example.com'));
    }

    public function testFindBySearchTermMatchesEmailOrDisplayName(): void
    {
        $alice = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice Cooper');
        $bob = User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob Marley');
        $carol = User::create(Uuid::uuid4(), 'carol@other.org', 'hash', 'Carol King');
        $this->repo->save($alice);
        $this->repo->save($bob);
        $this->repo->save($carol);
        $this->em()->flush();
        $this->em()->clear();

        $byEmail = $this->repo->findBySearchTerm('ALICE');
        self::assertCount(1, $byEmail);
        self::assertTrue($byEmail[0]->id()->equals($alice->id()));

        $byName = $this->repo->findBySearchTerm('marley');
        self::assertCount(1, $byName);
        self::assertTrue($byName[0]->id()->equals($bob->id()));

        $partial = $this->repo->findBySearchTerm('car');
        self::assertCount(1, $partial);
        self::assertTrue($partial[0]->id()->equals($carol->id()));

        self::assertSame([], $this->repo->findBySearchTerm('zzz'));
        self::assertSame([], $this->repo->findBySearchTerm('  '));
    }

    public function testFindBySearchTermExcludesDeletedUsers(): void
    {
        $alive = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice Cooper');
        $deleted = User::create(Uuid::uuid4(), 'dave@example.com', 'hash', 'Dave Grohl');
        $deleted->delete();
        $this->repo->save($alive);
        $this->repo->save($deleted);
        $this->em()->flush();
        $this->em()->clear();

        self::assertSame([], $this->repo->findBySearchTerm('dave'));
        self::assertSame([], $this->repo->findBySearchTerm('grohl'));

        $bySharedEmail = $this->repo->findBySearchTerm('example.com');
        self::assertCount(1, $bySharedEmail);
        self::assertTrue($bySharedEmail[0]->id()->equals($alive->id()));
    }

    public function testFindByConfirmationTokenHash(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->beginEmailConfirmation(hash('sha256', 'secret-token'), new \DateTimeImmutable('+24 hours'));
        $this->repo->save($user);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findByConfirmationTokenHash(hash('sha256', 'secret-token'));

        self::assertNotNull($found);
        self::assertTrue($found->id()->equals($user->id()));
        self::assertNull($this->repo->findByConfirmationTokenHash(hash('sha256', 'other')));
    }

    public function testFindAllOrderedByDisplayName(): void
    {
        $this->repo->save(User::create(Uuid::uuid4(), 'zed@example.com', 'hash', 'Zed'));
        $this->repo->save(User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice'));
        $this->repo->save(User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob'));
        $this->em()->flush();
        $this->em()->clear();

        $all = $this->repo->findAllOrderedByDisplayName();

        self::assertSame(['Alice', 'Bob', 'Zed'], array_map(static fn(User $u): string => $u->displayName(), $all));
    }

    public function testAvatarIsPersistedAndReloaded(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatar('avatars/'.$user->id()->toString().'/avatar.webp');
        $version = $user->avatarVersion();
        $this->repo->save($user);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findById($user->id());

        self::assertNotNull($found);
        self::assertSame('avatars/'.$user->id()->toString().'/avatar.webp', $found->avatarStorageKey());
        self::assertNotNull($found->avatarUpdatedAt());
        self::assertSame($version, $found->avatarVersion());
    }

    public function testAllAvatarStorageKeysSkipsUsersWithoutAvatar(): void
    {
        $withAvatar = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $withAvatar->changeAvatar('avatars/alice/photo.webp');
        $this->repo->save($withAvatar);
        $this->repo->save(User::create(Uuid::uuid4(), 'bob@example.com', 'hash', 'Bob'));
        $this->em()->flush();
        $this->em()->clear();

        self::assertSame(['avatars/alice/photo.webp'], $this->repo->allAvatarStorageKeys());
    }

    public function testRemovingTheAvatarClearsTheColumns(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeAvatar('avatars/'.$user->id()->toString().'/avatar.webp');
        $this->repo->save($user);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findById($user->id());
        self::assertNotNull($found);
        $found->removeAvatar();
        $this->repo->save($found);
        $this->em()->flush();
        $this->em()->clear();

        $reloaded = $this->repo->findById($user->id());

        self::assertNotNull($reloaded);
        self::assertNull($reloaded->avatarStorageKey());
        self::assertNull($reloaded->avatarUpdatedAt());
        self::assertNull($reloaded->avatarVersion());
    }

    public function testNotificationSettingsRoundTrip(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $user->changeNotificationSettings('Europe/Moscow', 'window', '22:00', '08:00');
        $expiresAt = new \DateTimeImmutable('+24 hours');
        $user->beginTelegramLinkToken(hash('sha256', 'secret-token'), $expiresAt);
        $this->repo->save($user);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findById($user->id());

        self::assertNotNull($found);
        self::assertSame('Europe/Moscow', $found->timezone());
        self::assertSame(DndMode::Window, $found->dndMode());
        self::assertSame('22:00', $found->dndFrom());
        self::assertSame('08:00', $found->dndTo());
        self::assertSame(hash('sha256', 'secret-token'), $found->telegramLinkTokenHash());
        self::assertNotNull($found->telegramLinkTokenExpiresAt());
        self::assertSame($expiresAt->format('U.u'), $found->telegramLinkTokenExpiresAt()?->format('U.u'));
    }

    public function testFindPurgeableUnconfirmedSkipsLiveLinks(): void
    {
        $now = new \DateTimeImmutable();
        $createdBefore = $now->modify('-1 hour');
        $oldCreatedAt = $now->modify('-2 days');

        $plain = User::create(Uuid::uuid4(), 'plain@example.com', 'hash', 'Plain');
        $liveConfirmation = User::create(Uuid::uuid4(), 'confirm-live@example.com', 'hash', 'Live Confirmation');
        $liveConfirmation->beginEmailConfirmation(hash('sha256', 'a'), $now->modify('+1 hour'));
        $expiredConfirmation = User::create(Uuid::uuid4(), 'confirm-dead@example.com', 'hash', 'Dead Confirmation');
        $expiredConfirmation->beginEmailConfirmation(hash('sha256', 'b'), $now->modify('-1 hour'));
        $liveReset = User::create(Uuid::uuid4(), 'reset-live@example.com', 'hash', 'Live Reset');
        $liveReset->beginPasswordReset(hash('sha256', 'c'), $now->modify('+1 hour'));
        $expiredReset = User::create(Uuid::uuid4(), 'reset-dead@example.com', 'hash', 'Dead Reset');
        $expiredReset->beginPasswordReset(hash('sha256', 'd'), $now->modify('-1 hour'));
        $confirmed = User::create(Uuid::uuid4(), 'confirmed@example.com', 'hash', 'Confirmed');
        $confirmed->confirmAccount();
        $deleted = User::create(Uuid::uuid4(), 'deleted@example.com', 'hash', 'Deleted');
        $deleted->delete();
        $recent = User::create(Uuid::uuid4(), 'recent@example.com', 'hash', 'Recent');

        foreach ([$plain, $liveConfirmation, $expiredConfirmation, $liveReset, $expiredReset, $confirmed, $deleted, $recent] as $user) {
            $this->repo->save($user);
        }
        $this->em()->flush();

        foreach ([$plain, $liveConfirmation, $expiredConfirmation, $liveReset, $expiredReset, $confirmed, $deleted, $recent] as $user) {
            if ($user !== $recent) {
                $this->em()->getConnection()->executeStatement(
                    'UPDATE users SET created_at = :at WHERE id = :id',
                    ['at' => $oldCreatedAt->format('Y-m-d H:i:s.uP'), 'id' => $user->id()->toString()],
                );
            }
        }
        $this->em()->clear();

        $emails = array_map(
            static fn(User $u): string => $u->email(),
            $this->repo->findPurgeableUnconfirmed($createdBefore, $now),
        );
        sort($emails);

        self::assertSame(
            ['confirm-dead@example.com', 'plain@example.com', 'reset-dead@example.com'],
            $emails,
        );
        self::assertSame([], $this->repo->findPurgeableUnconfirmed($now->modify('-1 week'), $now));
    }

    public function testFreshUserReloadsWithDefaultNotificationSettings(): void
    {
        $user = User::create(Uuid::uuid4(), 'alice@example.com', 'hash', 'Alice');
        $this->repo->save($user);
        $this->em()->flush();
        $this->em()->clear();

        $found = $this->repo->findById($user->id());

        self::assertNotNull($found);
        self::assertSame(DndMode::Off, $found->dndMode());
        self::assertNull($found->timezone());
        self::assertNull($found->dndFrom());
        self::assertNull($found->dndTo());
        self::assertNull($found->telegramLinkTokenHash());
        self::assertNull($found->telegramLinkTokenExpiresAt());
    }
}
