<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\MigrationRunner;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigrationRunnerTest extends TestCase
{
    public function testAnotherConnectionCannotRunWhileDatabaseIsLocked(): void
    {
        $database = getenv('DB_TEST_DATABASE');
        if ($database === false || $database === '' || $database === getenv('DB_DATABASE')) {
            self::markTestSkipped('A separate DB_TEST_DATABASE is required.');
        }
        $dsn = 'mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=' . $database;
        $holder = new PDO($dsn, (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'));
        $other = new PDO($dsn, (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'));
        $name = 'migrations:' . hash('sha256', $database, false);
        $name = substr($name, 0, 64);
        $lock = $holder->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$name]);
        self::assertSame(1, (int) $lock->fetchColumn());
        $directory = sys_get_temp_dir() . '/migration-lock-' . bin2hex(random_bytes(8));
        mkdir($directory);
        try {
            try {
                (new MigrationRunner($other, $directory))->run();
                self::fail('A second runner must not acquire the lock.');
            } catch (RuntimeException $error) {
                self::assertStringContainsString(
                    'Another migration runner holds the database lock',
                    $error->getMessage(),
                );
            }
            $environment = getenv();
            $environment['DB_DATABASE'] = $database;
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__, 2) . '/bin/migrate.php'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                null,
                $environment,
            );
            self::assertIsResource($process);
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(1, proc_close($process));
            self::assertSame('', $stdout);
            self::assertStringContainsString('try again', $stderr);
            if (getenv('DB_PASSWORD') !== false && getenv('DB_PASSWORD') !== '') {
                self::assertStringNotContainsString((string) getenv('DB_PASSWORD'), $stderr);
            }
        } finally {
            rmdir($directory);
            $release = $holder->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$name]);
        }
    }

    public function testMigrationsRunInOrderOnceAndStopOnFailure(): void
    {
        $database = getenv('DB_TEST_DATABASE');
        if ($database === false || $database === '' || $database === getenv('DB_DATABASE')) {
            self::markTestSkipped('A separate DB_TEST_DATABASE is required.');
        }
        $pdo = new PDO(
            'mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=' . $database,
            (string) getenv('DB_USERNAME'),
            (string) getenv('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $directory = sys_get_temp_dir() . '/migration-test-' . bin2hex(random_bytes(8));
        $name = substr('migrations:' . hash('sha256', $database), 0, 64);
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$name]);
        if ((int) $lock->fetchColumn() !== 1) {
            self::fail('The test database is in use by another migration runner.');
        }
        $directoryCreated = false;
        $createdRegistry = false;
        try {
            $pdo->exec('CREATE TABLE schema_migrations (filename VARCHAR(255) PRIMARY KEY)');
            $createdRegistry = true;
            if (!mkdir($directory)) {
                throw new RuntimeException('Cannot create temporary migration directory.');
            }
            $directoryCreated = true;
            file_put_contents($directory . '/001.sql', 'CREATE TEMPORARY TABLE migration_test (id INT PRIMARY KEY)');
            file_put_contents($directory . '/002.sql', 'INSERT INTO migration_test VALUES (1)');
            $runner = new MigrationRunner($pdo, $directory);
            $runner->run();
            $runner->run();
            self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM migration_test')->fetchColumn());
            self::assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn());
            file_put_contents($directory . '/003.sql', 'INVALID SQL');
            file_put_contents($directory . '/004.sql', 'INSERT INTO migration_test VALUES (2)');
            try {
                $runner->run();
                self::fail('Invalid SQL should fail.');
            } catch (RuntimeException $error) {
                self::assertStringContainsString('003.sql', $error->getMessage());
            }
            self::assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn());
            self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM migration_test')->fetchColumn());
            $other = new PDO(
                'mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=' . $database,
                (string) getenv('DB_USERNAME'),
                (string) getenv('DB_PASSWORD'),
            );
            $lock = $other->prepare('SELECT IS_USED_LOCK(?)');
            $lock->execute([$name]);
            self::assertSame(
                (int) $pdo->query('SELECT CONNECTION_ID()')->fetchColumn(),
                (int) $lock->fetchColumn(),
                'The outer test lock must remain held after failure.',
            );
        } finally {
            if ($directoryCreated) {
                foreach (glob($directory . '/*.sql') ?: [] as $file) {
                    unlink($file);
                }
                rmdir($directory);
            }
            try {
                if ($createdRegistry) {
                    $pdo->exec('DROP TABLE schema_migrations');
                }
            } finally {
                $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                $release->execute([$name]);
            }
        }
        $lock = $other->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$name]);
        self::assertSame(1, (int) $lock->fetchColumn(), 'The runner must release its lock after failure.');
        $release = $other->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$name]);
    }
}
