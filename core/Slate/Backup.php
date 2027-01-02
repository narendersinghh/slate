<?php
declare(strict_types=1);

namespace Slate;

/**
 * Backups, restores and site migration. Everything lives in content/backups/ (never reachable from the web).
 *
 * A backup set shares one time stamp and holds any of:
 *  - database: site-YYYYmmdd-His-db.sql.gz     every Slate table (core + modules), plain SQL, pure PHP (no mysqldump)
 *  - files:    site-YYYYmmdd-His-files.zip     config.php, .htaccess, modules/, custom themes and content/ (uploads etc.)
 *  - package:  site-YYYYmmdd-His-full.zip      migration package: slate-package.json + database.sql.gz + files/…
 *              Restores on this site, or moves the whole site to another Slate install (any domain, folder or table
 *              prefix): links are rewritten to the new address and encrypted settings keep working.
 *
 * Restore from Settings → System → Backups (any set: database, files or both; a safety backup is made first), or
 * `php bin/slate backup:restore <set> [--files|--all]`. Move a site: make a package on the old site, then on the new site
 * upload it, or paste its one-time transfer link (the new site downloads it directly, server to server).
 */
final class Backup
{
    public const DIR = SLATE_CONTENT . '/backups';
    public const TRANSFER_PATH = '/slate-transfer/';
    private const CHUNK = 500;
    private const NAME = '/^site-(\d{8}-\d{6})-(db\.sql\.gz|files\.zip|full\.zip)$/';
    private const KIND = ['db.sql.gz' => 'database', 'files.zip' => 'files', 'full.zip' => 'package'];
    private const NOTES = self::DIR . '/backups.json';
    private const TRANSFERS = self::DIR . '/transfers.json';
    private const LINK_TTL = 86400;

    // ------------------------------------------------------------------ create

    /** @return array{ok:bool, files?:string[], error?:string} */
    public static function create(bool $withFiles = false, string $note = ''): array
    {
        self::long();
        if (!is_dir(self::DIR) && !@mkdir(self::DIR, 0755, true)) {
            return ['ok' => false, 'error' => 'Cannot create content/backups.'];
        }
        $stamp = self::stamp();
        $made = [];
        try {
            $made[] = self::database(self::DIR . "/site-$stamp-db.sql.gz");
            if ($withFiles) {
                $made[] = self::files(self::DIR . "/site-$stamp-files.zip");
            }
        } catch (\Throwable $e) {
            @unlink(self::DIR . "/site-$stamp-db.sql.gz");
            @unlink(self::DIR . "/site-$stamp-files.zip");
            error_log('Slate backup failed: ' . $e->getMessage());
            ErrorLog::exception($e, 'Backup failed');
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        if ($note !== '') {
            self::note($stamp, $note);
        }
        Options::set('backup_last', time(), false);
        log_activity('backup_created', implode(', ', array_map('basename', $made)));
        Hooks::action('backup_created', $made);
        return ['ok' => true, 'files' => $made];
    }

    /**
     * One-file migration package (database + files + what is needed to read encrypted settings elsewhere).
     * @return array{ok:bool, file?:string, error?:string}
     */
    public static function createPackage(string $note = ''): array
    {
        self::long();
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'The PHP zip extension is required for migration packages.'];
        }
        if (!is_dir(self::DIR) && !@mkdir(self::DIR, 0755, true)) {
            return ['ok' => false, 'error' => 'Cannot create content/backups.'];
        }
        $stamp = self::stamp();
        $file = self::DIR . "/site-$stamp-full.zip";
        $sql = self::DIR . "/.package-$stamp.sql.gz";
        try {
            self::database($sql);
            $manifest = ['format' => 1, 'slate' => SLATE_VERSION, 'site' => site_url(), 'driver' => DB::$driver, 'prefix' => DB::$prefix,
                'secret' => (string)(SLATE_CONFIG['secret'] ?? ''), 'created' => gmdate('c'), 'title' => (string)Options::get('site_title', '')];
            self::files($file, 'files/', static function (\ZipArchive $zip) use ($sql, $manifest): void {
                $zip->addFile($sql, 'database.sql.gz');
                $zip->setCompressionName('database.sql.gz', \ZipArchive::CM_STORE);
                $zip->addFromString('slate-package.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            });
        } catch (\Throwable $e) {
            @unlink($file);
            @unlink($sql);
            error_log('Slate package failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        @unlink($sql);
        self::note($stamp, $note !== '' ? $note : 'Migration package');
        Options::set('backup_last', time(), false);
        log_activity('backup_created', basename($file));
        Hooks::action('backup_created', [$file]);
        return ['ok' => true, 'file' => $file];
    }

    /** Tables that belong to this site (prefix match). */
    public static function tables(): array
    {
        $prefix = DB::$prefix;
        if (DB::$driver === 'sqlite') {
            $all = DB::col("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
        } else {
            $all = DB::col('SHOW TABLES');
        }
        return array_values(array_filter($all, static fn($t) => str_starts_with((string)$t, $prefix)));
    }

    private static function database(string $file): string
    {
        return self::dumpTables($file, self::tables());
    }

    /**
     * Write a restorable SQL dump (gzip) of the given tables (full names, prefix included). Used by full backups and by
     * the module update pipeline for a snapshot of the tables a module owns.
     */
    public static function dumpTables(string $file, array $tables): string
    {
        $gz = gzopen($file, 'wb6');
        if (!$gz) {
            throw new \RuntimeException('Cannot write ' . basename($file));
        }
        $pdo = DB::pdo();
        $sqlite = DB::$driver === 'sqlite';
        $w = static function (string $s) use ($gz): void {
            if (gzwrite($gz, $s) === false) {
                throw new \RuntimeException('Writing the backup failed (disk full?).');
            }
        };
        $w("-- Slate " . SLATE_VERSION . " database backup\n-- Site: " . site_url() . "\n-- Created: " . gmdate('c') . " UTC\n-- Driver: " . DB::$driver
            . "\n-- Prefix: " . DB::$prefix . "\n\n");
        if (!$sqlite) {
            $w("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        }
        foreach ($tables as $table) {
            $q = $sqlite ? '"' . $table . '"' : '`' . $table . '`';
            $create = $sqlite
                ? (string)DB::val("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = :n", ['n' => $table])
                : (string)(DB::row("SHOW CREATE TABLE $q")['Create Table'] ?? '');
            $w("DROP TABLE IF EXISTS $q;\n" . rtrim($create, ";\n") . ";\n");
            if ($sqlite) {
                foreach (DB::col("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = :n AND sql IS NOT NULL", ['n' => $table]) as $idx) {
                    $w(rtrim((string)$idx, ";\n") . ";\n");
                }
            }
            $cols = $sqlite ? array_column(DB::all("PRAGMA table_info($q)"), 'name') : array_column(DB::all("SHOW COLUMNS FROM $q"), 'Field');
            $keyset = in_array('id', $cols, true);
            $last = 0;
            $offset = 0;
            while (true) {
                $rows = $keyset
                    ? DB::all("SELECT * FROM $q WHERE id > :last ORDER BY id LIMIT " . self::CHUNK, ['last' => $last])
                    : DB::all("SELECT * FROM $q LIMIT " . self::CHUNK . " OFFSET $offset");
                if (!$rows) {
                    break;
                }
                $colList = implode(',', array_map(static fn($c) => $sqlite ? "\"$c\"" : "`$c`", array_keys($rows[0])));
                $values = [];
                $bytes = 0;
                foreach ($rows as $row) {
                    $v = '(' . implode(',', array_map(static fn($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string)$v : $pdo->quote((string)$v)), $row)) . ')';
                    // Keep each INSERT around 1 MB so it fits MySQL's max_allowed_packet on any host.
                    if ($values && $bytes + strlen($v) > 1_000_000) {
                        $w("INSERT INTO $q ($colList) VALUES\n" . implode(",\n", $values) . ";\n");
                        $values = [];
                        $bytes = 0;
                    }
                    $values[] = $v;
                    $bytes += strlen($v);
                    if ($keyset) {
                        $last = (int)$row['id'];
                    }
                }
                $w("INSERT INTO $q ($colList) VALUES\n" . implode(",\n", $values) . ";\n");
                $offset += count($rows);
                if (count($rows) < self::CHUNK) {
                    break;
                }
            }
            $w("\n");
        }
        if (!$sqlite) {
            $w("SET FOREIGN_KEY_CHECKS = 1;\n");
        }
        $w("-- end of backup\n");
        gzclose($gz);
        return $file;
    }

    /**
     * Zip the site's own files. A package ($prefix 'files/') leaves out config.php and .htaccess: those belong to the
     * server the package is restored on.
     */
    private static function files(string $file, string $prefix = '', ?callable $extra = null): string
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('The PHP zip extension is required for file backups.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot write ' . basename($file));
        }
        $put = static function (string $full, string $rel) use ($zip, $prefix): void {
            $zip->addFile($full, $prefix . $rel);
            $zip->setCompressionName($prefix . $rel, preg_match('/\.(jpe?g|png|gif|webp|avif|mp4|webm|zip|gz|woff2?)$/i', $rel) ? \ZipArchive::CM_STORE : \ZipArchive::CM_DEFLATE);
        };
        $add = static function (string $path) use ($put): void {
            $full = SLATE_ROOT . '/' . $path;
            if (is_file($full)) {
                $put($full, $path);
                return;
            }
            if (!is_dir($full)) {
                return;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen(SLATE_ROOT) + 1));
                if ($f->isFile() && !self::skipped($rel)) {
                    $put($f->getPathname(), $rel);
                }
            }
        };
        foreach ($prefix === '' ? ['config.php', '.htaccess', 'modules', 'content'] : ['modules', 'content'] as $p) {
            $add($p);
        }
        foreach (glob(SLATE_THEMES . '/*', GLOB_ONLYDIR) ?: [] as $theme) {
            if (basename($theme) !== 'default') {
                $add('themes/' . basename($theme));
            }
        }
        foreach ((array)Hooks::filter('backup_paths', []) as $p) {
            if (is_string($p) && !str_contains($p, '..')) {
                $add(ltrim($p, '/'));
            }
        }
        if ($extra) {
            $extra($zip);
        }
        if (!$zip->close()) {
            throw new \RuntimeException('Could not finish the files archive (disk full?).');
        }
        return $file;
    }

    /** Files never backed up or restored: backups themselves, the caches (joined files too) and live SQLite database files. */
    private static function skipped(string $rel): bool
    {
        return str_starts_with($rel, 'content/backups/') || str_starts_with($rel, 'content/cache/') || str_starts_with($rel, 'content/joined/')
            || (bool)preg_match('#^content/[^/]+\.sqlite(-wal|-shm|-journal)?$#', $rel);
    }

    // ------------------------------------------------------------------ list

    /** @return array<int, array{name:string, kind:string, stamp:string, size:int, time:int}> newest first */
    public static function list(): array
    {
        $out = [];
        foreach (glob(self::DIR . '/site-*.{gz,zip}', GLOB_BRACE) ?: [] as $f) {
            if (preg_match(self::NAME, basename($f), $m)) {
                $out[] = ['name' => basename($f), 'kind' => self::KIND[$m[2]], 'stamp' => $m[1], 'size' => (int)filesize($f), 'time' => (int)filemtime($f)];
            }
        }
        usort($out, static fn($a, $b) => strcmp($b['stamp'], $a['stamp']) ?: $b['time'] <=> $a['time']);
        return $out;
    }

    /**
     * Backups grouped by time stamp, newest first.
     * @return array<string, array{stamp:string, time:int, size:int, note:string, database:?string, files:?string, package:?string}>
     */
    public static function sets(): array
    {
        $notes = self::notes();
        $sets = [];
        foreach (self::list() as $b) {
            $s = &$sets[$b['stamp']];
            $s ??= ['stamp' => $b['stamp'], 'time' => self::stampTime($b['stamp']), 'size' => 0, 'note' => (string)($notes[$b['stamp']] ?? ''),
                'database' => null, 'files' => null, 'package' => null];
            $s[$b['kind']] = $b['name'];
            $s['size'] += $b['size'];
            unset($s);
        }
        return $sets;
    }

    /** Absolute path of a backup by name, or null (blocks path tricks). */
    public static function path(string $name): ?string
    {
        if (!preg_match(self::NAME, $name)) {
            return null;
        }
        $f = self::DIR . '/' . $name;
        return is_file($f) ? $f : null;
    }

    public static function delete(string $name): bool
    {
        $f = self::path($name);
        if ($f === null || !@unlink($f)) {
            return false;
        }
        self::revokeLinks($name);
        return true;
    }

    /** Delete every file of a set. */
    public static function deleteSet(string $stamp): bool
    {
        $set = self::sets()[$stamp] ?? null;
        if (!$set) {
            return false;
        }
        foreach (['database', 'files', 'package'] as $k) {
            if ($set[$k]) {
                self::delete($set[$k]);
            }
        }
        $notes = self::notes();
        unset($notes[$stamp]);
        self::writeJson(self::NOTES, $notes);
        return true;
    }

    /** Hourly cron job: make a backup when the schedule says one is due, then apply retention. */
    public static function scheduled(): void
    {
        $every = ['daily' => 86400, 'weekly' => 604800][(string)Options::get('backups_schedule', 'off')] ?? 0;
        if (!$every) {
            return;
        }
        Options::lazy('backup_last');
        if ((int)Options::get('backup_last', 0) > time() - $every + 600) {
            return;
        }
        $r = self::create((bool)Options::get('backups_include_files', false), 'Automatic');
        if (!$r['ok']) {
            throw new \RuntimeException($r['error']);
        }
        self::prune();
    }

    /** Keep the newest N database, N files and N package backups. */
    public static function prune(): void
    {
        $keep = max(1, (int)Options::get('backups_keep', 7));
        foreach (['database', 'files', 'package'] as $kind) {
            $list = array_values(array_filter(self::list(), static fn($b) => $b['kind'] === $kind));
            foreach (array_slice($list, $keep) as $old) {
                self::delete($old['name']);
            }
        }
    }

    // ------------------------------------------------------------------ restore

    /**
     * Restore a backup set (by stamp, or the name of any of its files).
     * $mode: 'database' | 'files' | 'all'. A package restores (or migrates) its database and/or files the same way.
     * A safety backup of what is replaced is always made first.
     * @return array{ok:bool, error?:string, safety?:string, statements?:int, files?:int, migrated?:bool}
     */
    public static function restore(string $set, string $mode = 'database'): array
    {
        self::long();
        $stamp = preg_match(self::NAME, $set, $m) ? $m[1] : $set;
        $s = self::sets()[$stamp] ?? null;
        if (!$s || !in_array($mode, ['database', 'files', 'all'], true)) {
            return ['ok' => false, 'error' => 'Backup not found.'];
        }
        $db = $mode !== 'files';
        $files = $mode !== 'database';
        $zip = null;
        $inner = '';
        $sql = null;
        $manifest = null;
        $tmpSql = null;
        if (($db && !$s['database'] || $files && !$s['files']) && $s['package']) {
            // A migration package holds both.
            $zip = self::openZip(self::DIR . '/' . $s['package']);
            if (is_string($zip)) {
                return ['ok' => false, 'error' => $zip];
            }
            $manifest = json_decode((string)$zip->getFromName('slate-package.json'), true);
            if (!is_array($manifest)) {
                return ['ok' => false, 'error' => 'That package is damaged (slate-package.json missing).'];
            }
            $inner = 'files/';
            if ($db) {
                $tmpSql = self::DIR . '/.restore-' . bin2hex(random_bytes(4)) . '.sql.gz';
                $in = $zip->getStream('database.sql.gz');
                $out = @fopen($tmpSql, 'wb');
                if (!$in || !$out || stream_copy_to_stream($in, $out) === false) {
                    @unlink($tmpSql);
                    return ['ok' => false, 'error' => 'Could not read the database from the package (disk full?).'];
                }
                fclose($in);
                fclose($out);
                $sql = $tmpSql;
            }
        } else {
            if ($db) {
                if (!$s['database']) {
                    return ['ok' => false, 'error' => 'This backup has no database.'];
                }
                $sql = self::DIR . '/' . $s['database'];
            }
            if ($files) {
                if (!$s['files']) {
                    return ['ok' => false, 'error' => 'This backup has no files.'];
                }
                $zip = self::openZip(self::DIR . '/' . $s['files']);
                if (is_string($zip)) {
                    return ['ok' => false, 'error' => $zip];
                }
            }
        }
        try {
            $head = null;
            if ($sql) {
                $head = self::header($sql);
                if ($err = self::compatible($head)) {
                    return ['ok' => false, 'error' => $err];
                }
            }
            $safety = self::create($files, 'Safety copy before restoring ' . self::label($stamp));
            if (!$safety['ok']) {
                return ['ok' => false, 'error' => 'Could not make a safety backup first, nothing was changed: ' . $safety['error']];
            }
            $safetyName = basename($safety['files'][0]);
            $res = ['ok' => true, 'safety' => $safetyName, 'migrated' => false];
            if ($sql) {
                $map = ['prefix' => [$head['prefix'] ?: DB::$prefix, DB::$prefix], 'url' => [$head['site'], site_url()]];
                $res['migrated'] = $map['prefix'][0] !== $map['prefix'][1] || rtrim($map['url'][0], '/') !== rtrim($map['url'][1], '/');
                $n = self::importSql($sql, $map);
                if ($n < 0) {
                    return ['ok' => false, 'error' => 'The backup ended in the middle of a statement; restored up to that point. Safety backup: ' . $safetyName];
                }
                $res['statements'] = $n;
            }
            if ($files && $zip) {
                $res['files'] = self::restoreFiles($zip, $inner, $inner === '');
            }
            // A package from another site: encrypted settings (API keys, 2FA) were sealed with that site's secret.
            $secret = (string)($manifest['secret'] ?? '');
            if ($db && strlen($secret) >= 32 && $secret !== (string)(SLATE_CONFIG['secret'] ?? '')) {
                if ($err = AdminAccess::setConfig('secret', $secret)) {
                    $res['warning'] = 'Encrypted settings (API keys, two-factor) could not be carried over: ' . $err;
                }
                $res['migrated'] = true;
            }
            self::finish();
            log_activity('backup_restored', "$stamp ($mode)");
            Hooks::action('backup_restored', $stamp, $mode);
            return $res;
        } finally {
            if ($zip instanceof \ZipArchive) {
                $zip->close();
            }
            if ($tmpSql) {
                @unlink($tmpSql);
            }
        }
    }

    /** Back-compat (CLI): restore a database backup by file name. */
    public static function restoreDatabase(string $name): array
    {
        return self::restore($name, 'database');
    }

    /**
     * Run every statement of a gzipped SQL dump written by dumpTables(). Returns the number of statements,
     * or -1 when the file ended in the middle of a statement (everything before it was applied).
     * $map rewrites a dump from another site: ['prefix' => [old, new], 'url' => [old, new]].
     */
    public static function importSql(string $file, array $map = []): int
    {
        $gz = gzopen($file, 'rb');
        if (!$gz) {
            throw new \RuntimeException('Cannot read ' . basename($file));
        }
        [$pFrom, $pTo] = $map['prefix'] ?? ['', ''];
        $prefixRe = $pFrom !== $pTo && $pFrom !== ''
            ? '/^((?:DROP TABLE IF EXISTS|CREATE TABLE(?: IF NOT EXISTS)?|INSERT INTO|CREATE (?:UNIQUE )?INDEX (?:IF NOT EXISTS )?\S+ ON) ?[`"]?)' . preg_quote($pFrom, '/') . '/'
            : null;
        $urls = self::urlPairs(...($map['url'] ?? ['', '']));
        $buf = '';
        $n = 0;
        while (!gzeof($gz)) {
            $line = (string)gzgets($gz, 1 << 20);
            if ($buf === '' && (str_starts_with($line, '--') || trim($line) === '')) {
                continue;
            }
            $buf .= $line;
            // Statements written by Slate end with ";\n" at the end of a line; string values never end a line that way
            // unless they literally contain ";\n", so only cut when the accumulated statement parses as complete.
            if (str_ends_with(rtrim($buf, "\r\n"), ';') && self::complete($buf)) {
                if ($prefixRe) {
                    $buf = (string)preg_replace($prefixRe, '${1}' . $pTo, $buf, 1);
                }
                if ($urls && str_starts_with($buf, 'INSERT INTO')) {
                    $buf = (string)preg_replace($urls[0], $urls[1], $buf);
                }
                DB::pdo()->exec($buf);
                $buf = '';
                $n++;
            }
        }
        gzclose($gz);
        return trim($buf) !== '' ? -1 : $n;
    }

    /** Patterns that move links from the old site address to the new one (plain, JSON-escaped and SQL-escaped forms). */
    private static function urlPairs(string $from, string $to): array
    {
        $from = rtrim($from, '/');
        $to = rtrim($to, '/');
        if ($from === '' || $to === '' || $from === $to) {
            return [];
        }
        $bare = (string)preg_replace('#^https?://#i', '', $from);
        $froms = ["https://$bare", "http://$bare"];
        $pat = $rep = [];
        foreach ($froms as $f) {
            foreach (['/' => '/', '\/' => '\/', '\\\\/' => '\\\\/'] as $slash => $out) {
                $pat[] = '/' . preg_quote(str_replace('/', $slash, $f), '/') . '(?![\w-]|\.[a-z])/i';
                $rep[] = str_replace(['\\', '$'], ['\\\\', '\$'], str_replace('/', $out, $to));
            }
        }
        return [$pat, $rep];
    }

    /** True when $sql has no open quote (single-quoted strings with backslash escapes, as PDO::quote writes them). */
    private static function complete(string $sql): bool
    {
        $in = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($in) {
                if ($c === '\\' && DB::$driver !== 'sqlite') {
                    $i++;
                } elseif ($c === "'") {
                    if ($i + 1 < $len && $sql[$i + 1] === "'") {
                        $i++;
                    } else {
                        $in = false;
                    }
                }
            } elseif ($c === "'") {
                $in = true;
            }
        }
        return !$in;
    }

    /** @return array{slate:string, site:string, driver:string, prefix:string} */
    private static function header(string $file): array
    {
        $gz = gzopen($file, 'rb');
        $h = ['slate' => '', 'site' => '', 'driver' => '', 'prefix' => ''];
        for ($i = 0; $gz && $i < 8 && !gzeof($gz); $i++) {
            $line = trim((string)gzgets($gz, 1000));
            if (preg_match('/^-- Slate (\S+) database backup/', $line, $m)) {
                $h['slate'] = $m[1];
            } elseif (preg_match('/^-- (Site|Driver|Prefix): ?(.*)$/', $line, $m)) {
                $h[strtolower($m[1])] = trim($m[2]);
            }
        }
        if ($gz) {
            gzclose($gz);
        }
        return $h;
    }

    private static function compatible(array $h): ?string
    {
        if ($h['slate'] === '') {
            return 'That database file was not made by Slate.';
        }
        if ($h['driver'] !== '' && $h['driver'] !== DB::$driver) {
            return "That backup comes from a {$h['driver']} database; this site uses " . DB::$driver . '. Install this site with the same database type.';
        }
        if (version_compare($h['slate'], SLATE_VERSION, '>')) {
            return "That backup was made with Slate {$h['slate']}; this site runs " . SLATE_VERSION . '. Update Slate first (Settings → System → Updates).';
        }
        return null;
    }

    /**
     * Put the files of a backup back. modules/, content/uploads/ and each custom theme are made to match the backup
     * exactly (files added since are removed; they are in the safety backup). config.php is never replaced.
     */
    private static function restoreFiles(\ZipArchive $zip, string $inner, bool $sameSite): int
    {
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if ($inner !== '' && !str_starts_with($name, $inner)) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($name, strlen($inner)));
            if ($rel === '' || str_ends_with($rel, '/') || str_contains($rel, '..') || str_contains($rel, "\0") || preg_match('#^(/|[a-z]:)#i', $rel)) {
                continue;
            }
            $ok = (str_starts_with($rel, 'modules/') || str_starts_with($rel, 'content/')
                    || (str_starts_with($rel, 'themes/') && !str_starts_with($rel, 'themes/default/')) || ($sameSite && $rel === '.htaccess'))
                && !self::skipped($rel);
            if ($ok) {
                $entries[$rel] = $name;
            }
        }
        // Mirror the folders the backup owns.
        $roots = ['modules', 'content/uploads'];
        foreach (array_keys($entries) as $rel) {
            if (preg_match('#^themes/([^/]+)/#', $rel, $m)) {
                $roots[] = 'themes/' . $m[1];
            }
        }
        foreach (array_unique($roots) as $root) {
            if (!is_dir(SLATE_ROOT . "/$root")) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(SLATE_ROOT . "/$root", \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen(SLATE_ROOT) + 1));
                if ($f->isDir()) {
                    @rmdir($f->getPathname()); // only succeeds when empty
                } elseif (!isset($entries[$rel]) && !in_array(basename($rel), ['index.html', '.htaccess', '.gitkeep'], true)) {
                    @unlink($f->getPathname());
                }
            }
        }
        $n = 0;
        foreach ($entries as $rel => $name) {
            $dest = SLATE_ROOT . '/' . $rel;
            if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) {
                throw new \RuntimeException("Cannot create the folder for $rel.");
            }
            $in = $zip->getStream($name);
            $tmp = $dest . '.restoring';
            $out = $in ? @fopen($tmp, 'wb') : false;
            if (!$in || !$out || stream_copy_to_stream($in, $out) === false) {
                throw new \RuntimeException("Cannot write $rel (disk full or no permission?).");
            }
            fclose($in);
            fclose($out);
            if (!@rename($tmp, $dest)) {
                @unlink($tmp);
                throw new \RuntimeException("Cannot replace $rel.");
            }
            $n++;
        }
        return $n;
    }

    /** After a restore: fresh settings, empty page cache, new code picked up, file check re-baselined. */
    private static function finish(): void
    {
        Options::reset();
        PageCache::clear();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        try {
            Integrity::trust();
        } catch (\Throwable) {
        }
    }

    // ------------------------------------------------------------------ add backups from elsewhere

    /**
     * Keep an uploaded or downloaded file as a backup when it is a Slate database dump, files backup or package.
     * @return array{ok:bool, name?:string, stamp?:string, error?:string}
     */
    public static function import(string $tmp, string $originalName = '', bool $move = true): array
    {
        if (!is_dir(self::DIR) && !@mkdir(self::DIR, 0755, true)) {
            return ['ok' => false, 'error' => 'Cannot create content/backups.'];
        }
        $magic = (string)@file_get_contents($tmp, false, null, 0, 4);
        if (str_starts_with($magic, "\x1f\x8b")) {
            $h = self::header($tmp);
            if ($h['slate'] === '') {
                return ['ok' => false, 'error' => 'That .sql.gz file was not made by Slate.'];
            }
            $suffix = 'db.sql.gz';
        } elseif (str_starts_with($magic, "PK")) {
            $zip = self::openZip($tmp);
            if (is_string($zip)) {
                return ['ok' => false, 'error' => $zip];
            }
            if ($zip->locateName('slate-package.json') !== false && $zip->locateName('database.sql.gz') !== false) {
                $suffix = 'full.zip';
            } elseif ($zip->locateName('content/.htaccess') !== false || $zip->locateName('config.php') !== false) {
                $suffix = 'files.zip';
            } else {
                $zip->close();
                return ['ok' => false, 'error' => 'That zip is not a Slate backup or migration package.'];
            }
            $zip->close();
        } else {
            return ['ok' => false, 'error' => 'Choose a Slate backup: a migration package (…-full.zip), a database backup (…-db.sql.gz) or a files backup (…-files.zip).'];
        }
        // Keep the original stamp (so a database and files backup uploaded separately pair up again) unless it is taken.
        $stamp = preg_match(self::NAME, basename($originalName), $m) && !is_file(self::DIR . "/site-{$m[1]}-$suffix") ? $m[1] : self::stamp();
        $dest = self::DIR . "/site-$stamp-$suffix";
        if (!($move ? (is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $dest) : @rename($tmp, $dest)) : @copy($tmp, $dest))) {
            return ['ok' => false, 'error' => 'Could not store the file in content/backups (disk full?).'];
        }
        @chmod($dest, 0640);
        $sets = self::sets();
        if (($sets[$stamp]['note'] ?? '') === '') {
            self::note($stamp, $suffix === 'full.zip' ? 'Imported migration package' : 'Uploaded');
        }
        log_activity('backup_uploaded', basename($dest));
        return ['ok' => true, 'name' => basename($dest), 'stamp' => $stamp];
    }

    /** Download a backup from a URL (e.g. another Slate site's transfer link) into content/backups. */
    public static function fetch(string $url): array
    {
        self::long();
        $url = trim($url);
        if (!preg_match('#^https?://[^\s]+$#i', $url)) {
            return ['ok' => false, 'error' => 'Enter the full https:// address of the package or transfer link.'];
        }
        if (!is_dir(self::DIR) && !@mkdir(self::DIR, 0755, true)) {
            return ['ok' => false, 'error' => 'Cannot create content/backups.'];
        }
        $tmp = self::DIR . '/.download-' . bin2hex(random_bytes(6));
        $r = Http::request('GET', $url, [], null, 3600, $tmp);
        if ($r['error'] || $r['status'] !== 200) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'Download failed: ' . ($r['error'] ?: 'HTTP ' . $r['status']) . ($r['status'] === 404 ? ' (the link may have expired).' : '.')];
        }
        $name = preg_match('/filename="?([^";]+)/', (string)($r['headers']['content-disposition'] ?? ''), $m) ? $m[1] : basename((string)parse_url($url, PHP_URL_PATH));
        $res = self::import($tmp, $name);
        @unlink($tmp);
        return $res;
    }

    // ------------------------------------------------------------------ transfer links

    /** A secret, expiring link another Slate site can download a package from (server to server). */
    public static function transferLink(string $name): ?string
    {
        if (!self::path($name) || !str_ends_with($name, '-full.zip')) {
            return null;
        }
        $links = self::links();
        $token = bin2hex(random_bytes(24));
        $links[$token] = ['name' => $name, 'expires' => time() + self::LINK_TTL];
        self::writeJson(self::TRANSFERS, $links);
        log_activity('backup_link_created', $name);
        return self::linkUrl($token);
    }

    /** Active links: token => {name, expires, url}. */
    public static function links(): array
    {
        $out = [];
        foreach ((array)json_decode((string)@file_get_contents(self::TRANSFERS), true) as $t => $l) {
            if (is_array($l) && ($l['expires'] ?? 0) > time() && self::path((string)($l['name'] ?? ''))) {
                $out[$t] = $l + ['url' => self::linkUrl((string)$t)];
            }
        }
        return $out;
    }

    public static function revokeLinks(string $name): void
    {
        $links = array_filter(self::links(), static fn($l) => $l['name'] !== $name);
        self::writeJson(self::TRANSFERS, array_map(static fn($l) => ['name' => $l['name'], 'expires' => $l['expires']], $links));
    }

    /** Public endpoint: /slate-transfer/<token>. Unknown or expired tokens look like any missing page. */
    public static function serveTransfer(string $token): void
    {
        $links = preg_match('/^[a-f0-9]{48}$/', $token) ? self::links() : [];
        $hit = null;
        foreach ($links as $t => $l) {
            if (hash_equals((string)$t, $token)) {
                $hit = $l;
            }
        }
        $file = $hit ? self::path($hit['name']) : null;
        if (!$file) {
            Frontend::notFound();
            exit;
        }
        self::long();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        log_activity('backup_transferred', $hit['name'] . ' → ' . Auth::ip());
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $hit['name'] . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    private static function linkUrl(string $token): string
    {
        return rtrim(site_url(), '/') . self::TRANSFER_PATH . $token;
    }

    // ------------------------------------------------------------------ helpers

    /** Human label for a set, e.g. "1 Dec 2026, 09:30 UTC". */
    public static function label(string $stamp): string
    {
        return gmdate('j M Y, H:i', self::stampTime($stamp)) . ' UTC';
    }

    private static function stampTime(string $stamp): int
    {
        $d = \DateTimeImmutable::createFromFormat('!Ymd-His', $stamp, new \DateTimeZone('UTC'));
        return $d ? $d->getTimestamp() : 0;
    }

    /** A stamp no existing backup uses. */
    private static function stamp(): string
    {
        $t = time();
        while (glob(self::DIR . '/site-' . gmdate('Ymd-His', $t) . '-*')) {
            $t++;
        }
        return gmdate('Ymd-His', $t);
    }

    public static function notes(): array
    {
        return (array)json_decode((string)@file_get_contents(self::NOTES), true);
    }

    public static function note(string $stamp, string $note): void
    {
        $notes = self::notes();
        $notes[$stamp] = mb_substr($note, 0, 140);
        self::writeJson(self::NOTES, $notes);
    }

    private static function writeJson(string $file, array $data): void
    {
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        @chmod($file, 0640);
    }

    /** @return \ZipArchive|string the open archive, or an error message */
    private static function openZip(string $file): \ZipArchive|string
    {
        if (!class_exists('ZipArchive')) {
            return 'The PHP zip extension is required.';
        }
        $zip = new \ZipArchive();
        return $zip->open($file) === true ? $zip : 'Cannot open ' . basename($file) . ' (damaged or incomplete download?).';
    }

    private static function long(): void
    {
        @set_time_limit(0);
        @ignore_user_abort(true);
        @ini_set('memory_limit', '512M');
    }
}
