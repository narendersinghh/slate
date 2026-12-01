<?php
/** Marketing → Popups: list, create/edit, preview, duplicate, switch on/off, delete (core/Slate/Popups.php). */
use Slate\Auth;
use Slate\Popups;
use Slate\Router;
use Slate\Session;

return static function (Router $r): void {
    $guard = static function (): void {
        if (!Popups::canManage()) {
            Auth::require('manage_menus'); // signs in, or answers "not allowed"
        }
    };
    $fromPost = static function (): array {
        $in = [];
        foreach (['id', 'name', 'slug', 'format', 'css', 'layout', 'position', 'size', 'width', 'delay', 'scroll_percent', 'frequency', 'frequency_days',
            'show_on', 'paths', 'exclude_paths', 'starts_at', 'ends_at'] as $k) {
            $in[$k] = (string)input($k, '');
        }
        foreach (['active', 'overlay', 'close_button', 'close_overlay', 'on_load', 'on_scroll', 'on_exit'] as $k) {
            $in[$k] = (bool)input($k);
        }
        $in['types'] = array_map('strval', (array)input('types', []));
        $in['content'] = (string)input($in['format'] === 'text' ? 'content_text' : 'content_html', '');
        return $in;
    };

    $r->get('/popups', static function () use ($guard) {
        $guard();
        $popups = Popups::all();
        uasort($popups, static fn($a, $b) => strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? '')));
        admin_view('popups', ['popups' => $popups, 'title' => 'Popups']);
    });
    $r->get('/popups/new', static function () use ($guard) {
        $guard();
        $p = Popups::defaults();
        $p['content'] = "<h2>Join our newsletter</h2>\n<p>News and offers, once a month. No spam.</p>\n<p><a class=\"btn\" href=\"/contact/\">Sign me up</a> <button type=\"button\" class=\"btn-outline\" data-popup-close>No thanks</button></p>";
        admin_view('popup-edit', ['popup' => $p, 'title' => 'New popup']);
    });
    $r->get('/popups/{id:[a-z0-9]+}', static function (string $id) use ($guard) {
        $guard();
        admin_view('popup-edit', ['popup' => Popups::all()[$id] ?? admin_404(), 'title' => 'Edit popup']);
    });
    $r->post('/popups/save', static function () use ($guard, $fromPost) {
        $guard();
        $in = $fromPost();
        try {
            $p = Popups::save($in, Auth::can('unfiltered_html'));
        } catch (\InvalidArgumentException $e) {
            if (is_ajax()) {
                json_response(['ok' => false, 'error' => $e->getMessage()], 422);
            }
            // Show the form again with what was typed.
            $current = Popups::all()[(string)$in['id']] ?? null;
            admin_view('popup-edit', ['popup' => Popups::clean($in, $current, true), 'title' => $current ? 'Edit popup' : 'New popup', 'error' => $e->getMessage()]);
            return;
        }
        log_activity('popup_saved', $p['name']);
        if (is_ajax()) {
            json_response(['ok' => true, 'id' => $p['id'], 'slug' => $p['slug'], 'edit_url' => admin_url('popups/' . $p['id']), 'message' => 'Popup saved.']);
        }
        Session::flash('success', 'Popup saved.');
        redirect(admin_url('popups/' . $p['id']));
    });
    // Preview of unsaved changes: kept in this user's session, shown on the site (?slate_popup_preview=draft).
    $r->post('/popups/preview', static function () use ($guard, $fromPost) {
        $guard();
        Popups::putDraft($fromPost());
        $path = '/' . ltrim((string)preg_replace('#[^a-zA-Z0-9/_.~%-]#', '', (string)input('preview_path', '/')), '/');
        json_response(['ok' => true, 'url' => Popups::previewUrl('draft', $path) . '&_=' . time()]);
    });
    $r->post('/popups/{id:[a-z0-9]+}/duplicate', static function (string $id) use ($guard) {
        $guard();
        $copy = Popups::duplicate($id) ?? admin_404();
        log_activity('popup_saved', $copy['name']);
        Session::flash('success', 'Popup duplicated. The copy is switched off until you turn it on.');
        redirect(admin_url('popups/' . $copy['id']));
    });
    $r->post('/popups/{id:[a-z0-9]+}/toggle', static function (string $id) use ($guard) {
        $guard();
        $p = Popups::all()[$id] ?? admin_404();
        $p = Popups::save(['id' => $id, 'active' => empty($p['active'])], Auth::can('unfiltered_html'));
        log_activity('popup_saved', $p['name']);
        Session::flash('success', $p['active'] ? "“{$p['name']}” is on." : "“{$p['name']}” is off.");
        redirect(admin_url('popups'));
    });
    $r->post('/popups/{id:[a-z0-9]+}/delete', static function (string $id) use ($guard) {
        $guard();
        $p = Popups::all()[$id] ?? admin_404();
        Popups::delete($id);
        log_activity('popup_deleted', $p['name']);
        Session::flash('success', "Popup “{$p['name']}” deleted.");
        redirect(admin_url('popups'));
    });
};
