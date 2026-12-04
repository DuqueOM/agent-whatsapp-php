<?php

declare(strict_types=1);

use App\MigrationRunner;
use App\MigrationException;

require __DIR__ . '/../vendor/autoload.php';

try {
    $host = getenv('DB_HOST');
    $port = getenv('DB_PORT');
    $database = getenv('DB_DATABASE');
    $user = getenv('DB_USERNAME');
    $password = getenv('DB_PASSWORD');
    if ($host === false || $port === false || $database === false || $user === false || $password === false) {
        throw new RuntimeException('Database configuration is incomplete.');
    }
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    (new MigrationRunner($pdo, __DIR__ . '/../migrations'))->run();
    fwrite(STDOUT, "Migrations complete.\n");
} catch (MigrationException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, "Migration failed. Check database configuration and migration state.\n");
    exit(1);
}
