<?php

declare(strict_types=1);

namespace App\User\Application\MessageHandler;

use App\User\Application\Message\Query\GetRegistrationSettingsQuery;
use App\User\Application\Service\EmailTemplateResolver;
use App\User\Application\Service\GlobalAdminGuard;
use App\User\Domain\Repository\RegistrationSettingsRepository;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class GetRegistrationSettingsQueryHandler
{
    public function __construct(
        private RegistrationSettingsRepository $settingsRepository,
        private EmailTemplateResolver $templates,
        private GlobalAdminGuard $guard,
    ) {
    }

    /**
     * @return array{
     *     requestsPerHour: int,
     *     linkTtlHours: int,
     *     unconfirmedTtlHours: int,
     *     emailTemplates: array<string, array{subject: string, markdown: string, html: string, isDefault: bool, builtIn: array{subject: string, markdown: string}}>,
     * }
     */
    public function __invoke(GetRegistrationSettingsQuery $query): array
    {
        $this->guard->requireGlobalAdmin(Uuid::fromString($query->actorId));
        $settings = $this->settingsRepository->get();

        $templates = [];
        foreach (EmailTemplateKind::cases() as $kind) {
            $builtIn = $this->templates->builtIn($kind);
            $templates[$kind->value] = $this->templates->resolve($settings, $kind)->toArray() + [
                'isDefault' => $settings->emailTemplate($kind) === null,
                'builtIn' => ['subject' => $builtIn->subject, 'markdown' => $builtIn->markdown],
            ];
        }

        return [
            'requestsPerHour' => $settings->requestsPerHour(),
            'linkTtlHours' => $settings->linkTtlHours(),
            'unconfirmedTtlHours' => $settings->unconfirmedTtlHours(),
            'emailTemplates' => $templates,
        ];
    }
}
