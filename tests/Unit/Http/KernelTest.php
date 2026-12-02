<?php

declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\Kernel;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    public function testHealthEndpointReturnsOkForGet(): void
    {
        $response = (new Kernel())->handle("GET", "/health");

        self::assertSame(200, $response->statusCode);
        self::assertSame("application/json; charset=utf-8", $response->headers["Content-Type"]);
        self::assertSame('{"status":"ok"}', $response->body);
    }

    public function testHealthEndpointRejectsNonGetMethods(): void
    {
        $response = (new Kernel())->handle("POST", "/health");

        self::assertSame(405, $response->statusCode);
        self::assertSame("GET", $response->headers["Allow"]);
        self::assertSame('{"error":"Method not allowed"}', $response->body);
    }

    public function testUnknownPathReturnsNotFound(): void
    {
        $response = (new Kernel())->handle("GET", "/unknown");

        self::assertSame(404, $response->statusCode);
        self::assertSame('{"error":"Not found"}', $response->body);
    }
}
