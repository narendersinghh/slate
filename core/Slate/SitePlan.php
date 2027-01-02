<?php
declare(strict_types=1);

namespace Slate;

/**
 * Site plan and design-system audit.
 *
 * Before an AI agent (or a person) builds pages, the site is planned: the design system (colour palette with roles, type
 * scale, spacing and section rhythm, radius and shadows, container and breakpoints, a set of global classes), then the
 * content model, templates, reusable sections and pages. The agreed plan is stored in the option "site_plan" so later
 * sessions read it instead of starting over (MCP tools plan_site / save_site_plan, McpPlan.php).
 *
 * audit() checks the design system and the designed pages/templates for things that make a site inconsistent:
 * colours without roles, missing type keys, a broken type scale, low contrast, duplicate or near-duplicate classes,
 * hard-coded colours and fonts instead of variables, page-level CSS that should be a global class, and a .container rule
 * that no longer follows the Content width setting. It never changes anything.
 */
final class SitePlan
{
    public const OPTION = 'site_plan';
    /** Largest stored plan (JSON bytes). */
    public const MAX_BYTES = 200_000;

    /** The build order. Every step can carry a status in plan.steps. */
    public const STEPS = [
        'plan' => 'Plan: brief, audience, sitemap, sections per page, and the design system on paper',
        'design_system' => 'Design system: colours with roles, type scale (h1-h6, body, small, button), spacing and section rhythm, radius and shadows, container and breakpoints, global classes',
        'content_model' => 'Content model: post types, custom fields, taxonomies',
        'templates' => 'Templates and reusable parts: single/archive templates, reusable sections or components, popups (when the site has them)',
        'pages' => 'Pages, built from the global classes and variables (page CSS only for one-off layout)',
        'launch' => 'Menus, SEO, redirects, forms, review on phone, tablet and desktop',
    ];
    public const STEP_STATES = ['todo', 'doing', 'done', 'skipped'];

    /** Top-level sections of a stored plan. */
    public const SECTIONS = [
        'brief' => 'What the site is for, in a few sentences.',
        'audience' => 'Who visits and what they need.',
        'goals' => 'What visitors should do (call, book, buy, sign up).',
        'design_system' => 'palette (role, color id, value, usage), type_scale (base, ratio, sizes, responsive notes), spacing, radius_shadows, container_breakpoints, classes (name, group, purpose), variables.',
        'content_model' => 'post_types (slug, purpose, fields), taxonomies.',
        'templates' => 'Templates to make (kind, target, sections).',
        'components' => 'Reusable sections/components and popups (name, purpose, where used).',
        'pages' => 'Sitemap: pages (title, slug, purpose, sections in order, classes they use).',
        'navigation' => 'Menus and their items.',
        'seo' => 'Title templates, schema types, redirects.',
        'notes' => 'Decisions and open questions.',
        'steps' => 'Progress per step: {"design_system": "done", "pages": "doing"} (todo, doing, done, skipped).',
    ];

    /** Recommended global classes by group: name => purpose. */
    public const RECOMMENDED_CLASSES = [
        'buttons' => ['btn' => 'Main call to action (primary colour)', 'btn-outline' => 'Secondary action (outlined)', 'btn-light' => 'Button on dark or coloured sections'],
        'text' => ['eyebrow' => 'Small label above a heading', 'lead' => 'Larger intro paragraph under a heading'],
        'layout' => ['container' => 'Content width with side padding (built in)', 'section' => 'Vertical section rhythm (built in)',
            'section-alt' => 'Section on the surface colour', 'section-dark' => 'Section on a dark colour with light text',
            'grid-2' => 'Two columns, one on phones', 'grid-3' => 'Three columns, two on tablets, one on phones', 'stack' => 'Vertical spacing between children'],
        'cards' => ['card' => 'Box with padding, radius and shadow or border', 'icon-box' => 'Icon + title + text', 'stat' => 'Big number with a label'],
        'utilities' => ['text-center' => 'Centred text', 'badge' => 'Small pill label'],
    ];

    /** Ready-made rules for the recommended classes that are not built in (Styles screen "Add from library", plan_site). */
    public const STARTER_CLASSES = [
        'btn-light' => ['group' => 'buttons', 'css' => 'display:inline-flex;align-items:center;gap:.5em;padding:.9em 1.6em;border-radius:var(--radius-button);background:var(--color-background);color:var(--color-text);font:var(--type-button);text-decoration:none;', 'hover' => 'filter:brightness(.95);'],
        'lead' => ['group' => 'text', 'css' => 'font-size:calc(var(--fs-body) * 1.2);line-height:1.6;color:var(--color-muted, currentColor);max-width:60ch;'],
        'section-alt' => ['group' => 'layout', 'css' => 'padding-block:var(--section-space);background:color-mix(in srgb, var(--color-primary) 6%, var(--color-background, transparent));'],
        'section-dark' => ['group' => 'layout', 'css' => 'padding-block:var(--section-space);background:var(--color-secondary);color:var(--color-background);'],
        'grid-2' => ['group' => 'layout', 'css' => 'display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:var(--space-m, 24px);', 'mobile' => 'grid-template-columns:1fr;'],
        'grid-3' => ['group' => 'layout', 'css' => 'display:grid;grid-template-columns:repeat(3, minmax(0, 1fr));gap:var(--space-m, 24px);', 'tablet' => 'grid-template-columns:repeat(2, minmax(0, 1fr));', 'mobile' => 'grid-template-columns:1fr;'],
        'stack' => ['group' => 'layout', 'css' => 'display:flex;flex-direction:column;gap:var(--space-s, 16px);'],
        'card' => ['group' => 'cards', 'css' => 'padding:var(--space-m, 24px);border-radius:var(--radius);background:var(--color-background);box-shadow:var(--shadow-card, 0 10px 30px rgba(0, 0, 0, .08));transition:transform .2s;', 'hover' => 'transform:translateY(-2px);'],
        'icon-box' => ['group' => 'cards', 'css' => 'display:flex;flex-direction:column;align-items:flex-start;gap:12px;'],
        'stat' => ['group' => 'cards', 'css' => 'display:flex;flex-direction:column;gap:4px;font:var(--type-h2);color:var(--color-primary);'],
        'text-center' => ['group' => 'utilities', 'css' => 'text-align:center;'],
        'badge' => ['group' => 'utilities', 'css' => 'display:inline-block;padding:.25em .75em;border-radius:999px;font:var(--type-small);background:color-mix(in srgb, var(--color-primary) 12%, transparent);color:var(--color-primary);'],
    ];

    // ------------------------------------------------------------------ stored plan

    public static function get(): ?array
    {
        // Stored with autoload = 0 (not needed on page views): Options only reads such options when registered as lazy.
        Options::lazy(self::OPTION);
        $p = Options::get(self::OPTION);
        return is_array($p) && $p ? $p : null;
    }

    /**
     * Save (merge) a plan. Sections sent replace the stored ones; with $replace the whole plan is replaced (an empty plan deletes it).
     * Returns [plan, warnings]. Throws \InvalidArgumentException when the plan is too large.
     */
    public static function save(array $in, bool $replace = false, string $by = ''): array
    {
        $warnings = [];
        if ($replace && !$in) {
            Options::delete(self::OPTION); // replace with nothing: forget the plan
            return [null, []];
        }
        $plan = $replace ? [] : (self::get() ?? []);
        unset($plan['updated_at'], $plan['updated_by']);
        foreach ($in as $key => $value) {
            $key = (string)$key;
            if (!isset(self::SECTIONS[$key])) {
                $warnings[] = "Unknown plan section “{$key}” skipped. Sections: " . implode(', ', array_keys(self::SECTIONS)) . '.';
                continue;
            }
            if ($value === null) {
                unset($plan[$key]);
                continue;
            }
            if ($key === 'steps') {
                $steps = (array)($plan['steps'] ?? []);
                foreach ((array)$value as $step => $state) {
                    if (!isset(self::STEPS[$step]) || !in_array($state, self::STEP_STATES, true)) {
                        $warnings[] = "Step “{$step}”: use one of " . implode(', ', array_keys(self::STEPS)) . ' with ' . implode('/', self::STEP_STATES) . '.';
                        continue;
                    }
                    $steps[$step] = $state;
                }
                $plan['steps'] = $steps;
                continue;
            }
            $plan[$key] = self::clean($value);
        }
        $plan['updated_at'] = gmdate('c');
        if ($by !== '') {
            $plan['updated_by'] = mb_substr(strip_tags($by), 0, 80);
        }
        if (strlen((string)json_encode($plan)) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('The plan is too large (max ' . (self::MAX_BYTES / 1000) . ' KB). Keep it to decisions and lists, not page copy.');
        }
        Options::set(self::OPTION, $plan, false);
        return [$plan, $warnings];
    }

    /** Plain data only: strings without tags (max 4000 chars), numbers, booleans; at most 5 levels and 200 entries per list. */
    private static function clean(mixed $v, int $depth = 0): mixed
    {
        if (is_string($v)) {
            return mb_substr(trim(strip_tags($v)), 0, 4000);
        }
        if (is_int($v) || is_float($v) || is_bool($v) || $v === null) {
            return $v;
        }
        if (!is_array($v) || $depth >= 5) {
            return null;
        }
        $out = [];
        $list = array_is_list($v);
        foreach (array_slice($v, 0, 200, true) as $k => $x) {
            $x = self::clean($x, $depth + 1);
            if ($list) {
                $out[] = $x;
            } else {
                $k = mb_substr(preg_replace('/[^A-Za-z0-9_ .-]/', '', (string)$k), 0, 60);
                if ($k !== '') {
                    $out[$k] = $x;
                }
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ helpers shared with the Styles screen

    /** h1-h6 and small from a base size and a ratio (h6 = base … h1 = base × ratio⁵, small = base ÷ ratio). */
    public static function typeScale(float $base, float $ratio): array
    {
        $base = max(12, min(24, $base));
        $ratio = max(1.05, min(1.8, $ratio));
        $out = [];
        foreach (['h6' => 0, 'h5' => 1, 'h4' => 2, 'h3' => 3, 'h2' => 4, 'h1' => 5] as $k => $n) {
            $out[$k] = round($base * $ratio ** $n);
        }
        $out['body'] = $base;
        $out['small'] = round($base / $ratio, 1);
        return array_reverse($out, true);
    }

    /** Font size in px at a screen width, the way DesignSystem::css() makes it fluid. */
    public static function sizeAt(float $px, int $width, bool $responsive): float
    {
        if (!$responsive || $px <= 20) {
            return $px;
        }
        $min = round(max(16, $px * 0.62), 1);
        return round(max($min, min($px, $width * ($px / 14.4) / 100)), 1);
    }

    /** The role of a colour: its explicit role, else its id when that is a role name. */
    public static function colorRole(array $c): string
    {
        $r = (string)($c['role'] ?? '');
        if ($r !== '' && isset(DesignSystem::COLOR_ROLES[$r])) {
            return $r;
        }
        return isset(DesignSystem::COLOR_ROLES[$c['id'] ?? '']) ? (string)$c['id'] : '';
    }

    /** [r, g, b] of a hex or rgb() colour, null for anything else. */
    public static function rgb(string $v): ?array
    {
        $v = strtolower(trim($v));
        if (preg_match('/^#([0-9a-f]{3,4})$/', $v, $m)) {
            return [hexdec($m[1][0] . $m[1][0]), hexdec($m[1][1] . $m[1][1]), hexdec($m[1][2] . $m[1][2])];
        }
        if (preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/', $v, $m)) {
            return [hexdec(substr($m[1], 0, 2)), hexdec(substr($m[1], 2, 2)), hexdec(substr($m[1], 4, 2))];
        }
        if (preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/', $v, $m)) {
            return [(int)$m[1], (int)$m[2], (int)$m[3]];
        }
        if ($v === 'white') {
            return [255, 255, 255];
        }
        if ($v === 'black') {
            return [0, 0, 0];
        }
        return null;
    }

    /** WCAG contrast ratio of two colours (null when one cannot be read). */
    public static function contrast(string $a, string $b): ?float
    {
        $ca = self::rgb($a);
        $cb = self::rgb($b);
        if (!$ca || !$cb) {
            return null;
        }
        $lum = static function (array $c): float {
            $l = array_map(static function ($x) {
                $x /= 255;
                return $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4;
            }, $c);
            return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
        };
        [$hi, $lo] = [max($lum($ca), $lum($cb)), min($lum($ca), $lum($cb))];
        return round(($hi + 0.05) / ($lo + 0.05), 2);
    }

    /** "padding:1px;color:red" → ['padding' => '1px', 'color' => 'red'] (lower-case properties, trimmed values). */
    public static function declarations(string $css): array
    {
        $out = [];
        foreach (explode(';', str_replace("\n", ';', $css)) as $d) {
            if (!str_contains($d, ':')) {
                continue;
            }
            [$p, $v] = array_map('trim', explode(':', $d, 2));
            if ($p !== '' && $v !== '') {
                $out[strtolower($p)] = preg_replace('/\s+/', ' ', $v);
            }
        }
        return $out;
    }

    private static function normHex(string $v): string
    {
        $v = strtolower(trim($v));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $v, $m)) {
            return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        return $v;
    }

    /** Colour literals (hex, rgb[a], hsl[a]) in a piece of CSS. */
    private static function colorLiterals(string $css): array
    {
        preg_match_all('/#[0-9a-fA-F]{3,8}\b|\b(?:rgba?|hsla?)\([^)]*\)/', $css, $m);
        return $m[0];
    }

    // ------------------------------------------------------------------ audit

    /**
     * Check the design system (and, with $pages, the designed pages and templates) for inconsistencies.
     * $canRead filters the content items that may be looked at (MCP passes its own permission check).
     */
    public static function audit(bool $pages = true, ?callable $canRead = null): array
    {
        $raw = Options::get('design_system');
        $ds = DesignSystem::get();
        $issues = [];
        $add = static function (string $sev, string $area, string $msg, string $fix = '', array $details = []) use (&$issues): void {
            $issues[] = array_filter(['severity' => $sev, 'area' => $area, 'message' => $msg, 'fix' => $fix ?: null, 'details' => $details ?: null], static fn($v) => $v !== null);
        };
        if (!is_array($raw)) {
            $add('warning', 'design system', 'The design system still has Slate\'s defaults: nothing has been planned or saved yet.',
                'Plan it (plan_site), then save colours with roles, fonts, the type scale, layout and classes (update_design_system or Appearance › Styles).');
        }

        // ---- colours
        $palette = [];
        $byRole = [];
        foreach ($ds['colors'] as $c) {
            $palette[self::normHex((string)$c['value'])][] = $c['id'];
            if ($role = self::colorRole($c)) {
                $byRole[$role][] = $c;
            }
        }
        foreach (['primary', 'text', 'background'] as $role) {
            if (empty($byRole[$role])) {
                $add('warning', 'colours', "No colour has the role “{$role}” (" . DesignSystem::COLOR_ROLES[$role] . ').',
                    "Add or tag one: update_design_system colors [{\"id\": \"{$role}\", \"role\": \"{$role}\", \"value\": \"#…\"}].");
            }
        }
        $missingRec = array_values(array_filter(['secondary', 'accent', 'muted', 'surface', 'border'], static fn($r) => empty($byRole[$r])));
        if ($missingRec) {
            $add('suggestion', 'colours', 'Colour roles not defined yet: ' . implode(', ', $missingRec) . '.', 'A full palette usually has them; give each a role.',
                array_map(static fn($r) => $r . ': ' . DesignSystem::COLOR_ROLES[$r], $missingRec));
        }
        $noRole = array_values(array_map(static fn($c) => $c['id'], array_filter($ds['colors'], static fn($c) => self::colorRole($c) === '')));
        if ($noRole) {
            $add('suggestion', 'colours', 'Colours without a role: ' . implode(', ', $noRole) . '.', 'Set colors[].role (e.g. "accent", "surface") so pages and agents know what each colour is for.');
        }
        foreach ($palette as $value => $ids) {
            if (count($ids) > 1) {
                $add('warning', 'colours', 'Colours ' . implode(' and ', $ids) . " have the same value ($value).", 'Keep one and use its variable everywhere, or give them different values.');
            }
        }
        $first = static fn(string $role): ?string => isset($byRole[$role]) ? (string)$byRole[$role][0]['value'] : null;
        $bg = $first('background') ?? '#ffffff';
        if (($tx = $first('text')) && ($r = self::contrast($tx, $bg)) !== null && $r < 4.5) {
            $add('error', 'colours', "Body text on the background has a contrast of $r:1 (needs at least 4.5:1).", 'Darken the text colour or lighten the background.');
        }
        if (($mu = $first('muted')) && ($r = self::contrast($mu, $bg)) !== null && $r < 4.5) {
            $add('warning', 'colours', "Muted text on the background has a contrast of $r:1 (4.5:1 is needed for small text).", 'Darken the muted colour.');
        }
        if (($pr = $first('primary')) && ($r = self::contrast('#ffffff', $pr)) !== null && $r < 3) {
            $add('warning', 'colours', "White text on the primary colour (buttons) has a contrast of $r:1 (at least 3:1, better 4.5:1).",
                'Darken the primary colour or give .btn a dark text colour.');
        }

        // ---- fonts loaded twice: from Google and from the theme's own @font-face files
        if (!empty($ds['fonts']['google'])) {
            $local = DesignSystem::themeFontFamilies();
            foreach (array_unique(array_filter([$ds['fonts']['heading'], $ds['fonts']['body'], $ds['fonts']['accent'] ?? ''])) as $f) {
                if (!isset(DesignSystem::SYSTEM_FONTS[$f]) && !Fonts::get($f) && isset($local[strtolower($f)])) {
                    $add('warning', 'fonts', "“{$f}” is loaded from Google Fonts and is also defined in the theme ({$local[strtolower($f)]}): visitors download it twice.",
                        'Turn off Google Fonts in Appearance › Styles when every page loads the theme\'s styles, or add the theme\'s files under Appearance › Fonts (the family is then never asked from Google).');
                }
            }
        }

        // ---- type
        foreach (DesignSystem::TYPE_KEYS as $k => $label) {
            if (is_array($raw) && !isset($raw['type'][$k])) {
                $add('warning', 'type', "No size saved for $label (type.$k); the default is used.", "Set type.$k (size, weight, line, font) with update_design_system or in Appearance › Styles › Typography.");
            }
        }
        $t = $ds['type'];
        $prev = null;
        foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $h) {
            if ($prev && (float)$t[$h]['size'] >= (float)$t[$prev]['size']) {
                $add('warning', 'type', "$h ({$t[$h]['size']}px) is not smaller than $prev ({$t[$prev]['size']}px): the headings do not form a scale.",
                    'Use a scale: base size × ratio (plan_site suggests one; Appearance › Styles › Typography › Generate scale).');
            } elseif ($prev && (float)$t[$prev]['size'] / max(1, (float)$t[$h]['size']) < 1.05) {
                $add('suggestion', 'type', "$prev and $h are almost the same size ({$t[$prev]['size']} / {$t[$h]['size']}px).", 'Spread the scale so each level is visibly different.');
            }
            $prev = $h;
        }
        if ((float)$t['body']['size'] < 15) {
            $add('warning', 'type', "Body text is {$t['body']['size']}px; 16-18px reads better on screens.", 'Raise type.body.size.');
        }
        if ((float)$t['small']['size'] >= (float)$t['body']['size']) {
            $add('warning', 'type', 'Small text is not smaller than body text.', 'Set type.small.size below type.body.size.');
        }
        if ((float)$t['body']['line'] < 1.4) {
            $add('warning', 'type', "Body line height is {$t['body']['line']}; 1.5-1.8 is easier to read.", 'Raise type.body.line.');
        }
        foreach (['h1', 'h2'] as $h) {
            if ((float)$t[$h]['line'] > 1.4) {
                $add('suggestion', 'type', "$h has a line height of {$t[$h]['line']}; large headings look tighter at 1.05-1.25.", "Lower type.$h.line.");
            }
        }
        if (empty($ds['responsive']) && (float)$t['h1']['size'] > 40) {
            $add('suggestion', 'type', 'Fluid sizes are off: a ' . $t['h1']['size'] . 'px h1 stays that size on phones.', 'Turn on responsive (fluid sizes) or give heading classes mobile sizes.');
        }

        // ---- classes
        $classes = [];
        foreach ($ds['classes'] as $c) {
            $classes[$c['name']] = $c;
        }
        if (!isset($classes['container'])) {
            $add('error', 'layout', 'There is no .container class: pages have no content width.', 'Add it back with the built-in rule: ' . DesignSystem::CONTAINER_CSS);
        } else {
            $cur = preg_replace('/\s+/', '', (string)$classes['container']['css']);
            if (!str_contains($cur, 'var(--container)')) {
                $add('warning', 'layout', '.container does not use var(--container): the Content width setting has no effect.', 'Use the built-in rule: ' . DesignSystem::CONTAINER_CSS);
            } elseif (!str_contains($cur, 'var(--gutter)')) {
                $add('warning', 'layout', '.container does not use var(--gutter): side padding does not follow the Side padding setting (or switch on phones).', 'Use the built-in rule: ' . DesignSystem::CONTAINER_CSS);
            } elseif ($cur !== preg_replace('/\s+/', '', DesignSystem::CONTAINER_CSS)) {
                $add('suggestion', 'layout', '.container is customised (not the built-in rule).', 'Fine when intended; the built-in rule is ' . DesignSystem::CONTAINER_CSS);
            }
        }
        $missing = [];
        foreach (self::RECOMMENDED_CLASSES as $group => $list) {
            foreach ($list as $name => $purpose) {
                if (!self::hasClassLike($classes, $name)) {
                    $missing[] = ".$name ($group): $purpose";
                }
            }
        }
        if ($missing) {
            $add('suggestion', 'classes', count($missing) . ' common global classes are missing.', 'Add the ones the design needs, so pages reuse them instead of one-off CSS.', $missing);
        }
        $seen = [];
        $decls = [];
        foreach ($classes as $name => $c) {
            $all = (string)$c['css'] . (string)($c['hover'] ?? '') . (string)($c['tablet'] ?? '') . (string)($c['mobile'] ?? '');
            if (trim($all) === '') {
                $add('suggestion', 'classes', ".$name has no styles.", 'Give it declarations or remove it (remove_classes).');
                continue;
            }
            $d = self::declarations((string)$c['css']);
            ksort($d);
            $decls[$name] = $d;
            $key = json_encode($d);
            if ($d && isset($seen[$key])) {
                $add('warning', 'classes', ".$name has exactly the same styles as .{$seen[$key]}.", 'Keep one class and use it in both places.');
            }
            $seen[$key] ??= $name;
            foreach (self::colorLiterals($all) as $lit) {
                $hex = self::normHex($lit);
                if (in_array($hex, ['#ffffff', '#000000'], true)) {
                    continue; // plain white/black (e.g. button text) is not a brand colour
                }
                if (isset($palette[$hex])) {
                    $add('warning', 'classes', ".$name uses $lit, which is the colour “{$palette[$hex][0]}”.", "Use var(--color-{$palette[$hex][0]}).");
                } elseif (!preg_match('/^(rgba|hsla)\(/i', $lit)) {
                    $add('suggestion', 'classes', ".$name uses the colour $lit, which is not in the palette.", 'Add it to the palette (with a role) and use its variable.');
                }
            }
            if (preg_match('/font-family\s*:\s*(?!\s*var\()/i', $all)) {
                $add('warning', 'classes', ".$name sets font-family directly.", 'Use var(--font-heading), var(--font-body) or var(--font-accent).');
            }
            if (preg_match('/font-size\s*:\s*\d+(\.\d+)?px/i', $all)) {
                $add('suggestion', 'classes', ".$name sets a fixed font-size in px.", 'Use a type-scale variable such as var(--fs-h4) or var(--fs-small).');
            }
        }
        $names = array_keys($decls);
        for ($i = 0; $i < count($names); $i++) {
            for ($j = $i + 1; $j < count($names); $j++) {
                $a = $decls[$names[$i]];
                $b = $decls[$names[$j]];
                if (count($a) < 3 || count($b) < 3 || $a == $b) {
                    continue;
                }
                $same = count(array_intersect_assoc($a, $b));
                $sim = $same / count(array_unique(array_merge(array_keys($a), array_keys($b))));
                if ($sim >= 0.75) {
                    $add('suggestion', 'classes', ".{$names[$i]} and .{$names[$j]} are nearly the same (" . round($sim * 100) . '% of their declarations).',
                        'Merge them, or keep a base class and a small modifier class for the difference.');
                }
            }
        }

        // ---- variables
        $builtin = ['container', 'gutter', 'gutter-mobile', 'radius', 'radius-button', 'section-space', 'section-space-mobile', 'bp-tablet', 'bp-mobile',
            'font-heading', 'font-body', 'accent'];
        $kinds = [];
        foreach ((array)($ds['vars'] ?? []) as $v) {
            $kinds[DesignSystem::varKind($v)] = true;
            if (in_array($v['name'], $builtin, true) || preg_match('/^(fs|type)-(h[1-6]|body|small|button)$/', $v['name'])) {
                $add('warning', 'variables', "--{$v['name']} replaces a built-in variable.", 'Change the built-in setting instead (layout, type), or rename the variable.');
            }
            $hex = self::normHex((string)$v['value']);
            if (isset($palette[$hex])) {
                $add('suggestion', 'variables', "--{$v['name']} repeats the colour “{$palette[$hex][0]}”.", "Use var(--color-{$palette[$hex][0]}) as its value, or the colour directly.");
            }
        }
        foreach (['spacing' => 'a spacing scale (e.g. --space-s, --space-m, --space-l)', 'shadow' => 'shadows (e.g. --shadow-card)'] as $kind => $what) {
            if (empty($kinds[$kind])) {
                $add('suggestion', 'variables', "No variables for $what.", 'Add them (update_design_system vars) and use them in classes instead of repeating values.');
            }
        }

        // ---- layout
        $l = $ds['layout'];
        if ((int)$l['gutter_mobile'] > (int)$l['gutter']) {
            $add('suggestion', 'layout', 'Side padding on phones is larger than on desktop.', 'Usually layout.gutter_mobile is smaller than layout.gutter.');
        }
        if ((int)$l['section_space_mobile'] > (int)$l['section_space']) {
            $add('suggestion', 'layout', 'Section space on phones is larger than on desktop.', 'Usually layout.section_space_mobile is smaller.');
        }

        $stats = ['colors' => count($ds['colors']), 'classes' => count($ds['classes']), 'variables' => count((array)($ds['vars'] ?? []))];
        if ($pages) {
            $stats += self::auditPages($ds, $classes, $palette, $add, $canRead);
        }
        $count = ['error' => 0, 'warning' => 0, 'suggestion' => 0];
        foreach ($issues as $i) {
            $count[$i['severity']]++;
        }
        $order = ['error' => 0, 'warning' => 1, 'suggestion' => 2];
        usort($issues, static fn($a, $b) => $order[$a['severity']] <=> $order[$b['severity']]);
        return ['summary' => $count + ['ok' => !$count['error'] && !$count['warning']], 'issues' => $issues, 'stats' => $stats];
    }

    private static function hasClassLike(array $classes, string $name): bool
    {
        if (isset($classes[$name])) {
            return true;
        }
        $alias = ['btn-outline' => '/^(btn|button)-(outline|secondary|ghost)/', 'btn-light' => '/^(btn|button)-(light|white|inverse|on-dark)/',
            'grid-2' => '/^(grid|cols?)-?2|^grid$/', 'grid-3' => '/^(grid|cols?)-?3|^grid$/', 'stack' => '/^(stack|flow)/', 'section-alt' => '/^section-(alt|light|muted|surface|soft)/',
            'section-dark' => '/^section-(dark|inverse|brand|primary|secondary)/', 'icon-box' => '/^(icon-?box|feature)/', 'stat' => '/^(stat|metric|number)/',
            'lead' => '/^(lead|intro|subtitle)/', 'eyebrow' => '/^(eyebrow|kicker|overline|label)/', 'badge' => '/^(badge|pill|tag)/', 'card' => '/^card/',
            'text-center' => '/^(text-center|center|centered)$/'];
        foreach (array_keys($classes) as $n) {
            if (isset($alias[$name]) && preg_match($alias[$name], (string)$n)) {
                return true;
            }
        }
        return false;
    }

    /** Designed pages and templates: hard-coded colours and fonts, one-off CSS that should be global. */
    private static function auditPages(array $ds, array $classes, array $palette, callable $add, ?callable $canRead): array
    {
        $types = array_keys(array_filter(ContentModel::types(), static fn($t) => ($t['public'] ?? true) !== false));
        $items = $types ? (Posts::query(['type' => $types, 'status' => 'any', 'limit' => 300, 'count' => false])['items'] ?? []) : [];
        $sources = [];
        foreach ($items as $p) {
            $d = HtmlPages::data($p);
            if (!$d || ($canRead && !$canRead($p))) {
                continue;
            }
            $sources[] = ['kind' => 'page', 'id' => (int)$p['id'], 'title' => (string)$p['title'], 'source' => (string)($d['source'] ?? 'import'),
                'css' => self::styleText((string)($d['head'] ?? '') . (string)($d['body'] ?? '')), 'html' => (string)($d['body'] ?? '')];
        }
        foreach (Templates::all() as $tpl) {
            $sources[] = ['kind' => 'template', 'id' => (string)$tpl['id'], 'title' => (string)($tpl['name'] ?? $tpl['id']), 'source' => 'template',
                'css' => (string)($tpl['css'] ?? '') . self::styleText((string)($tpl['html'] ?? '')), 'html' => (string)($tpl['html'] ?? '')];
        }
        $flagged = 0;
        $defs = [];
        $usingGlobals = 0;
        $global = array_map('strval', array_keys($classes));
        foreach ($sources as $s) {
            $css = $s['css'];
            // Imported pages keep their original design on purpose: only count them, do not flag them.
            $imported = $s['source'] === 'import';
            $colors = array_filter(self::colorLiterals($css), static fn($c) => !in_array(self::normHex($c), ['#ffffff', '#000000', '#fff', '#000'], true));
            $inPalette = array_filter($colors, static fn($c) => isset($palette[self::normHex($c)]));
            $fonts = preg_match_all('/font-family\s*:\s*(?!\s*(var\(|inherit))/i', $css);
            $vars = substr_count($css, 'var(--');
            $usesGlobal = (bool)preg_match('/class="[^"]*\b(' . implode('|', array_map('preg_quote', $global ?: ['container'])) . ')\b/', $s['html']);
            $usingGlobals += $usesGlobal ? 1 : 0;
            if (!$imported && preg_match_all('/(?<![\w-])\.([a-zA-Z][\w-]*)\s*[{,:]/', $css, $m)) {
                foreach (array_unique($m[1]) as $cls) {
                    if (!isset($classes[$cls])) {
                        $defs[$cls][] = $s['kind'] . ' ' . $s['id'];
                    }
                }
            }
            if ($imported) {
                continue;
            }
            $what = [];
            if ($inPalette) {
                $what[] = count($inPalette) . ' colour value(s) that are palette colours (use var(--color-…))';
            }
            if (count($colors) - count($inPalette) >= 4) {
                $what[] = (count($colors) - count($inPalette)) . ' colour value(s) not in the palette';
            }
            if ($fonts) {
                $what[] = "$fonts font-family declaration(s) without var(--font-…)";
            }
            if (strlen($css) > 6000 && $vars < 5) {
                $what[] = round(strlen($css) / 1000, 1) . ' KB of page CSS with almost no design-system variables';
            }
            if (!$usesGlobal && strlen($s['html']) > 500) {
                $what[] = 'uses none of the global classes (.container, .section, .btn …)';
            }
            if ($what && $flagged < 30) {
                $flagged++;
                $add('warning', $s['kind'] === 'page' ? 'pages' : 'templates', ucfirst($s['kind']) . " “{$s['title']}” ({$s['id']}) has hard-coded styles.",
                    $s['kind'] === 'page' ? 'Rewrite it with write_page using global classes and var(--…); keep only one-off layout in its <style>.' : 'Change it with save_template using global classes and var(--…).',
                    $what);
            }
        }
        $shared = array_filter($defs, static fn($where) => count(array_unique($where)) >= 2);
        if ($shared) {
            arsort($shared);
            $list = array_slice(array_map(static fn($c, $where) => ".$c (" . count(array_unique($where)) . ' places)', array_keys($shared), $shared), 0, 25);
            $add('suggestion', 'pages', count($shared) . ' classes are defined again in several pages or templates.', 'Make them global classes (update_design_system classes) and remove the copies.', $list);
        }
        return ['designed_pages' => count(array_filter($sources, static fn($s) => $s['kind'] === 'page')), 'templates' => count(Templates::all()),
            'pages_using_global_classes' => $usingGlobals];
    }

    /** CSS inside <style> elements and style="" attributes. */
    private static function styleText(string $html): string
    {
        $css = '';
        if (preg_match_all('#<style\b[^>]*>(.*?)</style\s*>#is', $html, $m)) {
            $css .= implode("\n", $m[1]);
        }
        if (preg_match_all('/\sstyle="([^"]*)"/i', $html, $m)) {
            $css .= "\n" . implode(";\n", $m[1]);
        }
        return $css;
    }

    // ------------------------------------------------------------------ plan skeleton

    /** What is defined, what is missing, and the plan structure to fill in (MCP plan_site). */
    public static function skeleton(float $base = 0, float $ratio = 0): array
    {
        $ds = DesignSystem::get();
        $raw = Options::get('design_system');
        $plan = self::get();
        $audit = self::audit(false);
        $roles = [];
        foreach ($ds['colors'] as $c) {
            $roles[] = ['id' => $c['id'], 'name' => $c['name'] ?? $c['id'], 'value' => $c['value'], 'role' => self::colorRole($c) ?: null, 'variable' => "var(--color-{$c['id']})"];
        }
        $groups = [];
        foreach ($ds['classes'] as $c) {
            $groups[DesignSystem::classGroup($c)][] = '.' . $c['name'];
        }
        $base = $base > 0 ? $base : (float)$ds['type']['body']['size'];
        $ratio = $ratio > 0 ? $ratio : 1.25;
        $custom = array_diff_key(ContentModel::types(), ContentModel::builtinTypes());
        // Starter pages and the starter menu of a new site do not count as built until they are changed.
        $pages = ['publish' => 0, 'draft' => 0];
        $starter = 0;
        foreach (DB::all("SELECT type, slug, title, content, fields, status FROM {{posts}} WHERE type = 'page' AND status IN ('publish', 'draft')") as $p) {
            if (Installer::isStarterPage($p)) {
                $starter++;
                continue;
            }
            $pages[$p['status']]++;
        }
        $menus = Menus::all();
        $ownMenus = $menus && !Installer::isStarterMenus($menus);
        $front = Options::get('front_page') === 'page' ? Posts::find((int)Options::get('front_page_id')) : null;
        $launch = array_filter([
            'menus' => $ownMenus ? null : 'Menus: only the starter menu (save_menu).',
            'noindex' => Options::get('seo_noindex_site') ? 'The whole site is set to noindex (update_settings seo_noindex_site: false when it goes live).' : null,
            'tagline' => in_array(trim((string)Options::get('tagline', Installer::STARTER_TAGLINE)), ['', Installer::STARTER_TAGLINE], true) ? 'Tagline is still the default (update_settings tagline).' : null,
            'home_description' => (string)Options::get('seo_home_description') === '' && trim((string)($front['seo']['description'] ?? '')) === ''
                ? 'No homepage meta description (update_settings seo_home_description, or update_content seo.description of the homepage).' : null,
            'homepage' => $front && Installer::isStarterPage($front) ? 'The homepage is still the starter page.' : null,
        ]);
        $done = static fn(bool $ok, bool $partial = false): string => $ok ? 'done' : ($partial ? 'partial' : 'todo');
        $dsIssues = array_filter($audit['issues'], static fn($i) => $i['severity'] !== 'suggestion');
        $checklist = [
            'plan' => ['status' => $done($plan !== null && !empty($plan['design_system']) && !empty($plan['pages']), $plan !== null),
                'have' => $plan ? array_values(array_diff(array_keys($plan), ['updated_at', 'updated_by'])) : [],
                'next' => $plan ? 'Keep it current with save_site_plan (steps, decisions).' : 'Agree the plan with the user, then store it with save_site_plan.'],
            'design_system' => ['status' => $done(is_array($raw) && !$dsIssues, is_array($raw)),
                'have' => ['colours' => count($ds['colors']), 'colour_roles' => array_values(array_unique(array_filter(array_column($roles, 'role')))),
                    'classes' => count($ds['classes']), 'variables' => count((array)($ds['vars'] ?? []))],
                'missing' => array_values(array_map(static fn($i) => $i['message'], $dsIssues)),
                'next' => 'update_design_system (colours with role, fonts, type, layout, classes, vars), then audit_design_system.'],
            'content_model' => ['status' => $done((bool)$custom), 'have' => array_keys($custom),
                'next' => 'save_post_type / save_taxonomy / save_field_group for each kind of content in the plan.'],
            'templates' => ['status' => $done((bool)Templates::all()), 'have' => count(Templates::all()),
                'next' => 'save_template for single and archive views; reusable sections as components when the tools list them (list_components / save_component), popups with list_popups / save_popup.'],
            'pages' => ['status' => $done($pages['publish'] > 0, $pages['draft'] > 0), 'have' => ['published' => $pages['publish'], 'drafts' => $pages['draft'], 'unchanged_starter_pages' => $starter],
                'next' => 'write_page / create_content using the global classes and variables; audit_design_system afterwards.'],
            'launch' => ['status' => $done(!$launch, $ownMenus || count($launch) < 5), 'missing' => array_values($launch),
                'next' => 'save_menu, SEO (set_seo_defaults, update_content seo, homepage description, tagline), add_redirects, forms; turn site-wide noindex off when it goes live.'],
        ];
        return [
            'order' => self::STEPS,
            'checklist' => $checklist,
            'stored_plan' => $plan,
            'current_design_system' => [
                'colors' => $roles,
                'fonts' => ['heading' => $ds['fonts']['heading'], 'body' => $ds['fonts']['body'], 'accent' => $ds['fonts']['accent'] ?? ''],
                'type' => array_map(static fn($x) => ['size' => $x['size'], 'weight' => $x['weight'], 'line' => $x['line'], 'font' => $x['font']], $ds['type']),
                'layout' => $ds['layout'],
                'classes_by_group' => $groups,
                'variables_by_kind' => array_reduce((array)($ds['vars'] ?? []), static function ($acc, $v) {
                    $acc[DesignSystem::varKind($v)][] = '--' . $v['name'];
                    return $acc;
                }, []),
            ],
            'design_system_issues' => ['summary' => $audit['summary'], 'issues' => array_slice($audit['issues'], 0, 40)],
            'plan_template' => [
                'brief' => 'One paragraph: business, offer, tone.',
                'design_system' => [
                    'palette' => array_map(static fn($r, $use) => ['role' => $r, 'color' => $r, 'value' => '#…', 'usage' => $use], array_keys(DesignSystem::COLOR_ROLES), DesignSystem::COLOR_ROLES),
                    'type_scale' => ['base' => $base, 'ratio' => $ratio, 'sizes' => self::typeScale($base, $ratio),
                        'responsive' => 'Fluid: sizes over 20px shrink to about 62% on phones (clamp). Note the phone sizes you expect for h1-h3.',
                        'ratios' => ['1.125' => 'Major second (dense, apps)', '1.2' => 'Minor third', '1.25' => 'Major third (balanced)', '1.333' => 'Perfect fourth (editorial)', '1.5' => 'Perfect fifth (bold marketing)']],
                    'spacing' => ['section_space' => $ds['layout']['section_space'], 'section_space_mobile' => $ds['layout']['section_space_mobile'],
                        'scale' => ['space-xs' => '8px', 'space-s' => '16px', 'space-m' => '24px', 'space-l' => '40px', 'space-xl' => '64px']],
                    'radius_shadows' => ['radius' => $ds['layout']['radius'], 'button_radius' => $ds['layout']['button_radius'],
                        'shadows' => ['shadow-sm' => '0 1px 3px rgba(0,0,0,.08)', 'shadow-card' => '0 10px 30px rgba(0,0,0,.08)']],
                    'container_breakpoints' => ['container' => $ds['layout']['container'], 'gutter' => $ds['layout']['gutter'], 'gutter_mobile' => $ds['layout']['gutter_mobile'],
                        'bp_tablet' => $ds['layout']['bp_tablet'], 'bp_mobile' => $ds['layout']['bp_mobile']],
                    'classes' => array_merge(...array_map(static fn($g, $list) => array_map(static fn($n, $p) => ['name' => $n, 'group' => $g, 'purpose' => $p,
                        'exists' => self::hasClassLike(array_flip(array_column($ds['classes'], 'name')), $n)], array_keys($list), $list),
                        array_keys(self::RECOMMENDED_CLASSES), self::RECOMMENDED_CLASSES)),
                    'starter_classes' => array_map(static fn($n, $c) => ['name' => $n] + $c, array_keys(self::STARTER_CLASSES), self::STARTER_CLASSES),
                ],
                'content_model' => ['post_types' => [['slug' => 'service', 'purpose' => '…', 'fields' => ['…']]], 'taxonomies' => []],
                'templates' => [['kind' => 'single', 'target' => 'service', 'sections' => ['hero', 'details', 'faq', 'cta']]],
                'components' => [['name' => 'cta-band', 'purpose' => 'Call to action used on every page']],
                'pages' => [['title' => 'Home', 'slug' => '', 'sections' => ['hero', 'services grid', 'stats', 'testimonials', 'cta'], 'classes' => ['section', 'container', 'grid-3', 'card', 'btn']]],
                'steps' => array_fill_keys(array_keys(self::STEPS), 'todo'),
            ],
            'how' => [
                'Propose the plan to the user (palette with roles, type scale, spacing, classes, sitemap) and agree it before building.',
                'save_site_plan stores it (sections merge; steps track progress), so the next session continues from it.',
                'Then build in the order above; pages use the global classes and variables, page CSS only for one-off layout.',
                'Run audit_design_system after the design system and again after the pages.',
            ],
        ];
    }
}
