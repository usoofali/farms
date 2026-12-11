<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class BackupDatabaseCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'farms:backup-db {--keep=14 : Maximum number of backup files to retain}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a timestamped MySQL database backup in private storage.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $connection = (string) config('database.default');

        if ($connection !== 'mysql') {
            $this->error("Database backup command requires MySQL connection (current: {$connection}).");

            return self::FAILURE;
        }

        $host = (string) config('database.connections.mysql.host', '127.0.0.1');
        $port = (string) config('database.connections.mysql.port', '3306');
        $database = (string) config('database.connections.mysql.database');
        $username = (string) config('database.connections.mysql.username');
        $password = (string) config('database.connections.mysql.password', '');

        $backupDir = storage_path('app/private/backups');
        File::ensureDirectoryExists($backupDir);

        $filename = sprintf('pfims_%s_%s.sql', $database, now()->format('Ymd_His'));
        $targetPath = $backupDir.DIRECTORY_SEPARATOR.$filename;

        $process = new Process(
            command: [
                'mysqldump',
                '--single-transaction',
                '--routines',
                '--triggers',
                "--host={$host}",
                "--port={$port}",
                "--user={$username}",
                $database,
            ],
            env: $password !== '' ? ['MYSQL_PWD' => $password] : null,
            timeout: 300,
        );

        $process->run();

        if (! $process->isSuccessful()) {
            $this->error('MySQL backup failed: '.$process->getErrorOutput());

            return self::FAILURE;
        }

        File::put($targetPath, $process->getOutput());

        $keep = max(1, (int) $this->option('keep'));
        $files = collect(File::files($backupDir))
            ->sortByDesc(static fn ($file): int => $file->getMTime())
            ->values();

        $files->slice($keep)->each(static fn ($file) => File::delete($file->getPathname()));

        $this->info("Backup created: {$targetPath}");

        return self::SUCCESS;
    }
}
