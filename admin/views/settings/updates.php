<?php
/** Settings › System › Updates: Release or Beta channel, installed only when someone clicks Update. */
use Slate\Updater;
$info = Updater::info();
$channel = Updater::channel();
if (!$info || ($info['channel'] ?? 'stable') !== $channel) {
    $info = Updater::check(true); // channel just changed: look right away
}
$available = $info && Updater::available($info);
$label = $available ? Updater::label($info) : '';
$commit = Updater::installedCommit();
$backups = Updater::backups();
?>
<div class="card-pad stack">
  <?php if (Updater::isGitDeploy()): ?>
  <div class="banner"><?= icon('info', 18) ?><div><strong>This copy was installed with Git.</strong> It is never updated automatically. The first update from this screen
    disconnects it from Git (the <code>.git</code> folder is moved to <code>content/backups/</code>), so from then on only this screen updates Slate.</div></div>
  <?php endif; ?>
  <div class="update-box<?= $available ? ' has-update' : '' ?>">
    <div class="update-version">
      <small class="muted">Installed</small><strong><?= e(SLATE_VERSION) ?></strong>
      <?php if ($commit !== ''): ?><small class="muted">commit <?= e(substr($commit, 0, 7)) ?></small><?php endif; ?>
    </div>
    <?php if ($available): ?><?= icon('chevron-right', 20) ?><?php endif; ?>
    <div class="update-version">
      <?php if ($available): ?><small class="muted"><?= $channel === 'beta' ? 'New commit (Beta)' : 'New release' ?></small><strong><?= e($label) ?></strong>
      <?php elseif ($info && empty($info['ok'])): ?><small class="muted">Status</small><strong>Not checked</strong>
      <?php else: ?><small class="muted">Status</small><strong class="update-ok"><?= icon('check', 18) ?> Up to date</strong><?php endif; ?>
      <?php if (!empty($info['checked_at'])): ?><small class="muted">checked <?= e(time_ago(gmdate('Y-m-d H:i:s', (int)$info['checked_at']))) ?></small><?php endif; ?>
    </div>
    <div class="update-actions">
      <span class="pill pill-soft update-channel"><?= icon($channel === 'beta' ? 'zap' : 'shield', 13) ?> <?= $channel === 'beta' ? 'Beta: every commit on ' . e(Updater::branch()) : 'Release channel' ?></span>
      <button class="btn" type="submit" formaction="<?= e(admin_url('system/updates/check')) ?>" formnovalidate><?= icon('refresh', 15) ?> Check now</button>
      <?php if ($available): ?>
        <button class="btn btn-primary" type="submit" formaction="<?= e(admin_url('system/updates/install')) ?>" formnovalidate
          data-confirm="Update Slate to <?= e($label) ?>? A backup of the current core is made first."><?= icon('download', 15) ?> Update to <?= e($label) ?></button>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($available && !empty($info['notes'])): ?>
    <div class="release-notes"><h3><?= e($info['name'] ?? $label) ?></h3><pre><?= e($info['notes']) ?></pre><?php if (!empty($info['url'])): ?><a href="<?= e($info['url']) ?>" target="_blank" rel="noopener">View on GitHub <?= icon('external', 14) ?></a><?php endif; ?></div>
  <?php endif; ?>
  <div class="muted small">
    Updates come from <code><?= e(Updater::repo()) ?></code> and are <strong>only installed when you click Update</strong>; Slate looks for new ones every 6 hours and shows a notice.
    <em>Release</em> offers published GitHub releases; <em>Beta</em> offers every new commit on the branch (choose the channel above and save).
    The updater replaces <code><?= e(implode(', ', Updater::CORE_PATHS)) ?></code> and never touches <code>config.php</code>, <code>content/</code>, <code>modules/</code> or other themes.
  </div>
  <?php if ($backups): ?>
    <div class="stack-sm">
      <div class="row-between"><strong class="small-label">Core backups</strong>
        <form method="post" action="<?= e(admin_url('system/updates/backups/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="all" value="1">
          <button class="btn btn-sm btn-danger" data-confirm="Delete all <?= count($backups) ?> core backups? An update can then not be rolled back from them.">Delete all</button></form></div>
      <p class="muted small">Made before each update. The <?= Updater::KEEP_BACKUPS ?> newest are kept.</p>
      <ul class="list list-compact"><?php foreach ($backups as $b): ?><li><span class="list-main"><?= icon('box', 14) ?> <code><?= e($b['file']) ?></code></span><small class="muted"><?= e(format_bytes($b['size'])) ?></small>
        <form method="post" action="<?= e(admin_url('system/updates/backups/delete')) ?>"><?= csrf_field() ?><input type="hidden" name="file" value="<?= e($b['file']) ?>">
          <button class="btn btn-sm btn-ghost" data-confirm="Delete <?= e($b['file']) ?>?"><?= icon('trash', 14) ?> Delete</button></form></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>
</div>
