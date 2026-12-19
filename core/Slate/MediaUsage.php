<?php
declare(strict_types=1);

namespace Slate;

/**
 * Finds which media items are used anywhere on the site, so unused ones can be listed, downloaded and removed safely.
 *
 * An item counts as used when its id or its file address (full size or thumbnail) appears in:
 *   - content items of every status (body, excerpt, featured image, SEO share image, custom fields: image, gallery,
 *     file and repeater sub-fields, data-media-id attributes of designed pages)
 *   - terms (description, fields, SEO), users (avatar, bio, any profile value)
 *   - every option: settings (logo, site icon, default share images, share image per type), templates, components,
 *     popups, menus, the design system, Site Mirror header, footer and head, module settings and data
 *   - text files of the active theme, active modules and content/assets (stylesheets that use an image as a background)
 *   - anything modules report through the filter "media_usage" (["ids" => [id => [where, …]], "paths" => [path => [where, …]]])
 * Old revisions and the undo history of templates and components are not counted: restoring one may need the file again.
 */
final class MediaUsage
{
    /** Keys whose numeric values are media ids (settings, field values, designed page operations). */
    private const ID_KEY = '/(^|_)(image|images|img|media|logo|icon|avatar|photo|photos|pic|pics|picture|pictures|gallery|thumbnail|thumb|favicon|background|bg|cover|banner|poster|file|files|attachment|attachments|video|audio|document|og_image)(_ids?|s)?$/i';
    /** Options that are history, caches or logs, not live configuration. */
    private const SKIP_OPTION = '/(_versions_|^cache_|_cache$|^transient_|^media_unused_cache$)/';
    private const TEXT_EXT = ['css', 'html', 'htm', 'php', 'js', 'json', 'txt', 'md', 'svg', 'xml'];

    private array $ids = [];
    private array $paths = [];
    private array $fieldDefs = [];

    /**
     * Scan the whole site. Returns ["ids" => [id => [where, …]], "paths" => [upload path => [where, …]]].
     * "where" labels (e.g. "post 12", "option site_logo") explain why an item is kept.
     */
    public static function scan(): array
    {
        $s = new self();
        $s->scanPosts();
        $s->scanTerms();
        $s->scanUsers();
        $s->scanOptions();
        $s->scanFiles();
        $out = Hooks::filter('media_usage', ['ids' => $s->ids, 'paths' => $s->paths]);
        return ['ids' => (array)($out['ids'] ?? []), 'paths' => (array)($out['paths'] ?? [])];
    }

    /** Where one media item is used (empty when unused). */
    public static function whereUsed(array $media, ?array $scan = null): array
    {
        $scan ??= self::scan();
        $where = $scan['ids'][(int)$media['id']] ?? [];
        foreach (array_filter([$media['path'], $media['thumb_path'] ?? null]) as $p) {
            $where = array_merge($where, $scan['paths'][$p] ?? []);
        }
        return array_values(array_unique($where));
    }

    /**
     * Ids of image media used nowhere, newest first.
     * $fresh = false reuses a scan made in the last few minutes (for paging through the list); deleting always scans again.
     */
    public static function unusedImageIds(bool $fresh = true): array
    {
        if (!$fresh) {
            Options::lazy('media_unused_cache'); // stored without autoload: read it on demand
            $c = Options::get('media_unused_cache');
            if (is_array($c) && ($c['at'] ?? 0) > time() - 300 && is_array($c['ids'] ?? null)) {
                return array_map('intval', $c['ids']);
            }
        }
        $scan = self::scan();
        $unused = [];
        $last = 0;
        do {
            $rows = DB::all("SELECT id, path, thumb_path FROM {{media}} WHERE id > :last AND mime LIKE 'image/%' ORDER BY id LIMIT 1000", ['last' => $last]);
            foreach ($rows as $m) {
                $last = (int)$m['id'];
                if (!self::whereUsed($m, $scan)) {
                    $unused[] = (int)$m['id'];
                }
            }
        } while (count($rows) === 1000);
        rsort($unused);
        Options::set('media_unused_cache', ['at' => time(), 'ids' => $unused], false);
        return $unused;
    }

    public static function forgetCache(): void
    {
        Options::delete('media_unused_cache');
    }

    // ------------------------------------------------------------------ sources

    private function scanPosts(): void
    {
        $last = 0;
        do {
            $rows = DB::all('SELECT id, type, content, excerpt, featured_media_id, fields, seo FROM {{posts}} WHERE id > :last ORDER BY id LIMIT 300', ['last' => $last]);
            foreach ($rows as $p) {
                $last = (int)$p['id'];
                $where = 'post ' . $p['id'];
                $this->id($p['featured_media_id'], $where . ' (featured image)');
                $this->text((string)$p['content'] . ' ' . (string)$p['excerpt'], $where);
                $fields = json_decode((string)$p['fields'], true);
                if (is_array($fields)) {
                    $this->fields($fields, $this->defs('post', (string)$p['type']), $where);
                }
                $seo = json_decode((string)$p['seo'], true);
                if (is_array($seo)) {
                    $this->walk($seo, $where . ' (SEO)');
                }
            }
        } while (count($rows) === 300);
    }

    private function scanTerms(): void
    {
        $last = 0;
        do {
            $rows = DB::all('SELECT id, taxonomy, description, fields, seo FROM {{terms}} WHERE id > :last ORDER BY id LIMIT 500', ['last' => $last]);
            foreach ($rows as $t) {
                $last = (int)$t['id'];
                $where = 'term ' . $t['id'];
                $this->text((string)$t['description'], $where);
                $fields = json_decode((string)$t['fields'], true);
                if (is_array($fields)) {
                    $this->fields($fields, $this->defs('term', (string)$t['taxonomy']), $where);
                }
                $seo = json_decode((string)$t['seo'], true);
                if (is_array($seo)) {
                    $this->walk($seo, $where . ' (SEO)');
                }
            }
        } while (count($rows) === 500);
    }

    private function scanUsers(): void
    {
        foreach (DB::all('SELECT id, meta FROM {{users}}') as $u) {
            $meta = json_decode((string)$u['meta'], true);
            if (is_array($meta)) {
                unset($meta['reset']);
                $this->walk($meta, 'user ' . $u['id']);
            }
        }
    }

    private function scanOptions(): void
    {
        // Settings of type "media" (core and module settings), whatever their key is called.
        try {
            foreach (Settings::tabs() as $tab) {
                foreach ($tab['sections'] ?? [] as $section) {
                    foreach ($section['fields'] ?? [] as $f) {
                        if (($f['type'] ?? '') === 'media' && isset($f['key'])) {
                            $this->ids(Options::get($f['key']), 'setting ' . $f['key']);
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // A module's settings definition failed: the option scan below still sees the values.
        }
        foreach (DB::all('SELECT name, value FROM {{options}}') as $o) {
            $name = (string)$o['name'];
            if (preg_match(self::SKIP_OPTION, $name) || $o['value'] === null || $o['value'] === '') {
                continue;
            }
            $where = 'option ' . $name;
            $value = (string)$o['value'];
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $this->walk($decoded, $where, $name);
            } else {
                $this->text($value, $where);
                if (preg_match(self::ID_KEY, $name)) {
                    $this->ids(is_scalar($decoded) ? $decoded : $value, $where);
                }
            }
        }
    }

    /** Text files of the active theme, active modules and content/assets (captured stylesheets with background images). */
    private function scanFiles(): void
    {
        $dirs = [SLATE_CONTENT . '/assets', SLATE_THEMES . '/' . Theme::active()];
        foreach (Modules::active() as $slug) {
            $dirs[] = SLATE_MODULES . '/' . $slug;
        }
        $budget = 4000;
        foreach (array_unique($dirs) as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($budget-- <= 0) {
                    return;
                }
                if (!$file->isFile() || $file->getSize() > 3_000_000 || !in_array(strtolower($file->getExtension()), self::TEXT_EXT, true)) {
                    continue;
                }
                $text = (string)@file_get_contents($file->getPathname());
                if (str_contains($text, 'uploads')) {
                    $this->text($text, 'file ' . substr($file->getPathname(), strlen(SLATE_ROOT) + 1), false);
                }
            }
        }
    }

    // ------------------------------------------------------------------ collectors

    /** Field definitions by name for a content type or taxonomy (repeaters keep their sub-fields). */
    private function defs(string $kind, string $slug): array
    {
        $key = $kind . ':' . $slug;
        if (!isset($this->fieldDefs[$key])) {
            $defs = [];
            try {
                foreach (ContentModel::fieldsFor($kind, $slug) as $f) {
                    $defs[$f['name']] = $f;
                }
            } catch (\Throwable) {
            }
            $this->fieldDefs[$key] = $defs;
        }
        return $this->fieldDefs[$key];
    }

    /** Custom field values: image, gallery and file fields by definition, repeater sub-fields, then everything else by key name. */
    private function fields(array $values, array $defs, string $where): void
    {
        foreach ($values as $name => $v) {
            $def = $defs[$name] ?? null;
            $type = $def['type'] ?? '';
            if (in_array($type, ['image', 'gallery', 'file'], true)) {
                $this->ids($v, "$where (field $name)");
            } elseif ($type === 'repeater' && is_array($v)) {
                $subs = [];
                foreach ($def['sub_fields'] ?? [] as $sf) {
                    $subs[$sf['name']] = $sf;
                }
                foreach ($v as $row) {
                    if (is_array($row)) {
                        $this->fields($row, $subs, "$where (field $name)");
                    }
                }
                continue;
            }
            if (is_array($v)) {
                $this->walk([$name => $v], $where);
            } elseif (is_string($v)) {
                $this->text($v, $where);
                if (preg_match(self::ID_KEY, (string)$name)) {
                    $this->ids($v, "$where (field $name)");
                }
            } elseif (is_int($v) && preg_match(self::ID_KEY, (string)$name)) {
                $this->id($v, "$where (field $name)");
            }
        }
    }

    /**
     * Any decoded JSON: strings are searched for upload addresses; numbers are media ids when their key, or the key of
     * the list or map holding them, looks like an image key ({"gallery": [4, 5]}, {"seo_og_type_images": {"post": 20}}).
     */
    private function walk(array $data, string $where, string $parentKey = ''): void
    {
        $parentIsMedia = $parentKey !== '' && preg_match(self::ID_KEY, $parentKey);
        foreach ($data as $k => $v) {
            $key = is_string($k) ? $k : $parentKey;
            $isMedia = $parentIsMedia || ($key !== '' && preg_match(self::ID_KEY, $key));
            if (is_array($v)) {
                $this->walk($v, $where, $key);
            } elseif (is_string($v)) {
                $this->text($v, $where);
                if ($isMedia) {
                    $this->ids($v, $where);
                }
            } elseif ((is_int($v) || is_float($v)) && $isMedia) {
                $this->id((int)$v, $where);
            }
        }
    }

    /** Upload addresses (/content/uploads/2026/12/name.webp, also JSON-escaped or URL-encoded) and data-media-id attributes. */
    private function text(string $text, string $where, bool $attrs = true): void
    {
        if ($text === '') {
            return;
        }
        if (str_contains($text, 'uploads')) {
            $t = str_replace(['\\/', '&#47;', '&#x2F;'], '/', $text);
            if (str_contains($t, '%')) {
                $t .= ' ' . rawurldecode($t);
            }
            if (preg_match_all('#uploads/((?:[^/\s"\'()<>\\\\?\#,;&*|]+/)*[^/\s"\'()<>\\\\?\#,;&*|]+\.[A-Za-z0-9]{2,5})#', $t, $m)) {
                foreach (array_unique($m[1]) as $p) {
                    if (count($this->paths[$p] ?? []) < 20) {
                        $this->paths[$p][] = $where;
                    }
                }
            }
        }
        if ($attrs && str_contains($text, 'media')
            && preg_match_all('/data-media-ids?=["\']([\d,\s]+)["\']|["\']media(?:_id)?["\']\s*:\s*["\']?(\d+)/', $text, $m)) {
            foreach (array_merge($m[1], $m[2]) as $v) {
                $this->ids($v, $where);
            }
        }
    }

    /** An id, a numeric string, "12,13", or a list of those. */
    private function ids(mixed $v, string $where): void
    {
        if (is_array($v)) {
            foreach ($v as $x) {
                if (is_scalar($x)) {
                    $this->ids($x, $where);
                }
            }
        } elseif (is_int($v)) {
            $this->id($v, $where);
        } elseif (is_string($v) && preg_match('/^\s*\d+(\s*,\s*\d+)*\s*$/', $v)) {
            foreach (explode(',', $v) as $x) {
                $this->id((int)trim($x), $where);
            }
        }
    }

    private function id(mixed $id, string $where): void
    {
        $id = (int)$id;
        if ($id > 0 && count($this->ids[$id] ?? []) < 20) {
            $this->ids[$id][] = $where;
        }
    }
}
