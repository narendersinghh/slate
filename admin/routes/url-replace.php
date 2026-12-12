<?php
/** Settings › General › Search & replace links: dry run, then replace with a backup first. */
use Slate\Router;
use Slate\Session;
use Slate\Settings;
use Slate\UrlReplace;

return static function (Router $r): void {
    $run = static function (bool $apply): void {
        admin_require_settings('general');
        $from = (string)input('ur_from', '');
        $to = (string)input('ur_to', '');
        $areas = array_values(array_intersect(array_map('strval', (array)input('ur_areas', [])), array_keys(UrlReplace::AREAS)));
        $res = $areas ? UrlReplace::run($from, $to, $apply, $areas) : ['ok' => false, 'error' => 'Tick at least one place to search.'];
        Session::putValue('url_replace', ['from' => $from, 'to' => $to, 'areas' => $areas] + ($res['ok'] ? ['res' => $res] : []));
        if (!$res['ok']) {
            Session::flash('error', $res['error']);
        } elseif ($apply) {
            Session::flash('success', $res['total'] ? $res['total'] . ($res['total'] === 1 ? ' item now links to ' : ' items now link to ') . $res['to'] . ' (backup: ' . $res['backup'] . ').' : 'Nothing links to ' . $res['from'] . '; nothing was changed.');
        }
        redirect(Settings::url('general', 'links'));
    };
    $r->post('/system/url-replace/check', static fn() => $run(false));
    $r->post('/system/url-replace/apply', static fn() => $run(true));
};
