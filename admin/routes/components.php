<?php
/** Components: reusable sections and loop item cards (core/Slate/Components.php). CSRF is checked for every POST by admin_dispatch(). */
use Slate\Auth;
use Slate\Components;
use Slate\DesignSystem;
use Slate\Router;
use Slate\Session;

return static function (Router $r): void {
    $blank = ['name' => '', 'label' => '', 'kind' => 'section', 'description' => '', 'scoped' => true, 'slots' => [],
        'html' => "<section class=\"cta-band\">\n  <div class=\"container\">\n    <h2 data-slot=\"title\">Ready to start?</h2>\n    <p data-slot=\"text\">Tell people what happens next.</p>\n    <a class=\"btn\" data-slot=\"button\" href=\"/contact/\">Talk to us</a>\n  </div>\n</section>",
        'css' => "& { padding: var(--section-space, 64px) 0; background: var(--color-primary); color: #fff; text-align: center; }\nh2 { color: inherit; margin: 0 0 .5em; }\n.btn { margin-top: 1em; }"];

    $r->get('/components', static function () {
        Auth::require('manage_content_model');
        admin_view('components', ['components' => Components::all(), 'title' => 'Components']);
    });
    $r->get('/components/new', static function () use ($blank) {
        Auth::require('manage_content_model');
        $draft = Session::takeValue('component_draft');
        admin_view('component-edit', ['c' => is_array($draft) ? $draft + $blank : $blank, 'isNew' => true, 'title' => 'New component']);
    });
    $r->get('/components/{name:[a-z][a-z0-9-]+}', static function (string $name) use ($blank) {
        Auth::require('manage_content_model');
        $c = Components::find($name) ?? admin_404();
        $draft = Session::takeValue('component_draft');
        admin_view('component-edit', ['c' => is_array($draft) ? $draft + $c : $c, 'isNew' => false, 'usage' => Components::usage($name),
            'versions' => count(Components::versions($name)), 'title' => 'Edit component']);
    });
    $r->post('/components/save', static function () {
        Auth::require('manage_content_model');
        $isNew = !(bool)input('existing');
        $in = ['name' => strtolower(trim((string)input('name', ''))), 'label' => (string)input('label', ''), 'kind' => (string)input('kind', 'section'),
            'description' => (string)input('description', ''), 'html' => (string)input('html', ''), 'css' => (string)input('css', ''), 'scoped' => (bool)input('scoped')];
        if ($isNew && Components::find($in['name'])) {
            Session::flash('error', 'A component named "' . $in['name'] . '" exists already. Choose another name.');
            Session::putValue('component_draft', $in);
            redirect(admin_url('components/new'));
        }
        if (in_array($in['name'], ['new', 'save'], true)) {
            Session::flash('error', 'Choose another name.');
            Session::putValue('component_draft', $in);
            redirect(admin_url('components/new'));
        }
        try {
            $res = Components::save($in);
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
            Session::putValue('component_draft', $in);
            redirect(admin_url($isNew ? 'components/new' : 'components/' . $in['name']));
        }
        log_activity('component_saved', $res['name']);
        Session::flash('success', $res['created'] ? 'Component created.' : 'Component saved.' . ($res['synced'] ? ' ' . $res['synced'] . ' page(s) updated.' : ''));
        redirect(admin_url('components/' . $res['name']));
    });
    $r->post('/components/{name:[a-z][a-z0-9-]+}/undo', static function (string $name) {
        Auth::require('manage_content_model');
        Components::find($name) ?? admin_404();
        $ok = Components::undo($name);
        Session::flash($ok ? 'success' : 'error', $ok ? 'Previous version restored. Pages using it follow.' : 'There is no earlier version.');
        redirect(admin_url('components/' . $name));
    });
    $r->post('/components/{name:[a-z][a-z0-9-]+}/delete', static function (string $name) {
        Auth::require('manage_content_model');
        Components::find($name) ?? admin_404();
        Components::delete($name);
        log_activity('component_deleted', $name);
        Session::flash('success', 'Component deleted. Pages that used it keep its last look.');
        redirect(admin_url('components'));
    });
    // The saved design with its default content, on the site's design system (for the editor's preview frame).
    $r->get('/components/{name:[a-z][a-z0-9-]+}/preview', static function (string $name) {
        Auth::require('manage_content_model');
        Components::find($name) ?? admin_404();
        $html = Components::renderTag($name, []);
        echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Preview</title>'
            . DesignSystem::head() . '<style>body{margin:0}</style></head><body>' . $html . '</body></html>';
    });
};
