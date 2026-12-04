<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MigrationException;
use PHPUnit\Framework\TestCase;

final class MigrationExceptionTest extends TestCase
{
    public function testLockMessageSuggestsRetry(): void
    {
        self::assertStringContainsString('try again', MigrationException::locked()->getMessage());
    }

    public function testMigrationFailureNamesFileWithoutExposingUnderlyingError(): void
    {
        $error = MigrationException::failed('003.sql', new \RuntimeException('secret-password'));
        self::assertStringContainsString('003.sql', $error->getMessage());
        self::assertStringNotContainsString('secret-password', $error->getMessage());
        self::assertStringContainsString('manual repair', $error->getMessage());
    }
}
