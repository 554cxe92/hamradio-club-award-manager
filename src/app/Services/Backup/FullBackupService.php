<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Exports and restores a full-system backup: SQL dump of the entire database,
 * the uploads directory tree, and the config directory (for reference only —
 * config is NOT re-imported on restore to avoid credential/version conflicts).
 *
 * Restore semantics:
 *   - Validate that the archive contains database.sql, uploads/, and config/.
 *   - Import database.sql via the mysql client (replaces all data).
 *   - Replace storage/app/uploads/ with the archived copy.
 *   - config/ is left on disk but intentionally not applied.
 */
class FullBackupService
{
    protected const SCOPE = 'full';
    protected const VERSION = 1;

    protected string $backupDir;
    protected array $pendingCleanup = [];

    public function __construct()
    {
        $this->backupDir = storage_path('app/backups');
        if (! File::exists($this->backupDir)) {
            File::makeDirectory($this->backupDir, 0755, true);
        }
    }

    /**
     * Export a full backup to a zip file.
     *
     * @return string absolute path to the created zip file
     */
    public function export(): string
    {
        $this->pendingCleanup = [];
        $timestamp = date('Y-m-d_H-i-s');
        $prefix    = \Illuminate\Support\Str::slug(config('club.callsign', 'club'), '-');
        $zipPath   = $this->backupDir . "/{$prefix}_backup_{$timestamp}.zip";

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Failed to create archive: {$zipPath}");
        }

        try {
            $this->addDatabaseDump($zip);
            $this->addUploadsDirectory($zip);
            $this->addConfigFiles($zip);

            $zip->addFromString('manifest.json', json_encode([
                'scope'      => self::SCOPE,
                'version'    => self::VERSION,
                'created_at' => now()->toIso8601String(),
            ], JSON_PRETTY_PRINT));
        } finally {
            $zip->close();
            foreach ($this->pendingCleanup as $path) {
                @unlink($path);
            }
            $this->pendingCleanup = [];
        }

        return $zipPath;
    }

    /**
     * Restore a full backup from a zip file.
     *
     * @return array{scope:string,database_restored:bool,uploads_restored:bool}
     */
    public function restore(string $zipPath): array
    {
        if (! File::exists($zipPath)) {
            throw new \RuntimeException("Backup file not found: {$zipPath}");
        }

        $extractDir = $this->backupDir . '/extract_full_' . time();
        File::makeDirectory($extractDir, 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            File::deleteDirectory($extractDir);
            throw new \RuntimeException("Failed to open archive: {$zipPath}");
        }
        $zip->extractTo($extractDir);
        $zip->close();

        try {
            if (! $this->validateIntegrity($extractDir)) {
                throw new \RuntimeException(
                    "Backup integrity check failed: archive must contain database.sql, uploads/, and config/."
                );
            }

            $this->restoreDatabase($extractDir);
            $this->restoreUploads($extractDir);

            return [
                'scope'             => self::SCOPE,
                'database_restored' => true,
                'uploads_restored'  => true,
            ];
        } finally {
            File::deleteDirectory($extractDir);
        }
    }

    protected function addDatabaseDump(ZipArchive $zip): void
    {
        $dumpFile = $this->backupDir . '/dump_' . date('Y-m-d_H-i-s') . '.sql';

        $conn   = config('database.default');
        $dbHost = config("database.connections.{$conn}.host", '127.0.0.1');
        $dbPort = config("database.connections.{$conn}.port", '3306');
        $dbName = config("database.connections.{$conn}.database");
        $dbUser = config("database.connections.{$conn}.username");
        $dbPass = config("database.connections.{$conn}.password", '');

        $handle = fopen($dumpFile, 'w');
        if ($handle === false) {
            throw new \RuntimeException("Cannot open dump file for writing: {$dumpFile}");
        }

        $process = new Process([
            'mysqldump',
            "--host={$dbHost}",
            "--port={$dbPort}",
            "--user={$dbUser}",
            '--single-transaction',
            '--routines',
            '--triggers',
            $dbName,
        ], null, ['MYSQL_PWD' => $dbPass]);
        $process->setTimeout(300);

        try {
            $process->run(function ($type, $buffer) use ($handle) {
                if ($type === Process::OUT) {
                    fwrite($handle, $buffer);
                }
            });
        } finally {
            fclose($handle);
        }

        if (! $process->isSuccessful()) {
            @unlink($dumpFile);
            $err = trim($process->getErrorOutput()) ?: 'mysqldump exited with code ' . $process->getExitCode();
            throw new \RuntimeException("Database dump failed: {$err}");
        }

        $zip->addFile($dumpFile, 'database.sql');
        $this->pendingCleanup[] = $dumpFile;
    }

    protected function addUploadsDirectory(ZipArchive $zip): void
    {
        $uploadsPath = storage_path('app/uploads');
        if (! File::exists($uploadsPath)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($uploadsPath, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relative = 'uploads' . str_replace($uploadsPath, '', $file->getPathname());
                $zip->addFile($file->getPathname(), $relative);
            }
        }
    }

    protected function addConfigFiles(ZipArchive $zip): void
    {
        $configPath = base_path('config');
        if (! File::exists($configPath)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($configPath, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relative = 'config' . str_replace($configPath, '', $file->getPathname());
                $zip->addFile($file->getPathname(), $relative);
            }
        }
    }

    protected function validateIntegrity(string $extractPath): bool
    {
        foreach (['database.sql', 'uploads', 'config'] as $required) {
            if (! File::exists($extractPath . '/' . $required)) {
                return false;
            }
        }
        return true;
    }

    protected function restoreDatabase(string $extractPath): void
    {
        $dumpFile = $extractPath . '/database.sql';

        $conn   = config('database.default');
        $dbHost = config("database.connections.{$conn}.host", '127.0.0.1');
        $dbPort = config("database.connections.{$conn}.port", '3306');
        $dbName = config("database.connections.{$conn}.database");
        $dbUser = config("database.connections.{$conn}.username");
        $dbPass = config("database.connections.{$conn}.password", '');

        $handle = fopen($dumpFile, 'r');
        if ($handle === false) {
            throw new \RuntimeException("Cannot open dump file for reading: {$dumpFile}");
        }

        $process = new Process([
            'mysql',
            "--host={$dbHost}",
            "--port={$dbPort}",
            "--user={$dbUser}",
            $dbName,
        ], null, ['MYSQL_PWD' => $dbPass]);
        $process->setTimeout(300);
        $process->setInput($handle);
        $process->run();
        fclose($handle);

        if (! $process->isSuccessful()) {
            $err = trim($process->getErrorOutput()) ?: 'mysql exited with code ' . $process->getExitCode();
            throw new \RuntimeException("Database restore failed: {$err}");
        }
    }

    protected function restoreUploads(string $extractPath): void
    {
        $src = $extractPath . '/uploads';
        if (! File::exists($src)) {
            return;
        }

        $dst = storage_path('app/uploads');
        if (File::exists($dst)) {
            File::deleteDirectory($dst);
        }
        File::copyDirectory($src, $dst);
    }
}
