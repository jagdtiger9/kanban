# OAuth token endpoint: rejection returned as a result

Status: accepted. Module: `src/OAuth`.

## Context

The token endpoint (`POST /api/oauth/token`) dispatches `IssueTokenCommand` through the
command bus. The bus wraps every handler in the `doctrine_transaction` middleware: a thrown
exception rolls the transaction back.

RFC 6749 §4.1.2: when an authorization code is used a second time, the server must refuse
the request **and** revoke the tokens issued by the first exchange. RFC 9700 §4.14.2: the same
for a refresh token that was already rotated away. If the handler revoked the connection and
then threw `OAuthException`, the rollback would undo the revocation.

## Decision

`IssueTokenCommandHandler` returns `App\OAuth\Application\Service\TokenResult`:

- `TokenResult::issued(IssuedTokens)` — tokens issued;
- `TokenResult::rejected(OAuthException)` — the request is refused, but the handler's writes
  (the revocation) must be committed.

Only a replay — of a code, or of any older refresh token of a connection — produces a rejected
result. A refresh token carries its connection's family (`ort_<family>_<random>`, see
`OAuthSecret`); the connection stores the family's hash, so a token of the family that is not
the current one is recognized without keeping the token history. Every other error (unknown client,
bad grant type, wrong PKCE verifier, unknown or expired refresh token) writes nothing and is
thrown as usual.

The code and token rows are read with `SELECT … FOR UPDATE`. Two concurrent requests with the
same code or refresh token are serialized: the second one waits for the first to commit and
then takes the replay path.

`AuthorizationServerController::token()` calls `TokenResult::tokensOrThrow()` after the bus
has committed. The thrown `OAuthException` is rendered by `OAuthExceptionSubscriber`, the same
way as for the thrown errors.

## Alternatives considered

- **Return `IssuedTokens|OAuthException`** (the first version). Works, but an exception as a
  return value is an implicit contract every caller has to know about.
- **Revoke in a separate transaction** (a separate command, or asynchronously via Messenger).
  More moving parts, and an async revocation leaves a window in which a stolen token still
  works.

## Consequences

- Any new caller of `IssueTokenCommand` (CLI, tests, Messenger) gets a `TokenResult` and must
  call `tokensOrThrow()` or check `isRejected()`.
- Reuse the same pattern if another handler must both refuse a request and commit a write.
