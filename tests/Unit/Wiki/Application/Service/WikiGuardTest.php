<?php

declare(strict_types=1);

namespace App\Tests\Unit\Wiki\Application\Service;

use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\Wiki\Application\Service\WikiGuard;
use App\Wiki\Domain\Exception\WikiForbiddenException;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class WikiGuardTest extends TestCase
{
    private function guardWith(?User $actorUser): WikiGuard
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findById')->willReturn($actorUser);

        return new WikiGuard($userRepository);
    }

    private function user(string $email = 'user@example.com'): User
    {
        return User::create(Uuid::uuid4(), $email, 'hash', 'User');
    }

    public function testGlobalAdminCanEdit(): void
    {
        $actor = $this->user('admin@example.com');
        $actor->promoteToGlobalAdmin();

        self::assertSame($actor, $this->guardWith($actor)->requireEditor($actor->id()));
    }

    public function testNewsMakerCanEdit(): void
    {
        $actor = $this->user('news@example.com');
        $actor->promoteToNewsMaker();

        self::assertSame($actor, $this->guardWith($actor)->requireEditor($actor->id()));
    }

    public function testPlainUserCannotEdit(): void
    {
        $actor = $this->user();

        $this->expectException(WikiForbiddenException::class);
        $this->guardWith($actor)->requireEditor($actor->id());
    }

    public function testUnknownActorCannotEdit(): void
    {
        $this->expectException(WikiForbiddenException::class);
        $this->guardWith(null)->requireEditor(Uuid::uuid4());
    }
}
