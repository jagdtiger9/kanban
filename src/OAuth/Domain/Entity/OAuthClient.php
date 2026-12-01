<?php

declare(strict_types=1);

namespace App\OAuth\Domain\Entity;

use App\OAuth\Domain\Exception\OAuthException;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * An application registered through dynamic client registration (RFC 7591): ChatGPT,
 * Claude, a CLI agent. Public client: no secret, PKCE protects the code exchange.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_clients')]
final class OAuthClient
{
    public const int MAX_REDIRECT_URIS = 10;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private UuidInterface $id;

    #[ORM\Column(length: 255)]
    private string $name;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $redirectUris;

    #[ORM\Column(type: 'datetimetz_micro', columnDefinition: 'TIMESTAMP(6) WITH TIME ZONE')]
    private \DateTimeImmutable $createdAt;

    /**
     * @param list<string> $redirectUris
     */
    private function __construct(UuidInterface $id, string $name, array $redirectUris, \DateTimeImmutable $createdAt)
    {
        $this->id = $id;
        $this->name = $name;
        $this->redirectUris = $redirectUris;
        $this->createdAt = $createdAt;
    }

    /**
     * @param array<mixed> $redirectUris
     */
    public static function register(UuidInterface $id, string $name, array $redirectUris, \DateTimeImmutable $now): self
    {
        $name = trim($name);
        if ($name === '') {
            $name = 'Unnamed application';
        }
        if (mb_strlen($name) > 255) {
            throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, 'client_name is longer than 255 characters');
        }
        if ($redirectUris === [] || count($redirectUris) > self::MAX_REDIRECT_URIS) {
            throw new OAuthException(
                OAuthException::INVALID_REDIRECT_URI,
                sprintf('redirect_uris must list 1–%d addresses', self::MAX_REDIRECT_URIS),
            );
        }
        $uris = [];
        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || !self::isAllowedRedirectUri($uri)) {
                throw new OAuthException(
                    OAuthException::INVALID_REDIRECT_URI,
                    'Every redirect URI must be https, or http on localhost, without a fragment',
                );
            }
            $uris[] = $uri;
        }

        return new self($id, $name, array_values(array_unique($uris)), $now);
    }

    /** Exact string match (RFC 9700 §4.1.3): no prefix or pattern matching. */
    public function allowsRedirectUri(string $uri): bool
    {
        return in_array($uri, $this->redirectUris, true);
    }

    public function id(): UuidInterface
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** @return list<string> */
    public function redirectUris(): array
    {
        return $this->redirectUris;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    // CLI agents (Claude Code, Codex) receive the code on a local port over plain http
    private static function isAllowedRedirectUri(string $uri): bool
    {
        if (strlen($uri) > 2000 || str_contains($uri, '#')) {
            return false;
        }
        $parts = parse_url($uri);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme === 'https') {
            return true;
        }

        return $scheme === 'http' && in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '[::1]'], true);
    }
}
