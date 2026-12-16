<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Makes a backup .zip: database.sql (full dump) + the uploaded files, and keeps the newest N.
 * Restoring is done by hand on purpose (see README.txt inside every backup).
 */
class Backup
{
    public const NAME_PATTERN = '/^ikf-backup-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/';

    /** Run a backup. Returns the file name. Records the result for the Backups page and the dashboard. */
    public function run(string $trigger = 'schedule'): string
    {
        $started = microtime(true);
        $name = 'ikf-backup-'.now(config('backup.timezone'))->format('Y-m-d-His').'.zip';
        $work = storage_path('app/backup-work/'.uniqid('', true));
        File::ensureDirectoryExists($work);

        try {
            $sql = $work.'/database.sql';
            $this->dumpDatabase($sql);
            if (! is_file($sql) || filesize($sql) === 0) {
                throw new RuntimeException('The database dump is empty.');
            }

            $zipPath = $work.'/'.$name;
            $files = $this->zip($zipPath, $sql);

            $disk = $this->disk();
            $disk->makeDirectory(config('backup.folder'));
            $stream = fopen($zipPath, 'rb');
            $disk->writeStream($this->path($name), $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $deleted = $this->prune();
            $status = [
                'ok' => true, 'at' => now()->toIso8601String(), 'file' => $name, 'size' => $disk->size($this->path($name)),
                'files' => $files, 'seconds' => round(microtime(true) - $started, 1), 'trigger' => $trigger,
                'drive' => $this->copyToDrive($zipPath, $name),
            ];
            Setting::put('backup.last', $status);
            Log::channel('security')->info('Backup created', $status + ['pruned' => $deleted]);

            return $name;
        } catch (\Throwable $e) {
            $status = ['ok' => false, 'at' => now()->toIso8601String(), 'error' => mb_substr($e->getMessage(), 0, 300), 'trigger' => $trigger];
            Setting::put('backup.last', $status);
            Log::channel('security')->error('Backup failed', $status);
            throw $e;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Copy the new backup to Google Drive when connected. A Drive problem never fails the backup
     * itself (it is already saved here); it is recorded and shown to admins instead.
     */
    private function copyToDrive(string $zipPath, string $name): ?array
    {
        $drive = app(GoogleDrive::class);
        if (! $drive->isConnected()) {
            return null;
        }
        try {
            $id = $drive->upload($zipPath, $name);
            $pruned = rescue(fn () => $drive->prune((int) config('backup.google.keep', 12)), 0, false);

            return ['ok' => true, 'id' => $id, 'pruned' => $pruned];
        } catch (\Throwable $e) {
            Log::channel('security')->error('Backup upload to Google Drive failed', ['file' => $name, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }

    /** Upload an existing local backup to Google Drive (button on the Backups page). */
    public function uploadExisting(string $name): string
    {
        $drive = app(GoogleDrive::class);
        $id = $drive->upload($this->disk()->path($this->path($name)), $name);
        rescue(fn () => $drive->prune((int) config('backup.google.keep', 12)), 0, false);
        $last = self::last();
        if ($last && ($last['file'] ?? null) === $name) {
            Setting::put('backup.last', ['drive' => ['ok' => true, 'id' => $id, 'pruned' => 0]] + $last);
        }

        return $id;
    }

    /** Write a full SQL dump of the app database to $path. */
    public function dumpDatabase(string $path): void
    {
        $connection = DB::connection();
        $config = $connection->getConfig();

        match ($connection->getDriverName()) {
            'mysql', 'mariadb' => $this->mysqldump($config, $path),
            'sqlite' => $config['database'] !== ':memory:' && is_file($config['database'])
                ? File::copy($config['database'], $path)
                : throw new RuntimeException('An in-memory database cannot be backed up.'),
            default => throw new RuntimeException('Backups support MySQL/MariaDB and SQLite only.'),
        };
    }

    private function mysqldump(array $config, string $path): void
    {
        // Credentials go in a temporary options file, never on the command line (visible to other programs).
        $options = dirname($path).'/client.cnf';
        $quote = fn ($v) => '"'.addcslashes((string) $v, "\\\"").'"';
        File::put($options, "[client]\nuser={$quote($config['username'])}\npassword={$quote($config['password'] ?? '')}\n"
            ."host={$quote($config['host'] ?? '127.0.0.1')}\nport=".(int) ($config['port'] ?? 3306)."\n");

        try {
            $process = new Process([
                $this->mysqldumpBinary(),
                '--defaults-extra-file='.$options,
                '--single-transaction', '--quick', '--routines', '--triggers', '--events',
                '--no-tablespaces', '--hex-blob', '--default-character-set=utf8mb4',
                '--result-file='.$path,
                $config['database'],
            ]);
            $process->setTimeout(3600)->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException('mysqldump failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));
            }
        } finally {
            File::delete($options);
        }
    }

    private function mysqldumpBinary(): string
    {
        if ($configured = config('backup.mysqldump')) {
            return $configured;
        }
        $windows = PHP_OS_FAMILY === 'Windows';
        $candidates = $windows
            ? [dirname(PHP_BINARY, 2).'\\mysql\\bin\\mysqldump.exe', 'C:\\xampp\\mysql\\bin\\mysqldump.exe', 'C:\\xampp2\\mysql\\bin\\mysqldump.exe']
            : ['/usr/bin/mysqldump', '/usr/local/bin/mysqldump', '/opt/lampp/bin/mysqldump'];
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return $windows ? 'mysqldump.exe' : 'mysqldump'; // from PATH
    }

    /** Zip the dump, the uploaded files and a short README. Returns the number of uploaded files included. */
    private function zip(string $zipPath, string $sql): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the zip file.');
        }
        $zip->addFile($sql, 'database.sql');

        $root = $this->disk()->path('');
        $count = 0;
        foreach (config('backup.include_folders', []) as $folder) {
            $dir = $root.$folder;
            if (! is_dir($dir)) {
                continue;
            }
            foreach (File::allFiles($dir) as $file) {
                $zip->addFile($file->getPathname(), 'files/'.$folder.'/'.str_replace('\\', '/', $file->getRelativePathname()));
                $count++;
            }
        }

        $zip->addFromString('README.txt', implode("\r\n", [
            'IKF Bed Reservation System - backup',
            'Made: '.now(config('backup.timezone'))->format('Y-m-d H:i T'),
            'Database: '.DB::connection()->getDatabaseName(),
            '',
            'database.sql  - full database. Restore into an EMPTY database, e.g.:',
            '                mysql -u root -p -P 4033 new_database < database.sql',
            'files/        - uploaded files. Copy into storage/app/private/ (keep the folder names).',
            '',
            'Contains client data and password hashes: keep it private.',
        ]));
        $zip->close();

        return $count;
    }

    /** Delete backups beyond the newest N. Returns the deleted names. */
    public function prune(): array
    {
        $keep = max(1, (int) config('backup.keep', 8));
        $old = $this->list()->slice($keep)->pluck('name')->all();
        foreach ($old as $name) {
            $this->disk()->delete($this->path($name));
        }

        return $old;
    }

    /** Backups on disk, newest first: name, size, date. */
    public function list(): Collection
    {
        $disk = $this->disk();

        return collect($disk->files(config('backup.folder')))
            ->map(fn ($p) => basename($p))
            ->filter(fn ($n) => preg_match(self::NAME_PATTERN, $n))
            ->map(fn ($n) => ['name' => $n, 'size' => $disk->size($this->path($n)), 'date' => Carbon::createFromTimestamp($disk->lastModified($this->path($n)))])
            ->sortByDesc('name')
            ->values();
    }

    public function exists(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1 && $this->disk()->exists($this->path($name));
    }

    public function path(string $name): string
    {
        return config('backup.folder').'/'.$name;
    }

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('backup.disk', 'local'));
    }

    /** Last run (ok/failed), from settings. */
    public static function last(): ?array
    {
        return Setting::get('backup.last');
    }

    /** Next automatic run, in the backup timezone. */
    public static function nextRun(): Carbon
    {
        $tz = config('backup.timezone');
        [$h, $m] = array_map('intval', explode(':', config('backup.time', '02:00')) + [1 => 0]);
        $next = now($tz)->setTime($h, $m);
        while ($next->dayOfWeek !== (int) config('backup.day', 5) || $next->isPast()) {
            $next = $next->addDay()->setTime($h, $m);
        }

        return $next;
    }

    /** Warning for admins: last backup failed, or the newest one is too old (null when all is fine). */
    public static function warning(): ?string
    {
        $last = self::last();
        if ($last && ! ($last['ok'] ?? false)) {
            return 'The last backup failed ('.Carbon::parse($last['at'])->diffForHumans().').';
        }
        $lastOk = $last && ($last['ok'] ?? false) ? Carbon::parse($last['at']) : null;
        if (! $lastOk) {
            return 'No backup has been made yet.';
        }
        if ($lastOk->lt(now()->subDays((int) config('backup.warn_after_days', 8)))) {
            return 'The newest backup is from '.$lastOk->diffForHumans().'. Check that the scheduler is running.';
        }
        if (isset($last['drive']['ok']) && ! $last['drive']['ok']) {
            return 'The last backup was saved on this PC, but copying it to Google Drive failed.';
        }

        return null;
    }
}
