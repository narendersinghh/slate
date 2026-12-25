<?php
declare(strict_types=1);

namespace Slate;

/** Content repository for all post types. */
final class Posts
{
    public const STATUSES = ['publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending review', 'private' => 'Private', 'scheduled' => 'Scheduled', 'trash' => 'Trash'];
    private const ORDERBY = ['published_at', 'created_at', 'updated_at', 'title', 'menu_order', 'id', 'slug', 'status', 'author_id'];

    private static array $cache = [];

    /** A JSON field read as text on both databases (SQLite returns JSON numbers and booleans as numbers). */
    private static function asText(string $col): string
    {
        return DB::$driver === 'sqlite' ? "CAST($col AS TEXT)" : $col;
    }

    /** For an "equals" filter on a true/false field (or a value spelled true/false): the wanted state; otherwise null. */
    private static function toggleValue(string $name, string $value, array $types): ?bool
    {
        $v = strtolower(trim($value));
        $truthy = in_array($v, ['1', 'true', 'yes', 'on'], true);
        if (!$truthy && !in_array($v, ['0', 'false', 'no', 'off', ''], true)) {
            return null;
        }
        if ($v === 'true' || $v === 'false') {
            return $truthy;
        }
        static $toggles = [];
        foreach ($types as $t) {
            $toggles[$t] ??= array_keys(array_filter(ContentModel::fieldsFor('post', (string)$t), static fn($f) => ($f['type'] ?? '') === 'toggle'));
            if (in_array($name, $toggles[$t], true)) {
                return $truthy;
            }
        }
        return null;
    }

    public static function hydrate(?array $row): ?array
    {
        if (!$row) {
            return null;
        }
        $row['id'] = (int)$row['id'];
        $row['fields'] = json_decode((string)($row['fields'] ?? ''), true) ?: [];
        $row['seo'] = json_decode((string)($row['seo'] ?? ''), true) ?: [];
        return self::$cache[$row['id']] = $row;
    }

    /** Drop the in-memory cache (after direct DB updates). */
    public static function flush(?int $id = null): void
    {
        if ($id === null) {
            self::$cache = [];
        } else {
            unset(self::$cache[$id]);
        }
    }

    public static function find(int $id): ?array
    {
        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }
        return self::hydrate(DB::row('SELECT * FROM {{posts}} WHERE id = :id', ['id' => $id]));
    }

    public static function findBySlug(string $type, string $slug, bool $publishedOnly = true): ?array
    {
        $sql = 'SELECT * FROM {{posts}} WHERE type = :t AND slug = :s';
        if ($publishedOnly) {
            $sql .= " AND status = 'publish'";
        }
        return self::hydrate(DB::row($sql . ' LIMIT 1', ['t' => $type, 's' => $slug]));
    }

    /** Preload many posts by id in a single query (used for relations, menus, galleries). */
    public static function prime(array $ids): void
    {
        $ids = array_diff(array_unique(array_map('intval', $ids)), array_keys(self::$cache));
        if (!$ids) {
            return;
        }
        [$in, $params] = DB::in($ids);
        foreach (DB::all("SELECT * FROM {{posts}} WHERE id IN ($in)", $params) as $row) {
            self::hydrate($row);
        }
    }

    /**
     * @param array{type?:string|array, status?:string|array|null, limit?:int, page?:int, orderby?:string, order?:string,
     *   search?:string, term?:int|array, taxonomy?:string, parent?:int, author?:int, ids?:array, exclude?:array, fields?:array, with_terms?:bool, count?:bool} $args
     * @return array{items:array, total:int, pages:int, page:int}
     */
    public static function query(array $args = []): array
    {
        $args = (array)Hooks::filter('posts_query_args', $args);
        $where = [];
        $params = [];
        $joins = '';

        $types = (array)($args['type'] ?? 'post');
        $tp = [];
        foreach ($types as $i => $t) {
            $tp[] = ":type$i";
            $params["type$i"] = $t;
        }
        $where[] = 'p.type IN (' . implode(',', $tp) . ')';

        $status = array_key_exists('status', $args) ? $args['status'] : 'publish';
        if ($status === 'any') {
            $where[] = "p.status <> 'trash'";
        } elseif ($status !== null) {
            $sp = [];
            foreach ((array)$status as $i => $s) {
                $sp[] = ":status$i";
                $params["status$i"] = $s;
            }
            $where[] = 'p.status IN (' . implode(',', $sp) . ')';
        }
        if (!empty($args['search'])) {
            $where[] = '(p.title LIKE :q OR p.content LIKE :q2)';
            $params['q'] = $params['q2'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $args['search']) . '%';
        }
        // Visitor search (Search::groups): every group must match, any word of a group may, in the title, excerpt, content,
        // custom fields or the names of the item's terms.
        // Custom fields are stored as JSON, so a word that is part of a field name or a JSON literal skips them.
        $keyWords = null;
        foreach (array_values((array)($args['search_groups'] ?? [])) as $gi => $group) {
            $any = [];
            foreach (array_slice(array_values((array)$group), 0, 12) as $wi => $word) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string)$word) . '%';
                if ($keyWords === null) {
                    $keyWords = 'true false null';
                    foreach ($types as $t) {
                        $keyWords .= ' ' . implode(' ', array_keys(ContentModel::fieldsFor('post', (string)$t)));
                    }
                    $keyWords = mb_strtolower($keyWords);
                }
                $cols = str_contains($keyWords, mb_strtolower((string)$word)) ? ['p.title', 'p.excerpt', 'p.content'] : ['p.title', 'p.excerpt', 'p.content', 'p.fields'];
                foreach ($cols as $ci => $c) {
                    $any[] = "$c LIKE :sg{$gi}_{$wi}_$ci";
                    $params["sg{$gi}_{$wi}_$ci"] = $like;
                }
                $any[] = "p.id IN (SELECT sgr.post_id FROM {{term_relationships}} sgr INNER JOIN {{terms}} sgt ON sgt.id = sgr.term_id WHERE sgt.name LIKE :sg{$gi}_{$wi}_t)";
                $params["sg{$gi}_{$wi}_t"] = $like;
            }
            if ($any) {
                $where[] = '(' . implode(' OR ', $any) . ')';
            }
        }
        if (isset($args['parent'])) {
            $where[] = $args['parent'] ? 'p.parent_id = :parent' : 'p.parent_id IS NULL';
            if ($args['parent']) {
                $params['parent'] = (int)$args['parent'];
            }
        }
        if (!empty($args['author'])) {
            $where[] = 'p.author_id = :author';
            $params['author'] = (int)$args['author'];
        }
        if (!empty($args['ids'])) {
            [$in, $p] = DB::in($args['ids'], 'pid');
            $where[] = "p.id IN ($in)";
            $params += $p;
        }
        if (!empty($args['exclude'])) {
            [$in, $p] = DB::in($args['exclude'], 'ex');
            $where[] = "p.id NOT IN ($in)";
            $params += $p;
        }
        if (!empty($args['term'])) {
            $termIds = (array)$args['term'];
            if (!is_numeric(reset($termIds)) && !empty($args['taxonomy'])) {
                $termIds = array_filter(array_map(static fn($s) => Terms::findBySlug($args['taxonomy'], (string)$s)['id'] ?? null, $termIds));
            }
            [$in, $p] = DB::in($termIds ?: [0], 'term');
            $joins .= " INNER JOIN {{term_relationships}} tr ON tr.post_id = p.id AND tr.term_id IN ($in)";
            $params += $p;
        }

        // Custom-field equality: 'fields' => ['color' => 'red', 'size' => ['s', 'm'], 'lang' => null (= not set)].
        foreach ((array)($args['fields'] ?? []) as $name => $value) {
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                continue;
            }
            $col = DB::jsonField('p.fields', $name);
            if ($value === null) {
                $where[] = "$col IS NULL";
                continue;
            }
            $ph = [];
            foreach (array_values(array_unique(array_map('strval', (array)$value))) as $i => $v) {
                $key = 'fv' . count($params) . '_' . $i;
                $ph[] = ':' . $key;
                $params[$key] = $v;
            }
            $where[] = $ph ? "$col IN (" . implode(',', $ph) . ')' : '1 = 0';
        }
        // Items in none of these terms: 'exclude_term' => [term ids].
        if (!empty($args['exclude_term'])) {
            [$in, $p] = DB::in(array_map('intval', (array)$args['exclude_term']), 'xterm');
            $where[] = "p.id NOT IN (SELECT xtr.post_id FROM {{term_relationships}} xtr WHERE xtr.term_id IN ($in))";
            $params += $p;
        }
        // Items in every one of these terms (one per taxonomy, e.g. topic AND region).
        foreach (array_values(array_map('intval', (array)($args['terms_all'] ?? []))) as $ti => $tid) {
            $where[] = "p.id IN (SELECT tar.post_id FROM {{term_relationships}} tar WHERE tar.term_id = :tall$ti)";
            $params["tall$ti"] = $tid;
        }
        // Only items with a featured image.
        if (!empty($args['has_image'])) {
            $where[] = 'p.featured_media_id IS NOT NULL AND p.featured_media_id > 0';
        }
        // Date range on the publish date or on a date field: 'date_from' / 'date_to' ('Y-m-d' or 'Y-m-d H:i:s'), 'date_field' => name.
        if (!empty($args['date_from']) || !empty($args['date_to'])) {
            $dcol = !empty($args['date_field']) && preg_match('/^[A-Za-z0-9_]+$/', (string)$args['date_field']) ? DB::jsonField('p.fields', (string)$args['date_field']) : 'p.published_at';
            foreach (['date_from' => '>=', 'date_to' => '<='] as $k => $opr) {
                if (!empty($args[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', (string)$args[$k])) {
                    $where[] = "$dcol $opr :$k";
                    $params[$k] = (string)$args[$k];
                }
            }
        }
        // Custom-field comparisons: 'field_compare' => [[name, op (eq|ne|contains|gt|gte|lt|lte), value], …].
        foreach (array_values((array)($args['field_compare'] ?? [])) as $ci => $fc) {
            [$name, $op, $value] = array_pad(array_values((array)$fc), 3, '');
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9_]+$/', $name) || !is_scalar($value)) {
                continue;
            }
            $col = DB::jsonField('p.fields', $name);
            $key = 'fc' . $ci;
            $value = (string)$value;
            if ($op === 'contains') {
                $where[] = "$col LIKE :$key";
                $params[$key] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $value) . '%';
            } elseif (in_array($op, ['gt', 'gte', 'lt', 'lte'], true)) {
                $sym = ['gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='][$op];
                $where[] = is_numeric($value) ? "CAST($col AS DECIMAL(20,6)) $sym :$key" : "$col $sym :$key";
                $params[$key] = is_numeric($value) ? $value + 0 : $value;
            } elseif (($bool = self::toggleValue($name, $value, $types)) !== null) {
                // True/false fields are stored as JSON true/false (read back as 1/0 on SQLite, "true"/"false" on MySQL); imported
                // items may hold 1/"1"/"yes". Any of these counts as on, and a missing value as off.
                $on = "LOWER(CAST($col AS CHAR(10))) IN ('1','true','yes','on')";
                $where[] = ($bool xor $op === 'ne') ? $on : "($col IS NULL OR NOT $on)";
            } elseif ($op === 'ne') {
                $where[] = "($col IS NULL OR " . self::asText($col) . " <> :$key)";
                $params[$key] = $value;
            } else {
                // As text, so a number stored as a JSON number (10) matches "10" on SQLite too.
                $where[] = self::asText($col) . " = :$key";
                $params[$key] = $value;
            }
        }
        // Search-engine visibility set on the item: 'noindex' => true (hidden) / false (indexable).
        if (isset($args['noindex'])) {
            $col = DB::jsonField('p.seo', 'robots_index');
            $where[] = $args['noindex'] ? "$col = 'noindex'" : "($col IS NULL OR $col <> 'noindex')";
        }
        // Month (YYYY-MM) of the publish date, or of creation for unpublished items.
        if (!empty($args['month']) && preg_match('/^(\d{4})-(\d{2})$/', (string)$args['month'], $mm)) {
            $where[] = 'COALESCE(p.published_at, p.created_at) >= :m_from AND COALESCE(p.published_at, p.created_at) < :m_to';
            $params['m_from'] = "$mm[1]-$mm[2]-01 00:00:00";
            $params['m_to'] = gmdate('Y-m-d H:i:s', (int)strtotime("$mm[1]-$mm[2]-01 +1 month UTC"));
        }
        // Modules can add conditions/joins (e.g. language filtering): return [$where, $params, $joins].
        [$where, $params, $joins] = Hooks::filter('posts_query_sql', [$where, $params, $joins], $args);

        $order = strtoupper($args['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
        $orderParams = []; // only for the ORDER BY of the item query (the count query does not use them)
        // 'orderby' => 'field:price' sorts by a custom field (as text; numbers are compared numerically when 'numeric' is set).
        if (is_string($args['orderby'] ?? null) && preg_match('/^field:([A-Za-z0-9_]+)$/', $args['orderby'], $fm)) {
            $expr = DB::jsonField('p.fields', $fm[1]);
            $orderSql = (!empty($args['numeric']) ? "CAST($expr AS DECIMAL(20,6))" : $expr) . " $order";
        } elseif (($args['orderby'] ?? '') === 'relevance' && !empty($args['search_groups'])) {
            // Items whose title has the first searched word (or one meaning the same) first, then by title.
            $rel = [];
            foreach (array_slice(array_values((array)$args['search_groups'][0]), 0, 12) as $wi => $word) {
                $rel[] = "p.title LIKE :rel$wi";
                $orderParams["rel$wi"] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string)$word) . '%';
            }
            $orderSql = 'CASE WHEN ' . implode(' OR ', $rel) . ' THEN 0 ELSE 1 END, p.title ASC';
        } elseif (($args['orderby'] ?? '') === 'random') {
            $orderSql = DB::$driver === 'sqlite' ? 'RANDOM()' : 'RAND()';
        } else {
            $orderby = in_array($args['orderby'] ?? '', self::ORDERBY, true) ? $args['orderby'] : 'published_at';
            $orderSql = "p.$orderby $order";
        }
        $limit = max(1, min(!empty($args['all']) ? Templates::QUERY_ALL : 500, (int)($args['limit'] ?? Options::get('posts_per_page', 10))));
        $page = max(1, (int)($args['page'] ?? 1));
        $offset = ($page - 1) * $limit + max(0, min(10000, (int)($args['offset'] ?? 0)));

        $whereSql = implode(' AND ', $where);
        $distinct = $joins ? 'DISTINCT ' : '';
        // How many matching items each term of a taxonomy has (filter chips): ['term_counts' => taxonomy] returns only that.
        if (!empty($args['term_counts']) && is_string($args['term_counts'])) {
            $counts = [];
            foreach (DB::all("SELECT tc.term_id, COUNT(DISTINCT p.id) n FROM {{posts}} p$joins INNER JOIN {{term_relationships}} tc ON tc.post_id = p.id "
                . "INNER JOIN {{terms}} tct ON tct.id = tc.term_id AND tct.taxonomy = :tc_tax WHERE $whereSql GROUP BY tc.term_id", $params + ['tc_tax' => $args['term_counts']]) as $r) {
                $counts[(int)$r['term_id']] = (int)$r['n'];
            }
            return ['term_counts' => $counts];
        }
        $total = 0;
        if (($args['count'] ?? true) !== false) {
            $total = (int)DB::val("SELECT COUNT({$distinct}p.id) FROM {{posts}} p$joins WHERE $whereSql", $params);
        }
        $rows = DB::all(
            "SELECT {$distinct}p.* FROM {{posts}} p$joins WHERE $whereSql ORDER BY $orderSql, p.id DESC LIMIT $limit OFFSET $offset",
            $params + $orderParams
        );
        $items = array_map([self::class, 'hydrate'], $rows);
        if (!empty($args['with_terms']) && $items) {
            $map = Terms::forPosts(array_column($items, 'id'));
            foreach ($items as &$item) {
                $item['terms'] = $map[$item['id']] ?? [];
            }
            unset($item);
        }
        return ['items' => $items, 'total' => $total, 'pages' => $total ? (int)ceil($total / $limit) : 1, 'page' => $page];
    }

    public static function counts(string $type): array
    {
        $out = array_fill_keys(array_keys(self::STATUSES), 0);
        foreach (DB::all('SELECT status, COUNT(*) c FROM {{posts}} WHERE type = :t GROUP BY status', ['t' => $type]) as $r) {
            $out[$r['status']] = (int)$r['c'];
        }
        return $out;
    }

    public static function uniqueSlug(string $type, string $slug, int $excludeId = 0): string
    {
        $slug = slugify($slug);
        if (in_array($slug, ContentModel::RESERVED, true) && $type === 'page') {
            $slug .= '-page';
        }
        $base = $slug;
        $n = 2;
        while (DB::val('SELECT id FROM {{posts}} WHERE type = :t AND slug = :s AND id <> :id', ['t' => $type, 's' => $slug, 'id' => $excludeId])) {
            $slug = $base . '-' . $n++;
        }
        return $slug;
    }

    /** Create or update. Returns post id. */
    public static function save(array $data, ?int $id = null): int
    {
        $existing = $id ? self::find($id) : null;
        $type = $data['type'] ?? $existing['type'] ?? 'post';
        $title = trim((string)($data['title'] ?? $existing['title'] ?? ''));
        $slugSource = trim((string)($data['slug'] ?? '')) ?: ($existing['slug'] ?? '') ?: ($title ?: 'untitled');
        $status = $data['status'] ?? $existing['status'] ?? 'draft';
        if (!isset(self::STATUSES[$status])) {
            $status = 'draft';
        }

        $publishedAt = $data['published_at'] ?? $existing['published_at'] ?? null;
        if ($status === 'publish' && !$publishedAt) {
            $publishedAt = now();
        }
        if ($status === 'publish' && $publishedAt && strtotime($publishedAt . ' UTC') > time() + 60) {
            $status = 'scheduled';
        }

        $row = [
            'type' => $type,
            'title' => mb_substr($title, 0, 255),
            'slug' => self::uniqueSlug($type, $slugSource, (int)$id),
            'content' => $data['content'] ?? $existing['content'] ?? '',
            'excerpt' => $data['excerpt'] ?? $existing['excerpt'] ?? '',
            'status' => $status,
            'author_id' => $data['author_id'] ?? $existing['author_id'] ?? (Auth::id() ?: null),
            'parent_id' => array_key_exists('parent_id', $data) ? ($data['parent_id'] ?: null) : ($existing['parent_id'] ?? null),
            'featured_media_id' => array_key_exists('featured_media_id', $data) ? ($data['featured_media_id'] ?: null) : ($existing['featured_media_id'] ?? null),
            'template' => $data['template'] ?? $existing['template'] ?? null,
            'menu_order' => (int)($data['menu_order'] ?? $existing['menu_order'] ?? 0),
            'fields' => json_encode(array_merge($existing['fields'] ?? [], $data['fields'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'seo' => json_encode(array_merge($existing['seo'] ?? [], $data['seo'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'published_at' => $publishedAt,
            'updated_at' => now(),
        ];
        if ($row['parent_id'] && (int)$row['parent_id'] === (int)$id) {
            $row['parent_id'] = null;
        }
        $row = Hooks::filter('post_before_save', $row, $id);
        $oldPath = $existing ? (parse_url(self::permalink($existing, true), PHP_URL_PATH) ?: null) : null;

        if ($existing) {
            DB::update('posts', $row, ['id' => $id]);
        } else {
            $row['created_at'] = $data['created_at'] ?? now();
            if (!empty($data['updated_at'])) {
                $row['updated_at'] = $data['updated_at'];
            }
            $id = DB::insert('posts', $row);
        }
        unset(self::$cache[$id]);

        if (isset($data['terms']) && is_array($data['terms'])) {
            foreach (ContentModel::taxonomiesFor($type) as $tax => $def) {
                Terms::sync($id, $tax, $data['terms'][$tax] ?? []);
            }
        }
        PageCache::purgeContent(self::find((int)$id), $oldPath ? [$oldPath] : []);
        if ($existing && ($existing['status'] ?? '') === 'publish' && $row['status'] === 'publish' && $oldPath
            && ($newPath = parse_url(self::permalink(self::find((int)$id), true), PHP_URL_PATH)) && $newPath !== $oldPath) {
            LinkKeeper::moved($oldPath, $newPath);
        }
        if ($row['status'] === 'publish') {
            LinkKeeper::claim(self::permalink(self::find((int)$id), true));
        }
        Hooks::action('post_saved', $id, $row, (bool)$existing);
        if ($existing && ($existing['status'] ?? null) !== $row['status']) {
            Terms::recountPosts([(int)$id]);
        }
        if (($existing['status'] ?? null) !== $row['status']) {
            Hooks::action('post_status_changed', (int)$id, $existing['status'] ?? null, $row['status']);
        }
        return (int)$id;
    }

    /**
     * Drip-publish: publish the first $publishNow items right away, then schedule the rest $perDay a day, spread evenly
     * over each day from $start (a local date-time in the site's timezone, e.g. "2026-12-06 09:00"; empty = now).
     * Items keep the given order ('random' shuffles them first, the same way each time for the same ids).
     * @param int[] $ids
     * @return array{published:int, scheduled:int, last:?string} last = local date-time of the last scheduled item
     */
    public static function dripSchedule(array $ids, int $perDay, int $publishNow = 0, string $start = '', string $order = 'given'): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $perDay = max(1, min(1000, $perDay));
        $publishNow = max(0, $publishNow);
        if ($order === 'random') {
            usort($ids, static fn(int $a, int $b) => strcmp(md5('drip' . $a), md5('drip' . $b)));
        } elseif (in_array($order, ['title', 'oldest', 'newest'], true) && $ids) {
            [$in, $params] = DB::in($ids);
            $sql = match ($order) {
                'title' => 'title ASC, id ASC',
                'oldest' => 'COALESCE(published_at, created_at) ASC, id ASC',
                default => 'COALESCE(published_at, created_at) DESC, id DESC',
            };
            $ids = array_map('intval', DB::col("SELECT id FROM {{posts}} WHERE id IN ($in) ORDER BY $sql", $params));
        }
        $tz = new \DateTimeZone((string)Options::get('timezone', 'UTC') ?: 'UTC');
        try {
            $from = trim($start) !== '' ? new \DateTimeImmutable(trim($start), $tz) : new \DateTimeImmutable('now', $tz);
        } catch (\Throwable) {
            $from = new \DateTimeImmutable('now', $tz);
        }
        $minNext = new \DateTimeImmutable('+2 minutes', $tz);
        if ($from < $minNext) {
            $from = $minNext;
        }
        $step = intdiv(86400, $perDay);
        $published = $scheduled = 0;
        $last = null;
        foreach ($ids as $i => $id) {
            if ($i < $publishNow) {
                self::save(['status' => 'publish', 'published_at' => now()], $id);
                $published++;
                continue;
            }
            $k = $i - $publishNow;
            $at = $from->modify('+' . intdiv($k, $perDay) . ' days')->modify('+' . (($k % $perDay) * $step) . ' seconds');
            $last = $at->format('Y-m-d H:i');
            self::save(['status' => 'publish', 'published_at' => $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')], $id);
            $scheduled++;
        }
        PageCache::clear();
        return ['published' => $published, 'scheduled' => $scheduled, 'last' => $last];
    }

    public static function delete(int $id, bool $force = false): void
    {
        $post = self::find($id);
        if (!$post) {
            return;
        }
        if (!$force && $post['status'] !== 'trash') {
            DB::update('posts', ['status' => 'trash', 'updated_at' => now()], ['id' => $id]);
            Terms::recountPosts([$id]);
        } else {
            $termIds = DB::col('SELECT term_id FROM {{term_relationships}} WHERE post_id = :id', ['id' => $id]);
            DB::delete('term_relationships', ['post_id' => $id]);
            DB::delete('posts', ['id' => $id]);
            Revisions::deleteFor($id);
            DB::query('UPDATE {{posts}} SET parent_id = NULL WHERE parent_id = :id', ['id' => $id]);
            Terms::recount($termIds);
        }
        unset(self::$cache[$id]);
        PageCache::purgeContent($post);
        Hooks::action('post_deleted', $id, $force);
    }

    /** Publish scheduled posts whose time has come (cheap; runs at most once per minute). */
    public static function publishScheduled(): void
    {
        $last = (int)Options::get('_scheduled_check', 0);
        if (time() - $last < 60) {
            return;
        }
        Options::set('_scheduled_check', time());
        $ids = DB::col("SELECT id FROM {{posts}} WHERE status = 'scheduled' AND published_at <= :now", ['now' => now()]);
        if (!$ids) {
            return;
        }
        [$in, $params] = DB::in(array_map('intval', $ids));
        DB::query("UPDATE {{posts}} SET status = 'publish' WHERE status = 'scheduled' AND id IN ($in)", $params);
        Terms::recountPosts(array_map('intval', $ids));
        self::flush();
        PageCache::clear();
        Hooks::action('scheduled_published', array_map('intval', $ids));
    }

    public static function permalink(array $post, bool $absolute = false): string
    {
        $type = ContentModel::type($post['type']);
        $path = '';
        if ($post['type'] === 'page') {
            if ((Options::get('front_page') === 'page') && (int)Options::get('front_page_id') === (int)$post['id']) {
                $path = '/';
            } else {
                $segments = [$post['slug']];
                $parent = $post['parent_id'] ? self::find((int)$post['parent_id']) : null;
                $guard = 0;
                while ($parent && $guard++ < 10) {
                    array_unshift($segments, $parent['slug']);
                    $parent = $parent['parent_id'] ? self::find((int)$parent['parent_id']) : null;
                }
                $path = '/' . implode('/', $segments) . '/';
            }
        } elseif ($post['type'] === 'post') {
            $structure = self::postStructure();
            $ts = strtotime(($post['published_at'] ?: $post['created_at'] ?? now()) . ' UTC');
            $category = '';
            if (str_contains($structure, '%category%')) {
                $terms = Terms::forPosts([$post['id']])[$post['id']]['category'] ?? [];
                $category = $terms[0]['slug'] ?? 'uncategorized';
            }
            $path = strtr($structure, [
                '%year%' => date('Y', $ts), '%monthnum%' => date('m', $ts), '%day%' => date('d', $ts),
                '%slug%' => $post['slug'], '%id%' => (string)$post['id'], '%category%' => $category,
            ]);
        } else {
            $base = trim((string)($type['rewrite'] ?? $post['type']), '/');
            // Taxonomy tokens, e.g. "%nationality%/profile" → "/in/profile/slug/".
            if (str_contains($base, '%')) {
                $base = preg_replace_callback('/%([a-z0-9_-]+)%/', static function ($m) use ($post) {
                    $terms = $post['terms'][$m[1]] ?? (Terms::forPosts([(int)$post['id']])[(int)$post['id']][$m[1]] ?? []);
                    return $terms[0]['slug'] ?? 'none';
                }, $base);
            }
            $path = '/' . ($base !== '' ? $base . '/' : '') . $post['slug'] . '/';
        }
        $path = self::trail($path);
        $path = Hooks::filter('permalink', $path, $post);
        return $absolute ? site_url($path) : url($path);
    }

    public static function postStructure(): string
    {
        $s = (string)Options::get('permalink_post', '/%slug%/');
        if ($s === 'custom') {
            $s = (string)Options::get('permalink_custom', '/%slug%/');
        }
        if (!str_contains($s, '%slug%') && !str_contains($s, '%id%')) {
            $s = '/%slug%/';
        }
        return '/' . trim($s, '/') . '/';
    }

    public static function trail(string $path): string
    {
        if ($path === '/' || $path === '') {
            return '/';
        }
        $path = '/' . trim($path, '/');
        return Options::get('permalink_trailing_slash', true) ? $path . '/' : $path;
    }

    public static function excerpt(array $post, int $length = 160): string
    {
        return $post['excerpt'] ? str_limit($post['excerpt'], $length) : str_limit((string)$post['content'], $length);
    }
}
