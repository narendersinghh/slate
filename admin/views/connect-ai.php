<?php
/**
 * Connect AI: one screen to let Claude, ChatGPT, Cursor or any MCP client build and extend the site.
 * @var ?string $newKey a key created just now (shown once)
 */
use Slate\Mcp;
use Slate\McpModules;
use Slate\OAuth;

$on = Mcp::enabled();
$oauth = (bool)\Slate\Options::get('mcp_oauth', true);
$endpoint = Mcp::endpoint();
$mode = McpModules::mode();
$canModules = \Slate\Auth::can('manage_modules');
$key = $newKey ?: 'slt_…';
$apps = array_filter(\Slate\Api::keys(\Slate\Auth::id()), static fn($k) => str_starts_with((string)$k['name'], 'AI'));
$drafts = $canModules ? \Slate\ModuleBuilder::drafts() : [];
$json = static fn(array $a): string => (string)json_encode($a, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$snippet = static fn(string $label, string $code): string => '<div class="cai-snip"><span class="row-between"><strong class="small-label">' . e($label) . '</strong>'
    . '<button type="button" class="btn btn-sm" data-copy="' . e($code) . '">' . icon('copy', 14) . ' Copy</button></span><pre><code>' . e($code) . '</code></pre></div>';
$copy = static fn(string $v): string => '<span class="cai-url"><code>' . e($v) . '</code><button type="button" class="btn btn-sm" data-copy="' . e($v) . '">' . icon('copy', 14) . ' Copy</button></span>';
echo \Slate\AdminUi::header('Connect AI', 'Let Claude, ChatGPT, Cursor or any AI agent build this site with every Slate feature, and extend it with new modules.', 'plug');
?>
<div class="cai stack">
  <section class="card cai-status<?= $on ? ' is-on' : '' ?>">
    <div class="card-pad row-between">
      <div class="cai-status-text"><span class="cai-dot"></span><div><strong><?= $on ? 'AI agents can connect' : 'AI connections are off' ?></strong>
        <p class="muted small"><?= $on ? 'The MCP server answers at the address below. Agents act with the permissions of the user who connects them.' : 'Turn it on to connect an AI app. Nothing is shared until you approve each app.' ?></p></div></div>
      <form method="post" action="<?= e(admin_url('connect-ai')) ?>"><?= csrf_field() ?><input type="hidden" name="enabled" value="<?= $on ? '0' : '1' ?>">
        <button class="btn<?= $on ? '' : ' btn-primary' ?>"><?= icon($on ? 'x' : 'check', 15) ?> <?= $on ? 'Turn off' : 'Turn on' ?></button></form>
    </div>
  </section>

  <div class="cai-grid">
    <section class="card">
      <div class="card-head"><h2><?= icon('sparkles', 18) ?> 1. Apps: paste one address</h2></div>
      <div class="card-pad stack">
        <p class="muted small">Claude (web, desktop, mobile), ChatGPT and other apps with “custom connectors”. You sign in here once and approve; no key to copy.</p>
        <?= $copy($endpoint) ?>
        <ul class="cai-steps small">
          <li><strong>Claude</strong>: Settings › Connectors › Add custom connector › paste the address › Connect.</li>
          <li><strong>ChatGPT</strong>: Settings › Apps &amp; Connectors › Advanced › Developer mode, then Create › paste the address, authentication OAuth.</li>
          <li><strong>Others</strong>: add a remote MCP server (Streamable HTTP) with this address; they open the sign-in page by themselves.</li>
        </ul>
        <?php if (!$oauth): ?><div class="banner"><span class="ic"><?= icon('info', 16) ?></span><div>Sign-in for apps is switched off.
          <form method="post" action="<?= e(admin_url('connect-ai')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="oauth" value="1"><button class="link-btn">Switch it on</button></form></div></div><?php endif; ?>
      </div>
    </section>

    <section class="card" id="key">
      <div class="card-head"><h2><?= icon('key', 18) ?> 2. Developer tools: use a key</h2></div>
      <div class="card-pad stack">
        <p class="muted small">Claude Code, Cursor, VS Code, Windsurf, n8n and scripts send a key with each request.</p>
        <?php if ($newKey): ?>
          <div class="banner banner-success"><span class="ic"><?= icon('check', 16) ?></span><div><strong>Your key, shown only once.</strong> The snippets below already contain it.
            <?= $copy($newKey) ?></div></div>
        <?php else: ?>
          <form method="post" action="<?= e(admin_url('connect-ai/key')) ?>" class="cai-keyform"><?= csrf_field() ?>
            <input class="input input-sm" name="name" placeholder="Name, e.g. Claude Code" maxlength="80">
            <select class="input input-sm" name="scope"><option value="write">Read &amp; build</option><option value="read">Read only</option></select>
            <button class="btn btn-sm btn-primary"><?= icon('plus', 14) ?> Create key</button></form>
        <?php endif; ?>
        <?= $snippet('Claude Code', 'claude mcp add --transport http slate ' . $endpoint . ' --header "Authorization: Bearer ' . $key . '"') ?>
        <?= $snippet('Cursor, VS Code, Windsurf and other MCP clients', $json(['mcpServers' => ['slate' => ['type' => 'http', 'url' => $endpoint, 'headers' => ['Authorization' => "Bearer $key"]]]])) ?>
        <?= $snippet('Clients without remote servers (needs Node.js)', $json(['mcpServers' => ['slate' => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $endpoint, '--header', 'Authorization:Bearer ' . $key]]]])) ?>
      </div>
    </section>
  </div>

  <section class="card">
    <div class="card-head"><h2><?= icon('puzzle', 18) ?> Modules written by AI</h2></div>
    <div class="card-pad stack">
      <p class="muted small">Agents can install official modules and write new ones to add features (bookings, directories, calculators, integrations…).
        Modules run code on your server, so choose how much they may do. Only administrators' connections can use module tools.</p>
      <?php if ($canModules): ?>
      <form method="post" action="<?= e(admin_url('connect-ai')) ?>" class="cai-modes"><?= csrf_field() ?>
        <?php foreach (['review' => ['Review first (recommended)', 'Agents save modules as drafts. You see the code check and click Install.'],
            'install' => ['Let agents install', 'Agents install, update and switch modules on and off. Updates are backed up and undone automatically if they fail.'],
            'off' => ['Not allowed', 'Agents can only list modules.']] as $v => [$l, $h]): ?>
          <label class="cai-mode<?= $mode === $v ? ' is-active' : '' ?>"><input type="radio" name="modules" value="<?= $v ?>"<?= $mode === $v ? ' checked' : '' ?> onchange="this.form.submit()">
            <span><strong><?= e($l) ?></strong><small class="muted"><?= e($h) ?></small></span></label>
        <?php endforeach; ?>
        <noscript><button class="btn btn-sm">Save</button></noscript>
      </form>
      <?php if ($drafts): ?>
        <div><strong class="small-label">Waiting for your review</strong>
          <ul class="list list-compact"><?php foreach ($drafts as $id => $d): ?>
            <li><a class="list-main" href="<?= e(admin_url("modules/draft/$id")) ?>"><?= icon('puzzle', 15) ?><span><strong><?= e($d['name'] ?? $d['slug'] ?? 'Module') ?></strong>
              <small><?= e(mb_substr((string)($d['notes'] ?? $d['request'] ?? ''), 0, 140)) ?></small></span></a>
              <a class="btn btn-sm" href="<?= e(admin_url("modules/draft/$id")) ?>">Review</a></li>
          <?php endforeach; ?></ul></div>
      <?php endif; ?>
      <?php else: ?><p class="muted small">Only administrators can change this.</p><?php endif; ?>
    </div>
  </section>

  <div class="cai-grid">
    <section class="card">
      <div class="card-head"><h2><?= icon('message', 18) ?> Things to ask</h2></div>
      <div class="card-pad">
        <ul class="cai-asks">
          <?php foreach (['Look at my site and build a complete website for a dental clinic in Pune: design system, services as a content type, home, about, services and contact pages, menus and SEO.',
              'Redesign the home page in my brand colours and make every text editable on the page.',
              'Add a Projects section with a gallery, client and year fields, an archive page and a filter by category.',
              'Install the Forms module and put a contact form with a phone field on the Contact page.',
              'Write a module for appointment bookings with time slots, an admin list and email confirmations.',
              'Make a backup, then improve the SEO titles and descriptions of every page.'] as $q): ?>
            <li><span><?= e($q) ?></span><button type="button" class="icon-btn" data-copy="<?= e($q) ?>" title="Copy" aria-label="Copy"><?= icon('copy', 14) ?></button></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>

    <section class="card" id="connected">
      <div class="card-head"><h2><?= icon('shield', 18) ?> Connected apps</h2></div>
      <div class="card-pad stack">
        <?php if ($apps): ?>
          <ul class="list list-compact"><?php foreach ($apps as $k): ?>
            <li><span class="list-main"><?= icon('plug', 15) ?><span><strong><?= e($k['name']) ?></strong>
              <small><?= $k['scope'] === 'write' ? 'Read &amp; build' : 'Read only' ?> · <?= $k['last_used'] ? 'used ' . e(time_ago($k['last_used'])) : 'not used yet' ?></small></span></span>
              <form method="post" action="<?= e(admin_url('connect-ai/revoke/' . (int)$k['id'])) ?>"><?= csrf_field() ?>
                <button class="btn btn-sm btn-ghost btn-danger" data-confirm="Disconnect <?= e($k['name']) ?>?">Disconnect</button></form></li>
          <?php endforeach; ?></ul>
        <?php else: ?><p class="muted small">No AI app is connected with your account yet.</p><?php endif; ?>
        <p class="muted small">Every change an agent makes keeps a revision and appears in the activity log; new content stays a draft unless you ask to publish.
          More options: <a href="<?= e(\Slate\Settings::url('integrations', 'mcp')) ?>">Settings › Integrations › AI agents</a> · guide: <code>docs/mcp.md</code>.</p>
      </div>
    </section>
  </div>
</div>
