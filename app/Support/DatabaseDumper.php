<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class DatabaseDumper
{
    /**
     * Create a MySQL dump file and return its absolute path.
     */
    public function dumpToFile(?string $destination = null): string
    {
        $connection = (string) config('database.default', 'mysql');
        $config = config("database.connections.{$connection}", []);

        if (($config['driver'] ?? null) !== 'mysql') {
            throw new RuntimeException('Database download is only available for MySQL connections.');
        }

        $binary = $this->resolveMysqlDumpBinary();
        if ($binary === null) {
            throw new RuntimeException('mysqldump was not found on this server.');
        }

        $database = (string) ($config['database'] ?? '');
        if ($database === '') {
            throw new RuntimeException('Database name is not configured.');
        }

        $destination ??= storage_path(
            'app/tmp/'.$database.'-'.now()->format('Ymd-His').'.sql'
        );

        File::ensureDirectoryExists(dirname($destination));

        $command = [
            $binary,
            '--host='.(string) ($config['host'] ?? '127.0.0.1'),
            '--port='.(string) ($config['port'] ?? '3306'),
            '--user='.(string) ($config['username'] ?? 'root'),
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--result-file='.$destination,
            '--databases',
            $database,
        ];

        $password = (string) ($config['password'] ?? '');
        $env = null;
        if ($password !== '') {
            $env = array_merge($_ENV, [
                'MYSQL_PWD' => $password,
            ]);
        }

        $process = new Process($command, base_path(), $env);
        $process->setTimeout(300);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($destination)) {
            File::delete($destination);

            throw new RuntimeException(trim($process->getErrorOutput().' '.$process->getOutput())
                ?: 'Failed to create the database dump.');
        }

        return $destination;
    }

    private function resolveMysqlDumpBinary(): ?string
    {
        $configured = trim((string) env('MYSQLDUMP_PATH', ''));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        foreach ([
            'mysqldump',
            'mysqldump.exe',
        ] as $binary) {
            $resolved = $this->which($binary);
            if ($resolved !== null) {
                return $resolved;
            }
        }

        foreach (glob('C:/laragon/bin/mysql/*/bin/mysqldump.exe') ?: [] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function which(string $binary): ?string
    {
        $process = Process::fromShellCommandline(
            PHP_OS_FAMILY === 'Windows'
                ? 'where '.escapeshellarg($binary)
                : 'command -v '.escapeshellarg($binary)
        );
        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        $line = trim(strtok($process->getOutput(), "\n\r") ?: '');

        return $line !== '' && is_file($line) ? $line : null;
    }
}
