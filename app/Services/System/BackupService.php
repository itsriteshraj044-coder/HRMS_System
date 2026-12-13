<?php

namespace App\Services\System;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Backups that work on shared hosting (no mysqldump, no shell):
 * - database: a portable SQL dump written in PHP (CREATE TABLE from the
 *   driver where possible, chunked INSERTs), gzip-compressed;
 * - files: a zip of private application storage (tenant uploads, branding).
 * Archives live in storage/app/backups (never web-accessible) and are
 * pruned by retention. Restoring is a deliberate CLI action.
 */
class BackupService
{
    public const NAME_PATTERN = '/^hrms-(db|files)-\d{8}-\d{6}\.(sql\.gz|zip)(\.enc)?$/';

    /** Encrypt a finished archive in place when HRMS_BACKUP_KEY is set; returns the final file name. */
    private function seal(string $name): string
    {
        if (! BackupCrypto::enabled()) {
            return $name;
        }
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        BackupCrypto::encryptFile($path, $path.'.enc.part');
        rename($path.'.enc.part', $path.'.enc');
        @unlink($path);

        return $name.'.enc';
    }

    public function directory(): string
    {
        $dir = config('hrms.backups.path', storage_path('app/backups'));
        File::ensureDirectoryExists($dir, 0750);
        if (! file_exists($dir.'/.htaccess')) {
            file_put_contents($dir.'/.htaccess', "Require all denied\nDeny from all\n");
        }

        return $dir;
    }

    /** @return list<array{name:string,size:int,created_at:Carbon,type:string}> */
    public function list(): array
    {
        $out = [];
        foreach (File::files($this->directory()) as $f) {
            if (! preg_match(self::NAME_PATTERN, $f->getFilename(), $m)) {
                continue;
            }
            $out[] = ['name' => $f->getFilename(), 'size' => $f->getSize(), 'created_at' => Carbon::createFromTimestamp($f->getMTime()), 'type' => $m[1],
                'encrypted' => str_ends_with($f->getFilename(), '.enc')];
        }
        usort($out, fn ($a, $b) => $b['created_at'] <=> $a['created_at']);

        return $out;
    }

    public function path(string $name): string
    {
        if (! preg_match(self::NAME_PATTERN, $name)) {
            throw new RuntimeException('Invalid backup name.');
        }
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        if (! is_file($path)) {
            throw new RuntimeException('Backup not found.');
        }

        return $path;
    }

    /** Dump every table to hrms-db-YYYYmmdd-His.sql.gz. Returns the file name. */
    public function backupDatabase(): string
    {
        $name = 'hrms-db-'.now()->format('Ymd-His').'.sql.gz';
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        $gz = gzopen($path.'.part', 'wb6');
        if ($gz === false) {
            throw new RuntimeException('Cannot write backup file.');
        }
        $driver = DB::connection()->getDriverName();
        $q = fn (string $id) => $driver === 'mysql' || $driver === 'mariadb' ? '`'.str_replace('`', '``', $id).'`' : '"'.str_replace('"', '""', $id).'"';
        $pdo = DB::connection()->getPdo();

        gzwrite($gz, '-- HRMS database backup '.now()->toIso8601String().' driver='.$driver.' app='.config('hrms.version')."\n");
        if ($driver === 'mysql' || $driver === 'mariadb') {
            gzwrite($gz, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        } elseif ($driver === 'sqlite') {
            gzwrite($gz, "PRAGMA foreign_keys=OFF;\n");
        }

        foreach ($this->tables() as $table) {
            gzwrite($gz, "\n-- Table ".$table."\n");
            $create = $this->createStatement($table, $driver);
            if ($create !== null) {
                gzwrite($gz, 'DROP TABLE IF EXISTS '.$q($table).";\n".$create.";\n");
            }
            $columns = Schema::getColumnListing($table);
            if ($columns === []) {
                continue;
            }
            $colList = implode(', ', array_map($q, $columns));
            $order = in_array('id', $columns, true) ? 'id' : $columns[0];
            DB::table($table)->orderBy($order)->chunk(500, function ($rows) use ($gz, $table, $colList, $q, $pdo) {
                $values = [];
                foreach ($rows as $row) {
                    $values[] = '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), (array) $row)).')';
                }
                gzwrite($gz, 'INSERT INTO '.$q($table).' ('.$colList.") VALUES\n".implode(",\n", $values).";\n");
            });
        }
        if ($driver === 'mysql' || $driver === 'mariadb') {
            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        }
        gzclose($gz);
        rename($path.'.part', $path);

        return $this->seal($name);
    }

    /** Zip private storage (uploads, branding). Returns the file name, or null when ZipArchive is missing. */
    public function backupFiles(): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return null;
        }
        $root = storage_path('app');
        $name = 'hrms-files-'.now()->format('Ymd-His').'.zip';
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create files archive.');
        }
        $backupDir = realpath($this->directory());
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $real = $file->getRealPath();
            if (! $file->isFile() || ($backupDir && str_starts_with($real, $backupDir))) {
                continue;
            }
            $zip->addFile($real, ltrim(str_replace('\\', '/', Str::after($real, realpath($root))), '/'));
        }
        if ($zip->numFiles === 0) {
            $zip->addFromString('README.txt', 'No stored files at backup time.');
        }
        $zip->close();

        return $this->seal($name);
    }

    /** Delete archives older than the retention period (keeps at least the newest of each type). */
    public function prune(?int $days = null): int
    {
        $days ??= (int) config('hrms.backups.retention_days', 14);
        $deleted = 0;
        $keep = [];
        foreach ($this->list() as $b) {
            if (! isset($keep[$b['type']])) {
                $keep[$b['type']] = true;

                continue;
            }
            if ($b['created_at']->lt(now()->subDays($days))) {
                @unlink($this->directory().DIRECTORY_SEPARATOR.$b['name']);
                $deleted++;
            }
        }

        return $deleted;
    }

    public function delete(string $name): void
    {
        @unlink($this->path($name));
    }

    /** Execute a database dump produced by backupDatabase(). Destructive. */
    public function restoreDatabase(string $name): int
    {
        $source = $this->path($name);
        $temp = null;
        if (str_ends_with($name, '.enc')) {
            $temp = tempnam(sys_get_temp_dir(), 'hrms-restore-');
            BackupCrypto::decryptFile($source, $temp);
            $source = $temp;
        }
        try {
            return $this->restoreFrom($source);
        } finally {
            if ($temp) {
                @unlink($temp);
            }
        }
    }

    private function restoreFrom(string $source): int
    {
        $gz = gzopen($source, 'rb');
        $statement = '';
        $count = 0;
        $inString = false;
        while (! gzeof($gz)) {
            $line = gzgets($gz, 1 << 20);
            if ($line === false) {
                break;
            }
            if (! $inString && $statement === '' && str_starts_with($line, '--')) {
                continue;
            }
            $statement .= $line;
            // Track quotes so semicolons inside values do not split statements.
            $inString = $this->togglesString($line, $inString);
            if (! $inString && str_ends_with(rtrim($line), ';')) {
                DB::unprepared($statement);
                $statement = '';
                $count++;
            }
        }
        gzclose($gz);

        return $count;
    }

    private function togglesString(string $line, bool $inString): bool
    {
        $len = strlen($line);
        for ($i = 0; $i < $len; $i++) {
            $c = $line[$i];
            if ($c === '\\' && $inString) {
                $i++;

                continue;
            }
            if ($c === "'") {
                if ($inString && ($line[$i + 1] ?? '') === "'") {
                    $i++;

                    continue;
                }
                $inString = ! $inString;
            }
        }

        return $inString;
    }

    /** @return list<string> */
    private function tables(): array
    {
        $names = array_map(fn ($t) => is_array($t) ? $t['name'] : $t->name, Schema::getTables());

        return array_values(array_filter($names, fn ($n) => ! str_starts_with($n, 'sqlite_')));
    }

    private function createStatement(string $table, string $driver): ?string
    {
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $row = (array) DB::selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');

            return $row['Create Table'] ?? array_values($row)[1] ?? null;
        }
        if ($driver === 'sqlite') {
            return DB::selectOne("SELECT sql FROM sqlite_master WHERE type='table' AND name = ?", [$table])?->sql;
        }

        return null;
    }
}
