<?php

declare(strict_types=1);

namespace App\Http;

final class Kernel
{
    private const JSON_HEADERS = [
        "Content-Type" => "application/json; charset=utf-8",
    ];

    public function handle(string $method, string $path): Response
    {
        if ($path === "/health") {
            if ($method !== "GET") {
                return new Response(
                    405,
                    self::JSON_HEADERS + ["Allow" => "GET"],
                    json_encode(
                        ["error" => "Method not allowed"],
                        JSON_THROW_ON_ERROR,
                    ),
                );
            }

            return new Response(
                200,
                self::JSON_HEADERS,
                json_encode(["status" => "ok"], JSON_THROW_ON_ERROR),
            );
        }

        return new Response(
            404,
            self::JSON_HEADERS,
            json_encode(["error" => "Not found"], JSON_THROW_ON_ERROR),
        );
    }
}
