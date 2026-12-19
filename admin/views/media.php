<?php use Slate\Options; ?>
<div class="page-head">
  <div>
    <h1>Media library</h1>
    <p class="muted">
      <?php if (Options::get('media_optimize', true)): ?>
        <?= icon('zap', 14) ?> Auto-optimization on: <?= Options::get('media_webp', true) ? 'WebP' : 'original format' ?>, <?= (int)Options::get('media_quality', 87) ?>% quality, max <?= (int)Options::get('media_max_edge', 1600) ?>px<?= Options::get('media_keep_transparency', true) ? ', transparency kept' : '' ?>.
      <?php else: ?>Images are stored as uploaded.<?php endif; ?>
      <?php if (\Slate\Auth::can('manage_settings')): ?><a href="<?= e(admin_url('settings/content/optimization')) ?>">Change</a><?php endif; ?>
    </p>
  </div>
  <div class="page-actions"><label class="btn btn-primary"><?= icon('upload', 16) ?> Upload files<input type="file" multiple hidden data-upload-input></label></div>
</div>
<?php $mediaTab = ($_GET['tab'] ?? '') === 'unused' && \Slate\Auth::can('manage_media') ? 'unused' : 'all'; ?>
<nav class="tabs-line" aria-label="Media library views">
  <a href="<?= e(admin_url('media')) ?>"<?= $mediaTab === 'all' ? ' class="active" aria-current="page"' : '' ?>><?= icon('image', 15) ?> All images</a>
  <?php if (\Slate\Auth::can('manage_media')): ?>
  <a href="<?= e(admin_url('media?tab=unused')) ?>"<?= $mediaTab === 'unused' ? ' class="active" aria-current="page"' : '' ?>><?= icon('trash', 15) ?> Unused images</a>
  <?php endif; ?>
</nav>
<?php if ($mediaTab === 'unused'): ?>
<p class="muted ml-unused-note">Images that nothing on the site uses: not in any content (body, excerpt, featured or share image, custom fields, galleries, repeaters),
  term, user profile, template, component, popup, menu, setting, design system, Site Mirror part, theme or module file.
  Old revisions and template undo history are not checked. Usage is checked again when you delete, and every deleted file is written to the activity log.</p>
<?php endif; ?>
<div class="media-app" data-media-app data-mode="library" data-tab="<?= e($mediaTab) ?>"></div>

