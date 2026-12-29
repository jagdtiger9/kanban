<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\Project\Domain\Repository\ProjectMemberRepository;
use App\User\Application\Message\Command\PurgeUnconfirmedUsersCommand;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\Repository\UserRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class PurgeUnconfirmedUsersCommandHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private RegistrationSettingsRepository $settingsRepository,
        private ProjectMemberRepository $projectMemberRepository,
    ) {
    }

    /**
     * An unconfirmed account cannot sign in, so it owns nothing, unless an admin already
     * added it to a project: those are left for the admin to sort out.
     *
     * @return int removed accounts
     */
    public function __invoke(PurgeUnconfirmedUsersCommand $command): int
    {
        $hours = $this->settingsRepository->get()->unconfirmedTtlHours();
        $now = new \DateTimeImmutable();
        $before = $now->modify(sprintf('-%d hours', $hours));

        $removed = 0;
        foreach ($this->userRepository->findPurgeableUnconfirmed($before, $now) as $user) {
            if ($this->projectMemberRepository->findByUser($user->id()) !== []) {
                continue;
            }
            $this->userRepository->remove($user);
            ++$removed;
        }

        return $removed;
    }
}
