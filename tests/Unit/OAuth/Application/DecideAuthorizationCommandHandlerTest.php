<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use App\OAuth\Application\Message\Command\DecideAuthorizationCommand;
use App\OAuth\Domain\Exception\OAuthException;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

final class DecideAuthorizationCommandHandlerTest extends TestCase
{
    public function testAllowRedirectsWithACodeAndTheState(): void
    {
        $scenario = new OAuthScenario();

        $redirect = $scenario->decide(DecideAuthorizationCommand::ALLOW, 'st-42');

        self::assertStringStartsWith(OAuthScenario::REDIRECT . '?code=oac_', $redirect);
        self::assertStringEndsWith('&state=st-42', $redirect);
        self::assertCount(1, $scenario->codes->codes);
        self::assertTrue($scenario->userId->equals($scenario->codes->codes[0]->userId()));
    }

    public function testDenyRedirectsWithAccessDeniedAndIssuesNoCode(): void
    {
        $scenario = new OAuthScenario();

        self::assertSame(OAuthScenario::REDIRECT . '?error=access_denied&state=st-1', $scenario->decide(DecideAuthorizationCommand::DENY));
        self::assertSame([], $scenario->codes->codes);
    }

    public function testNoCodeWhenTheSignedInAccountChangedAfterTheScreen(): void
    {
        $scenario = new OAuthScenario();

        foreach ([Uuid::uuid4()->toString(), ''] as $shownAccount) {
            try {
                $scenario->decide(DecideAuthorizationCommand::ALLOW, 'st-1', $shownAccount);
                self::fail('Expected invalid_request');
            } catch (OAuthException $e) {
                self::assertSame(OAuthException::INVALID_REQUEST, $e->error);
            }
        }
        self::assertSame([], $scenario->codes->codes);
    }

    public function testAnythingButAllowOrDenyIsRefusedAndIssuesNoCode(): void
    {
        $scenario = new OAuthScenario();

        foreach (['false', 'true', '1', ''] as $decision) {
            try {
                $scenario->decide($decision);
                self::fail(sprintf('Expected invalid_request for "%s"', $decision));
            } catch (OAuthException $e) {
                self::assertSame(OAuthException::INVALID_REQUEST, $e->error);
            }
        }
        self::assertSame([], $scenario->codes->codes);
    }
}
