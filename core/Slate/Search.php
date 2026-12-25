<?php
declare(strict_types=1);

namespace Slate;

/**
 * What visitors type in a search box, made findable: misspellings fixed (General › Search), each word widened to the words
 * that mean the same, and, when nothing matches, the closest word from the site's titles and terms ("plumer" › "plumber").
 * Posts::query takes the result as 'search_groups': every group must match, any word of a group may.
 */
final class Search
{
    public const MAX_WORDS = 8;

    /** [[word, synonym, …], …] for a query, after fixing misspellings. Words shorter than 2 letters are dropped. */
    public static function groups(string $q): array
    {
        $fix = self::misspellings();
        $syn = self::synonyms();
        $groups = [];
        foreach (self::words($q) as $w) {
            $w = $fix[$w] ?? $w;
            $groups[$w] = array_values(array_unique(array_merge([$w], $syn[$w] ?? [])));
            if (count($groups) >= self::MAX_WORDS) {
                break;
            }
        }
        return array_values($groups);
    }

    /** Lower-case words of a query (letters and digits, any script). */
    public static function words(string $q): array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', mb_strtolower($q), $m);
        return array_values(array_unique(array_filter($m[0], static fn($w) => mb_strlen($w) >= 2)));
    }

    /** The query with misspellings fixed (for "Showing results for …"). */
    public static function corrected(string $q): string
    {
        $fix = self::misspellings();
        $out = [];
        foreach (self::words($q) as $w) {
            $out[] = $fix[$w] ?? $w;
        }
        return implode(' ', $out);
    }

    /** word => [other words of its group]. */
    public static function synonyms(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [];
        foreach (preg_split('/\R/', (string)Options::get('search_synonyms', '')) as $line) {
            $group = array_values(array_unique(array_filter(array_map(static fn($w) => mb_strtolower(trim($w)), explode(',', $line)), 'strlen')));
            if (count($group) < 2) {
                continue;
            }
            foreach ($group as $w) {
                $map[$w] = array_values(array_unique(array_merge($map[$w] ?? [], array_diff($group, [$w]))));
            }
        }
        return $map;
    }

    /** misspelling => right word. */
    public static function misspellings(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [];
        foreach (preg_split('/\R/', (string)Options::get('search_misspellings', '')) as $line) {
            $parts = preg_split('/\s*(?:=>|=|→|›)\s*/u', trim($line), 2);
            if (count($parts) === 2 && ($from = mb_strtolower(trim($parts[0]))) !== '' && ($to = mb_strtolower(trim($parts[1]))) !== '') {
                foreach (array_map('trim', explode(',', $from)) as $f) {
                    $f !== '' && $map[$f] = $to;
                }
            }
        }
        return $map;
    }

    /**
     * When a search finds nothing: the query with each unknown word replaced by the closest word of the titles and term names
     * of these types (published), or null when nothing close enough exists. Up to 2 edits for long words, 1 for short ones.
     */
    public static function suggest(string $q, array $types): ?string
    {
        if (!Options::get('search_suggest', true) || !($words = self::words(self::corrected($q)))) {
            return null;
        }
        $vocab = self::vocabulary($types);
        if (!$vocab) {
            return null;
        }
        $changed = false;
        foreach ($words as $i => $w) {
            if (isset($vocab[$w]) || mb_strlen($w) < 4 || preg_match('/^\d+$/', $w)) {
                continue;
            }
            $max = mb_strlen($w) >= 7 ? 2 : 1;
            $best = null;
            $bestD = $max + 1;
            foreach ($vocab as $v => $n) {
                if (abs(strlen((string)$v) - strlen($w)) > $max) {
                    continue;
                }
                $d = self::distance($w, (string)$v);
                if ($d < $bestD || ($d === $bestD && $best !== null && $n > $vocab[$best])) {
                    [$best, $bestD] = [(string)$v, $d];
                }
            }
            if ($best !== null) {
                $words[$i] = $best;
                $changed = true;
            }
        }
        return $changed ? implode(' ', $words) : null;
    }

    /** Edits between two words, a swap of two neighbouring letters ("plaec" › "place") counting as one. */
    private static function distance(string $a, string $b): int
    {
        $d = levenshtein($a, $b);
        if ($d === 2 && strlen($a) === strlen($b)) {
            $diff = array_keys(array_diff_assoc(str_split($a), str_split($b)));
            if (count($diff) === 2 && $diff[1] === $diff[0] + 1 && $a[$diff[0]] === $b[$diff[1]] && $a[$diff[1]] === $b[$diff[0]]) {
                return 1;
            }
        }
        return $d;
    }

    /** word => how often it appears in titles and term names (cached until content changes, at most a day). */
    private static function vocabulary(array $types): array
    {
        sort($types);
        // Keyed by the types and the newest change, so new titles count at once.
        $stamp = (string)DB::val('SELECT MAX(updated_at) FROM {{posts}}') . '|' . (string)DB::val('SELECT COUNT(*) FROM {{terms}}');
        $file = SLATE_CACHE . '/search-vocab-' . substr(hash('sha256', implode(',', $types) . '|' . $stamp), 0, 16) . '.json';
        if (is_file($file) && filemtime($file) > time() - 86400 && is_array($v = json_decode((string)file_get_contents($file), true))) {
            return $v;
        }
        [$in, $p] = DB::inText($types, 'vt');
        $text = implode(' ', DB::col("SELECT title FROM {{posts}} WHERE status = 'publish' AND type IN ($in) LIMIT 20000", $p));
        $taxes = [];
        foreach ($types as $t) {
            $taxes = array_merge($taxes, array_keys(ContentModel::taxonomiesFor((string)$t)));
        }
        if ($taxes = array_values(array_unique($taxes))) {
            [$tin, $tp] = DB::inText($taxes, 'vx');
            $text .= ' ' . implode(' ', DB::col("SELECT name FROM {{terms}} WHERE taxonomy IN ($tin)", $tp));
        }
        preg_match_all('/[\p{L}][\p{L}\'’-]{2,}/u', mb_strtolower($text), $m);
        $vocab = array_count_values($m[0]);
        @file_put_contents($file, json_encode($vocab), LOCK_EX);
        return $vocab;
    }
}
