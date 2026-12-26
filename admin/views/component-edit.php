<?php
/** One component: name, kind, HTML with data-slot parts, CSS, preview, slots and where it is used. */
use Slate\AdminUi;
use Slate\Components;

$usage ??= ['pages' => [], 'templates' => [], 'components' => []];
$versions ??= 0;
$used = count($usage['pages']) + count($usage['templates']) + count($usage['components']);
?>
<?php
$actions = (!$isNew && $versions) ? '<button class="btn btn-ghost" type="submit" form="cmp-undo" data-confirm="Put back the previous version of this component? Every page using it follows.">' . icon('refresh', 16) . ' Undo last change</button>' : '';
$meta = $isNew ? 'A reusable section: design it once, place it on many pages.' : e(Components::KINDS[$c['kind']] ?? $c['kind']) . ' · ' . ($used ? 'used in ' . $used . ' place' . ($used === 1 ? '' : 's') : 'not used yet');
echo AdminUi::editHeader('Components', admin_url('components'), $isNew ? 'New component' : $c['label'], $actions, $meta);
?>
<?php if (!$isNew && $versions): ?><form id="cmp-undo" method="post" action="<?= e(admin_url('components/' . $c['name'] . '/undo')) ?>" hidden><?= csrf_field() ?></form><?php endif; ?>
<?php if (!$isNew): ?><form id="cmp-delete" method="post" action="<?= e(admin_url('components/' . $c['name'] . '/delete')) ?>" hidden><?= csrf_field() ?></form><?php endif; ?>

<form method="post" action="<?= e(admin_url('components/save')) ?>" data-component-form>
  <?= csrf_field() ?>
  <?php if (!$isNew): ?><input type="hidden" name="existing" value="1"><?php endif; ?>
  <div class="editor-layout">
    <div class="editor-main">
      <?php if (!$isNew): ?>
      <section class="card">
        <div class="card-head"><h2>Preview</h2><span class="muted small">Saved version, with the site's design</span></div>
        <iframe class="cmp-preview" title="Component preview" src="<?= e(admin_url('components/' . $c['name'] . '/preview')) ?>" data-component-preview></iframe>
      </section>
      <?php endif; ?>
      <section class="card">
        <div class="card-head"><h2>Design</h2></div>
        <div class="card-pad stack">
          <div class="field"><label for="cmp-html">HTML</label>
            <textarea class="input code" id="cmp-html" name="html" rows="14" spellcheck="false" required><?= e($c['html']) ?></textarea>
            <small class="muted">One outer element. Mark what each page fills in with <code>data-slot="name"</code>: texts, <code>&lt;img&gt;</code> (image), <code>&lt;a&gt;</code> (link), <code>&lt;ul&gt;</code> (list) or a block of paragraphs (rich text). The rest is the design every page shares.</small></div>
          <div class="field"><label for="cmp-css">CSS</label>
            <textarea class="input code" id="cmp-css" name="css" rows="8" spellcheck="false"><?= e($c['css']) ?></textarea></div>
          <label class="switch-row"><input type="checkbox" class="switch" name="scoped" value="1"<?= !empty($c['scoped']) ? ' checked' : '' ?>><span>Only style this component (<code>&amp;</code> or its outer class is the component itself)</span></label>
        </div>
      </section>
      <?php if (!$isNew): ?>
      <section class="card">
        <div class="card-head"><h2>Slots</h2><span class="muted small">What each page fills in</span></div>
        <?php if ($c['slots']): ?>
        <div class="table-wrap"><table class="table table-compact" data-component-slots>
          <thead><tr><th>Slot</th><th>Type</th><th>Default</th></tr></thead>
          <tbody><?php foreach ($c['slots'] as $sn => $s): ?><tr><td><code><?= e($sn) ?></code></td><td><?= e(Components::SLOT_TYPES[$s['type']] ?? $s['type']) ?></td><td class="small muted"><?= e(mb_substr((string)$s['default'], 0, 80)) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php else: ?><p class="card-pad muted">No slots: every placement looks exactly the same. Add <code>data-slot="name"</code> to the parts pages should fill in.</p><?php endif; ?>
      </section>
      <?php endif; ?>
    </div>

    <aside class="editor-side">
      <section class="card">
        <div class="card-pad stack-sm">
          <button class="btn btn-primary btn-block" type="submit" data-component-save><?= icon('check', 16) ?> <?= $isNew ? 'Create component' : 'Save changes' ?></button>
          <?php if (!$isNew && $used): ?><p class="muted small">Saving updates <?= count($usage['pages']) ?> page(s) and <?= count($usage['templates']) ?> template(s); their texts stay.</p><?php endif; ?>
        </div>
      </section>
      <section class="card">
        <div class="card-head"><h2>Details</h2></div>
        <div class="card-pad stack">
          <div class="field"><label for="cmp-label">Label</label><input class="input" id="cmp-label" name="label" value="<?= e($c['label']) ?>" placeholder="Call to action band" required></div>
          <div class="field"><label for="cmp-name">Name</label>
            <input class="input" id="cmp-name" name="name" value="<?= e($c['name']) ?>" pattern="[a-z][a-z0-9\-]{1,39}" placeholder="cta-band" required<?= $isNew ? '' : ' readonly' ?>>
            <small class="muted">Used to place it; cannot change later.</small></div>
          <div class="field"><label for="cmp-kind">Kind</label>
            <select class="input" id="cmp-kind" name="kind"><?php foreach (Components::KINDS as $k => $l): ?><option value="<?= e($k) ?>"<?= $c['kind'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
            <small class="muted">A loop item is the card of a repeating group; several groups can share it.</small></div>
          <div class="field"><label for="cmp-desc">When to use it</label><textarea class="input" id="cmp-desc" name="description" rows="2" maxlength="500"><?= e($c['description']) ?></textarea></div>
        </div>
      </section>
      <?php if (!$isNew): ?>
      <section class="card">
        <div class="card-head"><h2>Place it</h2></div>
        <div class="card-pad stack-sm">
          <label class="small muted" for="cmp-example">In a designed page</label>
          <textarea class="input code" id="cmp-example" rows="5" readonly><?= e(Components::example($c)) ?></textarea>
          <p class="small muted">In a template: <code>{{component:<?= e($c['name']) ?>}}</code></p>
        </div>
      </section>
      <section class="card" data-component-usage>
        <div class="card-head"><h2>Where it is used</h2><?php if ($used): ?><span class="pill"><?= $used ?></span><?php endif; ?></div>
        <?php if (!$used): ?><p class="card-pad muted small">Not used yet.</p><?php else: ?>
        <ul class="side-list">
          <?php foreach ($usage['pages'] as $p): ?><li><a href="<?= e(admin_url('content/' . $p['type'] . '/' . $p['id'])) ?>"><?= e($p['title'] ?: '(no title)') ?></a><span class="muted small"><?= $p['status'] === 'publish' ? '' : e($p['status']) . ' · ' ?><?= (int)$p['placements'] ?>×</span></li><?php endforeach; ?>
          <?php foreach ($usage['templates'] as $t): ?><li><a href="<?= e(admin_url('templates/' . $t['id'])) ?>"><?= e($t['name']) ?></a><span class="muted small">template<?= $t['active'] ? ', in use' : '' ?></span></li><?php endforeach; ?>
          <?php foreach ($usage['components'] as $o): ?><li><a href="<?= e(admin_url('components/' . $o['name'])) ?>"><?= e($o['label']) ?></a><span class="muted small">component</span></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </section>
      <section class="card side-danger">
        <div class="card-pad stack-sm">
          <button class="btn btn-danger-ghost btn-block" type="submit" form="cmp-delete" data-confirm="<?= e('Delete the component “' . $c['label'] . '”?' . ($used ? ' It is used in ' . $used . ' place(s).' : '') . ' This cannot be undone.') ?>"><?= icon('trash', 16) ?> Delete component</button>
          <p class="muted small"><?= $used ? 'Pages using it keep their last look but stop following the design, and lose its CSS.' : 'Nothing uses this component.' ?></p>
        </div>
      </section>
      <?php endif; ?>
    </aside>
  </div>
</form>
