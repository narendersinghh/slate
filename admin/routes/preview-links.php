<?php
/** Content editor › Share preview: create and revoke links anyone can open to see a draft. */
use Slate\Auth;
use Slate\Posts;
use Slate\PreviewLinks;
use Slate\Router;
use Slate\Session;

return static function (Router $r): void {
    $item = static function (string $type, string $id): array {
        Auth::require('edit_posts');
        $p = Posts::find((int)$id);
        if (!$p || $p['type'] !== $type || !admin_can_edit($p)) {
            admin_404();
        }
        return $p;
    };
    $r->post('/content/{type}/{id:\d+}/preview-links', static function (string $type, string $id) use ($item) {
        $p = $item($type, $id);
        $l = PreviewLinks::create((int)$p['id'], (int)(input('preview_hours') ?: PreviewLinks::HOURS));
        Session::flash('success', 'Preview link created. It works until ' . local_date(str_replace(['T', 'Z'], [' ', ''], $l['expires_at']), 'M j, g:i a') . '.');
        redirect(admin_url("content/$type/{$p['id']}") . '#preview-links');
    });
    $r->post('/content/{type}/{id:\d+}/preview-links/revoke', static function (string $type, string $id) use ($item) {
        $p = $item($type, $id);
        $n = PreviewLinks::revoke((int)$p['id'], preg_match('/^[a-f0-9]{16}$/', (string)input('link_id')) ? (string)input('link_id') : null);
        Session::flash('success', $n ? 'The preview link no longer works.' : 'That link had already expired.');
        redirect(admin_url("content/$type/{$p['id']}"));
    });
};
