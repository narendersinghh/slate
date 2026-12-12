<?php
/** Settings › General › Search & replace links. */
use Slate\UrlReplace;

$st = (array)(\Slate\Session::takeValue('url_replace') ?? []);
$res = $st['res'] ?? null;
$areas = $st['areas'] ?? array_keys(UrlReplace::AREAS);
$act = static fn(string $p): string => e(admin_url('system/url-replace/' . $p));
?>
<div class="card-pad stack ur">
  <div class="stack-sm">
    <label class="small-label" for="ur_from">Replace this address</label>
    <input class="input" id="ur_from" name="ur_from" value="<?= e((string)($st['from'] ?? '')) ?>" spellcheck="false" autocomplete="off" placeholder="https://old-site.example.com or /old-path/">
    <label class="small-label" for="ur_to">With</label>
    <input class="input" id="ur_to" name="ur_to" value="<?= e((string)($st['to'] ?? '')) ?>" spellcheck="false" autocomplete="off" placeholder="<?= e(site_url()) ?> or /new-path/">
    <p class="help">Matches http and https, with or without www, and the rest of each link is kept: /old/page becomes /new/page. /blog does not match /blog-2.</p>
    <div style="display:flex;gap:14px;flex-wrap:wrap">
      <?php foreach (UrlReplace::AREAS as $k => $label): ?><label class="choice"><input type="checkbox" name="ur_areas[]" value="<?= e($k) ?>"<?= in_array($k, $areas, true) ? ' checked' : '' ?>> <?= e($label) ?></label><?php endforeach; ?>
    </div>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="btn" type="submit" formaction="<?= $act('check') ?>" formnovalidate><?= icon('search', 15) ?> Check</button>
    <?php if (is_array($res) && empty($res['applied']) && $res['total']): ?>
      <button class="btn btn-primary" type="submit" formaction="<?= $act('apply') ?>" formnovalidate data-confirm="Replace <?= e($res['from']) ?> with <?= e($res['to']) ?> in <?= (int)$res['total'] ?> items? A backup is made first.">Replace in <?= (int)$res['total'] ?> <?= $res['total'] === 1 ? 'item' : 'items' ?></button>
    <?php endif; ?>
  </div>
  <?php if (is_array($res)): ?>
    <div class="alert<?= $res['total'] ? '' : ' alert-success' ?>" data-url-replace-result="<?= (int)$res['total'] ?>"><?= icon('info', 16) ?><span>
      <?php if (!$res['total']): ?>Nothing links to <?= e($res['from']) ?>.
      <?php else: ?><?= !empty($res['applied']) ? 'Replaced in' : 'Found in' ?> <strong><?= (int)$res['total'] ?> <?= $res['total'] === 1 ? 'item' : 'items' ?></strong>: <?= e(implode(', ', array_map(static fn($k, $n) => "$k ($n)", array_keys($res['areas']), $res['areas']))) ?>.
      <?php endif; ?></span></div>
    <?php if ($res['items']): ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Item</th><th>Type</th><th>Where</th></tr></thead>
        <tbody><?php foreach ($res['items'] as $it): ?>
          <tr><td><a href="<?= e(admin_url($it['edit'])) ?>"><?= e($it['title'] !== '' ? $it['title'] : '(no title)') ?></a></td><td class="muted"><?= e($it['type']) ?></td><td class="muted"><?= e(implode(', ', $it['areas'])) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php if ($res['total'] > count($res['items'])): ?><p class="muted small">Showing <?= count($res['items']) ?> of <?= (int)$res['total'] ?>.</p><?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
</div>
