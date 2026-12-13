<?php
declare(strict_types=1);

namespace Slate;

/** Theme loading and template hierarchy. */
final class Theme
{
    private static ?array $meta = null;

    /** Old theme folder names => current ones. */
    private const RENAMED = ['wp-mirror' => 'mirror'];

    public static function active(): string
    {
        $t = (string)Options::get('theme', 'default');
        if (isset(self::RENAMED[$t])) {
            $t = self::renamed($t);
        }
        return preg_match('/^[a-z0-9_-]+$/', $t) && is_dir(SLATE_THEMES . '/' . $t) ? $t : 'default';
    }

    /**
     * A theme whose folder was renamed: an update made by an older Slate does not copy the new folder, so the old one is
     * moved into place here, and the setting follows. Returns the name to use.
     */
    private static function renamed(string $old): string
    {
        $new = self::RENAMED[$old];
        $from = SLATE_THEMES . '/' . $old;
        $to = SLATE_THEMES . '/' . $new;
        if (!is_dir($to) && is_dir($from) && !@rename($from, $to)) {
            return $old; // cannot move it: keep using the old folder
        }
        if (is_dir($to)) {
            if (is_dir($from)) {
                Updater::rrmdir($from);
            }
            Options::set('theme', $new);
            return $new;
        }
        return $old;
    }

    public static function path(string $file = ''): string
    {
        return SLATE_THEMES . '/' . self::active() . ($file !== '' ? '/' . ltrim($file, '/') : '');
    }

    public static function url(string $file = ''): string
    {
        return asset_url('themes/' . self::active() . '/' . ltrim($file, '/'));
    }

    public static function meta(): array
    {
        if (self::$meta === null) {
            $f = self::path('theme.json');
            self::$meta = (is_file($f) ? json_decode((string)file_get_contents($f), true) : null) ?: [];
            self::$meta += ['name' => self::active(), 'menus' => ['primary' => 'Primary', 'footer' => 'Footer'], 'templates' => []];
        }
        return self::$meta;
    }

    public static function available(): array
    {
        $out = [];
        foreach (glob(SLATE_THEMES . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $slug = basename($dir);
            $meta = is_file("$dir/theme.json") ? json_decode((string)file_get_contents("$dir/theme.json"), true) : [];
            $out[$slug] = $meta['name'] ?? $slug;
        }
        return $out;
    }

    public static function boot(): void
    {
        $fn = self::path('functions.php');
        if (is_file($fn)) {
            require_once $fn;
        }
    }

    /** Render the first template that exists from a hierarchy list. */
    public static function render(array $candidates, array $vars = []): void
    {
        $candidates[] = 'index';
        foreach ($candidates as $c) {
            $c = preg_replace('/[^a-z0-9_-]/i', '', (string)$c);
            $file = self::path('templates/' . $c . '.php');
            if ($c !== '' && is_file($file)) {
                self::include($file, $vars);
                return;
            }
        }
        throw new \RuntimeException('Theme "' . self::active() . '" has no index.php template.');
    }

    /**
     * Print header partial + $body + footer partial. $body is wrapped in <main id="content"> unless the theme's header
     * already opens <main> itself (so pages never end up with nested <main> elements).
     */
    public static function wrap(string $body): void
    {
        ob_start();
        self::partial('header');
        $header = (string)ob_get_clean();
        echo $header;
        echo stripos($header, '<main') === false ? '<main id="content" class="site-main">' . $body . '</main>' : $body;
        self::partial('footer');
    }

    public static function partial(string $name, array $vars = []): void
    {
        $file = self::path('partials/' . preg_replace('/[^a-z0-9_-]/i', '', $name) . '.php');
        if (is_file($file)) {
            self::include($file, $vars);
        }
    }

    private static function include(string $__file, array $__vars): void
    {
        extract($__vars, EXTR_SKIP);
        require $__file;
    }
}
