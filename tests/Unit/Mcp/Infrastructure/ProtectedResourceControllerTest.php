<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mcp\Infrastructure;

use App\Mcp\Infrastructure\Controller\ProtectedResourceController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ProtectedResourceControllerTest extends TestCase
{
    public function testDescribesTheMcpResourceAndItsAuthorizationServer(): void
    {
        $requests = new RequestStack();
        $requests->push(Request::create('https://kanban.example/api/mcp/oauth-protected-resource'));

        $response = (new ProtectedResourceController($requests))->metadata();

        self::assertSame([
            'resource' => 'https://kanban.example/api/mcp',
            'authorization_servers' => ['https://kanban.example'],
            'bearer_methods_supported' => ['header'],
        ], json_decode((string)$response->getContent(), true));
    }
}
