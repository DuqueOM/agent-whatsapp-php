<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MigrationRunner;
use PHPUnit\Framework\TestCase;

final class MigrationRunnerTest extends TestCase
{
    public function testMissingDirectoryFails(): void
    {
        $this->expectException(\RuntimeException::class);
        MigrationRunner::files('/nonexistent-migrations-directory');
    }

    public function testFilesAreSortedAndOnlySqlIsIncluded(): void
    {
        $directory = sys_get_temp_dir() . '/migrations-' . bin2hex(random_bytes(8));
        mkdir($directory);
        try {
            self::assertSame([], MigrationRunner::files($directory));
            file_put_contents($directory . '/002.sql', 'SELECT 2');
            file_put_contents($directory . '/001.sql', 'SELECT 1');
            file_put_contents($directory . '/ignored.txt', '');
            self::assertSame(['001.sql', '002.sql'], array_map('basename', MigrationRunner::files($directory)));
        } finally {
            unlink($directory . '/001.sql');
            unlink($directory . '/002.sql');
            unlink($directory . '/ignored.txt');
            rmdir($directory);
        }
    }
}
