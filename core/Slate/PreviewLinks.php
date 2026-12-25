<?php
declare(strict_types=1);

namespace Slate;

/**
 * Shareable preview links for drafts: ?preview=ID&token=… opens one item, as a visitor would see it, for anyone with
 * the link until it expires (24 hours by default) or is revoked. Signed with the site secret and listed in an option,
 * so a revoked or expired link stops working at once. Always noindex, never stored in the page cache.
 */
final class PreviewLinks
{
    public const OPTION = 'preview_links';
    public const HOURS = 24;
    public const MAX_HOURS = 720;
    /** The link being served in this request (set by Frontend). */
    public static ?array $active = null;

    /** A valid link for this item: an existing one with at least half its life left, otherwise a new one. */
    public static function forPost(int $postId): array
    {
        $now = time();
        foreach (self::all($postId) as $l) {
            if ($l['expires'] - $now >= ($l['expires'] - $l['created']) / 2) {
                return self::out($l);
            }
        }
        return self::create($postId);
    }

    public static function create(int $postId, int $hours = self::HOURS): array
    {
        $hours = max(1, min(self::MAX_HOURS, $hours));
        $id = bin2hex(random_bytes(8));
        $l = ['id' => $id, 'post_id' => $postId, 'created' => time(), 'expires' => time() + $hours * 3600, 'by' => Auth::id()];
        $list = self::prune((array)(Options::get(self::OPTION) ?: []));
        $list[$id] = $l;
        // Keep the newest 500 links.
        if (count($list) > 500) {
            uasort($list, static fn($a, $b) => $b['created'] <=> $a['created']);
            $list = array_slice($list, 0, 500, true);
        }
        Options::set(self::OPTION, $list);
        log_activity('preview_link_created', 'post:' . $postId . ' for ' . $hours . 'h');
        return self::out($l);
    }

    /** Active links of one item (newest first). */
    public static function all(int $postId): array
    {
        $now = time();
        $out = array_values(array_filter((array)(Options::get(self::OPTION) ?: []), static fn($l) => (int)$l['post_id'] === $postId && $l['expires'] > $now));
        usort($out, static fn($a, $b) => $b['created'] <=> $a['created']);
        return $out;
    }

    /** Revoke one link of the item, or all of them. Returns how many. */
    public static function revoke(int $postId, ?string $linkId = null): int
    {
        $list = (array)(Options::get(self::OPTION) ?: []);
        $n = 0;
        foreach ($list as $id => $l) {
            if ((int)$l['post_id'] === $postId && ($linkId === null || hash_equals((string)$id, $linkId))) {
                unset($list[$id]);
                $n++;
            }
        }
        if ($n) {
            Options::set(self::OPTION, self::prune($list));
            log_activity('preview_link_revoked', 'post:' . $postId . ' (' . $n . ')');
        }
        return $n;
    }

    /** The stored link for this item and token, when the token is genuine and the link neither expired nor revoked. */
    public static function check(int $postId, string $token): ?array
    {
        if (!preg_match('/^([a-f0-9]{16})\.([a-f0-9]{64})$/', $token, $m)) {
            return null;
        }
        $l = ((array)(Options::get(self::OPTION) ?: []))[$m[1]] ?? null;
        if (!$l || (int)$l['post_id'] !== $postId || $l['expires'] <= time() || !hash_equals(self::sign($l), $m[2])) {
            return null;
        }
        return $l;
    }

    public static function url(array $post, array $l): string
    {
        return Posts::permalink($post, true) . '?preview=' . (int)$post['id'] . '&token=' . $l['id'] . '.' . self::sign($l);
    }

    private static function out(array $l): array
    {
        $post = Posts::find((int)$l['post_id']);
        return ['id' => $l['id'], 'url' => $post ? self::url($post, $l) : '', 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', (int)$l['expires']),
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int)$l['created'])];
    }

    /** Public form of every active link of an item (for the editor and get_content). */
    public static function listFor(int $postId): array
    {
        return array_map([self::class, 'out'], self::all($postId));
    }

    private static function sign(array $l): string
    {
        return Crypto::hmac('preview|' . $l['id'] . '|' . (int)$l['post_id'] . '|' . (int)$l['expires']);
    }

    private static function prune(array $list): array
    {
        $now = time();
        return array_filter($list, static fn($l) => is_array($l) && ($l['expires'] ?? 0) > $now);
    }
}
