<?php
declare(strict_types=1);

namespace Slate;

/**
 * Global design system for the website frontend (Appearance › Styles):
 * colours, typography (fonts + type scale), layout tokens, buttons and reusable global CSS classes.
 * Output as CSS custom properties + classes in <head>; Elementor's --e-global-* variables are aliased
 * so imported Elementor designs follow these settings too.
 */
final class DesignSystem
{
    /** .container: the content is exactly layout.container wide; the gutter is added outside it, not taken from it. */
    public const CONTAINER_CSS = 'width:100%;max-width:calc(var(--container) + var(--gutter) * 2);margin-inline:auto;padding-inline:var(--gutter);';
    /** Earlier built-in .container rules that took the padding out of the width (content 48px narrower than the setting). */
    private const LEGACY_CONTAINER_CSS = [
        'width:100%;max-width:var(--container);margin-inline:auto;padding-inline:24px;',
        'width:100%;max-width:var(--container);margin-inline:auto;padding-inline:var(--gutter);',
    ];

    public const FONTS = ['Inter', 'Instrument Serif', 'Poppins', 'Montserrat', 'Roboto', 'Open Sans', 'Lato', 'Raleway', 'Nunito', 'Work Sans',
        'DM Sans', 'Manrope', 'Plus Jakarta Sans', 'Outfit', 'Sora', 'Urbanist', 'Figtree', 'Rubik', 'Mulish', 'Barlow', 'Josefin Sans', 'Kanit',
        'Playfair Display', 'Merriweather', 'Lora', 'DM Serif Display', 'Cormorant Garamond', 'Libre Baskerville', 'Fraunces', 'Space Grotesk',
        'Bebas Neue', 'Oswald', 'Archivo', 'Hind', 'Mukta', 'Noto Sans', 'Source Sans 3', 'PT Serif', 'EB Garamond', 'Syne'];
    public const SYSTEM_FONTS = ['system-ui' => 'System UI', 'Georgia' => 'Georgia (serif)', 'ui-monospace' => 'Monospace'];
    /** Google families shipped in one weight (400 + italic): requested as ital@0;1, not with the weight axis. */
    public const SINGLE_WEIGHT_FONTS = ['Instrument Serif', 'Bebas Neue', 'DM Serif Display'];
    public const TYPE_KEYS = ['h1' => 'Heading 1', 'h2' => 'Heading 2', 'h3' => 'Heading 3', 'h4' => 'Heading 4', 'h5' => 'Heading 5', 'h6' => 'Heading 6',
        'body' => 'Body text', 'small' => 'Small text', 'button' => 'Buttons'];
    /** Optional role of a colour (colors[].role): what it is for. A colour whose id is a role name has that role. */
    public const COLOR_ROLES = ['primary' => 'Brand colour: buttons, links, key accents', 'secondary' => 'Second brand colour: dark sections, secondary buttons',
        'accent' => 'Highlights, badges, small details', 'text' => 'Body text', 'heading' => 'Headings (when not the text colour)',
        'muted' => 'Secondary text, captions', 'background' => 'Page background', 'surface' => 'Cards and alternate sections',
        'border' => 'Lines, dividers, input borders', 'success' => 'Success messages', 'warning' => 'Warnings', 'danger' => 'Errors and destructive actions'];
    /** Groups of global classes (classes[].group, optional; guessed from the name when not set). */
    public const CLASS_GROUPS = ['buttons' => 'Buttons', 'text' => 'Text', 'layout' => 'Layout', 'cards' => 'Cards', 'utilities' => 'Utilities'];
    /** Kinds of custom variables (guessed from name and value), for grouping in the Styles screen and the plan. */
    public const VAR_KINDS = ['spacing' => 'Spacing', 'shadow' => 'Shadows', 'color' => 'Colours and gradients', 'size' => 'Sizes', 'font' => 'Font sizes and fonts', 'other' => 'Other'];

    public static function defaults(): array
    {
        return [
            'colors' => [
                ['id' => 'primary', 'name' => 'Primary', 'value' => '#F26B2D'],
                ['id' => 'secondary', 'name' => 'Secondary', 'value' => '#0D0D0E'],
                ['id' => 'text', 'name' => 'Text', 'value' => '#1F1F1F'],
                ['id' => 'accent', 'name' => 'Accent', 'value' => '#FFB48A'],
                ['id' => 'background', 'name' => 'Background', 'value' => '#FFFFFF'],
                ['id' => 'muted', 'name' => 'Muted', 'value' => '#6B6B6B'],
            ],
            'fonts' => ['heading' => 'Instrument Serif', 'body' => 'Inter', 'accent' => '', 'google' => true],
            'type' => [
                'h1' => ['font' => 'heading', 'size' => 56, 'weight' => 400, 'line' => 1.1, 'tracking' => -0.01],
                'h2' => ['font' => 'heading', 'size' => 40, 'weight' => 400, 'line' => 1.15, 'tracking' => -0.01],
                'h3' => ['font' => 'heading', 'size' => 30, 'weight' => 400, 'line' => 1.2, 'tracking' => 0],
                'h4' => ['font' => 'body', 'size' => 22, 'weight' => 600, 'line' => 1.3, 'tracking' => 0],
                'h5' => ['font' => 'body', 'size' => 18, 'weight' => 600, 'line' => 1.4, 'tracking' => 0],
                'h6' => ['font' => 'body', 'size' => 15, 'weight' => 600, 'line' => 1.4, 'tracking' => 0.04],
                'body' => ['font' => 'body', 'size' => 17, 'weight' => 400, 'line' => 1.7, 'tracking' => 0],
                'small' => ['font' => 'body', 'size' => 14, 'weight' => 400, 'line' => 1.5, 'tracking' => 0],
                'button' => ['font' => 'body', 'size' => 15, 'weight' => 600, 'line' => 1, 'tracking' => 0],
            ],
            // container = content width (.container adds the gutter outside it); gutter = side padding of .container; bp_* = max-width breakpoints for tablet and mobile.
            'layout' => ['container' => 1200, 'gutter' => 24, 'gutter_mobile' => 16, 'radius' => 12, 'button_radius' => 10, 'section_space' => 80,
                'section_space_mobile' => 56, 'bp_tablet' => 1024, 'bp_mobile' => 640],
            'apply_elements' => true,
            'responsive' => true,
            'admin_match' => false,
            'vars' => [],
            'classes' => [
                ['name' => 'btn', 'css' => "display:inline-flex;align-items:center;gap:.5em;padding:.9em 1.6em;border-radius:var(--radius-button);\nbackground:var(--color-primary);color:#fff;font:var(--type-button);text-decoration:none;transition:filter .2s;"],
                ['name' => 'btn-outline', 'css' => "display:inline-flex;align-items:center;padding:.85em 1.5em;border-radius:var(--radius-button);\nborder:1.5px solid currentColor;color:var(--color-primary);text-decoration:none;"],
                ['name' => 'container', 'css' => self::CONTAINER_CSS],
                ['name' => 'section', 'css' => 'padding-block:var(--section-space);'],
                ['name' => 'eyebrow', 'css' => 'font:600 12px/1 var(--font-body);letter-spacing:.14em;text-transform:uppercase;color:var(--color-primary);'],
            ],
        ];
    }

    public static function get(): array
    {
        $ds = Options::get('design_system');
        $d = self::defaults();
        if (!is_array($ds)) {
            return $d;
        }
        $ds += $d;
        $ds['fonts'] += $d['fonts'];
        // Sites saved before the phone spacing existed: never make sections roomier on phones than on desktop.
        $ds['layout'] += ['section_space_mobile' => min($d['layout']['section_space_mobile'], (int)($ds['layout']['section_space'] ?? $d['layout']['section_space']))];
        $ds['layout'] += $d['layout'];
        foreach ($d['type'] as $k => $v) {
            $ds['type'][$k] = ($ds['type'][$k] ?? []) + $v;
        }
        // A saved .container that is still an earlier built-in rule gets the corrected one; edited rules are left alone.
        foreach ((array)($ds['classes'] ?? []) as $i => $c) {
            if (($c['name'] ?? '') === 'container' && in_array(preg_replace('/\s+/', '', (string)($c['css'] ?? '')), self::LEGACY_CONTAINER_CSS, true)) {
                $ds['classes'][$i]['css'] = self::CONTAINER_CSS;
            }
        }
        return $ds;
    }

    public static function save(array $in): void
    {
        $d = self::defaults();
        $colors = [];
        foreach ((array)($in['colors'] ?? []) as $c) {
            $id = preg_replace('/[^a-z0-9-]/', '', strtolower(str_replace([' ', '_'], '-', (string)($c['id'] ?? $c['name'] ?? ''))));
            $val = trim((string)($c['value'] ?? ''));
            if ($id === '' || !self::validColor($val)) {
                continue;
            }
            $colors[$id] = ['id' => $id, 'name' => mb_substr(strip_tags((string)($c['name'] ?? $id)), 0, 40), 'value' => $val];
            if (isset(self::COLOR_ROLES[$role = (string)($c['role'] ?? '')])) {
                $colors[$id]['role'] = $role;
            }
        }
        $type = [];
        foreach (self::TYPE_KEYS as $k => $_) {
            $t = (array)($in['type'][$k] ?? []);
            $type[$k] = [
                'font' => in_array($t['font'] ?? '', ['heading', 'body'], true) ? $t['font'] : $d['type'][$k]['font'],
                'size' => max(8, min(160, (float)($t['size'] ?? $d['type'][$k]['size']))),
                'weight' => max(100, min(900, (int)($t['weight'] ?? $d['type'][$k]['weight']))),
                'line' => max(0.8, min(3, (float)($t['line'] ?? $d['type'][$k]['line']))),
                'tracking' => max(-0.2, min(0.5, (float)($t['tracking'] ?? $d['type'][$k]['tracking']))),
            ];
        }
        $classes = [];
        foreach ((array)($in['classes'] ?? []) as $c) {
            $name = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($c['name'] ?? ''));
            if ($name === '' || !preg_match('/^[a-zA-Z_-]/', $name)) {
                continue;
            }
            $cls = ['name' => $name, 'css' => self::cleanCss((string)($c['css'] ?? ''))];
            // Never store an earlier built-in .container rule again (it made the content narrower than layout.container).
            if ($name === 'container' && in_array(preg_replace('/\s+/', '', $cls['css']), self::LEGACY_CONTAINER_CSS, true)) {
                $cls['css'] = self::CONTAINER_CSS;
            }
            foreach (['hover', 'tablet', 'mobile'] as $k) {
                if (($x = self::cleanCss((string)($c[$k] ?? ''))) !== '') {
                    $cls[$k] = $x;
                }
            }
            if (isset(self::CLASS_GROUPS[$g = (string)($c['group'] ?? '')])) {
                $cls['group'] = $g;
            }
            $classes[$name] = $cls;
        }
        $vars = [];
        foreach ((array)($in['vars'] ?? []) as $v) {
            $name = trim(preg_replace('/[^a-z0-9-]/', '', strtolower(str_replace([' ', '_'], '-', ltrim((string)($v['name'] ?? ''), '-')))), '-');
            $val = trim(str_replace([';', '{', '}', '<', '>'], '', (string)($v['value'] ?? '')));
            if ($name === '' || $val === '' || str_starts_with($name, 'color-') || isset($vars[$name])) {
                continue;
            }
            $vars[$name] = ['name' => $name, 'value' => mb_substr($val, 0, 300)];
        }
        $font = static fn($f, $def) => self::validFont((string)$f) ? (string)$f : $def;
        $l = (array)($in['layout'] ?? []);
        $px = static fn(string $k, int $min, int $max): int => max($min, min($max, (int)($l[$k] ?? $d['layout'][$k])));
        // Breakpoints: mobile must stay below tablet (tablet wins when they cross).
        $bpTablet = $px('bp_tablet', 320, 2400);
        $bpMobile = min($px('bp_mobile', 320, 2400), max(320, $bpTablet - 1));
        $bpTablet = max($bpTablet, $bpMobile + 1);
        Options::set('design_system', [
            'colors' => array_values($colors),
            'fonts' => ['heading' => $font($in['fonts']['heading'] ?? '', $d['fonts']['heading']), 'body' => $font($in['fonts']['body'] ?? '', $d['fonts']['body']),
                'accent' => $font($in['fonts']['accent'] ?? '', ''), 'google' => !empty($in['fonts']['google'])],
            'type' => $type,
            'layout' => [
                'container' => $px('container', 600, 2400),
                'gutter' => $px('gutter', 0, 120),
                'gutter_mobile' => $px('gutter_mobile', 0, 120),
                'radius' => $px('radius', 0, 60),
                'button_radius' => $px('button_radius', 0, 60),
                'section_space' => $px('section_space', 0, 300),
                'section_space_mobile' => $px('section_space_mobile', 0, 300),
                'bp_tablet' => $bpTablet,
                'bp_mobile' => $bpMobile,
            ],
            'apply_elements' => !empty($in['apply_elements']),
            'responsive' => !empty($in['responsive']),
            'admin_match' => !empty($in['admin_match']),
            'classes' => array_values($classes),
            'vars' => array_values($vars),
        ]);
        PageCache::clear();
    }

    /** The group of a global class: its own group, else guessed from the name (btn… = buttons, card… = cards, …). */
    public static function classGroup(array $c): string
    {
        if (isset(self::CLASS_GROUPS[$g = (string)($c['group'] ?? '')])) {
            return $g;
        }
        $n = strtolower((string)($c['name'] ?? ''));
        return match (true) {
            (bool)preg_match('/^(btn|button|cta)/', $n) => 'buttons',
            (bool)preg_match('/^(eyebrow|lead|kicker|overline|title|heading|h[1-6]$|subtitle|caption|label|quote|prose|small|display|text-(xs|sm|lg|xl))/', $n) => 'text',
            (bool)preg_match('/^(container|section|grid|row|cols?|stack|flow|flex|cluster|wrap|split|hero|band|layout|sidebar|center)/', $n) => 'layout',
            (bool)preg_match('/^(card|box|panel|tile|icon|stat|feature|testimonial|pricing|team|media|badge|pill|tag)/', $n) => 'cards',
            default => 'utilities',
        };
    }

    /** The kind of a custom variable, guessed from its name and value. */
    public static function varKind(array $v): string
    {
        $n = strtolower((string)($v['name'] ?? ''));
        $val = strtolower(trim((string)($v['value'] ?? '')));
        return match (true) {
            (bool)preg_match('/shadow|elevation/', $n) || (bool)preg_match('/^(inset\s+)?-?\d[\w.]*\s+-?\d[\w.]*\s+.*(rgba?|hsla?|#)/', $val) => 'shadow',
            (bool)preg_match('/^(space|spacing|gap|pad|margin|stack|section)/', $n) => 'spacing',
            (bool)preg_match('/^(fs|font|text|type|leading|tracking)/', $n) => 'font',
            (bool)preg_match('/gradient|^(color|colour|bg|brand|tint|shade)/', $n) || (bool)preg_match('/^(#|rgba?\(|hsla?\(|(linear|radial|conic)-gradient|var\(--color)/', $val) => 'color',
            (bool)preg_match('/^(size|width|height|radius|icon|max|min|w-|h-)/', $n) || (bool)preg_match('/^-?[\d.]+(px|rem|em|%|vw|vh|ch)$/', $val) => 'size',
            default => 'other',
        };
    }

    /**
     * Three-way merge for editors that send the whole design system (Appearance › Styles): $base is what the editor
     * loaded, $edited what it sends back, $current what is stored now (an AI agent or another tab may have changed it
     * meanwhile). Only what the editor actually changed is taken from $edited; everything else keeps its current value,
     * so a save never silently reverts classes, colours, variables or layout values it did not touch.
     * Returns [merged, conflicts] where conflicts lists the keys changed both here and elsewhere (the editor wins).
     */
    public static function merge(array $base, array $edited, array $current): array
    {
        $conflicts = [];
        $same = static function (mixed $a, mixed $b) use (&$same): bool {
            if (is_numeric($a) && is_numeric($b)) {
                return (float)$a === (float)$b;
            }
            if (is_array($a) && is_array($b)) {
                $a = array_filter($a, static fn($v) => $v !== '' && $v !== null);
                $b = array_filter($b, static fn($v) => $v !== '' && $v !== null);
                if (array_diff_key($a, $b) || array_diff_key($b, $a)) {
                    return false;
                }
                foreach ($a as $k => $v) {
                    if (!$same($v, $b[$k] ?? null)) {
                        return false;
                    }
                }
                return true;
            }
            if (is_string($a) && is_string($b)) {
                return trim(str_replace("\r", '', $a)) === trim(str_replace("\r", '', $b));
            }
            return $a === $b;
        };
        $out = $current;
        // Maps: take a key from the editor only when the editor changed it.
        foreach (['fonts', 'layout', 'type'] as $sec) {
            foreach ((array)($edited[$sec] ?? []) as $k => $v) {
                $b = $base[$sec][$k] ?? null;
                if (is_array($v) && is_array($b) && is_array($current[$sec][$k] ?? null)) {
                    foreach ($v as $kk => $vv) {
                        if (!$same($vv, $b[$kk] ?? null)) {
                            if (!$same($b[$kk] ?? null, $current[$sec][$k][$kk] ?? null) && !$same($vv, $current[$sec][$k][$kk] ?? null)) {
                                $conflicts[] = "$sec.$k.$kk";
                            }
                            $out[$sec][$k][$kk] = $vv;
                        }
                    }
                } elseif (!$same($v, $b)) {
                    if (!$same($b, $current[$sec][$k] ?? null) && !$same($v, $current[$sec][$k] ?? null)) {
                        $conflicts[] = "$sec.$k";
                    }
                    $out[$sec][$k] = $v;
                }
            }
        }
        foreach (['apply_elements', 'responsive', 'admin_match'] as $k) {
            if (array_key_exists($k, $edited) && !$same((bool)$edited[$k], (bool)($base[$k] ?? false))) {
                $out[$k] = (bool)$edited[$k];
            }
        }
        // Lists keyed by id/name: added, changed and removed items come from the editor, the rest stays as stored now.
        foreach (['colors' => 'id', 'classes' => 'name', 'vars' => 'name'] as $sec => $key) {
            $index = static function (mixed $list) use ($key): array {
                $o = [];
                foreach ((array)$list as $row) {
                    if (is_array($row) && isset($row[$key]) && (string)$row[$key] !== '') {
                        $o[(string)$row[$key]] = $row;
                    }
                }
                return $o;
            };
            $b = $index($base[$sec] ?? []);
            $e = $index($edited[$sec] ?? []);
            $c = $index($current[$sec] ?? []);
            $res = [];
            foreach ($e as $k => $row) {
                if (isset($b[$k]) && $same($row, $b[$k])) {
                    if (isset($c[$k])) {
                        $res[$k] = $c[$k]; // untouched here: keep the stored (maybe newer) version
                    }
                    continue; // untouched here and deleted elsewhere: stays deleted
                }
                if (isset($c[$k], $b[$k]) && !$same($b[$k], $c[$k]) && !$same($row, $c[$k])) {
                    $conflicts[] = "$sec.$k";
                }
                $res[$k] = $row;
            }
            foreach ($c as $k => $row) {
                if (!isset($res[$k]) && !isset($b[$k])) {
                    $res[$k] = $row; // added elsewhere after the editor loaded
                }
            }
            $out[$sec] = array_values($res);
        }
        return [$out, $conflicts];
    }

    public static function validColor(string $v): bool
    {
        return (bool)preg_match('/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|hsla?\([\d\s.,%deg]+\)|transparent|currentColor)$/i', $v);
    }

    public static function validFont(string $f): bool
    {
        return $f !== '' && (bool)preg_match('/^[A-Za-z0-9 \-]{2,60}$/', $f);
    }

    /** Declarations only, no braces, no tags, no imports. */
    public static function cleanCss(string $css): string
    {
        $css = str_replace(["\r", '<', '>', '{', '}', '@import', 'expression(', 'javascript:'], ['', '', '', '', '', '', '', ''], $css);
        return trim(mb_substr($css, 0, 4000));
    }

    private static function family(string $f): string
    {
        if (($own = Fonts::stack($f)) !== null) {
            return $own; // self-hosted family
        }
        if (isset(self::SYSTEM_FONTS[$f])) {
            return match ($f) {
                'Georgia' => 'Georgia, "Times New Roman", serif',
                'ui-monospace' => 'ui-monospace, SFMono-Regular, Menlo, monospace',
                default => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
            };
        }
        $serif = preg_match('/serif|garamond|baskerville|playfair|lora|merriweather|fraunces/i', $f) && !preg_match('/sans/i', $f);
        return '"' . $f . '", ' . ($serif ? 'Georgia, serif' : 'system-ui, -apple-system, "Segoe UI", sans-serif');
    }

    /**
     * Font families the active theme defines itself with @font-face (its own CSS files): [lowercase name => "file.css"].
     * Read in the dashboard only (design system audit), kept in the cache folder until a theme file changes.
     */
    public static function themeFontFamilies(): array
    {
        $dir = Theme::path();
        $files = [];
        if (is_dir($dir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (count($files) >= 300) {
                    break;
                }
                if ($f->isFile() && strtolower($f->getExtension()) === 'css' && $f->getSize() < 3_000_000) {
                    $files[$f->getPathname()] = $f->getMTime();
                }
            }
        }
        ksort($files);
        $sig = md5(Theme::active() . json_encode($files));
        $cache = SLATE_CACHE . '/theme-fonts.json';
        $c = is_file($cache) ? json_decode((string)file_get_contents($cache), true) : null;
        if (is_array($c) && ($c['sig'] ?? '') === $sig) {
            return (array)$c['families'];
        }
        $out = [];
        foreach (array_keys($files) as $path) {
            if (preg_match_all('/@font-face\s*\{[^}]*?font-family\s*:\s*([\'"]?)([^;\'"}]+)\1/i', (string)file_get_contents($path), $m)) {
                foreach ($m[2] as $name) {
                    $out[strtolower(trim($name))] ??= ltrim(substr($path, strlen($dir)), '/');
                }
            }
        }
        @mkdir(SLATE_CACHE, 0755, true);
        @file_put_contents($cache, json_encode(['sig' => $sig, 'families' => $out]));
        return $out;
    }

    /** Google Fonts stylesheet URL for the chosen families. */
    public static function fontsUrl(?array $ds = null): ?string
    {
        $ds ??= self::get();
        if (empty($ds['fonts']['google'])) {
            return null;
        }
        $fams = [];
        foreach (array_unique(array_filter([$ds['fonts']['heading'], $ds['fonts']['body'], $ds['fonts']['accent'] ?? ''])) as $f) {
            if (!isset(self::SYSTEM_FONTS[$f]) && !Fonts::get($f)) {
                $fams[] = 'family=' . str_replace(' ', '+', $f)
                    . (in_array($f, self::SINGLE_WEIGHT_FONTS, true) ? ':ital@0;1' : ':ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,700;1,800');
            }
        }
        return $fams ? 'https://fonts.googleapis.com/css2?' . implode('&', $fams) . '&display=swap' : null;
    }

    public static function css(?array $ds = null): string
    {
        $ds ??= self::get();
        $v = [];
        foreach ($ds['colors'] as $c) {
            $v[] = '--color-' . $c['id'] . ':' . $c['value'];
            // Elementor aliases: imported layouts follow the Slate palette.
            $v[] = '--e-global-color-' . $c['id'] . ':' . $c['value'];
        }
        $v[] = '--font-heading:' . self::family($ds['fonts']['heading']);
        $v[] = '--font-body:' . self::family($ds['fonts']['body']);
        // Before the custom vars, so a saved variable named font-accent still wins.
        $v[] = '--font-accent:' . (($ds['fonts']['accent'] ?? '') !== '' ? self::family($ds['fonts']['accent']) : 'var(--font-heading)');
        foreach (['primary' => 'heading', 'secondary' => 'heading', 'text' => 'body', 'accent' => 'body'] as $el => $f) {
            $v[] = '--e-global-typography-' . $el . '-font-family:' . self::family($ds['fonts'][$f]);
        }
        foreach ($ds['type'] as $k => $t) {
            $fam = $t['font'] === 'heading' ? 'var(--font-heading)' : 'var(--font-body)';
            $v[] = "--fs-$k:" . self::fluid((float)$t['size'], (bool)$ds['responsive']);
            $v[] = "--type-$k:{$t['weight']} var(--fs-$k)/{$t['line']} $fam";
        }
        $l = $ds['layout'];
        $v[] = '--container:' . $l['container'] . 'px';
        $v[] = '--gutter:' . $l['gutter'] . 'px';
        $v[] = '--gutter-mobile:' . $l['gutter_mobile'] . 'px';
        $v[] = '--radius:' . $l['radius'] . 'px';
        $v[] = '--radius-button:' . $l['button_radius'] . 'px';
        $v[] = '--section-space:' . $l['section_space'] . 'px';
        $v[] = '--section-space-mobile:' . $l['section_space_mobile'] . 'px';
        // For reference in JS/calc(); media queries cannot read variables, so the @media rules below use the numbers.
        $v[] = '--bp-tablet:' . $l['bp_tablet'] . 'px';
        $v[] = '--bp-mobile:' . $l['bp_mobile'] . 'px';
        $v[] = '--accent:var(--color-primary)';
        foreach ($ds['vars'] ?? [] as $cv) {
            $v[] = '--' . $cv['name'] . ':' . $cv['value'];
        }
        $css = ':root{' . implode(';', $v) . '}';
        $tablet = '@media (max-width:' . (int)$l['bp_tablet'] . 'px){';
        $mobile = '@media (max-width:' . (int)$l['bp_mobile'] . 'px){';
        $css .= $mobile . ':root{--gutter:var(--gutter-mobile);--section-space:var(--section-space-mobile)}}';
        if ($ds['apply_elements']) {
            // 'where': zero specificity, so a designed page's own rules for these elements always win.
            $sel = $ds['apply_elements'] === 'where' ? static fn(string $s): string => ":where($s)" : static fn(string $s): string => $s;
            $css .= $sel('body') . '{font:var(--type-body);color:var(--color-text);letter-spacing:' . $ds['type']['body']['tracking'] . 'em}';
            foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $h) {
                $css .= $sel("$h,.$h") . "{font:var(--type-$h);letter-spacing:{$ds['type'][$h]['tracking']}em}";
            }
            $css .= $sel('small,.small') . '{font:var(--type-small)}';
        }
        foreach ($ds['colors'] as $c) {
            $id = $c['id'];
            $css .= ".text-$id{color:var(--color-$id)!important}.bg-$id{background-color:var(--color-$id)!important}";
        }
        $resp = ['tablet' => '', 'mobile' => ''];
        foreach ($ds['classes'] as $c) {
            if ($c['css'] !== '') {
                $css .= '.' . $c['name'] . '{' . str_replace("\n", '', $c['css']) . '}';
            }
            if (($c['hover'] ?? '') !== '') {
                $css .= '.' . $c['name'] . ':hover{' . str_replace("\n", '', $c['hover']) . '}';
            }
            foreach ($resp as $k => $_) {
                if (($c[$k] ?? '') !== '') {
                    $resp[$k] .= '.' . $c['name'] . '{' . str_replace("\n", '', $c[$k]) . '}';
                }
            }
        }
        // Tablet first, then mobile, so the smaller screen wins where both apply.
        if ($resp['tablet'] !== '') {
            $css .= $tablet . $resp['tablet'] . '}';
        }
        if ($resp['mobile'] !== '') {
            $css .= $mobile . $resp['mobile'] . '}';
        }
        return Hooks::filter('design_system_css', $css, $ds);
    }

    private static function fluid(float $px, bool $responsive): string
    {
        if (!$responsive || $px <= 20) {
            return $px . 'px';
        }
        $min = round(max(16, $px * 0.62), 1);
        $vw = round($px / 14.4, 2);
        return "clamp({$min}px, {$vw}vw, {$px}px)";
    }

    public static function head(): string
    {
        $ds = self::get();
        $out = '';
        if ($url = self::fontsUrl($ds)) {
            $out .= '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
                . '<link rel="stylesheet" href="' . e($url) . '">';
        }
        return $out . Fonts::head($ds) . '<style id="ds-vars">' . self::css($ds) . '</style>';
    }

    /** Brand palette for the admin (when "match website" is on): primary + generated shades. */
    /**
     * Designed pages written by AI (write_page over MCP, Goraiya) are told to use the design-system variables and classes.
     * When such a page (keeping its own design) uses var(--…), it gets the variables, fonts and global classes, and (when the
     * site applies them) the element styles for body, h1-h6 and small at zero specificity, so a heading looks the same as in
     * templates while any rule of the page's own CSS still wins. Imported pages are left untouched.
     */
    public static function designedPageHead(?array $post): string
    {
        $d = $post ? HtmlPages::data($post) : null;
        if (!$d || ($d['source'] ?? '') !== 'ai' || ($d['design'] ?? 'keep') === 'site'
            || !str_contains((string)($d['head'] ?? '') . (string)($d['body'] ?? ''), 'var(--')) {
            return '';
        }
        $ds = self::get();
        $out = '';
        if ($url = self::fontsUrl($ds)) {
            $out .= '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
                . '<link rel="stylesheet" href="' . e($url) . '">';
        }
        // Element styles (body, h1-h6, small) when the site applies them, at zero specificity: the page's own CSS still wins.
        return $out . Fonts::head($ds) . '<style id="ds-vars">' . self::css(['apply_elements' => !empty($ds['apply_elements']) ? 'where' : false] + $ds) . '</style>';
    }

    public static function adminCss(): string
    {
        $ds = self::get();
        if (empty($ds['admin_match'])) {
            return '';
        }
        $primary = '';
        foreach ($ds['colors'] as $c) {
            if ($c['id'] === 'primary' && preg_match('/^#[0-9a-f]{6}$/i', $c['value'])) {
                $primary = $c['value'];
            }
        }
        $css = ':root{';
        if ($primary) {
            foreach (['50' => 0.94, '100' => 0.86, '200' => 0.7, '300' => 0.5, '400' => 0.25] as $k => $t) {
                $css .= "--o-$k:" . self::mix($primary, '#ffffff', $t) . ';';
            }
            $css .= '--o-500:' . $primary . ';';
            foreach (['600' => 0.15, '700' => 0.3, '800' => 0.45, '900' => 0.62] as $k => $t) {
                $css .= "--o-$k:" . self::mix($primary, '#000000', $t) . ';';
            }
        }
        $heading = self::family($ds['fonts']['heading']);
        $css .= '--heading:' . $heading . ';--serif:' . $heading . ';--font:' . self::family($ds['fonts']['body'])
            . (in_array($ds['fonts']['heading'], self::SINGLE_WEIGHT_FONTS, true) ? ';--hw:400' : '') . '}';
        $out = Fonts::head($ds) . '<style id="slate-admin-brand">' . $css . '</style>';
        if ($url = self::fontsUrl($ds)) {
            $out = '<link rel="stylesheet" href="' . e($url) . '">' . $out;
        }
        return $out;
    }

    private static function mix(string $a, string $b, float $t): string
    {
        $ca = sscanf($a, '#%02x%02x%02x');
        $cb = sscanf($b, '#%02x%02x%02x');
        return sprintf('#%02x%02x%02x', ...array_map(static fn($i) => (int)round($ca[$i] + ($cb[$i] - $ca[$i]) * $t), [0, 1, 2]));
    }

    /** Import Elementor kit globals (colours + fonts) into the design system. */
    public static function fromElementorCss(string $css): array
    {
        $ds = self::get();
        if (preg_match_all('/--e-global-color-([a-z0-9]+)\s*:\s*([^;}]+)/i', $css, $m, PREG_SET_ORDER)) {
            $names = ['primary' => 'Primary', 'secondary' => 'Secondary', 'text' => 'Text', 'accent' => 'Accent'];
            $byId = [];
            foreach ($ds['colors'] as $c) {
                $byId[$c['id']] = $c;
            }
            foreach ($m as $x) {
                $id = strtolower($x[1]);
                $val = trim($x[2]);
                if (self::validColor($val)) {
                    $byId[$id] = ['id' => $id, 'name' => $names[$id] ?? ($byId[$id]['name'] ?? 'Color ' . $id), 'value' => $val];
                }
            }
            $ds['colors'] = array_values($byId);
        }
        $font = static function (string $key) use ($css): ?string {
            return preg_match('/--e-global-typography-' . $key . '-font-family\s*:\s*["\']?([^"\';,}]+)/i', $css, $m) ? trim($m[1]) : null;
        };
        if ($f = $font('primary')) {
            $ds['fonts']['heading'] = $f;
        }
        if ($f = $font('text')) {
            $ds['fonts']['body'] = $f;
        }
        foreach (['primary' => 'h2', 'text' => 'body'] as $k => $t) {
            if (preg_match('/--e-global-typography-' . $k . '-font-size\s*:\s*([\d.]+)px/i', $css, $mm)) {
                $ds['type'][$t]['size'] = (float)$mm[1];
            }
            if (preg_match('/--e-global-typography-' . $k . '-font-weight\s*:\s*(\d+)/i', $css, $mm)) {
                $ds['type'][$t]['weight'] = (int)$mm[1];
            }
        }
        // Mirrored Elementor sites already style their elements; don't double-apply.
        $ds['apply_elements'] = false;
        return $ds;
    }
}
