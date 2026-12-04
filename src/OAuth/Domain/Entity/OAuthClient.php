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
                    'Every redirect URI must be an absolute https URI, or http on localhost, without user info or a fragment',
                );
            }
            $uris[] = $uri;
        }

        return new self($id, $name, array_values(array_unique($uris)), $now);
    }

    /**
     * Exact string match (RFC 9700 §4.1.3): no prefix or pattern matching. The address must
     * also pass the current rules, so one registered under older, looser rules stops working.
     */
    public function allowsRedirectUri(string $uri): bool
    {
        return in_array($uri, $this->redirectUris, true) && self::isAllowedRedirectUri($uri);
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

    /**
     * Only unambiguous URIs, so that the host PHP sees (and the consent screen shows) is the host
     * a browser goes to: printable ASCII, "scheme://", no user info, an authority that is a plain
     * DNS name, a dotted-decimal IPv4 address or [::1], with an optional decimal port. Numeric
     * shorthands that browsers rewrite (2130706433, 0x7f.1, 127.1) are not DNS names: the last
     * label of a name must not be numeric. CLI agents (Claude Code, Codex) receive the code on a
     * local port over plain http.
     */
    private static function isAllowedRedirectUri(string $uri): bool
    {
        if (strlen($uri) > 2000
            || preg_match('/^[\x21-\x7e]+$/D', $uri) !== 1
            || str_contains($uri, '\\')
            || str_contains($uri, '#')
            || preg_match('#^([A-Za-z][A-Za-z0-9+.-]*)://([^/?]*)#', $uri, $match) !== 1) {
            return false;
        }
        [, $scheme, $authority] = $match;
        $scheme = strtolower($scheme);
        if (preg_match('/^(?<host>\[::1\]|[A-Za-z0-9.-]+)(?::(?<port>[1-9][0-9]{0,4}))?$/D', $authority, $parts) !== 1
            || (isset($parts['port']) && $parts['port'] !== '' && (int)$parts['port'] > 65535)) {
            return false;
        }
        $host = strtolower($parts['host']);
        if (!self::isUnambiguousHost($host)) {
            return false;
        }
        if ($scheme === 'https') {
            return true;
        }

        return $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
    }

    private static function isUnambiguousHost(string $host): bool
    {
        if ($host === '[::1]') {
            return true;
        }
        $octet = '(25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])';
        if (preg_match(sprintf('/^%1$s\.%1$s\.%1$s\.%1$s$/D', $octet), $host) === 1) {
            return true;
        }
        $label = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';
        if (preg_match(sprintf('/^(%1$s\.)*%1$s$/D', $label), $host) !== 1) {
            return false;
        }
        $labels = explode('.', $host);

        return preg_match('/^[0-9]+$/D', end($labels)) !== 1;
    }
}
