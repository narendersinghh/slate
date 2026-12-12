<?php
/** Settings › General › Website address: check the new address, then switch (links rewritten, other addresses redirected). */
use Slate\SiteAddress;

$cur = SiteAddress::current();
$p = parse_url($cur);
$host = (string)($p['host'] ?? '');
$https = ($p['scheme'] ?? '') === 'https';
$www = str_starts_with($host, 'www.');
$res = \Slate\Session::takeValue('site_url_check');
$new = is_array($res) ? (string)$res['url'] : $cur;
$redir = (string)(SLATE_CONFIG['redirect_to_url'] ?? '');
$act = static fn(string $p): string => e(admin_url('system/site-url/' . $p));
$suggest = array_filter([
    'https' => $https ? null : ['Use https', 'https://' . substr($cur, 7)],
    'www' => $www ? ['Remove www', preg_replace('#^(https?://)www\.#', '$1', $cur)] : ['Add www', preg_replace('#^(https?://)#', '$1www.', $cur)],
]);
?>
<div class="card-pad stack sa">
  <div class="sa-now">
    <span class="sa-icon"><?= icon('globe', 20) ?></span>
    <div><small class="muted">Current address</small><strong><?= e($cur) ?></strong>
      <span class="sa-tags"><span class="pill <?= $https ? 'pill-success' : 'pill-warn' ?>"><?= $https ? 'https' : 'http, not secure' ?></span><span class="pill pill-soft"><?= $www ? 'with www' : 'without www' ?></span>
        <?php if ($redir): ?><span class="pill pill-soft"><?= $redir === 'all' ? 'other addresses and http redirect here' : 'other host names redirect here' ?></span><?php endif; ?></span></div>
  </div>

  <div class="stack-sm">
    <label class="small-label" for="site_url_new">New address</label>
    <div class="sa-row">
      <input class="input" id="site_url_new" name="site_url_new" value="<?= e($new) ?>" spellcheck="false" autocomplete="off" placeholder="https://www.example.com" inputmode="url">
      <button class="btn btn-primary" type="submit" formaction="<?= $act('check') ?>" formnovalidate data-busy-btn="Checking…"><?= icon('search', 15) ?> Check</button>
    </div>
    <?php if ($suggest): ?><div class="sa-quick"><span class="muted small">Quick:</span>
      <?php foreach ($suggest as [$label, $url]): ?><button type="button" class="btn btn-sm" data-sa-fill="<?= e($url) ?>"><?= e($label) ?></button><?php endforeach; ?>
      <?php if (!$https && isset($suggest['www'])): ?><button type="button" class="btn btn-sm" data-sa-fill="<?= e('https://' . preg_replace('#^https?://#', '', (string)$suggest['www'][1])) ?>">https + <?= $www ? 'no www' : 'www' ?></button><?php endif; ?>
    </div><?php endif; ?>
  </div>

  <?php if (is_array($res)): $ok = $res['check']['ok']; $scan = $res['scan']; ?>
  <div class="sa-result<?= $ok ? ' is-ok' : ' is-bad' ?>">
    <h3><?= icon($ok ? 'check-circle' : 'alert', 18) ?> <?= e($res['url']) ?></h3>
    <p><?= e($res['check']['message']) ?></p>
    <ul class="sa-facts">
      <li><?= icon('database', 15) ?><span><?= $scan['total'] ? '<strong>' . (int)$scan['total'] . ' saved items</strong> still contain the current address' : 'No saved item contains the current address' ?>
        <?php if ($scan['areas']): ?><small class="muted"><?= e(implode(' · ', array_map(static fn($k, $v) => "$k: $v", array_keys($scan['areas']), $scan['areas']))) ?></small><?php endif; ?></span></li>
      <li><?= icon('link', 15) ?><span>Images, files, menus and links between your pages are stored without the domain and follow automatically.</span></li>
    </ul>
    <label class="check"><input type="checkbox" name="replace_links" value="1" checked> <span><strong>Update saved links to the new address</strong>
      <small class="muted">Content, revisions, menus, SEO, settings and module data. A database backup is made first, so it can be undone under Backups.</small></span></label>
    <label class="check"><input type="checkbox" name="redirect" value="1"<?= $ok ? ' checked' : ' disabled' ?>> <span><strong>Send visitors from every other address here (301)</strong>
      <small class="muted"><?= $ok ? 'The old address, ' . e($www ? 'the address without www' : 'the www address') . ', other domains pointed at this site and http all open the new address. Good for SEO.' : 'Only possible once the new address reaches this website.' ?></small></span></label>
    <?php if (!$ok): ?><label class="check"><input type="checkbox" name="force" value="1"> <span><strong>Change anyway</strong>
      <small class="muted">Only if you will point the domain here right after. Until then links use an address that does not work yet; the current address keeps working.</small></span></label><?php endif; ?>
    <div><button class="btn btn-primary" type="submit" formaction="<?= $act('apply') ?>" formnovalidate data-busy-btn="Changing…"
      data-confirm="Change the website address to <?= e($res['url']) ?>? You will be signed in again on the new address."><?= icon('check', 15) ?> Change address</button></div>
  </div>
  <?php endif; ?>

  <?php $old = \Slate\Session::takeValue('site_old_scan'); $auto = SiteAddress::state(); $hist = SiteAddress::history(); ?>
  <div class="stack-sm sa-old">
    <label class="small-label" for="site_url_old">Links to earlier addresses</label>
    <p class="muted small">Handled automatically: after every address change (here, in config.php or by restoring the site on another domain) and once a week,
      links to earlier addresses of this site and to copies of it (a staging or migration copy) are pointed to <?= e($cur) ?>, after a backup.</p>
    <ul class="sa-facts">
      <li><?= icon('clock', 15) ?><span><?php if (!empty($auto['at'])): ?>Last checked <?= e(time_ago(gmdate('Y-m-d H:i:s', (int)$auto['at']))) ?><?php else: ?>Not checked yet: the first check runs within a few minutes<?php endif; ?>
        <?php if (!empty($auto['last_fixed'])): ?><small class="muted">Last fixed <?= e(time_ago(gmdate('Y-m-d H:i:s', (int)$auto['last_fixed_at']))) ?>: <?= e(implode(' · ', array_map(static fn($o, $n) => "$o ($n)", array_keys($auto['last_fixed']), $auto['last_fixed']))) ?><?= !empty($auto['last_backup']) ? ' · backup ' . e($auto['last_backup']) : '' ?></small><?php endif; ?>
        <?php if (!empty($auto['error'])): ?><small style="color:var(--danger)"><?= e($auto['error']) ?></small><?php endif; ?></span></li>
      <?php if ($hist): ?><li><?= icon('link', 15) ?><span>Earlier addresses <small class="muted"><?= e(implode(' · ', $hist)) ?></small></span></li><?php endif; ?>
    </ul>
    <div><button class="btn btn-sm" type="submit" formaction="<?= $act('old-auto') ?>" formnovalidate data-busy-btn="Checking…"><?= icon('refresh', 15) ?> Check now</button></div>
    <p class="muted small">Another old address the check cannot recognise (for example one the content mentions only a few times): find its links here.</p>
    <div class="sa-row">
      <input class="input" id="site_url_old" name="site_url_old" value="<?= e(is_array($old) ? (string)$old['old'] : '') ?>" spellcheck="false" autocomplete="off" placeholder="https://old-site.example.com" inputmode="url">
      <button class="btn" type="submit" formaction="<?= $act('old-scan') ?>" formnovalidate data-busy-btn="Searching…"><?= icon('search', 15) ?> Find links</button>
    </div>
    <?php if (is_array($old)): ?>
    <div class="sa-result<?= $old['total'] ? ' is-bad' : ' is-ok' ?>">
      <h3><?= icon($old['total'] ? 'alert' : 'check-circle', 18) ?> <?= $old['total'] ? (int)$old['total'] . ($old['total'] === 1 ? ' saved item links to ' : ' saved items link to ') . e($old['old']) : 'No saved item links to ' . e($old['old']) ?></h3>
      <?php if ($old['total']): ?>
      <p class="muted small"><?= e(implode(' · ', array_map(static fn($k, $v) => "$k: $v", array_keys($old['areas']), $old['areas']))) ?></p>
      <p>Each link keeps its path and moves to <?= e($cur) ?>. Links in an older post format (without /blog/, for example) then redirect to the post. A database backup is made first.</p>
      <div><button class="btn btn-primary" type="submit" formaction="<?= $act('old-fix') ?>" formnovalidate data-busy-btn="Replacing…"
        data-confirm="Point <?= (int)$old['total'] ?> saved items from <?= e($old['old']) ?> to <?= e($cur) ?>?"><?= icon('check', 15) ?> Replace with the current address</button></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <p class="muted small">Before changing: add the new address to this website in your hosting panel (www usually works already) and make sure its
    SSL certificate covers it. Check confirms both. If anything goes wrong, change it back here, or over SSH with
    <code>php bin/slate site:url <?= e($cur) ?></code>, or edit <code>url</code> in <code>config.php</code>.</p>
</div>
<script>document.addEventListener('click',function(e){var b=e.target.closest('[data-sa-fill]');if(b){var i=document.getElementById('site_url_new');i.value=b.dataset.saFill;i.focus()}var c=e.target.closest('[data-busy-btn]');if(c)setTimeout(function(){if(!e.defaultPrevented){c.disabled=true;c.textContent=c.dataset.busyBtn}},0)});</script>
