<?php
declare(strict_types=1);

namespace Slate;

/**
 * Scheduled check of the links stored in URL fields (custom fields of type "url", also inside repeaters) of published items.
 * Every hour a small batch of the links checked longest ago is tried (each link about once a week), so a directory of
 * hundreds of websites is covered without a burst of requests. A link counts as broken after it fails twice in a row
 * (or at once for 404 / 410), and shows in SEO › Broken links and in the AI tool list_broken_links.
 */
final class LinkCheck
{
    public const OPTION = 'link_check';
    public const BATCH = 25;
    public const RECHECK = 7 * 86400;
    public const MAX_URLS = 5000;

    public static function enabled(): bool
    {
        return (bool)Options::get('link_check_enabled', true);
    }

    /** Stored state: ['urls' => [url => ['status', 'error', 'checked', 'fails', 'ok_at']], 'last_run' => ts]. */
    public static function state(): array
    {
        Options::lazy(self::OPTION);
        $s = Options::get(self::OPTION);
        return is_array($s) ? $s + ['urls' => [], 'last_run' => 0] : ['urls' => [], 'last_run' => 0];
    }

    private static function store(array $s): void
    {
        Options::set(self::OPTION, $s, false);
    }

    /** url => [['id', 'title', 'type', 'field'], …] for every URL field value of published items. */
    public static function collect(): array
    {
        $byType = [];
        foreach (ContentModel::types() as $slug => $t) {
            $paths = self::urlFields(ContentModel::fieldsFor('post', $slug));
            if ($paths) {
                $byType[$slug] = $paths;
            }
        }
        if (!$byType) {
            return [];
        }
        [$in, $p] = DB::inText(array_keys($byType), 'lt');
        $urls = [];
        foreach (DB::all("SELECT id, type, title, fields FROM {{posts}} WHERE status = 'publish' AND type IN ($in) ORDER BY id", $p) as $row) {
            $fields = json_decode((string)$row['fields'], true) ?: [];
            foreach ($byType[$row['type']] as [$name, $sub, $label]) {
                $values = $sub === null ? [$fields[$name] ?? null] : array_column(is_array($fields[$name] ?? null) ? $fields[$name] : [], $sub);
                foreach ($values as $v) {
                    $v = trim((string)$v);
                    if (preg_match('#^https?://#i', $v) && count($urls) < self::MAX_URLS) {
                        $urls[$v][] = ['id' => (int)$row['id'], 'title' => (string)$row['title'], 'type' => (string)$row['type'], 'field' => $label];
                    }
                }
            }
        }
        return $urls;
    }

    /** [[field name, repeater sub-field name or null, label], …] of URL fields. */
    private static function urlFields(array $defs): array
    {
        $out = [];
        foreach ($defs as $name => $f) {
            if (($f['type'] ?? '') === 'url') {
                $out[] = [$name, null, (string)($f['label'] ?? $name)];
            } elseif (($f['type'] ?? '') === 'repeater') {
                foreach ((array)($f['fields'] ?? []) as $sf) {
                    if (($sf['type'] ?? '') === 'url' && !empty($sf['name'])) {
                        $out[] = [$name, (string)$sf['name'], (string)($f['label'] ?? $name) . ' › ' . (string)($sf['label'] ?? $sf['name'])];
                    }
                }
            }
        }
        return $out;
    }

    /** Hourly: check the links due (never checked first, then the oldest), forget links no longer used. */
    public static function cron(): void
    {
        if (self::enabled()) {
            self::run(self::BATCH);
        }
    }

    /** Check up to $limit links that are due (all links when $all). Returns ['checked', 'broken', 'remaining']. */
    public static function run(int $limit = self::BATCH, bool $all = false): array
    {
        $used = self::collect();
        $s = self::state();
        $s['urls'] = array_intersect_key($s['urls'], $used);
        $due = [];
        foreach (array_keys($used) as $url) {
            $checked = (int)($s['urls'][$url]['checked'] ?? 0);
            if ($all || $checked < time() - self::RECHECK || (($s['urls'][$url]['fails'] ?? 0) === 1 && $checked < time() - 3600)) {
                $due[$url] = $checked; // a first failure is re-checked after an hour, to confirm it
            }
        }
        asort($due);
        $batch = array_slice(array_keys($due), 0, max(1, $limit));
        $started = time();
        foreach ($batch as $url) {
            $r = RemoteFetch::status($url);
            $prev = $s['urls'][$url] ?? [];
            $s['urls'][$url] = ['status' => $r['status'], 'error' => $r['ok'] ? null : $r['error'], 'checked' => time(),
                'fails' => $r['ok'] ? 0 : (int)($prev['fails'] ?? 0) + 1, 'ok_at' => $r['ok'] ? time() : ($prev['ok_at'] ?? null),
                'final' => $r['url'] !== $url ? $r['url'] : null];
            if (time() - $started > 30) {
                break; // keep a scheduled run short
            }
        }
        $s['last_run'] = time();
        self::store($s);
        return ['checked' => count($batch), 'broken' => count(self::broken($used, $s)), 'remaining' => max(0, count($due) - count($batch))];
    }

    /** Is this stored result a broken link? Gone (404/410) at once, anything else after two failures in a row. */
    public static function isBroken(array $r): bool
    {
        return !empty($r['fails']) && (in_array((int)($r['status'] ?? 0), [404, 410], true) || (int)$r['fails'] >= 2);
    }

    /** Broken links with the items that use them: [['url', 'status', 'error', 'checked', 'since', 'items' => […]], …]. */
    public static function broken(?array $used = null, ?array $s = null): array
    {
        $used ??= self::collect();
        $s ??= self::state();
        $out = [];
        foreach ($s['urls'] as $url => $r) {
            if (isset($used[$url]) && self::isBroken($r)) {
                $out[] = ['url' => (string)$url, 'status' => (int)$r['status'], 'error' => (string)($r['error'] ?? ''), 'checked' => (int)$r['checked'],
                    'last_ok' => $r['ok_at'] ?? null, 'items' => $used[$url]];
            }
        }
        usort($out, static fn($a, $b) => strcmp($a['url'], $b['url']));
        return $out;
    }

    /** Totals for the report: links in use, checked, broken, waiting for their first check. */
    public static function summary(): array
    {
        $used = self::collect();
        $s = self::state();
        $checked = count(array_intersect_key($s['urls'], $used));
        return ['links' => count($used), 'checked' => $checked, 'unchecked' => count($used) - $checked, 'broken' => count(self::broken($used, $s)),
            'last_run' => $s['last_run'] ?: null, 'enabled' => self::enabled()];
    }
}
