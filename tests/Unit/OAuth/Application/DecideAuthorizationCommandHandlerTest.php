<?php

declare(strict_types=1);

namespace App\Tests\Unit\OAuth\Application;

use PHPUnit\Framework\TestCase;

final class DecideAuthorizationCommandHandlerTest extends TestCase
{
    public function testAllowRedirectsWithACodeAndTheState(): void
    {
        $scenario = new OAuthScenario();

        $redirect = $scenario->decide(true, 'st-42');

        self::assertStringStartsWith(OAuthScenario::REDIRECT . '?code=oac_', $redirect);
        self::assertStringEndsWith('&state=st-42', $redirect);
        self::assertCount(1, $scenario->codes->codes);
        self::assertTrue($scenario->userId->equals($scenario->codes->codes[0]->userId()));
    }

    public function testDenyRedirectsWithAccessDeniedAndIssuesNoCode(): void
    {
        $scenario = new OAuthScenario();

        self::assertSame(OAuthScenario::REDIRECT . '?error=access_denied&state=st-1', $scenario->decide(false));
        self::assertSame([], $scenario->codes->codes);
    }
}
