<?php
/** Marketing → Popups: every popup with its status, where it shows and what opens it (admin/routes/popups.php). */
use Slate\AdminUi;
use Slate\Popups;

$counts = ['active' => 0, 'scheduled' => 0, 'off' => 0, 'ended' => 0];
foreach ($popups as $p) {
    $counts[Popups::status($p)]++;
}
$tones = ['active' => ['On', 'success'], 'scheduled' => ['Scheduled', 'info'], 'off' => ['Off', ''], 'ended' => ['Ended', 'warn']];
echo AdminUi::header('Popups', 'Modals, slide-ins and bars for offers, newsletters and forms. Show them on chosen pages or open them from any button.', 'layers',
    ['New popup' => [admin_url('popups/new'), 'primary', 'plus']]);
?>
<?php if (!$popups): ?>
  <?= AdminUi::emptyState('No popups yet', 'Make a popup once, then open it from any button with data-popup="slug" or show it automatically on the pages you choose.', 'layers',
      ['Create a popup' => admin_url('popups/new')]) ?>
<?php else: ?>
<?= AdminUi::kpis(['On' => $counts['active'], 'Scheduled' => $counts['scheduled'], 'Off' => $counts['off'] + $counts['ended']]) ?>
<div class="card">
  <div class="table-wrap">
    <table class="table" data-popups-table>
      <thead><tr><th>Popup</th><th>Status</th><th>Shows on</th><th>Opens</th><th>Updated</th></tr></thead>
      <tbody>
      <?php foreach ($popups as $p): $p = Popups::clean([], $p, true); $st = Popups::status($p); $edit = admin_url('popups/' . $p['id']); ?>
        <tr data-popup-row="<?= e($p['slug']) ?>">
          <td>
            <a class="row-title" href="<?= e($edit) ?>"><?= e($p['name']) ?></a>
            <div class="muted small"><code><?= e($p['slug']) ?></code> · <?= e(Popups::LAYOUTS[$p['layout']]) ?></div>
            <div class="row-actions">
              <a href="<?= e($edit) ?>">Edit</a>
              <a href="<?= e(Popups::previewUrl($p['id'])) ?>" target="_blank" rel="noopener">Preview</a>
              <form method="post" action="<?= e(admin_url('popups/' . $p['id'] . '/toggle')) ?>" style="display:inline"><?= csrf_field() ?><button class="link" type="submit"><?= $p['active'] ? 'Switch off' : 'Switch on' ?></button></form>
              <form method="post" action="<?= e(admin_url('popups/' . $p['id'] . '/duplicate')) ?>" style="display:inline"><?= csrf_field() ?><button class="link" type="submit">Duplicate</button></form>
              <form method="post" action="<?= e(admin_url('popups/' . $p['id'] . '/delete')) ?>" style="display:inline"><?= csrf_field() ?><button class="link link-danger" type="submit" data-confirm="<?= e('Delete the popup “' . $p['name'] . '”? Buttons that open it will do nothing. This cannot be undone.') ?>">Delete</button></form>
            </div>
          </td>
          <td><?= AdminUi::pill($tones[$st][0], $tones[$st][1]) ?>
            <?php if ($p['starts_at'] !== '' || $p['ends_at'] !== ''): ?><div class="muted small"><?= e(($p['starts_at'] ?: '…') . ' → ' . ($p['ends_at'] ?: '…')) ?></div><?php endif; ?></td>
          <td class="small"><?= e(Popups::describeRules($p)) ?></td>
          <td class="small"><?= e(Popups::describeTriggers($p)) ?></td>
          <td class="small muted nowrap"><?= e(time_ago($p['updated_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="muted small" style="margin-top:14px">Open a popup from any page: <code>&lt;button data-popup="slug"&gt;</code> or a link to <code>#popup-slug</code>. Place it in a template or designed page with <code>{{popup:slug}}</code>, or in content with <code>[popup slug="slug"]</code>.</p>
<?php endif; ?>
