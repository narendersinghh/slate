<?php
use Slate\Ai;
use Slate\Auth;
use Slate\ContentModel;
use Slate\Csrf;
use Slate\Modules;
use Slate\Options;
use Slate\Session;

$user = Auth::user();
$current = '/' . trim((string)preg_replace('#^' . preg_quote(admin_url(), '#') . '#', '', parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? ''), '/');
$is = static fn(string $prefix): bool => $prefix === '/' ? $current === '/' : str_starts_with($current . '/', rtrim($prefix, '/') . '/');
$update = Auth::can('manage_updates') ? \Slate\Updater::info() : null;
$hasUpdate = $update && \Slate\Updater::available($update);
$updateLabel = $hasUpdate ? \Slate\Updater::label($update) : '';
$flashes = Session::takeFlash();
$uiTheme = $_COOKIE['slate_ui'] ?? (($_COOKIE['slate_theme'] ?? '') === 'dark' ? 'dark' : 'mixed');
$uiTheme = in_array($uiTheme, ['mixed', 'light', 'dark'], true) ? $uiTheme : 'mixed';
$userName = $user['display_name'] ?: $user['username'];
$navItem = static function (string $href, string $iconName, string $label, bool $active, string $extra = '') {
    return '<a class="nav-link' . ($active ? ' active' : '') . '" href="' . e($href) . '"' . ($active ? ' aria-current="page"' : '') . '>'
        . icon($iconName) . '<span>' . e($label) . '</span>' . $extra . '</a>';
};
?><!doctype html>
<html lang="en" data-theme="<?= e($uiTheme) ?>" data-mode="<?= $uiTheme === 'dark' ? 'dark' : 'light' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?= \Slate\ErrorLog::script('admin') ?>
<title><?= e(($title ?? 'Dashboard') . ' ‹ ' . Options::get('site_title') . ' · Slate') ?></title>
<link rel="preload" href="<?= e(url('admin/assets/fonts/inter.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="icon" type="image/svg+xml" href="<?= e(url('admin/assets/brand/favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('admin/assets/admin.css')) ?>">
<?= \Slate\DesignSystem::adminCss() ?>
<script>
try{if(localStorage.getItem('slate_nav')==='collapsed')document.documentElement.classList.add('nav-collapsed')}catch(e){}
window.SLATE = <?= json_encode([
    'admin' => admin_url(), 'api' => admin_url('api'), 'csrf' => Csrf::token(), 'site' => url(),
    'ai' => Ai::enabled() && Auth::can('use_ai'), 'aiActions' => array_map(static fn($a) => $a['label'], Ai::ACTIONS),
    'user' => ['id' => $user['id'], 'name' => $user['display_name']],
    'forms' => ContentModel::type('form') !== null,
], JSON_UNESCAPED_SLASHES) ?>;
</script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<a class="skip" href="#main">Skip to content</a>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <a href="<?= e(admin_url()) ?>" class="brand-link">
        <?= icon_logo(34) ?>
      </a>
      <button class="icon-btn nav-collapse" type="button" data-action="collapse-nav" aria-label="Collapse sidebar"><?= icon('chevron-left', 16) ?></button>
    </div>
    <nav class="nav" aria-label="Main">
      <?= $navItem(admin_url(), 'grid', 'Dashboard', $is('/')) ?>

      <?php if (Auth::can('edit_posts') || Auth::can('upload_media')): ?>
      <div class="nav-label">Content</div>
      <?php endif; ?>
      <?php if (Auth::can('edit_posts')): foreach (ContentModel::types() as $slug => $t): if (empty($t['show_in_menu'])) continue;
          $taxes = Auth::can('manage_terms') ? ContentModel::taxonomiesFor($slug) : [];
          $open = $is("/content/$slug") || array_filter(array_keys($taxes), static fn($tx) => $is("/terms/$tx")); ?>
        <div class="nav-group<?= $open ? ' open' : '' ?>" data-nav-group="type-<?= e($slug) ?>">
          <?= $navItem(admin_url("content/$slug"), $t['icon'] ?? 'file', $t['plural'], (bool)$open, '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show ' . e(strtolower($t['plural'])) . ' menu">' . icon('chevron-down', 14) . '</button>') ?>
          <div class="nav-sub">
            <a href="<?= e(admin_url("content/$slug")) ?>" class="<?= $current === "/content/$slug" ? 'active' : '' ?>">All <?= e(strtolower($t['plural'])) ?></a>
            <a href="<?= e(admin_url("content/$slug/new")) ?>" class="<?= $current === "/content/$slug/new" ? 'active' : '' ?>">Add new</a>
            <?php foreach ($taxes as $tx => $tdef): ?>
              <a href="<?= e(admin_url("terms/$tx")) ?>" class="<?= $is("/terms/$tx") ? 'active' : '' ?>"><?= e($tdef['plural']) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; endif; ?>
      <?php if (Auth::can('upload_media')): ?>
        <?= $navItem(admin_url('media'), 'image', 'Media', $is('/media')) ?>
      <?php endif; ?>

      <?php if (Auth::can('manage_content_model') || admin_can_settings('appearance')): ?>
      <div class="nav-label">Design</div>
      <?php if (admin_can_settings('appearance')): $ot = \Slate\Settings::tabs()['appearance']; $ob = '/' . \Slate\Settings::STANDALONE['appearance']; ?>
        <div class="nav-group<?= $is($ob) ? ' open' : '' ?>" data-nav-group="appearance">
          <?= $navItem(\Slate\Settings::url('appearance'), $ot['icon'], $ot['label'], $is($ob), '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show ' . e(strtolower($ot['label'])) . ' menu">' . icon('chevron-down', 14) . '</button>') ?>
          <div class="nav-sub">
            <?php foreach ($ot['sections'] as $osk => $os): ?><a href="<?= e(\Slate\Settings::url('appearance', $osk)) ?>" class="<?= $is($ob . '/' . $osk) ? 'active' : '' ?>"><?= e($os['label']) ?></a><?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
      <?php if (Auth::can('manage_content_model')): ?>
        <?= $navItem(admin_url('templates'), 'code', 'Templates', $is('/templates')) ?>
        <?= $navItem(admin_url('components'), 'layers', 'Components', $is('/components')) ?>
      <?php endif; ?>
      <?php endif; ?>

      <?php if (admin_can_settings('seo') || \Slate\Popups::canManage()): ?>
      <div class="nav-label">Marketing</div>
      <?php if (admin_can_settings('seo')): $ot = \Slate\Settings::tabs()['seo']; $ob = '/' . \Slate\Settings::STANDALONE['seo']; ?>
        <div class="nav-group<?= $is($ob) ? ' open' : '' ?>" data-nav-group="seo">
          <?= $navItem(\Slate\Settings::url('seo'), $ot['icon'], $ot['label'], $is($ob), '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show ' . e(strtolower($ot['label'])) . ' menu">' . icon('chevron-down', 14) . '</button>') ?>
          <div class="nav-sub">
            <?php foreach ($ot['sections'] as $osk => $os): ?><a href="<?= e(\Slate\Settings::url('seo', $osk)) ?>" class="<?= $is($ob . '/' . $osk) ? 'active' : '' ?>"><?= e($os['label']) ?></a><?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
      <?php if (\Slate\Popups::canManage()): ?>
        <?= $navItem(admin_url('popups'), 'layers', 'Popups', $is('/popups')) ?>
      <?php endif; ?>
      <?php endif; ?>

      <?php
      // Modules: one entry per module, its pages (and settings) underneath.
      $modGroups = [];
      foreach (Modules::adminGroups() as $mslug => $g) {
          $links = [];
          $badge = 0;
          foreach ($g['pages'] as $mp) {
              if (!Auth::can($mp['cap'])) continue;
              $n = isset($mp['badge']) && is_callable($mp['badge']) ? (int)($mp['badge'])() : 0;
              $badge += $n;
              $links[] = ['href' => admin_url('m/' . $mp['slug']), 'label' => $mp['label'], 'active' => $is('/m/' . $mp['slug']), 'badge' => $n, 'icon' => $mp['icon']];
          }
          if ($g['settings'] && Auth::can($g['settings']['cap'])) {
              $sp = $g['settings'];
              $href = isset($sp['url']) ? admin_url($sp['url']) : admin_url('m/' . $sp['slug']);
              $links[] = ['href' => $href, 'label' => 'Settings', 'active' => isset($sp['url']) ? $is('/' . $sp['url']) : $is('/m/' . $sp['slug']), 'badge' => 0, 'icon' => 'settings'];
          }
          if ($links) {
              $modGroups[$mslug] = $g + ['links' => $links, 'badge' => $badge];
          }
      }
      $countHtml = static fn(int $n) => $n > 0 ? '<span class="nav-count">' . ($n > 99 ? '99+' : $n) . '</span>' : '';
      if ($modGroups || Auth::can('manage_modules')): ?>
      <div class="nav-label">Modules</div>
      <?php foreach ($modGroups as $mslug => $g):
          $active = (bool)array_filter($g['links'], static fn($l) => $l['active']);
          if (count($g['links']) === 1): $l = $g['links'][0]; ?>
            <?= $navItem($l['href'], $g['icon'], $g['name'], $active, $countHtml($l['badge'])) ?>
          <?php else: ?>
          <div class="nav-group<?= $active ? ' open' : '' ?>" data-nav-group="mod-<?= e($mslug) ?>">
            <?= $navItem($g['links'][0]['href'], $g['icon'], $g['name'], $active, $countHtml($g['badge']) . '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show ' . e($g['name']) . ' menu">' . icon('chevron-down', 14) . '</button>') ?>
            <div class="nav-sub">
              <?php foreach ($g['links'] as $l): ?>
                <a href="<?= e($l['href']) ?>" class="<?= $l['active'] ? 'active' : '' ?>"><?= e($l['label']) ?><?= $countHtml($l['badge']) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
      <?php endforeach; ?>
      <?php if (Auth::can('manage_modules')): ?>
        <?= $navItem(admin_url('modules'), 'puzzle', 'Manage modules', $is('/modules')) ?>
      <?php endif; ?>
      <?php endif; ?>

      <?php $canImport = Auth::can('edit_posts') && Auth::can('unfiltered_html'); $canAi = admin_can_settings('ai'); if ($canImport || $canAi): ?>
      <div class="nav-label">Tools</div>
      <?php if ($canAi): $ot = \Slate\Settings::tabs()['ai']; $ob = '/' . \Slate\Settings::STANDALONE['ai']; ?>
        <div class="nav-group<?= $is($ob) ? ' open' : '' ?>" data-nav-group="ai">
          <?= $navItem(\Slate\Settings::url('ai'), $ot['icon'], $ot['label'], $is($ob), '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show AI menu">' . icon('chevron-down', 14) . '</button>') ?>
          <div class="nav-sub">
            <?php foreach ($ot['sections'] as $osk => $os): ?><a href="<?= e(\Slate\Settings::url('ai', $osk)) ?>" class="<?= $is($ob . '/' . $osk) ? 'active' : '' ?>"><?= e($os['label']) ?></a><?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
      <?php if ($canImport): ?><?= $navItem(admin_url('import'), 'upload', 'Import pages', $is('/import')) ?><?php endif; ?>
      <?php endif; ?>

      <div class="nav-label">Administration</div>
      <?php if (Auth::can('manage_content_model')): ?>
        <div class="nav-group<?= $is('/model') ? ' open' : '' ?>" data-nav-group="model">
          <?= $navItem(admin_url('model/types'), 'layers', 'Content model', $is('/model'), '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show content model menu">' . icon('chevron-down', 14) . '</button>') ?>
          <div class="nav-sub">
            <a href="<?= e(admin_url('model/types')) ?>" class="<?= $is('/model/types') ? 'active' : '' ?>">Post types</a>
            <a href="<?= e(admin_url('model/taxonomies')) ?>" class="<?= $is('/model/taxonomies') ? 'active' : '' ?>">Taxonomies</a>
            <a href="<?= e(admin_url('model/fields')) ?>" class="<?= $is('/model/fields') ? 'active' : '' ?>">Custom fields</a>
          </div>
        </div>
      <?php endif; ?>
      <?php if (Auth::can('manage_users')): ?>
        <?= $navItem(admin_url('users'), 'users', 'Users', $is('/users')) ?>
      <?php endif; ?>
      <?php if (admin_can_settings('logs')): $logOpen = \Slate\ErrorLog::counts()['open']; $lt = \Slate\Settings::tabs()['logs']; ?>
        <div class="nav-group<?= $is('/logs') ? ' open' : '' ?>" data-nav-group="logs">
          <?= $navItem(\Slate\Settings::url('logs'), $lt['icon'], $lt['label'], $is('/logs'), ($logOpen ? '<span class="nav-count" title="' . $logOpen . ' open error' . ($logOpen === 1 ? '' : 's') . '">' . ($logOpen > 99 ? '99+' : $logOpen) . '</span>' : '') . '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show logs menu">' . icon('chevron-down', 14) . '</button>') ?>
          <div class="nav-sub">
            <?php foreach ($lt['sections'] as $lk => $ls): ?><a href="<?= e(\Slate\Settings::url('logs', $lk)) ?>" class="<?= $is('/logs/' . $lk) ? 'active' : '' ?>"><?= e($ls['label']) ?><?= $lk === 'errors' && $logOpen ? ' <span class="nav-count">' . ($logOpen > 99 ? '99+' : $logOpen) . '</span>' : '' ?></a><?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
      <?php $setOpen = $is('/settings'); ?>
      <div class="nav-group<?= $setOpen ? ' open' : '' ?>" data-nav-group="settings">
        <?= $navItem(admin_url('settings'), 'settings', 'Settings', $setOpen, ($hasUpdate ? '<span class="badge-dot" title="Update available"></span>' : '') . '<button type="button" class="nav-toggle" data-nav-toggle aria-label="Show settings menu">' . icon('chevron-down', 14) . '</button>') ?>
        <div class="nav-sub">
          <?php foreach (\Slate\Settings::settingsTabs() as $stk => $st): if (!admin_can_settings($stk) || $stk === 'modules') continue; ?>
            <a href="<?= e(\Slate\Settings::url($stk)) ?>" class="<?= $is("/settings/$stk") ? 'active' : '' ?>"><?= e($st['label']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </nav>
    <div class="sidebar-foot">
      <a class="sb-user" href="<?= e(admin_url('profile')) ?>" title="Profile & security">
        <span class="avatar avatar-sm"><?= e(mb_strtoupper(mb_substr($userName, 0, 1))) ?></span>
        <span class="sb-user-text"><strong><?= e($userName) ?></strong><small><?= e(\Slate\Roles::label($user['role'])) ?></small></span>
        <?= icon('chevron-right', 15) ?>
      </a>
      <div class="sb-version"><span>Slate <?= e(SLATE_VERSION) ?></span><?php if ($hasUpdate): ?><a href="<?= e(admin_url('settings/system/updates')) ?>" class="pill pill-accent">Update <?= e($updateLabel) ?></a><?php endif; ?></div>
    </div>
  </aside>
  <div class="sidebar-backdrop" data-action="close-nav"></div>

  <div class="main-wrap">
    <header class="topbar">
      <button class="icon-btn mobile-only" type="button" data-action="open-nav" aria-label="Open menu"><?= icon('menu') ?></button>
      <button class="search-trigger" type="button" data-action="palette">
        <?= icon('search', 16) ?><span>Search or jump to…</span><kbd>⌘K</kbd>
      </button>
      <div class="topbar-actions">
        <?php $aiWays = require __DIR__ . '/partials/ai-ways.php'; if ($aiWays): ?>
        <div class="dropdown">
          <button class="btn btn-sm ai-menu-btn" type="button" data-dropdown data-ai-menu aria-label="Build with AI"><?= icon('sparkles', 16) ?> <span class="hide-sm">Build with AI</span></button>
          <div class="dropdown-menu dropdown-right ai-menu">
            <div class="ai-menu-head"><strong>Build with AI</strong><small>Ways to work with AI in Slate. Everything AI makes starts as a draft.</small></div>
            <?php foreach ($aiWays as $w): ?>
            <?php if ($w['goraiya']): ?><button type="button" class="ai-way" data-goraiya-open><?php else: ?><a class="ai-way" href="<?= e($w['href']) ?>"><?php endif; ?>
              <span class="ai-way-ic"><?= icon($w['icon'], 17) ?></span>
              <span class="ai-way-text"><b><?= e($w['title']) ?><?php if ($w['state'] !== ''): ?> <em class="ai-state<?= $w['on'] ? ' is-on' : '' ?>"><?= e($w['state']) ?></em><?php endif; ?></b><small><?= e($w['text']) ?></small></span>
              <?= icon('chevron-right', 15) ?>
            <?= $w['goraiya'] ? '</button>' : '</a>' ?>
            <?php endforeach; ?>
            <div class="ai-menu-foot"><span class="muted">Shortcut: Ctrl/⌘ J opens Goraiya</span><?php if (admin_can_settings('ai')): ?><a href="<?= e(\Slate\Settings::url('ai')) ?>">AI settings</a><?php endif; ?></div>
          </div>
        </div>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm hide-sm" href="<?= e(url()) ?>" target="_blank" rel="noopener"><?= icon('external', 15) ?> View site</a>
        <?php if (Auth::can('edit_posts')): ?>
        <div class="dropdown">
          <button class="btn btn-primary btn-sm" type="button" data-dropdown><?= icon('plus', 15) ?> <span class="hide-sm">New</span></button>
          <div class="dropdown-menu">
            <?php foreach (ContentModel::types() as $slug => $t): if (empty($t['show_in_menu'])) continue; ?>
              <a href="<?= e(admin_url("content/$slug/new")) ?>"><?= icon($t['icon'] ?? 'file', 15) ?> <?= e($t['singular']) ?></a>
            <?php endforeach; ?>
            <?php if (Auth::can('upload_media')): ?><a href="<?= e(admin_url('media')) ?>#upload"><?= icon('upload', 15) ?> Upload media</a><?php endif; ?>
            <?php if (Auth::can('manage_users')): ?><a href="<?= e(admin_url('users/new')) ?>"><?= icon('user', 15) ?> User</a><?php endif; ?>
          </div>
        </div>
        <?php endif; ?>
        <?php if (Auth::can('manage_settings')): ?>
        <div class="dropdown hide-sm">
          <button class="icon-btn" type="button" data-dropdown aria-label="Settings" title="Settings"><?= icon('settings') ?></button>
          <div class="dropdown-menu dropdown-right settings-menu">
            <div class="dropdown-head"><strong>Settings</strong><small>Ctrl/⌘ K finds any setting</small></div>
            <a href="<?= e(admin_url('settings')) ?>"><?= icon('grid', 15) ?> Overview</a>
            <?php foreach (\Slate\Settings::tabs() as $stk => $st): if (!admin_can_settings($stk)) continue; ?>
              <a href="<?= e(\Slate\Settings::url($stk)) ?>"><?= icon($st['icon'], 15) ?> <?= e($st['label']) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
        <div class="dropdown">
          <button class="icon-btn" type="button" data-dropdown aria-label="Theme" title="Theme"><span class="show-light"><?= icon('sun') ?></span><span class="show-dark"><?= icon('moon') ?></span></button>
          <div class="dropdown-menu dropdown-right theme-menu">
            <div class="dropdown-head"><strong>Theme</strong><small>How the dashboard looks to you</small></div>
            <?php foreach (['mixed' => ['Mixed', 'Dark menu and highlights, light pages'], 'light' => ['Light', 'Light everywhere'], 'dark' => ['Dark', 'Dark everywhere']] as $tk => [$tl, $th]): ?>
            <button type="button" data-action="theme" data-theme-value="<?= $tk ?>" class="theme-opt<?= $uiTheme === $tk ? ' is-on' : '' ?>" aria-pressed="<?= $uiTheme === $tk ? 'true' : 'false' ?>"><span class="theme-swatch theme-swatch-<?= $tk ?>" aria-hidden="true"><i></i><i></i></span><span><b><?= $tl ?></b><small><?= $th ?></small></span><?= icon('check', 15) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="dropdown">
          <button class="avatar" type="button" data-dropdown aria-label="Account menu"><?= e(mb_strtoupper(mb_substr($userName, 0, 1))) ?></button>
          <div class="dropdown-menu dropdown-right">
            <div class="dropdown-head"><strong><?= e($user['display_name']) ?></strong><small><?= e(\Slate\Roles::label($user['role'])) ?></small></div>
            <a href="<?= e(admin_url('profile')) ?>"><?= icon('user', 15) ?> Profile & security</a>
            <a href="<?= e(admin_url('logout')) ?>?_csrf=<?= e(Csrf::token()) ?>"><?= icon('logout', 15) ?> Sign out</a>
          </div>
        </div>
      </div>
    </header>

    <main id="main" class="main">
      <?php if ($hasUpdate && !str_starts_with($current, '/settings/system/updates')): ?>
      <div class="update-notice" data-update-notice="<?= e($updateLabel) ?>" hidden><?= icon('download', 17) ?>
        <div><strong>Slate <?= e($updateLabel) ?> is available<?= ($update['channel'] ?? '') === 'beta' ? ' (Beta)' : '' ?>.</strong> <span class="muted">You are on <?= e(SLATE_VERSION) ?>. Nothing changes until you update.</span></div>
        <form method="post" action="<?= e(admin_url('system/updates/install')) ?>" data-busy="Updating Slate…"><?= csrf_field() ?>
          <button class="btn btn-sm btn-primary" data-confirm="Update Slate to <?= e($updateLabel) ?> now? A backup of the current core is made first."><?= icon('download', 14) ?> Update now</button></form>
        <a class="btn btn-sm btn-ghost" href="<?= e(admin_url('settings/system/updates')) ?>">What's new</a>
        <button type="button" class="icon-btn" data-update-dismiss aria-label="Hide until the next update" title="Hide until the next update"><?= icon('x', 15) ?></button></div>
      <script>(function(){var n=document.querySelector('[data-update-notice]'),k='slate_upd_hide',v=n.dataset.updateNotice;try{if(localStorage.getItem(k)===v)return}catch(e){}n.hidden=false;n.querySelector('[data-update-dismiss]').onclick=function(){n.remove();try{localStorage.setItem(k,v)}catch(e){}}})();</script>
      <?php endif; ?>
      <?= $__content ?>
    </main>
  </div>
</div>

<div class="toasts" id="toasts" aria-live="polite">
  <?php foreach ($flashes as $f): ?>
    <div class="toast toast-<?= e($f['type']) ?>"><?= icon($f['type'] === 'error' ? 'alert' : ($f['type'] === 'success' ? 'check' : 'info'), 16) ?><span><?= e($f['message']) ?></span></div>
  <?php endforeach; ?>
</div>

<?php if (Auth::can('use_ai') && Auth::can('edit_posts')):
    $aiReady = \Slate\Ai::enabled();
    $postId = preg_match('#/content/[a-z0-9_-]+/(\d+)#', $current, $pm) ? (int)$pm[1] : 0;
    $ctxPost = $postId ? \Slate\Posts::find($postId) : null;
    $preset = $aiReady ? \Slate\Ai::preset() : null;
    $starts = [
        ['file', 'Create a page', 'A homepage, About, a landing page, in your style', 'Create a page for '],
        ['code', 'Design a template', 'How every blog post, leader or listing looks', 'Design the template for '],
        ['edit', $ctxPost ? 'Improve this page' : 'Improve a page', $ctxPost ? 'Better copy, structure and calls to action' : 'Name the page and what should change', $ctxPost ? 'Improve this page: ' : 'Improve the page '],
        ['list', 'Show live content', 'Latest posts, leaders or terms in a list', 'Make the list on this page show '],
    ]; ?>
<div class="goraiya-backdrop" data-goraiya-close hidden></div>
<aside class="goraiya" id="goraiya" hidden aria-label="Goraiya, AI assistant" data-url="<?= e(admin_url('goraiya')) ?>" data-connect="<?= e(admin_url('goraiya/connect')) ?>"
       data-ready="<?= $aiReady ? '1' : '0' ?>" data-post="<?= $postId ?>" data-user="<?= (int)$user['id'] ?>">
  <header class="goraiya-head">
    <span class="goraiya-logo"><?= icon('sparrow', 19) ?></span>
    <div class="goraiya-id"><strong>Goraiya</strong>
      <small data-goraiya-status><?php if ($aiReady): ?><span class="goraiya-dot"></span> <?= e($preset['label'] ?? 'Connected') ?><?php else: ?>Not connected yet<?php endif; ?></small></div>
    <button class="icon-btn" type="button" data-goraiya-new title="New conversation" aria-label="New conversation"><?= icon('plus', 17) ?></button>
    <button class="icon-btn" type="button" data-goraiya-close title="Close (Esc)" aria-label="Close"><?= icon('x', 17) ?></button>
  </header>
  <div class="goraiya-body" data-goraiya-log>
    <?php if (!$aiReady): ?>
    <div class="goraiya-setup" data-goraiya-setup>
      <div class="goraiya-hero"><span class="goraiya-hero-mark"><?= icon('sparrow', 30) ?></span>
        <h2>Connect an AI to meet Goraiya</h2>
        <p class="muted">Goraiya writes pages in your site's style, designs templates and improves your copy. Everything stays a draft until you publish.</p></div>
      <?php if (Auth::can('manage_settings')): ?>
      <div class="goraiya-setup-card">
        <label class="field"><span>Provider</span><select class="input" data-goraiya-provider>
          <?php foreach (\Slate\Ai::PRESETS as $k => $pr): if ($k === 'custom') continue; ?><option value="<?= e($k) ?>" data-keys="<?= e($pr['keys'] ?? '') ?>"><?= e($pr['label']) ?></option><?php endforeach; ?>
        </select></label>
        <label class="field"><span>API key <a class="goraiya-keylink" href="#" target="_blank" rel="noopener" data-goraiya-keys><?= icon('external', 12) ?> Get a key</a></span>
          <input class="input" type="password" autocomplete="off" data-goraiya-key placeholder="Paste your key"></label>
        <div class="alert" data-goraiya-setup-msg hidden></div>
        <button class="btn btn-primary btn-block" type="button" data-goraiya-connect><?= icon('sparrow', 15) ?> Connect Goraiya</button>
        <p class="muted small"><?= icon('lock', 12) ?> Stored encrypted. Change it any time under AI › Goraiya assistant.</p>
      </div>
      <?php else: ?>
      <p class="goraiya-note">Ask an administrator to connect an AI provider.</p>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="goraiya-welcome" data-goraiya-welcome<?= $aiReady ? '' : ' hidden' ?>>
      <div class="goraiya-hero"><span class="goraiya-hero-mark"><?= icon('sparrow', 30) ?></span>
        <h2>What should we make today?</h2>
        <p class="muted">Pages, templates and changes, in your site's style. Everything starts as a draft.</p></div>
      <div class="goraiya-starts">
        <?php foreach ($starts as [$ic, $t, $hint, $prefill]): ?>
          <button type="button" class="goraiya-start" data-goraiya-prefill="<?= e($prefill) ?>"><span class="goraiya-start-ic"><?= icon($ic, 16) ?></span><strong><?= e($t) ?></strong><small><?= e($hint) ?></small></button>
        <?php endforeach; ?>
      </div>
      <div class="goraiya-try"><span class="small-label">Try asking</span>
        <?php foreach (array_slice(\Slate\Goraiya::suggestions(), 0, 4) as $sg): ?><button type="button" class="goraiya-try-item" data-goraiya-chip><?= icon('chevron-right', 14) ?><span><?= e($sg) ?></span></button><?php endforeach; ?></div>
      <p class="goraiya-note"><?= icon('upload', 14) ?> <span>Already have a design? <a href="<?= e(admin_url('import')) ?>">Import your HTML pages</a>, then edit them by clicking on the page.</span></p>
    </div>
  </div>
  <form class="goraiya-composer" data-goraiya-form<?= $aiReady ? '' : ' hidden' ?>>
    <?php if ($ctxPost): ?><div class="goraiya-context"><?= icon('file', 13) ?> <span>Working on <strong><?= e($ctxPost['title'] ?: 'this item') ?></strong></span></div><?php endif; ?>
    <div class="goraiya-box">
      <textarea rows="1" placeholder="Describe a page, a template or a change" data-goraiya-text aria-label="Message to Goraiya"></textarea>
      <button class="goraiya-send" type="submit" aria-label="Send" title="Send (Enter)"><?= icon('arrow-up', 17) ?></button>
    </div>
    <small class="goraiya-hint">Enter to send, Shift + Enter for a new line. Ctrl/⌘ J opens and closes Goraiya.</small>
  </form>
</aside>
<?php endif; ?>

<div class="palette" id="palette" hidden>
  <div class="palette-box" role="dialog" aria-label="Command palette">
    <div class="palette-input"><?= icon('search', 18) ?><input type="text" placeholder="Search content, settings…" autocomplete="off" aria-label="Search"></div>
    <div class="palette-results" role="listbox"></div>
    <div class="palette-foot"><span><kbd><?= icon('arrow-up', 11) ?></kbd><kbd><?= icon('arrow-down', 11) ?></kbd> navigate</span><span><kbd>↵</kbd> open</span><span><kbd>esc</kbd> close</span></div>
  </div>
</div>

<script src="<?= e(asset_url('admin/assets/admin.js')) ?>"></script>
<script src="<?= e(asset_url('admin/assets/media.js')) ?>"></script>
<?php if (!empty($scripts)) foreach ($scripts as $s): ?><script src="<?= e(asset_url('admin/assets/' . $s)) ?>"></script><?php endforeach; ?>
</body>
</html>
