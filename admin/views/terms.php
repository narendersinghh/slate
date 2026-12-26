<?php
/** Terms of a taxonomy: the list on its own page, and New / Edit each on their own page. */
use Slate\AdminUi;
use Slate\ContentModel;
use Slate\Terms;

$slug = $tax['slug'];
$mode ??= $term ? 'edit' : 'list';
$usedBy = implode(', ', array_map(static fn($pt) => ContentModel::type($pt)['plural'] ?? $pt, $tax['post_types'])) ?: '-';

if ($mode === 'list'):
    echo AdminUi::header($tax['plural'], 'Used by: ' . $usedBy, 'tag', ['Add new ' . strtolower($tax['singular']) => [admin_url("terms/$slug/new"), 'primary', 'plus']]);
    // The list is rendered before any form partial could touch shared variables.
    echo '<div class="terms-list">' . $table->render($rows, $total) . '</div>';
else:
    $t = $term ?? ['id' => 0, 'name' => '', 'slug' => '', 'description' => '', 'parent_id' => null, 'fields' => [], 'seo' => []];
    $back = admin_url("terms/$slug");
?>
<?php
$single = strtolower($tax['singular']);
$postType = $tax['post_types'][0] ?? null;
$children = $term ? array_values(array_filter($terms, static fn($o) => (int)($o['parent_id'] ?? 0) === (int)$term['id'])) : [];
$count = (int)($term['count'] ?? 0);
$meta = $term ? e($count ? $count . ' ' . ($count === 1 ? 'item uses' : 'items use') . ' this ' . $single : 'Nothing uses this ' . $single . ' yet') . ($children ? ' · ' . count($children) . ' sub-' . e(strtolower($tax['plural'])) : '')
    : e('Used by: ' . $usedBy);
echo AdminUi::editHeader($tax['plural'], $back, $mode === 'new' ? 'New ' . $single : $t['name'], '', $meta);
?>
<?php if ($term): ?><form id="term-delete" method="post" action="<?= e(admin_url("terms/$slug/{$term['id']}/delete")) ?>" hidden><?= csrf_field() ?></form><?php endif; ?>

<form class="term-form" method="post" action="<?= e(admin_url("terms/$slug/save")) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
  <div class="editor-layout">
    <div class="editor-main">
      <section class="card">
        <div class="card-head"><h2>Details</h2></div>
        <div class="card-pad stack">
          <div class="field"><label for="term-name">Name</label><input class="input" id="term-name" name="name" value="<?= e($t['name']) ?>" required data-title<?= $mode === 'new' ? ' autofocus' : '' ?>></div>
          <div class="field"><label for="term-desc">Description</label><textarea class="input" id="term-desc" name="description" rows="4"><?= e($t['description']) ?></textarea>
            <small class="help">Shown on the <?= e($single) ?> page when the theme or template uses it.</small></div>
        </div>
      </section>
      <?php if ($fields): ?>
      <section class="card">
        <div class="card-head"><h2>More details</h2></div>
        <div class="card-pad"><div class="field-grid"><?php foreach ($fields as $f): admin_field($f, $t['fields'][$f['name']] ?? null, 'fields[' . $f['name'] . ']'); endforeach; ?></div></div>
      </section>
      <?php endif; ?>
      <?php if ($term): ?>
      <?php $seo = $t['seo']; $kind = 'term'; $seoObject = $term; $previewUrl = Terms::link($term, true); $previewTitle = $term['name']; require __DIR__ . '/partials/seo-panel.php'; ?>
      <?php endif; ?>
    </div>

    <aside class="editor-side">
      <section class="card">
        <div class="card-pad stack-sm">
          <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 16) ?> <?= $term ? 'Save changes' : 'Add ' . e($single) ?></button>
          <div class="row-between">
            <a class="btn btn-ghost btn-sm" href="<?= e($back) ?>">Cancel</a>
            <?php if ($term): ?><a class="btn btn-ghost btn-sm" href="<?= e(Terms::link($term)) ?>" target="_blank" rel="noopener"><?= icon('eye', 15) ?> View on site</a><?php endif; ?>
          </div>
        </div>
      </section>
      <section class="card">
        <div class="card-head"><h2><?= $tax['hierarchical'] ? 'Address and parent' : 'Address' ?></h2></div>
        <div class="card-pad stack">
          <div class="field"><label for="term-slug">Slug</label><input class="input" id="term-slug" name="slug" value="<?= e($t['slug']) ?>" placeholder="Made from the name" data-slug spellcheck="false">
            <small class="help">The last part of the <?= e($single) ?>'s address.</small></div>
          <?php if ($tax['hierarchical']): ?>
          <div class="field"><label for="term-parent">Parent</label>
            <select class="input" id="term-parent" name="parent_id"><option value="">None (top level)</option>
              <?php foreach ($terms as $o): if ($o['id'] === $t['id']) continue; ?><option value="<?= $o['id'] ?>"<?= (int)$t['parent_id'] === $o['id'] ? ' selected' : '' ?>><?= str_repeat('- ', $o['depth'] ?? 0) . e($o['name']) ?></option><?php endforeach; ?>
            </select></div>
          <?php endif; ?>
        </div>
      </section>
      <?php if ($term): ?>
      <section class="card">
        <div class="card-head"><h2>Where it is used</h2><?php if ($count): ?><span class="pill"><?= $count ?></span><?php endif; ?></div>
        <ul class="side-list">
          <li><?php if ($postType): ?><a href="<?= e(admin_url("content/$postType") . '?f%5Btax_' . $slug . '%5D=' . $term['id']) ?>"><?= e($usedBy) ?></a><?php else: ?><span><?= e($usedBy) ?></span><?php endif; ?><span class="muted small"><?= $count ?> item<?= $count === 1 ? '' : 's' ?></span></li>
          <?php foreach ($children as $ch): ?><li><a href="<?= e(admin_url("terms/$slug/{$ch['id']}")) ?>"><?= e($ch['name']) ?></a><span class="muted small">sub-<?= e($single) ?></span></li><?php endforeach; ?>
        </ul>
      </section>
      <section class="card side-danger">
        <div class="card-pad stack-sm">
          <button class="btn btn-danger-ghost btn-block" type="submit" form="term-delete" data-confirm="Delete this <?= e($single) ?>? Content using it is kept."><?= icon('trash', 16) ?> Delete <?= e($single) ?></button>
          <p class="muted small">Content using it is kept<?= $children ? '; its sub-' . e(strtolower($tax['plural'])) . ' move up a level' : '' ?>.</p>
        </div>
      </section>
      <?php endif; ?>
    </aside>
  </div>
</form>
<?php endif; ?>
<?php $scripts = ['editor.js']; ?>
