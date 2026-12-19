<?php
declare(strict_types=1);

namespace Slate;

/**
 * Author details for author boxes, bylines and schema, from the user's profile (Users › edit, or Profile):
 * display name, short bio, photo (media library), job title, website, profile links and an optional author page
 * (any published content item, e.g. an "About the author" page), which becomes the author's address.
 *
 * Templates: {{author.name}} {{author.bio}} {{author.image}} {{author.image:thumb}} {{author.image_url}} {{author.url}}
 *            {{author.job_title}} {{author.website}}  {{#if author.bio}} … {{/if}}
 * PHP:       author_info($post)  (null when the item has no author)
 * Modules adjust the result with the filter "author_info" ($info, $post), e.g. a byline stored on the item.
 */
final class Authors
{
    private static array $cache = [];

    /** Profile values kept in users.meta, with their cleaning. */
    public static function cleanProfile(array $in): array
    {
        $sameAs = [];
        foreach (preg_split('/[\s,]+/', is_array($in['same_as'] ?? null) ? implode("\n", $in['same_as']) : (string)($in['same_as'] ?? '')) as $u) {
            $u = ContentModel::cleanUrl(trim($u));
            if ($u !== '' && preg_match('#^https?://#i', $u)) {
                $sameAs[] = $u;
            }
        }
        $avatar = (int)($in['avatar'] ?? 0);
        $page = (int)($in['author_page'] ?? 0);
        return [
            'bio' => trim(strip_tags(str_replace("\r\n", "\n", (string)($in['bio'] ?? '')))),
            'job_title' => mb_substr(trim(strip_tags((string)($in['job_title'] ?? ''))), 0, 120),
            'website' => ContentModel::cleanUrl((string)($in['website'] ?? '')),
            'avatar' => $avatar > 0 && ($m = Media::find($avatar)) && Media::isImage($m) ? $avatar : null,
            'author_page' => $page > 0 && Posts::find($page) ? $page : null,
            'same_as' => array_values(array_unique(array_slice($sameAs, 0, 12))),
        ];
    }

    /** Author of a content item, or null. */
    public static function forPost(?array $post): ?array
    {
        if (!$post) {
            return null;
        }
        $info = !empty($post['author_id']) ? self::get((int)$post['author_id']) : null;
        $info = Hooks::filter('author_info', $info, $post);
        return is_array($info) && ($info['name'] ?? '') !== '' ? $info : null;
    }

    /**
     * One user's public author details:
     * {id, name, bio, job_title, image (media id|null), image_url, url, website, same_as[], page_id}
     */
    public static function get(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        if (!array_key_exists($userId, self::$cache)) {
            $u = DB::row('SELECT id, username, display_name, meta FROM {{users}} WHERE id = :id', ['id' => $userId]);
            if (!$u) {
                return self::$cache[$userId] = null;
            }
            $meta = json_decode((string)$u['meta'], true) ?: [];
            $page = !empty($meta['author_page']) ? Posts::find((int)$meta['author_page']) : null;
            $pageUrl = $page && $page['status'] === 'publish' ? Posts::permalink($page) : '';
            $image = (int)($meta['avatar'] ?? 0) ?: null;
            if ($image && !Media::find($image)) {
                $image = null;
            }
            self::$cache[$userId] = [
                'id' => (int)$u['id'],
                'name' => (string)($u['display_name'] ?: $u['username']),
                'bio' => (string)($meta['bio'] ?? ''),
                'job_title' => (string)($meta['job_title'] ?? ''),
                'image' => $image,
                'image_url' => $image ? Media::url($image) : '',
                'url' => $pageUrl ?: (string)($meta['website'] ?? ''),
                'website' => (string)($meta['website'] ?? ''),
                'same_as' => array_values(array_filter((array)($meta['same_as'] ?? []), 'is_string')),
                'page_id' => $pageUrl !== '' ? (int)$page['id'] : null,
            ];
        }
        return self::$cache[$userId];
    }

    /** Template output for {{author.key}} / {{author.image:size}}. */
    public static function tag(?array $post, string $key, ?string $arg, bool $raw): string
    {
        $a = self::forPost($post);
        if (!$a) {
            return '';
        }
        return match ($key) {
            'image' => $a['image'] ? image((int)$a['image'], ['size' => $arg ?: 'thumb', 'alt' => (Media::find((int)$a['image'])['alt'] ?? '') ?: $a['name'],
                'class' => 'author-image', 'sizes' => null, 'srcset' => null]) : '',
            'image_url' => e($a['image'] ? Media::url((int)$a['image'], $arg ?: 'full') : ''),
            'url', 'website' => e((string)$a[$key]),
            'bio' => $raw ? nl2br(e($a['bio'])) : e($a['bio']),
            'name', 'job_title' => e((string)$a[$key]),
            'id' => (string)$a['id'],
            default => '',
        };
    }

    /** schema.org Person for the author (name, url, description, image, jobTitle, sameAs). */
    public static function schema(array $a): array
    {
        $p = ['@type' => 'Person', 'name' => $a['name']];
        if ($a['url'] !== '') {
            $p['url'] = $a['url'];
        }
        if ($a['bio'] !== '') {
            $p['description'] = str_limit($a['bio'], 300);
        }
        if ($a['image'] && ($m = Media::find((int)$a['image']))) {
            $p['image'] = site_url('content/uploads/' . $m['path']);
        }
        if ($a['job_title'] !== '') {
            $p['jobTitle'] = $a['job_title'];
        }
        $same = array_values(array_unique(array_filter(array_merge($a['same_as'], $a['website'] !== '' && $a['website'] !== $a['url'] ? [$a['website']] : []))));
        if ($same) {
            $p['sameAs'] = $same;
        }
        return $p;
    }

    public static function forget(int $userId): void
    {
        unset(self::$cache[$userId]);
    }
}
