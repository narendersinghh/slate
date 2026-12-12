<?php
/** SEO › Indexing: published items whose own robots setting differs from their type's default (often brought over from the previous site's SEO plugin). */
use Slate\Seo;

$ov = Seo::robotsOverrides(200);
if (!$ov['total']) {
    return;
}
$n = $ov['total'];
?>
<div class="card-pad stack seo-robots" data-robots-overrides="<?= $n ?>">
  <div class="alert alert-error"><?= icon('alert', 16) ?><span><strong><?= $n ?> published <?= $n === 1 ? 'item has its' : 'items have their' ?> own robots setting</strong>, different from the default for <?= $n === 1 ? 'its' : 'their' ?> type. <?= $n === 1 ? 'It keeps' : 'They keep' ?> that setting even with “Noindex the entire website” off. This usually comes from the previous site's SEO plugin.</span></div>
  <div class="table-wrap"><table class="table table-form">
    <thead><tr><th><input type="checkbox" aria-label="Select all" data-robots-all></th><th>Item</th><th>Type</th><th>Robots now</th><th>Default</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($ov['items'] as $it): ?>
      <tr><td><input type="checkbox" name="robots_refs[]" value="<?= e($it['ref']) ?>" aria-label="Select <?= e($it['title']) ?>"></td>
        <td><a href="<?= e($it['url']) ?>" target="_blank" rel="noopener"><?= e($it['title'] !== '' ? $it['title'] : '(no title)') ?></a></td>
        <td class="muted"><?= e($it['type']) ?></td><td><code><?= e($it['robots']) ?></code></td><td><code class="muted"><?= e($it['default']) ?></code></td>
        <td><a class="btn btn-sm" href="<?= e(admin_url($it['edit'])) ?>">Edit</a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($n > count($ov['items'])): ?><p class="muted small">Showing the first <?= count($ov['items']) ?> of <?= $n ?>. “Reset all” covers every one of them.</p><?php endif; ?>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <button class="btn" type="submit" formaction="<?= e(admin_url('seo/tools/robots-reset')) ?>" formnovalidate>Reset selected to default</button>
    <button class="btn btn-primary" type="submit" name="robots_all" value="1" formaction="<?= e(admin_url('seo/tools/robots-reset')) ?>" formnovalidate data-confirm="Put all <?= $n ?> items back to the robots setting of their type?">Reset all <?= $n ?> to default</button>
  </div>
</div>
<script>document.querySelector('[data-robots-all]')?.addEventListener('change',e=>{document.querySelectorAll('input[name="robots_refs[]"]').forEach(c=>c.checked=e.target.checked)});</script>
