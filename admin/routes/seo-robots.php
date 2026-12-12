<?php
/** SEO › Indexing: put items whose own robots setting differs from their type's default back to the default. */
use Slate\Router;
use Slate\Seo;
use Slate\Session;
use Slate\Settings;

return static function (Router $r): void {
    $r->post('/seo/tools/robots-reset', static function () {
        admin_require_settings('seo');
        $back = Settings::url('seo', 'indexing');
        $all = (bool)input('robots_all');
        $refs = array_values(array_filter(array_map('strval', (array)input('robots_refs', [])), static fn($x) => (bool)preg_match('/^(post|term):\d+$/', $x)));
        if (!$all && !$refs) {
            Session::flash('error', 'Tick the items to put back to their default first.');
            redirect($back);
        }
        $n = Seo::resetRobots($all ? null : $refs);
        Session::flash('success', $n . ($n === 1 ? ' item now uses' : ' items now use') . ($n === 1 ? ' the robots setting of its type.' : ' the robots setting of their type.'));
        redirect($back);
    });
};
