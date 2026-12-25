<?php
/** SEO › Broken links: links in URL fields that stopped working, with the items that use them. */
use Slate\LinkCheck;

$sum = LinkCheck::summary();
$broken = $sum['broken'] ? LinkCheck::broken() : [];
?>
<div class="card" data-link-check>
  <div class="card-pad stack-sm">
    <p class="muted" style="margin:0"><?= (int)$sum['links'] ?> links in URL fields · <?= (int)$sum['checked'] ?> checked<?= $sum['unchecked'] ? ' · ' . (int)$sum['unchecked'] . ' waiting' : '' ?>
      · <strong<?= $sum['broken'] ? ' style="color:var(--danger,#c0392b)"' : '' ?>><?= (int)$sum['broken'] ?> broken</strong><?= $sum['last_run'] ? ' · last check ' . e(time_ago(gmdate('Y-m-d H:i:s', (int)$sum['last_run']))) : '' ?></p>
    <?php if (!$sum['enabled']): ?><p class="help">Scheduled checks are off. "Check now" still works.</p><?php endif; ?>
    <?php if ($broken): ?>
    <div class="table-wrap"><table class="table" data-broken-links>
      <thead><tr><th>Link</th><th>Problem</th><th>Used by</th></tr></thead>
      <tbody><?php foreach ($broken as $b): ?>
        <tr><td style="max-width:340px;overflow-wrap:anywhere"><a href="<?= e($b['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($b['url']) ?></a></td>
          <td><?= e($b['status'] ? 'Answered ' . $b['status'] : ($b['error'] ?: 'No answer')) ?><br><small class="muted">checked <?= e(time_ago(gmdate('Y-m-d H:i:s', (int)$b['checked']))) ?></small></td>
          <td><?php foreach (array_slice($b['items'], 0, 5) as $it): ?><a href="<?= e(admin_url("content/{$it['type']}/{$it['id']}")) ?>"><?= e($it['title']) ?></a> <small class="muted">(<?= e($it['field']) ?>)</small><br><?php endforeach; ?>
            <?= count($b['items']) > 5 ? '<small class="muted">and ' . (count($b['items']) - 5) . ' more</small>' : '' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php elseif ($sum['links']): ?><p style="margin:0">No broken links found.</p><?php endif; ?>
    <?php if ($sum['links']): ?>
    <div><button type="submit" class="btn btn-sm" formaction="<?= e(admin_url('seo/links/check')) ?>" formnovalidate data-busy="Checking…"><?= icon('refresh-cw', 14) ?> Check now</button>
      <small class="muted">Checks up to 50 links that are due, oldest first.</small></div>
    <?php else: ?><p class="muted" style="margin:0">No URL fields with links yet. Add a field of type URL to a content type (Content model › Field groups).</p><?php endif; ?>
  </div>
</div>
