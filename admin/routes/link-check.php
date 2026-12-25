<?php
/** SEO › Broken links: run a check now. */
use Slate\LinkCheck;
use Slate\Router;
use Slate\Session;
use Slate\Settings;

return static function (Router $r): void {
    $r->post('/seo/links/check', static function () {
        admin_require_settings('seo');
        @set_time_limit(120);
        $res = LinkCheck::run(50);
        log_activity('link_check_run', "{$res['checked']} checked, {$res['broken']} broken");
        Session::flash('success', "Checked {$res['checked']} links: {$res['broken']} broken." . ($res['remaining'] ? " {$res['remaining']} more are due; they are checked over the next hours, or click again." : ''));
        redirect(Settings::url('seo', 'links'));
    });
};
