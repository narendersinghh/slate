<?php
/** The ways to build with AI in Slate, for the top bar's "Build with AI" menu and the dashboard. Returns a list the current user may use. */
use Slate\Auth;

$aiReady = \Slate\Ai::enabled();
$mcpOn = \Slate\Mcp::enabled();
$ways = [];
if (Auth::can('use_ai') && Auth::can('edit_posts')) {
    $ways[] = ['icon' => 'sparrow', 'title' => 'Goraiya, the built-in assistant', 'text' => 'Describe a page, a template or a change. Goraiya writes it in your site’s style.',
        'on' => $aiReady, 'state' => $aiReady ? 'Ready' : 'Needs an AI key', 'goraiya' => true, 'cta' => $aiReady ? 'Open Goraiya' : 'Set up Goraiya', 'href' => ''];
}
if (Auth::can('manage_settings')) {
    $ways[] = ['icon' => 'plug', 'title' => 'Connect Claude, ChatGPT or Cursor', 'text' => 'Your own AI app builds pages, templates and content over MCP, with your permission.',
        'on' => $mcpOn, 'state' => $mcpOn ? 'Connected' : 'Off', 'goraiya' => false, 'cta' => $mcpOn ? 'Manage' : 'Connect an app', 'href' => \Slate\Settings::url('ai', 'connect')];
}
if (Auth::can('edit_posts') && Auth::can('unfiltered_html')) {
    $ways[] = ['icon' => 'upload', 'title' => 'Import HTML pages', 'text' => 'Bring pages made with any AI tool or builder: upload files or paste a link, then edit by clicking.',
        'on' => null, 'state' => '', 'goraiya' => false, 'cta' => 'Import pages', 'href' => admin_url('import')];
}
if (Auth::can('use_ai') && admin_can_settings('ai')) {
    $ways[] = ['icon' => 'edit', 'title' => 'Write with AI in the editor', 'text' => 'Rewrite, shorten, translate and fill in SEO text while you edit, in your brand voice.',
        'on' => $aiReady, 'state' => $aiReady ? 'Ready' : 'Needs an AI key', 'goraiya' => false, 'cta' => 'Brand voice', 'href' => \Slate\Settings::url('ai', 'voice')];
}
return $ways;
