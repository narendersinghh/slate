<?php
declare(strict_types=1);

namespace Slate;

/**
 * Self-hosted font families: WOFF2 / WOFF files from the media library, grouped as a family with weights, styles and
 * variable weight ranges. A family can be chosen as the heading, body or accent font like a Google font; Slate prints
 * the @font-face rules (font-display: swap) and preloads the main file of the heading and body fonts. Stored apart from
 * the design system, so saving the design system never drops a family.
 */
final class Fonts
{
    public const OPTION = 'font_families';
    public const STYLES = ['normal', 'italic'];
    public const FALLBACKS = ['sans-serif' => 'system-ui, -apple-system, "Segoe UI", sans-serif', 'serif' => 'Georgia, "Times New Roman", serif',
        'monospace' => 'ui-monospace, SFMono-Regular, Menlo, monospace', 'cursive' => 'cursive'];
    public const EXT = ['woff2', 'woff'];

    /** name => family. */
    public static function all(): array
    {
        $out = [];
        foreach ((array)(Options::get(self::OPTION) ?: []) as $f) {
            if (is_array($f) && isset($f['name'])) {
                $out[(string)$f['name']] = $f;
            }
        }
        return $out;
    }

    public static function get(string $name): ?array
    {
        foreach (self::all() as $n => $f) {
            if (strcasecmp($n, $name) === 0) {
                return $f;
            }
        }
        return null;
    }

    /** Is this a font file Slate can serve (by its first bytes)? */
    public static function isFontFile(string $path): ?string
    {
        $head = (string)@file_get_contents($path, false, null, 0, 4);
        return match ($head) { 'wOF2' => 'woff2', 'wOFF' => 'woff', default => null };
    }

    /**
     * Create or replace a family. $faces: [{media_id, weight: "400" | "100 900" (variable), style: normal|italic, preload: bool}].
     * preload ("Load early"): the browser fetches the file with the page, so text set in it does not jump when it arrives
     * (an italic word in a heading, a bold font used above the fold). The main upright file of the heading and body fonts always is.
     * @return array{ok:bool, error?:string, family?:array, warnings?:array}
     */
    public static function save(string $name, array $faces, string $fallback = 'sans-serif'): array
    {
        $name = trim($name);
        if (!DesignSystem::validFont($name)) {
            return ['ok' => false, 'error' => 'Family name: 2-60 letters, digits, spaces or hyphens, e.g. "Syne" or "Brand Sans".'];
        }
        if (isset(DesignSystem::SYSTEM_FONTS[$name])) {
            return ['ok' => false, 'error' => "“{$name}” is a system font name; choose another family name."];
        }
        $clean = [];
        $warnings = [];
        foreach ($faces as $i => $f) {
            $m = Media::find((int)($f['media_id'] ?? 0));
            $path = $m ? SLATE_UPLOADS . '/' . $m['path'] : '';
            $format = $m && is_file($path) ? self::isFontFile($path) : null;
            if (!$format) {
                $warnings[] = 'Face ' . ($i + 1) . ': media ' . (int)($f['media_id'] ?? 0) . ' is not a WOFF2 or WOFF file in the media library; skipped.';
                continue;
            }
            $w = trim(preg_replace('/\s+/', ' ', (string)($f['weight'] ?? '400')));
            if (!preg_match('/^(\d{1,4})(?: (\d{1,4}))?$/', $w, $wm) || (int)$wm[1] < 1 || (int)$wm[1] > 1000 || (isset($wm[2]) && ((int)$wm[2] <= (int)$wm[1] || (int)$wm[2] > 1000))) {
                $warnings[] = 'Face ' . ($i + 1) . ': weight must be 1-1000, or a range like "100 900" for a variable font; 400 was used.';
                $w = '400';
            }
            $style = in_array($f['style'] ?? 'normal', self::STYLES, true) ? (string)($f['style'] ?? 'normal') : 'normal';
            $clean[$w . '|' . $style] = ['media_id' => (int)$m['id'], 'weight' => $w, 'style' => $style, 'format' => $format] + (!empty($f['preload']) ? ['preload' => true] : []);
        }
        if (!$clean) {
            return ['ok' => false, 'error' => 'No usable font file: upload WOFF2 (or WOFF) files first and pass their media ids.', 'warnings' => $warnings];
        }
        ksort($clean, SORT_NATURAL);
        $family = ['name' => $name, 'fallback' => isset(self::FALLBACKS[$fallback]) ? $fallback : 'sans-serif', 'faces' => array_values($clean)];
        $list = array_filter(self::all(), static fn($n) => strcasecmp($n, $name) !== 0, ARRAY_FILTER_USE_KEY);
        $list[$name] = $family;
        Options::set(self::OPTION, array_values($list));
        PageCache::clear();
        log_activity('font_family_saved', $name . ' (' . count($clean) . ' files)');
        return ['ok' => true, 'family' => self::describe($family)] + ($warnings ? ['warnings' => $warnings] : []);
    }

    /** Add one file to a family (created when new). */
    public static function addFace(string $name, int $mediaId, string $weight, string $style, string $fallback = 'sans-serif'): array
    {
        $f = self::get($name);
        $faces = $f ? $f['faces'] : [];
        $faces[] = ['media_id' => $mediaId, 'weight' => $weight, 'style' => $style];
        return self::save($f['name'] ?? $name, $faces, $f['fallback'] ?? $fallback);
    }

    public static function delete(string $name, ?string $faceKey = null): bool
    {
        $f = self::get($name);
        if (!$f) {
            return false;
        }
        $list = self::all();
        if ($faceKey !== null) {
            $f['faces'] = array_values(array_filter($f['faces'], static fn($x) => $x['weight'] . '|' . $x['style'] !== $faceKey));
            if ($f['faces']) {
                $list[$f['name']] = $f;
                Options::set(self::OPTION, array_values($list));
                PageCache::clear();
                return true;
            }
        }
        unset($list[$f['name']]);
        Options::set(self::OPTION, array_values($list));
        PageCache::clear();
        log_activity('font_family_deleted', $f['name']);
        return true;
    }

    /** CSS font stack for a family name, or null when it is not self-hosted. */
    public static function stack(string $name): ?string
    {
        $f = self::get($name);
        return $f ? '"' . $f['name'] . '", ' . (self::FALLBACKS[$f['fallback']] ?? self::FALLBACKS['sans-serif']) : null;
    }

    /** @font-face rules and preload links for the families in use (heading, body, accent); all families when $all. */
    public static function head(?array $ds = null, bool $all = false): string
    {
        $fams = self::all();
        if (!$fams) {
            return '';
        }
        $ds ??= DesignSystem::get();
        $used = array_filter([$ds['fonts']['heading'] ?? '', $ds['fonts']['body'] ?? '', $ds['fonts']['accent'] ?? '']);
        $css = '';
        $preload = [];
        foreach ($fams as $name => $f) {
            $inUse = in_array($name, $used, true);
            if (!$inUse && !$all) {
                continue;
            }
            foreach ($f['faces'] as $face) {
                $url = Media::url((int)$face['media_id']);
                if ($url === '') {
                    continue;
                }
                $css .= '@font-face{font-family:"' . $name . '";src:url("' . str_replace('"', '%22', $url) . '") format("' . $face['format'] . '");font-weight:' . $face['weight']
                    . ';font-style:' . $face['style'] . ';font-display:swap}';
            }
            // The main file of the heading and body fonts: regular weight (or the variable file), upright; then files marked "Load early".
            $early = in_array($name, [$ds['fonts']['heading'] ?? '', $ds['fonts']['body'] ?? ''], true) && ($main = self::mainFace($f)) ? [$main] : [];
            foreach ($inUse ? $f['faces'] : [] as $face) {
                if (!empty($face['preload'])) {
                    $early[] = $face;
                }
            }
            foreach ($early as $face) {
                if (($u = Media::url((int)$face['media_id'])) !== '' && count($preload) < 6) {
                    $preload[$u] = '<link rel="preload" href="' . e($u) . '" as="font" type="font/' . $face['format'] . '" crossorigin>';
                }
            }
        }
        return implode('', $preload) . ($css !== '' ? '<style id="slate-fonts">' . $css . '</style>' : '');
    }

    /** Switch "Load early" for one file of a family ($faceKey "400|italic"). */
    public static function setPreload(string $name, string $faceKey, bool $on): bool
    {
        $f = self::get($name);
        if (!$f) {
            return false;
        }
        foreach ($f['faces'] as &$face) {
            if ($face['weight'] . '|' . $face['style'] === $faceKey) {
                $face['preload'] = $on;
            }
        }
        unset($face);
        return self::save($f['name'], $f['faces'], $f['fallback'])['ok'];
    }

    /** @font-face rules of every family (dashboard previews). */
    public static function faceCss(): string
    {
        $css = '';
        foreach (self::all() as $name => $f) {
            foreach ($f['faces'] as $face) {
                if (($url = Media::url((int)$face['media_id'])) !== '') {
                    $css .= '@font-face{font-family:"' . $name . '";src:url("' . str_replace('"', '%22', $url) . '") format("' . $face['format'] . '");font-weight:' . $face['weight']
                        . ';font-style:' . $face['style'] . ';font-display:swap}';
                }
            }
        }
        return $css;
    }

    private static function mainFace(array $f): ?array
    {
        $best = null;
        $score = PHP_INT_MAX;
        foreach ($f['faces'] as $face) {
            $range = explode(' ', $face['weight']);
            $covers = count($range) === 2 && (int)$range[0] <= 400 && (int)$range[1] >= 400;
            $s = ($face['style'] === 'normal' ? 0 : 1000) + ($covers ? 0 : abs((int)$range[0] - 400)) + ($face['format'] === 'woff2' ? 0 : 1);
            if ($s < $score) {
                [$best, $score] = [$face, $s];
            }
        }
        return $best;
    }

    /** A family for tools and the dashboard: faces with their file URLs. */
    public static function describe(array $f): array
    {
        return ['name' => $f['name'], 'fallback' => $f['fallback'], 'css_family' => self::stack($f['name']) ?? '',
            'faces' => array_map(static fn($x) => $x + ['url' => Media::url((int)$x['media_id']), 'variable' => str_contains($x['weight'], ' ')], $f['faces'])];
    }
}
