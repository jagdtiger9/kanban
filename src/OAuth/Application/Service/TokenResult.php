<?php

declare(strict_types=1);

namespace App\OAuth\Application\Service;

use App\OAuth\Domain\Exception\OAuthException;

/**
 * The token endpoint outcome: issued tokens or a rejection. A rejection is carried as a value
 * when the handler must still commit its writes — a replayed code revokes the tokens of the
 * first exchange (RFC 6749 §4.1.2), and the command bus rolls back on a thrown exception.
 * See docs/plans/oauth-token-result.md.
 */
final readonly class TokenResult
{
    private function __construct(
        private ?IssuedTokens $tokens,
        private ?OAuthException $error,
    ) {
    }

    public static function issued(IssuedTokens $tokens): self
    {
        return new self($tokens, null);
    }

    public static function rejected(OAuthException $error): self
    {
        return new self(null, $error);
    }

    public function isRejected(): bool
    {
        return $this->error !== null;
    }

    public function error(): ?OAuthException
    {
        return $this->error;
    }

    /** @throws OAuthException the rejection, once the transaction has been committed */
    public function tokensOrThrow(): IssuedTokens
    {
        if ($this->error !== null) {
            throw $this->error;
        }

        return $this->tokens ?? throw new \LogicException('A token result holds tokens or an error');
    }
}
