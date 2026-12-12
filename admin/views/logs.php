<?php
/**
 * Logs › Activity logs / Error logs (list or one error's details).
 * @var string $section activity|errors
 * @var ?\Slate\ListTable $table
 * @var array $rows
 * @var int $total
 * @var ?array $error one error (details screen)
 */
use Slate\AdminUi;
use Slate\ErrorLog;
use Slate\Settings;

$def = Settings::tabs()['logs'];
$open = ErrorLog::counts()['open'];
$actions = [];
if ($section === 'errors' && empty($error) && $open) {
    $actions['Download open errors (TXT)'] = [Settings::url('logs', 'errors') . '?download=txt', '', 'download'];
}
echo AdminUi::header($def['label'], $def['description'], $def['icon'], $actions);
echo AdminUi::tabs(['activity' => [$def['sections']['activity']['label'], Settings::url('logs', 'activity')],
    'errors' => [$def['sections']['errors']['label'], Settings::url('logs', 'errors'), $open ?: null],
    'settings' => [$def['sections']['settings']['label'], Settings::url('logs', 'settings')]], $section);
?>
<link rel="stylesheet" href="<?= e(asset_url('admin/assets/logs.css')) ?>">
<?php if (!empty($error)): $er = $error; $isOpen = $er['status'] === 'open'; $bulk = admin_url('logs/errors/bulk') . '?one=' . (int)$er['id']; ?>
<div class="log-detail-page">
  <p><a class="btn btn-ghost btn-sm" href="<?= e(Settings::url('logs', 'errors')) ?>"><?= icon('arrow-left', 14) ?> All errors</a></p>
  <section class="card">
    <div class="card-head log-detail-head">
      <h2><?= e(ErrorLog::TYPES[$er['type']] ?? $er['type']) ?> <span class="muted">#<?= (int)$er['id'] ?></span></h2>
      <span class="pill <?= $isOpen ? 'pill-danger' : 'pill-success' ?>"><?= $isOpen ? 'Open' : 'Resolved' ?></span>
    </div>
    <div class="card-pad stack">
      <p class="log-message"><?= e($er['message']) ?></p>
      <dl class="log-meta">
        <?php if ($er['file'] !== ''): ?><dt>File</dt><dd><code><?= e($er['file'] . ($er['line_no'] ? ':' . $er['line_no'] : '')) ?></code></dd><?php endif; ?>
        <dt>Code</dt><dd><?= e(ErrorLog::componentLabel((string)$er['component'], (string)$er['source'])) ?></dd>
        <dt>Source</dt><dd><?= e(ErrorLog::SOURCES[$er['source']] ?? $er['source']) ?> · <?= e(ErrorLog::AREAS[$er['area']] ?? $er['area']) ?></dd>
        <dt>Happened</dt><dd><strong><?= number_format((int)$er['hits']) ?></strong> time<?= (int)$er['hits'] === 1 ? '' : 's' ?> · first <?= e(time_ago($er['first_seen'])) ?> (<?= e(local_date($er['first_seen'], 'M j Y, H:i')) ?>) · last <?= e(time_ago($er['last_seen'])) ?> (<?= e(local_date($er['last_seen'], 'M j Y, H:i')) ?>)</dd>
        <?php if ($er['url'] !== ''): ?><dt>Last page</dt><dd class="log-detail"><?= e(trim($er['method'] . ' ' . $er['url'])) ?></dd><?php endif; ?>
        <dt>Last user</dt><dd><?= $er['user_id'] ? e(($er['display_name'] ?: $er['username']) ?: 'User #' . $er['user_id']) : 'Visitor (not signed in)' ?><?= $er['ip'] !== '' ? ' · <code>' . e($er['ip']) . '</code>' : '' ?></dd>
        <?php if ($er['user_agent'] !== ''): ?><dt>Browser</dt><dd class="small muted"><?= e($er['user_agent']) ?></dd><?php endif; ?>
        <?php if (!$isOpen): ?><dt>Resolved</dt><dd><?= e(time_ago((string)$er['resolved_at'])) ?><?= !empty($er['resolved_name']) ? ' by ' . e($er['resolved_name']) : '' ?></dd><?php endif; ?>
      </dl>
      <?php if (trim((string)$er['trace']) !== ''): ?>
        <div><h3 class="section-title">Stack trace</h3><pre class="log-trace"><?= e($er['trace']) ?></pre></div>
      <?php endif; ?>
    </div>
    <form method="post" action="<?= e($bulk) ?>" class="card-pad log-detail-actions">
      <?= csrf_field() ?>
      <?php if ($isOpen): ?><button class="btn btn-primary" name="action" value="resolve"><?= icon('check', 15) ?> Mark as resolved</button>
      <?php else: ?><button class="btn" name="action" value="reopen"><?= icon('refresh', 15) ?> Mark as open</button><?php endif; ?>
      <a class="btn" href="<?= e(admin_url('logs/errors/' . (int)$er['id'] . '/download')) ?>"><?= icon('download', 15) ?> Download TXT</a>
      <button class="btn btn-ghost btn-danger" name="action" value="delete" data-confirm="Delete this error from the log?"><?= icon('trash', 15) ?> Delete</button>
    </form>
  </section>
</div>
<?php else: ?>
  <?php if ($section === 'errors' && !\Slate\Options::get('error_log_enabled', true)): ?>
    <div class="alert alert-error"><?= icon('alert', 16) ?><span>Errors are not being recorded. <a href="<?= e(Settings::url('logs', 'settings')) ?>">Turn it on in Log settings</a>.</span></div>
  <?php endif; ?>
  <?= $table->render($rows, $total) ?>
<?php endif; ?>
