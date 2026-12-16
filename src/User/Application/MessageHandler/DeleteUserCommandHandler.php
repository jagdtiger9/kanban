<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\CardViewRepository;
use App\Board\Domain\Repository\ProjectViewRepository;
use App\Mcp\Domain\Repository\McpTokenRepository;
use App\OAuth\Domain\Repository\AuthorizationCodeRepository;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use App\Project\Domain\Repository\ProjectMemberRepository;
use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\DeleteUserCommand;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class DeleteUserCommandHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private GlobalAdminGuard $guard,
        private ProjectMemberRepository $projectMemberRepository,
        private CardRepository $cardRepository,
        private CardViewRepository $cardViewRepository,
        private ProjectViewRepository $projectViewRepository,
        private McpTokenRepository $mcpTokenRepository,
        private OAuthTokenRepository $oauthTokenRepository,
        private AuthorizationCodeRepository $authorizationCodeRepository,
    ) {
    }

    public function __invoke(DeleteUserCommand $command): User
    {
        $userId = Uuid::fromString($command->userId);
        $actorId = Uuid::fromString($command->actorId);

        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw new UserNotFoundException('User not found');
        }

        $actor = $this->guard->requireAdminOrAbove($actorId);

        if ($userId->equals($actorId)) {
            throw new AccessForbiddenException('You cannot delete your own account');
        }
        if ($user->isGlobalAdmin()) {
            throw new AccessForbiddenException('Demote the user from global admin before deleting');
        }
        if ($actor->isAdmin() && $user->isAdmin()) {
            throw new AccessForbiddenException('Only global admins can delete admins');
        }

        $user->delete();
        $user->removeAvatar();
        $user->removeTelegramLink();

        foreach ($this->projectMemberRepository->findByUser($userId) as $member) {
            $this->projectMemberRepository->remove($member);
        }

        foreach ($this->cardRepository->findByAssignee($userId) as $card) {
            $card->unassign($user, $actorId);
            $this->cardRepository->save($card);
        }

        $this->cardViewRepository->deleteByUser($userId);
        $this->projectViewRepository->deleteByUser($userId);
        $this->mcpTokenRepository->remove($userId);
        $this->authorizationCodeRepository->deleteByUser($userId);

        $now = new \DateTimeImmutable();
        foreach ($this->oauthTokenRepository->findActiveByUser($userId, $now) as $token) {
            $token->revoke($now);
            $this->oauthTokenRepository->save($token);
        }

        $this->userRepository->save($user);

        return $user;
    }
}
