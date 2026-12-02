<?php

declare(strict_types=1);

use App\Http\Kernel;

require_once __DIR__ . "/../vendor/autoload.php";

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
$uri = $_SERVER["REQUEST_URI"] ?? "/";
$path = parse_url($uri, PHP_URL_PATH);

if (!is_string($path)) {
    $path = "/";
}

$response = (new Kernel())->handle($method, $path);

http_response_code($response->statusCode);

foreach ($response->headers as $name => $value) {
    header($name . ": " . $value);
}

echo $response->body;
