# Registration review fixes (important findings)

Ветка: `feature/registration`
Основание: `/code-review high main...HEAD` по `docs/plans/registration.md` — 7 important findings.

## Decisions

- **`symfony/lock` as a new dependency** — the rate limiter must be atomic under
  concurrent requests (`RateLimiterFactory` takes a `LockFactory` as its third argument and
  locks hit+consume). The project has no lock component installed; dependency recorded here
  per AGENTS.md.
- **One rate-limit bucket per IP across the three public forms** — spec item 8 and its
  acceptance ("Шестой запрос за час с одного IP получает отказ") describe a single 5/hour
  limit across registration, password reset and resend, not 5 per action (15/hour total).
- **Letter requests without a state change go to the outbox from the Application handler**
  — a resend/re-register/forgot request changes no entity. The raw token must never enter
  the outbox (only its hash is stored on `User`, and it is generated in the worker).
  The Application handler appends `UserConfirmationRequested` /
  `UserPasswordResetRequested` via `EventRepositoryInterface::append()` inside the command
  transaction; the async worker handler issues the token and sends the letter, matching
  the existing `UserRegistered` → `SendConfirmationEmailHandler` flow. This is a recorded
  deviation from "entities record their own domain events" (no entity change to attach to).
- **Purge keeps unconfirmed accounts while a link is still live** — spec item 11 says
  accounts are deleted 25 hours after registration, but a link re-requested near the
  deadline lives another `linkTtlHours`, and deleting the account under it recreates the
  dead-link dead end the feature exists to remove. Spec and hint wording updated.

## Steps

1. **Reset token survives a password change** (`User::changePasswordHash()` clears
   `passwordResetTokenHash` and `passwordResetTokenExpiresAt`; drop the now-redundant
   clearing in `resetPasswordWithToken()`). Unit tests in `UserRegistrationTest`:
   changing the password (user flow and admin `ResetUserPasswordCommandHandler` path)
   invalidates an outstanding reset token. — done
2. **Password reset of an unconfirmed account records `UserEmailConfirmed`** —
   `resetPasswordWithToken()` records the event when it confirms an unconfirmed account
   (shared private helper with `confirmWithToken()` so confirmation logic is in one place).
   Extend `UserRegistrationTest` (event released, welcome listener can react) and
   `PasswordResetFlowTest`. — done
3. **Atomic, single-bucket per-IP rate limiter** (findings 2 + 4) —
   `composer require symfony/lock:8.1.*`; enable `framework.lock` (flock) if not enabled;
   inject `LockFactory` into `IpPublicRequestLimiter`, pass it to `RateLimiterFactory`;
   fix the stale docblock ("limit lives in the database"); use one limiter id for all
   public forms. Simplify `PublicRequestLimiter::consume(int $perHour)` (drop action),
   keep `ACTION` constants in handlers for captcha verification. Update
   `IpPublicRequestLimiterTest` (shared bucket across actions, lock store in-memory),
   `RegisterCommandHandlerTest`, `PublicEmailRequestHandlersTest`; update the hint text in
   `AdminRegistrationView.vue` ("each counted on its own" → combined). Update
   `docs/plans/registration.md` item 8 note. — done. Offline install used the cached
   `symfony/lock` 8.1.8 (constraint `8.1.*`); `framework.lock` needed no explicit config —
   standalone auto-enables with the default `semaphore` store.
4. **Letters are sent by the async worker, not inside the HTTP transaction** (finding 3) —
   new events `UserConfirmationRequested` and `UserPasswordResetRequested` (`userId`);
   `RegisterCommandHandler` (existing-unconfirmed branch),
   `ResendConfirmationCommandHandler`, `ForgotPasswordCommandHandler` append them via
   `EventRepositoryInterface` and drop `RegistrationLetters` (and `save()` where no state
   changed); add `onUserConfirmationRequested` to `SendConfirmationEmailHandler` and new
   `SendPasswordResetEmailHandler` (load user, guard, `RegistrationLetters`, save);
   update `RegistrationLetters` docblock. Update handler unit tests and add worker handler
   tests (`SendConfirmationEmailHandlerTest`, new `SendPasswordResetEmailHandlerTest`). — done
5. **Purge respects refreshed links** (finding 6) —
   `UserRepository::findPurgeableUnconfirmed(DateTimeImmutable $createdBefore, DateTimeImmutable $now)`:
   unconfirmed, not deleted, created before cutoff, and no live confirmation or reset token
   (`*TokenExpiresAt IS NULL OR < :now`). Update `PurgeUnconfirmedUsersCommandHandler`,
   `RegistrationLifecycleHandlersTest`, add integration test in `DoctrineUserRepositoryTest`;
   update spec item 11 / deviations. — done
6. **Admin settings form cannot submit empty numbers** (finding 5) —
   `:allow-empty="false"` on the three `InputNumber`s in `AdminRegistrationView.vue`; make
   `UpdateRegistrationSettingsCommand` fields nullable with `#[Assert\NotNull]` (+ Range)
   like `UpdateAvatarCommand` so null returns 422 instead of 500. — done
7. **Checks and wrap-up** — PHPStan, Deptrac, CS Fixer, `lint:container`, user unit tests
   then full unit suite, frontend build (host); record results, update
   `docs/plans/registration.md` `## Implementation Summary` / deviations; draft PR text;
   move this file to `docs/archive/`. AclMatrix not run without explicit approval. — done

## Implementation Summary

**What was done:**

- Password changes (user and admin) invalidate an outstanding reset token; reset by link
  of an unconfirmed account records `UserEmailConfirmed`.
- Rate limiting is atomic via `symfony/lock`, one shared per-IP bucket for all public
  forms, limit from registration settings.
- Confirmation/reset letters are sent asynchronously: handlers append
  `UserConfirmationRequested` / `UserPasswordResetRequested`; worker handlers
  `SendConfirmationEmailHandler` and new `SendPasswordResetEmailHandler` issue the token
  and send the letter.
- Unconfirmed purge skips accounts with a live confirmation or reset link; admin settings
  form rejects empty numbers with 422 instead of 500.

**Key files:**

- `src/User/Domain/Entity/User.php`,
  `src/User/Domain/Event/UserConfirmationRequested.php`,
  `src/User/Domain/Event/UserPasswordResetRequested.php`,
  `src/User/Domain/Repository/UserRepository.php`
- `src/User/Application/MessageHandler/RegisterCommandHandler.php`,
  `ResendConfirmationCommandHandler.php`, `ForgotPasswordCommandHandler.php`,
  `SendConfirmationEmailHandler.php`, `SendPasswordResetEmailHandler.php`,
  `PurgeUnconfirmedUsersCommandHandler.php`, `UpdateRegistrationSettingsCommandHandler.php`
- `src/User/Application/Service/PublicRequestLimiter.php`,
  `RegistrationLetters.php`, `src/User/Application/Message/Command/UpdateRegistrationSettingsCommand.php`
- `src/User/Infrastructure/Security/IpPublicRequestLimiter.php`,
  `src/User/Infrastructure/Doctrine/DoctrineUserRepository.php`
- `frontend/src/views/AdminRegistrationView.vue`
- `composer.json`, `composer.lock`; tests under `tests/Unit/User/` and
  `tests/Integration/User/Infrastructure/DoctrineUserRepositoryTest.php`

**Deviations from the plan:** None.

**Checks:** PHPStan: OK, Deptrac: OK (0 violations), PHP CS Fixer: OK, `lint:container`:
OK, PHPUnit unit: 1507 passed, `DoctrineUserRepositoryTest`: passed. `AclMatrixTest` not
run (long run, agreed to skip). Frontend build (`vue-tsc` + vite): OK.
