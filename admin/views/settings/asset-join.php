<?php if (\Slate\Options::get('perf_join_assets', false)): $st = \Slate\AssetJoin::stats(); ?>
<div class="card-pad">
  <p class="muted small"><?= icon('zap', 14) ?> <?= (int)$st['files'] ?> joined <?= $st['files'] === 1 ? 'file' : 'files' ?> so far (<?= e(format_bytes($st['bytes'])) ?>), made as visitors open pages. Files no longer used are removed after 45 days.</p>
</div>
<?php endif; ?>
