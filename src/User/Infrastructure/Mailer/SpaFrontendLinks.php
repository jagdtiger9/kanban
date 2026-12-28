<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Mailer;

use App\User\Application\Service\FrontendLinks;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsAlias(FrontendLinks::class)]
final readonly class SpaFrontendLinks implements FrontendLinks
{
    public function __construct(
        #[Autowire('%frontend_url%')]
        private string $frontendUrl,
    ) {
    }

    public function confirmEmail(string $token): string
    {
        return $this->url('/confirm/' . $token);
    }

    public function resetPassword(string $token): string
    {
        return $this->url('/reset-password/' . $token);
    }

    public function login(): string
    {
        return $this->url('/login');
    }

    private function url(string $path): string
    {
        return rtrim($this->frontendUrl, '/') . $path;
    }
}
