<?php

declare(strict_types=1);

namespace App;

use RuntimeException;
use Throwable;

final class MigrationException extends RuntimeException
{
    public static function locked(): self
    {
        return new self('Another migration runner holds the database lock; try again when it finishes.');
    }

    public static function failed(string $filename, Throwable $previous): self
    {
        $safeName = json_encode($filename, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        return new self(
            'Migration failed: ' . $safeName . '. Database changes may require manual repair.',
            0,
            $previous,
        );
    }
}
