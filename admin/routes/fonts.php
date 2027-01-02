<?php
/** Appearance › Fonts: upload font files into families, choose roles, remove. */
use Slate\Fonts;
use Slate\Media;
use Slate\Options;
use Slate\PageCache;
use Slate\Router;
use Slate\Session;
use Slate\Settings;

return static function (Router $r): void {
    $back = static fn() => redirect(Settings::url('appearance', 'fonts'));
    $r->post('/design/fonts/add', static function () use ($back) {
        admin_require_settings('appearance');
        $name = trim((string)input('font_name', ''));
        if (!\Slate\DesignSystem::validFont($name)) {
            Session::flash('error', 'Enter a family name: 2-60 letters, digits, spaces or hyphens.');
            $back();
        }
        $up = Media::upload($_FILES['font_file'] ?? []);
        if (!$up['ok']) {
            Session::flash('error', $up['error']);
            $back();
        }
        $res = Fonts::addFace($name, (int)$up['media']['id'], (string)input('font_weight', '400'), (string)input('font_style', 'normal'), (string)input('font_fallback', 'sans-serif'));
        Session::flash($res['ok'] ? 'success' : 'error', $res['ok'] ? "Added to {$name}." . (!empty($res['warnings']) ? ' ' . implode(' ', $res['warnings']) : '') : $res['error']);
        $back();
    });
    $r->post('/design/fonts/use', static function () use ($back) {
        admin_require_settings('appearance');
        [$role, $name] = array_pad(explode('|', (string)input('font_use', ''), 2), 2, '');
        if (in_array($role, ['heading', 'body', 'accent'], true) && ($f = Fonts::get($name))) {
            $raw = Options::get('design_system');
            $raw = is_array($raw) ? $raw : \Slate\DesignSystem::get();
            $raw['fonts'][$role] = $f['name'];
            Options::set('design_system', $raw);
            PageCache::clear();
            log_activity('design_font_role', "$role: {$f['name']}");
            Session::flash('success', "{$f['name']} is now the $role font.");
        }
        $back();
    });
    $r->post('/design/fonts/preload', static function () use ($back) {
        admin_require_settings('appearance');
        if (count($p = explode('|', (string)input('font_preload', ''))) === 4) {
            Fonts::setPreload($p[0], $p[1] . '|' . $p[2], $p[3] === '1');
            Session::flash('success', $p[3] === '1' ? 'That file now loads early, with the page.' : 'That file no longer loads early.');
        }
        $back();
    });
    $r->post('/design/fonts/remove', static function () use ($back) {
        admin_require_settings('appearance');
        if (($fam = (string)input('font_family', '')) !== '') {
            Fonts::delete($fam);
            Session::flash('success', "Removed $fam. Its files stay in the media library.");
        } elseif (count($p = explode('|', (string)input('font_face', ''))) === 3) {
            Fonts::delete($p[0], $p[1] . '|' . $p[2]);
            Session::flash('success', 'File removed from ' . $p[0] . '.');
        }
        $back();
    });
};
