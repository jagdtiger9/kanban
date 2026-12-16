<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\Board\Application\Service\CardRemover;
use App\Board\Domain\Entity\Card;
use App\Board\Domain\Repository\AttachmentRepository;
use App\Board\Domain\Repository\CardRepository;
use App\Board\Domain\Repository\ColumnDailySettingRepository;
use App\Board\Domain\Repository\CommentRepository;
use App\News\Domain\Repository\NewsPostRepository;
use App\OAuth\Domain\Repository\OAuthTokenRepository;
use App\Shared\Domain\Exception\AccessForbiddenException;
use App\User\Application\Message\Command\PurgeUserCommand;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PurgeUserCommandHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private GlobalAdminGuard $guard,
        private CardRepository $cardRepository,
        private CommentRepository $commentRepository,
        private NewsPostRepository $newsPostRepository,
        private AttachmentRepository $attachmentRepository,
        private ColumnDailySettingRepository $columnDailySettingRepository,
        private OAuthTokenRepository $oauthTokenRepository,
        private CardRemover $cardRemover,
    ) {
    }

    public function __invoke(PurgeUserCommand $command): void
    {
        $userId = Uuid::fromString($command->userId);
        $actorId = $command->actorId !== null ? Uuid::fromString($command->actorId) : null;

        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw new UserNotFoundException('User not found');
        }

        if ($actorId !== null) {
            $actor = $this->guard->requireAdminOrAbove($actorId);
            if ($userId->equals($actorId)) {
                throw new AccessForbiddenException('You cannot purge your own account');
            }
            if ($actor->isAdmin() && $user->isAdmin()) {
                throw new AccessForbiddenException('Only global admins can purge admins');
            }
        }

        if (!$user->isDeleted()) {
            throw new AccessForbiddenException('Only soft-deleted users can be purged');
        }
        if ($user->isGlobalAdmin()) {
            throw new AccessForbiddenException('Demote the user from global admin before purging');
        }

        $this->cardRepository->nullifyCreator($userId);
        $this->commentRepository->nullifyAuthor($userId);
        $this->newsPostRepository->nullifyAuthor($userId);
        $this->attachmentRepository->nullifyUploader($userId);
        $this->columnDailySettingRepository->deleteByUser($userId);
        $this->oauthTokenRepository->deleteByUser($userId);

        $drafts = $this->cardRepository->findDraftsByCreator($userId);
        if ($drafts !== []) {
            $this->commentRepository->deleteByCards(
                array_map(static fn(Card $draft): UuidInterface => $draft->id(), $drafts),
            );
            foreach ($drafts as $draft) {
                $this->cardRemover->remove($draft, $actorId);
            }
        }

        $this->userRepository->remove($user);
    }
}
