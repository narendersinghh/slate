<?php
declare(strict_types=1);

namespace Slate;

/**
 * MCP tools for extending Slate with modules, and for safety backups.
 *
 * What agents may do with modules is the site owner's choice (Settings › Integrations › AI agents, "mcp_modules"):
 *  - off:     modules can only be listed;
 *  - review:  (default) agents write modules as drafts; a person reviews the code and installs it in the dashboard
 *             (Modules › Add new shows the draft with its code check). Nothing an agent writes runs before that;
 *  - install: agents may also install, update (backed up first, undone on failure), activate and deactivate modules.
 * Every module tool needs a read & write key whose user may manage modules (administrators).
 */
final class McpModules
{
    public const GUIDE_URI = 'slate://guide/modules';
    private const MAX_FILES = 80;
    private const MAX_FILE = 512 * 1024;
    private const MAX_TOTAL = 3 * 1024 * 1024;
    private const TEXT = '/\.(php|json|js|mjs|css|html?|svg|txt|md|xml|ya?ml|csv|ini)$/i';

    public static function mode(): string
    {
        $m = (string)Options::get('mcp_modules', 'review');
        return in_array($m, ['off', 'review', 'install'], true) ? $m : 'review';
    }

    public static function tools(): array
    {
        $slug = ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]{1,48}$', 'description' => 'Module slug (folder name), lowercase letters, digits and dashes.'];
        $obj = static fn(array $p, array $req = []): array => ['type' => 'object', 'additionalProperties' => false, 'properties' => $p ?: new \stdClass()] + ($req ? ['required' => $req] : []);
        $cap = 'manage_modules';
        $t = [];
        $t['get_module_guide'] = ['group' => 'Modules', 'title' => 'How to write a Slate module', 'cap' => $cap,
            'description' => 'The complete module developer guide (manifest, hooks, admin pages, settings, migrations, template tags, MCP tools, CLI commands) plus the rules every module must follow, and what this site lets agents do with modules (mode). Read it before create_module.',
            'inputSchema' => $obj([])];
        $t['list_available_modules'] = ['group' => 'Modules', 'title' => 'Modules available to install', 'cap' => $cap,
            'description' => 'Modules listed by the site\'s registries (the official Slate modules first): description, version, whether installed. Check here before writing a module that may already exist.',
            'inputSchema' => $obj(['refresh' => ['type' => 'boolean', 'description' => 'Fetch the registries again instead of using the copy from the last 12 hours.']])];
        $t['get_module_source'] = ['group' => 'Modules', 'title' => 'Read a module\'s code', 'cap' => $cap,
            'description' => 'The files of an installed module (text files, path => content), to understand or extend it. Send the changed files back with create_module (same slug, replace: true).',
            'inputSchema' => $obj(['slug' => $slug, 'path' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Only this file (relative path).']], ['slug'])];
        $t['create_module'] = ['group' => 'Modules', 'title' => 'Create or update a module', 'write' => true, 'cap' => $cap,
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            'description' => 'Write a module from its files (module.json and module.php required; migrations/, src/, views/, assets/ as needed). The code is syntax-checked and scanned. '
                . 'Depending on the site setting it is saved as a draft that a person reviews and installs in the dashboard (the result has the review link: give it to the user), '
                . 'or installed straight away (activate: true switches it on). To change an installed module send ALL its files with replace: true; the installed version is backed up and restored automatically if anything fails.',
            'inputSchema' => $obj([
                'slug' => $slug,
                'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 80],
                'notes' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'What the module does and how to use it (shown to the reviewer).'],
                'files' => ['type' => 'object', 'description' => 'Relative path => file content, e.g. {"module.json": "{…}", "module.php": "<?php …"}.', 'additionalProperties' => ['type' => 'string']],
                'replace' => ['type' => 'boolean', 'description' => 'Replace the installed module with the same slug (update).'],
                'activate' => ['type' => 'boolean', 'description' => 'Switch the module on after installing (install mode only).'],
            ], ['slug', 'name', 'files'])];
        $t['install_module'] = ['group' => 'Modules', 'title' => 'Install a listed module', 'write' => true, 'cap' => $cap,
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true],
            'description' => 'Install a module from the site\'s registries (see list_available_modules), e.g. the official Forms, Comments, Shop or Multilingual modules, and optionally activate it. Only when the site lets agents install modules.',
            'inputSchema' => $obj(['slug' => $slug, 'activate' => ['type' => 'boolean', 'description' => 'Switch it on too (default true).']], ['slug'])];
        $t['set_module_active'] = ['group' => 'Modules', 'title' => 'Activate or deactivate a module', 'write' => true, 'cap' => $cap,
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            'description' => 'Switch an installed module on or off (its data stays). Only when the site lets agents install modules.',
            'inputSchema' => $obj(['slug' => $slug, 'active' => ['type' => 'boolean']], ['slug', 'active'])];
        // Backups: a restore point before big changes. Restoring stays a human decision (dashboard or CLI).
        $t['list_backups'] = ['group' => 'Backups', 'title' => 'List backups', 'cap' => 'manage_updates',
            'description' => 'Backups of the site (time, label, database/files/migration package, size). Restoring is done by a person in Settings › System › Backups.',
            'inputSchema' => $obj([])];
        $t['create_backup'] = ['group' => 'Backups', 'title' => 'Make a backup', 'write' => true, 'cap' => 'manage_updates',
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            'description' => 'Save a restore point of the database (and optionally all files) before big changes, e.g. before reworking the content model or installing modules.',
            'inputSchema' => $obj(['files' => ['type' => 'boolean', 'description' => 'Include uploads, modules and themes (slower).'],
                'label' => ['type' => 'string', 'maxLength' => 140, 'description' => 'Why, e.g. "Before redesign".']])];
        foreach ($t as $name => &$tool) {
            $tool['handler'] = [self::class, 'tool' . str_replace('_', '', ucwords($name, '_'))];
        }
        return $t;
    }

    // ------------------------------------------------------------------ handlers

    public static function toolGetModuleGuide(array $a): array
    {
        return ['mode' => self::mode(), 'mode_means' => self::modeText(), 'slate_version' => SLATE_VERSION,
            'installed' => array_keys(Modules::all()), 'rules' => self::rules(), 'guide' => self::guide()];
    }

    public static function toolListAvailableModules(array $a): array
    {
        $out = [];
        foreach (ModuleInstaller::available(!empty($a['refresh'])) as $m) {
            $out[] = ['slug' => $m['slug'], 'name' => $m['name'], 'description' => $m['description'], 'version' => $m['version'],
                'requires' => $m['requires'], 'installed_version' => $m['installed'], 'active' => $m['installed'] !== null && Modules::isActive($m['slug']),
                'registry' => $m['registry'], 'homepage' => $m['homepage']];
        }
        return ['modules' => $out, 'agents_may_install' => self::mode() === 'install'];
    }

    public static function toolGetModuleSource(array $a): array
    {
        $slug = (string)$a['slug'];
        $dir = SLATE_MODULES . '/' . $slug;
        if (!Modules::validSlug($slug) || !is_dir($dir)) {
            throw new ToolError("No installed module “{$slug}”. See list_modules.");
        }
        $files = [];
        $skipped = [];
        $total = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
            if (!$f->isFile() || (isset($a['path']) && $rel !== $a['path'])) {
                continue;
            }
            $size = (int)$f->getSize();
            if (!preg_match(self::TEXT, $rel) || $size > self::MAX_FILE || $total + $size > self::MAX_TOTAL) {
                $skipped[] = $rel;
                continue;
            }
            $files[$rel] = (string)file_get_contents($f->getPathname());
            $total += $size;
        }
        ksort($files);
        if (isset($a['path']) && !$files) {
            throw new ToolError("No text file {$a['path']} in {$slug}.");
        }
        return ['slug' => $slug, 'active' => Modules::isActive($slug), 'files' => $files, 'not_included' => $skipped];
    }

    public static function toolCreateModule(array $a): array
    {
        $mode = self::mode();
        if ($mode === 'off') {
            throw new ToolError('This site does not let AI agents create modules (Settings › Integrations › AI agents). Ask the site owner.');
        }
        $slug = (string)$a['slug'];
        $files = self::cleanFiles((array)$a['files']);
        // Manifest: always carries the slug and a Slate requirement this site meets.
        $manifest = json_decode($files['module.json'] ?? '', true);
        if (!is_array($manifest)) {
            throw new ToolError('module.json is missing or not valid JSON.');
        }
        if (!isset($files['module.php'])) {
            throw new ToolError('module.php is missing.');
        }
        $manifest['slug'] = $slug;
        $manifest['name'] = (string)($manifest['name'] ?? $a['name']);
        $manifest['version'] = (string)($manifest['version'] ?? '1.0.0');
        if (empty($manifest['requires']) || version_compare((string)$manifest['requires'], SLATE_VERSION, '>')) {
            $manifest['requires'] = SLATE_VERSION;
        }
        $manifest['author'] = (string)($manifest['author'] ?? 'AI agent');
        $files['module.json'] = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        $exists = Modules::get($slug) !== null;
        if ($exists && empty($a['replace'])) {
            throw new ToolError("A module “{$slug}” is already installed. Read it with get_module_source and send all files with replace: true to update it, or choose another slug.");
        }
        $scan = ModuleBuilder::scanFiles($files);
        if (!empty($scan['errors'])) {
            throw new ToolError('Syntax errors, nothing was saved: ' . implode('; ', array_slice($scan['errors'], 0, 5)));
        }
        $findings = array_map(static fn($f) => ['risk' => $f['risk'], 'what' => $f['label'], 'where' => $f['where']], (array)($scan['findings'] ?? []));

        if ($mode === 'review') {
            $id = ModuleBuilder::saveDraft(['slug' => $slug, 'name' => $manifest['name'], 'files' => $files, 'notes' => (string)($a['notes'] ?? ''),
                'request' => 'Written by an AI agent (' . (Mcp::key()['name'] ?? 'MCP') . ')' . ($exists ? ', update of the installed module' : ''), 'replace' => $exists]);
            log_activity('mcp_module_drafted', $slug);
            return ['status' => 'waiting_for_review', 'slug' => $slug, 'review_url' => Mcp::absAdmin("modules/draft/$id"), 'code_check' => $findings,
                'next' => 'Tell the user to open review_url, look at the code check and click Install. Nothing runs until then.'];
        }
        $res = self::installFiles($slug, $files, $exists);
        if (!$res['ok']) {
            throw new ToolError('Not installed: ' . $res['error']);
        }
        $activated = null;
        if (!empty($a['activate']) && !Modules::isActive($slug)) {
            $err = Modules::activate($slug);
            $activated = $err === null;
            if ($err) {
                $findings[] = ['risk' => 'high', 'what' => 'Activation failed: ' . $err, 'where' => []];
            }
        }
        log_activity($exists ? 'mcp_module_updated' : 'mcp_module_installed', $slug);
        return ['status' => $exists ? 'updated' : 'installed', 'slug' => $slug, 'active' => Modules::isActive($slug), 'activated' => $activated,
            'code_check' => $findings, 'module_url' => Mcp::absAdmin("modules/$slug/check")];
    }

    public static function toolInstallModule(array $a): array
    {
        self::requireInstallMode();
        $slug = (string)$a['slug'];
        $entry = null;
        foreach (ModuleInstaller::available() as $m) {
            if ($m['slug'] === $slug) {
                $entry = $m;
            }
        }
        if (!$entry || $entry['download'] === '') {
            throw new ToolError("“{$slug}” is not listed by this site's registries. See list_available_modules.");
        }
        if ($entry['installed'] === null) {
            @set_time_limit(300);
            $res = ModuleInstaller::fromUrl($entry['download'], $entry['sha256'], false, $slug);
            if (!$res['ok']) {
                throw new ToolError('Not installed: ' . $res['error']);
            }
            log_activity('mcp_module_installed', $slug);
        }
        $err = null;
        if (($a['activate'] ?? true) && !Modules::isActive($slug)) {
            $err = Modules::activate($slug);
            log_activity('module_toggled', $slug);
        }
        return ['slug' => $slug, 'name' => $entry['name'], 'installed' => true, 'active' => Modules::isActive($slug)] + ($err ? ['activation_error' => $err] : []);
    }

    public static function toolSetModuleActive(array $a): array
    {
        self::requireInstallMode();
        $slug = (string)$a['slug'];
        if (!Modules::get($slug)) {
            throw new ToolError("No installed module “{$slug}”.");
        }
        $err = $a['active'] ? (Modules::isActive($slug) ? null : Modules::activate($slug)) : (Modules::isActive($slug) ? Modules::deactivate($slug) : null);
        if ($err) {
            throw new ToolError($err);
        }
        log_activity('mcp_module_toggled', $slug);
        return ['slug' => $slug, 'active' => Modules::isActive($slug)];
    }

    public static function toolListBackups(array $a): array
    {
        $out = [];
        foreach (Backup::sets() as $s) {
            $out[] = ['id' => $s['stamp'], 'time' => gmdate('c', $s['time']), 'label' => $s['note'], 'size_bytes' => $s['size'],
                'database' => (bool)$s['database'], 'files' => (bool)$s['files'], 'migration_package' => (bool)$s['package']];
        }
        return ['backups' => $out, 'restore' => 'A person restores backups in ' . Mcp::absAdmin('settings/system/backups') . '.'];
    }

    public static function toolCreateBackup(array $a): array
    {
        $r = Backup::create(!empty($a['files']), trim((string)($a['label'] ?? '')) ?: 'Made by an AI agent');
        if (!$r['ok']) {
            throw new ToolError('Backup failed: ' . $r['error']);
        }
        Backup::prune();
        log_activity('mcp_backup_created', implode(', ', array_map('basename', $r['files'])));
        return ['ok' => true, 'files' => array_map('basename', $r['files']), 'restore' => 'Restore from ' . Mcp::absAdmin('settings/system/backups')];
    }

    // ------------------------------------------------------------------ guide, prompt, resource

    public static function guide(): string
    {
        return (string)@file_get_contents(SLATE_ROOT . '/docs/modules.md');
    }

    public static function rules(): array
    {
        return [
            'Target PHP 8.2 and Slate ' . SLATE_VERSION . '; use only the APIs and hooks in the guide.',
            'Escape all output with e(); check Auth::can() in admin pages; call Slate\\Csrf::check() on every POST you handle and put csrf_field() in forms.',
            'Use prepared statements (DB::all/row/val/insert/update with parameters); create tables in migrations/001-*.php using the {{table}} prefix syntax.',
            'Prefix options, functions, CSS classes and tables with the module slug.',
            'No shell commands, eval, obfuscation, or external calls unless the feature needs them.',
            'Complete, working code: no placeholders or TODOs. Add MCP tools with the mcp_tools filter so agents can use the feature too.',
        ];
    }

    private static function modeText(): string
    {
        return ['off' => 'Agents cannot create or install modules on this site.',
            'review' => 'create_module saves a draft; a person reviews and installs it in the dashboard. install_module and set_module_active are not available.',
            'install' => 'create_module installs (and with activate: true switches on) the module; install_module and set_module_active are available.'][self::mode()];
    }

    public static function resources(): array
    {
        return [['uri' => self::GUIDE_URI, 'name' => 'module-guide', 'title' => 'How to write a Slate module', 'mimeType' => 'text/markdown',
            'description' => 'Module developer guide: manifest, hooks, admin pages, settings, migrations, template tags, MCP tools.']];
    }

    public static function prompt(): array
    {
        return ['name' => 'create_module', 'title' => 'Extend Slate with a new module',
            'description' => 'Plan, write and install a module that adds a feature to this site.',
            'arguments' => [['name' => 'feature', 'description' => 'What the module should do.', 'required' => false]]];
    }

    public static function promptText(string $feature): string
    {
        return "Extend this Slate site with a module.\n\n1. Call list_available_modules: if a listed module already does this, install it (install_module) or tell the user instead of writing a new one.\n"
            . "2. Call get_module_guide and follow the guide and the rules exactly.\n3. Call create_backup (label \"Before module …\").\n"
            . "4. Write the complete module and call create_module. If the result says waiting_for_review, give the user the review_url.\n"
            . "5. When it is installed, test it (get_site, list_content, the pages it adds) and fix problems with create_module replace: true.\n\n"
            . "Rules:\n- " . implode("\n- ", self::rules()) . "\n\nSite mode: " . self::modeText()
            . ($feature !== '' ? "\n\n## The feature\n\n$feature" : '');
    }

    // ------------------------------------------------------------------ helpers

    private static function requireInstallMode(): void
    {
        if (self::mode() !== 'install') {
            throw new ToolError('This site only lets agents ' . (self::mode() === 'review' ? 'draft modules for review (create_module)' : 'list modules')
                . '. The owner can allow installing under Settings › Integrations › AI agents.');
        }
        if (!ModuleInstaller::allowed()) {
            throw new ToolError(ModuleInstaller::lockReason());
        }
    }

    /** @return array<string,string> */
    private static function cleanFiles(array $in): array
    {
        if (count($in) > self::MAX_FILES) {
            throw new ToolError('Too many files (max ' . self::MAX_FILES . ').');
        }
        $out = [];
        $total = 0;
        foreach ($in as $path => $content) {
            $path = (string)preg_replace('#^(\./)+#', '', str_replace('\\', '/', (string)$path));
            if ($path === '' || preg_match('#(^|/)\.\.(/|$)#', $path) || !preg_match('#^[\w][\w./-]*$#', $path) || preg_match('#(^|/)\.#', $path)) {
                throw new ToolError("Unsafe file name: $path");
            }
            if (preg_match('/\.(phar|phtml|php\d|sh|exe|htaccess)$/i', $path)) {
                throw new ToolError("File type not allowed in modules: $path");
            }
            $len = strlen((string)$content);
            $total += $len;
            if ($len > self::MAX_FILE || $total > self::MAX_TOTAL) {
                throw new ToolError('Files too large (max 512 KB each, 3 MB in total).');
            }
            $out[$path] = (string)$content;
        }
        return $out;
    }

    /** Install through the zip pipeline: lint, scan, backup of a replaced version, automatic restore on failure. */
    public static function installFiles(string $slug, array $files, bool $replace): array
    {
        if (!ModuleInstaller::allowed()) {
            return ['ok' => false, 'error' => ModuleInstaller::lockReason()];
        }
        $zipFile = SLATE_CACHE . '/mcp-module-' . bin2hex(random_bytes(6)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($zipFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'Cannot write a temporary file.'];
        }
        foreach ($files as $path => $content) {
            $zip->addFromString("$slug/$path", $content);
        }
        $zip->close();
        try {
            return ModuleInstaller::fromZip($zipFile, null, $replace, $slug, '', null, "$slug.zip");
        } finally {
            @unlink($zipFile);
        }
    }
}
