<?php

declare(strict_types=1);

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
$path = parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH);

header("Content-Type: application/json; charset=utf-8");

if ($path === "/health") {
    if ($method !== "GET") {
        header("Allow: GET");
        http_response_code(405);
        echo json_encode(["error" => "Method not allowed"]);
        exit;
    }

    http_response_code(200);
    echo json_encode(["status" => "ok"]);
    exit;
}

http_response_code(404);
echo json_encode(["error" => "Not found"]);
