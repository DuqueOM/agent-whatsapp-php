<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class MigrationRunner
{
    /** @return list<string> */
    public static function files(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new RuntimeException('Migration directory not found.');
        }
        $files = glob($directory . '/*.sql');
        if ($files === false) {
            throw new RuntimeException('Cannot list migrations.');
        }
        sort($files, SORT_STRING);
        return $files;
    }

    public function __construct(private readonly PDO $db, private readonly string $directory)
    {
    }

    public function run(): void
    {
        $database = $this->db->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($database) || $database === '') {
            throw new RuntimeException('No database selected for migrations.');
        }
        $lockName = substr('migrations:' . hash('sha256', $database), 0, 64);
        $lock = $this->db->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw MigrationException::locked();
        }
        try {
            $this->applyMigrations();
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    private function applyMigrations(): void
    {
        $files = self::files($this->directory);
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (filename VARCHAR(255) PRIMARY KEY)');
        $lookup = $this->db->prepare('SELECT filename FROM schema_migrations WHERE filename = ?');
        $record = $this->db->prepare('INSERT INTO schema_migrations (filename) VALUES (?)');
        foreach ($files as $file) {
            $name = basename($file);
            $lookup->execute([$name]);
            if ($lookup->fetchColumn() !== false) {
                continue;
            }
            $sql = file_get_contents($file);
            if ($sql === false || trim($sql) === '') {
                throw new RuntimeException('Cannot read migration or migration is empty: ' . $name);
            }
            try {
                $this->db->exec($sql);
                $record->execute([$name]);
            } catch (\Throwable $error) {
                throw MigrationException::failed($name, $error);
            }
        }
    }
}
