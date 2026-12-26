<?php
/**
 * AI › Connect AI apps: switch the MCP server on, pick an app, follow 2-3 steps. Rendered inside the settings form,
 * so actions use formaction buttons. Options (modules, sign-in) are the section's fields, shown below.
 */
use Slate\Mcp;

$on = Mcp::enabled();
$endpoint = Mcp::endpoint();
$site = (string)\Slate\Options::get('site_title', 'My site');
$name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($site)), '-') ?: 'slate';
$newKey = \Slate\Session::takeValue('connect_ai_key');
$app = (string)\Slate\Session::takeValue('connect_ai_app') ?: 'claude';
$apps = array_filter(\Slate\Api::keys(\Slate\Auth::id()), static fn($k) => str_starts_with((string)$k['name'], 'AI'));
$drafts = \Slate\Auth::can('manage_modules') ? \Slate\ModuleBuilder::drafts() : [];
$act = static fn(string $p): string => e(admin_url('connect-ai' . $p));
$copy = static fn(string $v, string $label = 'Copy'): string => '<span class="aic-copy"><code>' . e($v) . '</code><button type="button" class="btn btn-sm" data-copy="' . e($v) . '">' . icon('copy', 14) . ' ' . e($label) . '</button></span>';
$code = static fn(string $v): string => '<div class="aic-code"><pre><code>' . e($v) . '</code></pre><button type="button" class="btn btn-sm" data-copy="' . e($v) . '">' . icon('copy', 14) . ' Copy</button></div>';
$keyBtn = static fn(string $for): string => '<button class="btn btn-sm" type="submit" name="app" value="' . e($for) . '" formaction="' . e(admin_url('connect-ai/key')) . '" formnovalidate>' . icon('key', 14) . ' Create a key</button>';
$keyBox = static function (string $for) use ($newKey, $app, $copy): string {
    return $newKey && $app === $for ? '<div class="aic-key">' . icon('check', 15) . '<div><strong>Your key, shown only once</strong> (already filled in below).' . $copy($newKey) . '</div></div>' : '';
};
$k = $newKey ?: 'YOUR_KEY';
$cursor = 'cursor://anysphere.cursor-deeplink/mcp/install?name=' . rawurlencode($name) . '&config=' . base64_encode((string)json_encode(['url' => $endpoint], JSON_UNESCAPED_SLASHES));
$vscode = 'vscode:mcp/install?' . rawurlencode((string)json_encode(['name' => $name, 'type' => 'http', 'url' => $endpoint], JSON_UNESCAPED_SLASHES));
$tabs = ['claude' => ['Claude', 'sparkles', 'Web, desktop & mobile'], 'chatgpt' => ['ChatGPT', 'message', 'Plus, Pro & Business'], 'code' => ['Claude Code', 'code', 'Terminal'],
    'cursor' => ['Cursor', 'edit', 'One click'], 'vscode' => ['VS Code', 'columns', 'One click'], 'other' => ['Any other app', 'plug', 'n8n, scripts, …']];
$step = static fn(int $n, string $html): string => '<li><span class="aic-n">' . $n . '</span><div>' . $html . '</div></li>';
?>
<div class="aic">
  <section class="aic-hero<?= $on ? ' is-on' : '' ?>">
    <span class="aic-hero-icon"><?= icon('sparkles', 26) ?></span>
    <div class="aic-hero-text">
      <h2>Let AI build and run your website</h2>
      <p class="muted">Connect Claude, ChatGPT, Cursor or any AI app. It can design pages, set up content types, menus, SEO and forms, and add features
        with modules, using every Slate feature. You approve each app, it works with your permissions, and new pages stay drafts until you publish.</p>
    </div>
    <div class="aic-switch">
      <?php if ($on): ?>
        <span class="aic-state"><span class="aic-dot"></span> On</span>
        <button class="btn btn-sm btn-ghost" type="submit" name="enabled" value="0" formaction="<?= $act('') ?>" formnovalidate data-confirm="Turn off? Connected AI apps stop working until you turn it on again.">Turn off</button>
      <?php else: ?>
        <button class="btn btn-primary btn-lg" type="submit" name="enabled" value="1" formaction="<?= $act('') ?>" formnovalidate><?= icon('check', 16) ?> Turn on</button>
      <?php endif; ?>
    </div>
  </section>

  <section class="card aic-setup<?= $on ? '' : ' is-off' ?>">
    <div class="card-head"><h2><span class="aic-badge">1</span> Pick your AI app</h2><?php if (!$on): ?><small class="muted">Turn it on first</small><?php endif; ?></div>
    <div class="aic-apps" role="tablist">
      <?php foreach ($tabs as $id => [$label, $ic, $sub]): ?>
        <button type="button" class="aic-app<?= $id === $app ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $id === $app ? 'true' : 'false' ?>" data-aic-tab="<?= $id ?>">
          <?= icon($ic, 18) ?><span><strong><?= e($label) ?></strong><small><?= e($sub) ?></small></span></button>
      <?php endforeach; ?>
    </div>
    <div class="card-pad">
      <h3 class="aic-sub"><span class="aic-badge">2</span> Connect it</h3>

      <div class="aic-panel" data-aic-panel="claude"<?= $app === 'claude' ? '' : ' hidden' ?>><ol class="aic-steps">
        <?= $step(1, 'Copy your site address:' . $copy($endpoint)) ?>
        <?= $step(2, 'In Claude, open <strong>Settings › Connectors</strong> and click <strong>Add custom connector</strong>. Name it <em>' . e($site) . '</em>, paste the address and click <strong>Add</strong>.') ?>
        <?= $step(3, 'Click <strong>Connect</strong>. This site opens: sign in and click <strong>Allow access</strong>. Done.'
            . '<div class="muted small">Works on claude.ai, Claude Desktop and the mobile apps. On Team or Enterprise plans an owner adds the connector once for everyone.</div>') ?>
      </ol></div>

      <div class="aic-panel" data-aic-panel="chatgpt"<?= $app === 'chatgpt' ? '' : ' hidden' ?>><ol class="aic-steps">
        <?= $step(1, 'Copy your site address:' . $copy($endpoint)) ?>
        <?= $step(2, 'In ChatGPT, open <strong>Settings › Apps &amp; Connectors › Advanced settings</strong> and switch on <strong>Developer mode</strong>.') ?>
        <?= $step(3, 'Click <strong>Create</strong>, name it <em>' . e($site) . '</em>, paste the address, choose <strong>OAuth</strong> and click <strong>Create</strong>.') ?>
        <?= $step(4, 'Sign in on the page that opens and click <strong>Allow access</strong>. In a chat, pick it under <strong>+ › Developer mode</strong>.') ?>
      </ol></div>

      <div class="aic-panel" data-aic-panel="code"<?= $app === 'code' ? '' : ' hidden' ?>><ol class="aic-steps">
        <?= $step(1, 'Run this in your terminal:' . $code("claude mcp add --transport http $name $endpoint")) ?>
        <?= $step(2, 'Start <code>claude</code>, type <code>/mcp</code>, choose <em>' . e($name) . '</em> › <strong>Authenticate</strong>, then click <strong>Allow access</strong> on this site.') ?>
      </ol>
      <details class="aic-alt"<?= $newKey && $app === 'code' ? ' open' : '' ?>><summary>Prefer a key (servers, CI)?</summary><?= $keyBox('code') ?>
        <?= $newKey && $app === 'code' ? $code("claude mcp add --transport http $name $endpoint --header \"Authorization: Bearer $k\"") : '<p class="muted small">Create a key and the command appears here with it.</p>' . $keyBtn('code') ?></details></div>

      <div class="aic-panel" data-aic-panel="cursor"<?= $app === 'cursor' ? '' : ' hidden' ?>><ol class="aic-steps">
        <?= $step(1, '<a class="btn btn-primary" href="' . e($cursor) . '">' . icon('download', 15) . ' Add to Cursor</a> <span class="muted small">opens Cursor and adds this site</span>') ?>
        <?= $step(2, 'In Cursor\'s <strong>MCP</strong> settings click <strong>Connect</strong> next to <em>' . e($name) . '</em>, then <strong>Allow access</strong> on this site.') ?>
      </ol>
      <details class="aic-alt"<?= $newKey && $app === 'cursor' ? ' open' : '' ?>><summary>Add it by hand or with a key</summary><?= $keyBox('cursor') ?>
        <p class="muted small">Put this in <code>~/.cursor/mcp.json</code> (or <code>.cursor/mcp.json</code> in a project):</p>
        <?= $code((string)json_encode(['mcpServers' => [$name => array_filter(['url' => $endpoint, 'headers' => $newKey && $app === 'cursor' ? ['Authorization' => "Bearer $k"] : null])]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>
        <?= $newKey && $app === 'cursor' ? '' : $keyBtn('cursor') ?></details></div>

      <div class="aic-panel" data-aic-panel="vscode"<?= $app === 'vscode' ? '' : ' hidden' ?>><ol class="aic-steps">
        <?= $step(1, '<a class="btn btn-primary" href="' . e($vscode) . '">' . icon('download', 15) . ' Add to VS Code</a> <span class="muted small">opens VS Code and adds this site</span>') ?>
        <?= $step(2, 'Click <strong>Install</strong>, then <strong>Allow</strong> when VS Code asks to sign in, and <strong>Allow access</strong> on this site. Use it in Copilot Chat (Agent mode).') ?>
      </ol>
      <details class="aic-alt"<?= $newKey && $app === 'vscode' ? ' open' : '' ?>><summary>Add it by hand or with a key</summary><?= $keyBox('vscode') ?>
        <p class="muted small">Put this in <code>.vscode/mcp.json</code>:</p>
        <?= $code((string)json_encode(['servers' => [$name => array_filter(['type' => 'http', 'url' => $endpoint, 'headers' => $newKey && $app === 'vscode' ? ['Authorization' => "Bearer $k"] : null])]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>
        <?= $newKey && $app === 'vscode' ? '' : $keyBtn('vscode') ?></details></div>

      <div class="aic-panel" data-aic-panel="other"<?= $app === 'other' ? '' : ' hidden' ?>><ol class="aic-steps">
        <?= $step(1, 'Add a <strong>remote MCP server</strong> (Streamable HTTP) with this address:' . $copy($endpoint)
            . '<div class="muted small">Apps that only run local servers can use the bridge <code>npx -y mcp-remote ' . e($endpoint) . '</code>.</div>') ?>
        <?= $step(2, 'If the app offers <strong>OAuth / sign in</strong>, use it and approve on this site. If it asks for a header or token instead:'
            . $keyBox('other') . ($newKey && $app === 'other' ? $copy("Authorization: Bearer $k", 'Copy header') : '<div>' . $keyBtn('other') . '</div>')) ?>
      </ol></div>

      <h3 class="aic-sub"><span class="aic-badge">3</span> Ask it to build</h3>
      <ul class="aic-asks">
        <?php foreach (['Build a complete website for a dental clinic in Pune: brand colours, services, home, about and contact pages, menu and SEO.',
            'Redesign the home page in my brand colours and make every text editable.',
            'Add a Projects section with gallery, client and year, and a page that lists them.',
            'Install the Forms module and add a contact form to the Contact page.',
            'Write a module for appointment bookings with time slots and email confirmations.'] as $q): ?>
          <li><span><?= e($q) ?></span><button type="button" class="icon-btn" data-copy="<?= e($q) ?>" title="Copy" aria-label="Copy"><?= icon('copy', 14) ?></button></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

  <?php if ($apps || $drafts): ?>
  <section class="card">
    <div class="card-head"><h2><?= icon('shield', 18) ?> Connected</h2></div>
    <div class="card-pad stack">
      <?php if ($apps): ?><ul class="list list-compact"><?php foreach ($apps as $ak): ?>
        <li><span class="list-main"><?= icon('plug', 15) ?><span><strong><?= e(preg_replace('/^AI:\s*/', '', $ak['name'])) ?></strong>
          <small><?= $ak['scope'] === 'write' ? 'Can build' : 'Read only' ?> · <?= $ak['last_used'] ? 'used ' . e(time_ago($ak['last_used'])) : 'not used yet' ?></small></span></span>
          <button class="btn btn-sm btn-ghost btn-danger" type="submit" formaction="<?= $act('/revoke/' . (int)$ak['id']) ?>" formnovalidate data-confirm="Disconnect <?= e($ak['name']) ?>?">Disconnect</button></li>
      <?php endforeach; ?></ul><?php endif; ?>
      <?php if ($drafts): ?><div><strong class="small-label">Modules waiting for your review</strong><ul class="list list-compact"><?php foreach ($drafts as $id => $d): ?>
        <li><span class="list-main"><?= icon('puzzle', 15) ?><span><strong><?= e($d['name'] ?? $d['slug'] ?? 'Module') ?></strong><small><?= e(mb_substr((string)($d['notes'] ?? ''), 0, 140)) ?></small></span></span>
          <a class="btn btn-sm btn-primary" href="<?= e(admin_url("modules/draft/$id")) ?>">Review</a></li>
      <?php endforeach; ?></ul></div><?php endif; ?>
    </div>
  </section>
  <?php endif; ?>
  <h2 class="aic-opts"><?= icon('settings', 16) ?> Options</h2>
</div>
<script>(function(){var r=document.querySelector('.aic');if(!r)return;var t=r.querySelectorAll('[data-aic-tab]'),p=r.querySelectorAll('[data-aic-panel]');function s(id){t.forEach(function(b){var a=b.dataset.aicTab===id;b.classList.toggle('is-active',a);b.setAttribute('aria-selected',a)});p.forEach(function(x){x.hidden=x.dataset.aicPanel!==id})}t.forEach(function(b){b.addEventListener('click',function(){s(b.dataset.aicTab);try{history.replaceState(null,'','#'+b.dataset.aicTab)}catch(e){}})});var h=location.hash.slice(1);if(h&&r.querySelector('[data-aic-tab="'+h+'"]'))s(h)})();</script>
