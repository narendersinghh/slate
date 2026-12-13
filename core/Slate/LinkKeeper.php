<?php
declare(strict_types=1);

namespace Slate;

/**
 * Keeps links working when an address changes. When a published post, page or term gets a new address (its slug or
 * parent changed), every link to the old address is rewritten to the new one: content, excerpts, custom fields, SEO data,
 * term descriptions, menus, templates, components, popups and the imported header and footer. Links to pages below it
 * follow too (/old/x becomes /new/x). A 301 redirect from the old address is added for visitors and search engines,
 * redirect chains are shortened and a redirect that would now loop is dropped.
 *
 * Settings › General "Update links when an address changes" (keep_links, on by default) turns it off. Modules that store
 * links of their own can listen to the action url_changed($oldPath, $newPath).
 */
final class LinkKeeper
{
    /** Old address → new address, both paths on this site (/about/ → /about-us/). Returns what was changed. */
    public static function moved(string $old, string $new): array
    {
        $old = self::path($old);
        $new = self::path($new);
        if ($old === '' || $new === '' || $old === $new || $old === '/' || !Options::get('keep_links', true)
            || !Hooks::filter('link_keeper_enabled', true, $old, $new)) {
            return ['changed' => 0];
        }
        try {
            return self::apply($old, $new);
        } catch (\Throwable $e) {
            // Never stop a save: the address change itself has already happened.
            log_activity('links_kept_failed', "$old → $new: " . $e->getMessage());
            return ['changed' => 0, 'error' => $e->getMessage()];
        }
    }

    private static function apply(string $old, string $new): array
    {
        $r = UrlReplace::run($old, $new, true, null, false);
        $total = (int)($r['total'] ?? 0);
        foreach (['templates', 'components', 'popups', 'wpm_site'] as $opt) {
            $v = Options::get($opt);
            if (!is_array($v) || !$v) {
                continue;
            }
            $nv = UrlReplace::replaceDeepPublic($v, $old, $new);
            if ($nv !== $v) {
                Options::set($opt, $nv);
                $total++;
            }
        }
        self::redirect($old, $new);
        PageCache::clear();
        Hooks::action('url_changed', $old, $new);
        log_activity('links_kept', "$old → $new ($total items updated, redirect added)");
        return ['changed' => $total];
    }

    /** Add old → new, point redirects to the old address at the new one, and drop a redirect away from the new address. */
    private static function redirect(string $old, string $new): void
    {
        $norm = static fn(string $p): string => strtolower('/' . trim($p, '/'));
        $rules = [];
        foreach ((array)(Options::get('redirects') ?: []) as $r) {
            if (!is_array($r) || !isset($r['from'])) {
                continue;
            }
            if (empty($r['regex'])) {
                $from = $norm((string)$r['from']);
                if ($from === $norm($new) || $from === $norm($old)) {
                    continue;
                }
                $r['to'] = UrlReplace::replace((string)($r['to'] ?? ''), $old, $new);
            }
            $rules[] = $r;
        }
        $rules[] = ['from' => $old, 'to' => $new, 'code' => 301, 'regex' => false, 'auto' => true];
        // Addresses below it (children, profiles under a country) follow too.
        $rules[] = ['from' => preg_quote(rtrim($old, '/'), '#') . '/(.+?)/?', 'to' => rtrim($new, '/') . '/$1' . (str_ends_with($new, '/') ? '/' : ''),
            'code' => 301, 'regex' => true, 'auto' => true];
        Options::set('redirects', $rules);
    }

    /** Content now lives at this address: drop automatic redirects away from it, so they never hide it. */
    public static function claim(string $url): void
    {
        $p = '/' . trim(self::path($url), '/');
        if ($p === '/') {
            return;
        }
        $rules = (array)(Options::get('redirects') ?: []);
        $keep = array_values(array_filter($rules, static function ($r) use ($p): bool {
            if (!is_array($r) || empty($r['auto'])) {
                return true;
            }
            if (empty($r['regex'])) {
                return strcasecmp('/' . trim((string)$r['from'], '/'), $p) !== 0;
            }
            return !@preg_match('#^' . str_replace('#', '\#', (string)$r['from']) . '$#', $p);
        }));
        if (count($keep) !== count($rules)) {
            Options::set('redirects', $keep);
        }
    }

    private static function path(string $url): string
    {
        $p = (string)(parse_url($url, PHP_URL_PATH) ?? '');
        $base = rtrim((string)(parse_url(site_url(), PHP_URL_PATH) ?? ''), '/');
        if ($base !== '' && str_starts_with($p, $base . '/')) {
            $p = substr($p, strlen($base));
        }
        return $p === '' ? '' : '/' . ltrim($p, '/');
    }
}
