<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Security;

use App\User\Application\Service\CaptchaVerifier;
use App\User\Domain\Exception\CaptchaFailedException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google reCAPTCHA v3. Without a secret key the check is off: local development and
 * tests have no keys, production must set RECAPTCHA_SECRET_KEY.
 */
#[AsAlias(CaptchaVerifier::class)]
final readonly class GoogleRecaptchaVerifier implements CaptchaVerifier
{
    private const string VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';
    private const float MIN_SCORE = 0.5;
    private const string FAILED = 'The anti-bot check failed. Reload the page and try again.';

    public function __construct(
        private HttpClientInterface $httpClient,
        private RequestStack $requestStack,
        #[Autowire('%env(RECAPTCHA_SECRET_KEY)%')]
        private string $secretKey,
    ) {
    }

    public function verify(string $token, string $action): void
    {
        if ($this->secretKey === '') {
            return;
        }
        if ($token === '') {
            throw new CaptchaFailedException(self::FAILED);
        }

        try {
            /** @var array{success?: bool, score?: float, action?: string} $result */
            $result = $this->httpClient->request('POST', self::VERIFY_URL, [
                'body' => array_filter([
                    'secret' => $this->secretKey,
                    'response' => $token,
                    'remoteip' => $this->requestStack->getCurrentRequest()?->getClientIp(),
                ]),
                'timeout' => 5,
            ])->toArray();
        } catch (ExceptionInterface) {
            throw new CaptchaFailedException(self::FAILED);
        }

        if (($result['success'] ?? false) !== true
            || ($result['action'] ?? '') !== $action
            || ($result['score'] ?? 0.0) < self::MIN_SCORE
        ) {
            throw new CaptchaFailedException(self::FAILED);
        }
    }
}
