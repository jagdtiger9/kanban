<?php

declare(strict_types=1);

namespace App\Wiki\Application\Service;

use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;
use App\Wiki\Domain\Exception\WikiForbiddenException;
use Ramsey\Uuid\UuidInterface;

final readonly class WikiGuard
{
    public function __construct(private UserRepository $userRepository)
    {
    }

    public function requireEditor(UuidInterface $actorId): User
    {
        $user = $this->userRepository->findById($actorId);
        if ($user === null || (!$user->isGlobalAdmin() && !$user->isNewsMaker())) {
            throw new WikiForbiddenException('Only global admins and news makers can edit wiki articles');
        }

        return $user;
    }
}
