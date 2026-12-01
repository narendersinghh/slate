<?php
/** One component: name, kind, HTML with data-slot parts, CSS, preview, slots and where it is used. */
use Slate\AdminUi;
use Slate\Components;

$usage ??= ['pages' => [], 'templates' => [], 'components' => []];
$versions ??= 0;
$used = count($usage['pages']) + count($usage['templates']) + count($usage['components']);
?>
<div class="page-head">
  <div class="page-head-left">
    <a class="icon-btn" href="<?= e(admin_url('components')) ?>" aria-label="Back to components" title="All components"><?= icon('chevron-left') ?></a>
    <div><small class="muted">Components</small><h1 class="h-compact"><?= $isNew ? 'New component' : e($c['label']) ?></h1></div>
  </div>
  <?php if (!$isNew && $versions): ?>
  <div class="page-actions">
    <form method="post" action="<?= e(admin_url('components/' . $c['name'] . '/undo')) ?>"><?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit" data-confirm="Put back the previous version of this component? Every page using it follows."><?= icon('refresh', 16) ?> Undo last change</button>
    </form>
  </div>
  <?php endif; ?>
</div>

<form method="post" action="<?= e(admin_url('components/save')) ?>" class="stack" data-component-form>
  <?= csrf_field() ?>
  <?php if (!$isNew): ?><input type="hidden" name="existing" value="1"><?php endif; ?>
  <section class="card">
    <div class="card-head"><h2>Details</h2></div>
    <div class="card-pad stack">
      <div class="grid-2">
        <div class="field"><label for="cmp-label">Label</label><input class="input" id="cmp-label" name="label" value="<?= e($c['label']) ?>" placeholder="Call to action band" required></div>
        <div class="field"><label for="cmp-name">Name <small class="muted">(used to place it, cannot change later)</small></label>
          <input class="input" id="cmp-name" name="name" value="<?= e($c['name']) ?>" pattern="[a-z][a-z0-9\-]{1,39}" placeholder="cta-band" required<?= $isNew ? '' : ' readonly' ?>></div>
        <div class="field"><label for="cmp-kind">Kind</label>
          <select class="input" id="cmp-kind" name="kind"><?php foreach (Components::KINDS as $k => $l): ?><option value="<?= e($k) ?>"<?= $c['kind'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
          <small class="muted">A loop item is the card of a repeating group; several groups on different pages can share it.</small></div>
        <div class="field"><label for="cmp-desc">When to use it</label><input class="input" id="cmp-desc" name="description" value="<?= e($c['description']) ?>" maxlength="500"></div>
      </div>
    </div>
  </section>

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
    <div class="card-foot row-between">
      <span class="muted small"><?= !$isNew && $used ? 'Saving updates ' . count($usage['pages']) . ' page(s) and ' . count($usage['templates']) . ' template(s); their texts stay.' : '' ?></span>
      <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> <?= $isNew ? 'Create component' : 'Save' ?></button>
    </div>
  </section>
</form>

<?php if (!$isNew): ?>
<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Preview</h2></div>
    <iframe title="Component preview" src="<?= e(admin_url('components/' . $c['name'] . '/preview')) ?>" style="width:100%;height:320px;border:0;display:block;background:#fff" data-component-preview></iframe>
  </section>
  <section class="card">
    <div class="card-head"><h2>Slots</h2></div>
    <?php if ($c['slots']): ?>
    <div class="table-wrap"><table class="table table-compact" data-component-slots>
      <thead><tr><th>Slot</th><th>Type</th><th>Default</th></tr></thead>
      <tbody><?php foreach ($c['slots'] as $sn => $s): ?><tr><td><code><?= e($sn) ?></code></td><td><?= e(Components::SLOT_TYPES[$s['type']] ?? $s['type']) ?></td><td class="small muted"><?= e(mb_substr((string)$s['default'], 0, 80)) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php else: ?><p class="card-pad muted">No slots: every placement looks exactly the same. Add <code>data-slot="name"</code> to the parts pages should fill in.</p><?php endif; ?>
    <div class="card-pad"><label class="small muted" for="cmp-example">Place it in a designed page</label>
      <textarea class="input code" id="cmp-example" rows="5" readonly><?= e(Components::example($c)) ?></textarea>
      <p class="small muted">In a template: <code>{{component:<?= e($c['name']) ?>}}</code></p></div>
  </section>
</div>

<section class="card" data-component-usage>
  <div class="card-head"><h2>Where it is used</h2></div>
  <div class="card-pad">
    <?php if (!$used): ?><p class="muted">Not used yet.</p><?php else: ?>
    <ul class="stack-sm">
      <?php foreach ($usage['pages'] as $p): ?><li><a href="<?= e(admin_url('content/' . $p['type'] . '/' . $p['id'])) ?>"><?= e($p['title'] ?: '(no title)') ?></a> <?= AdminUi::pill($p['status'], $p['status'] === 'publish' ? 'success' : '') ?> <small class="muted"><?= (int)$p['placements'] ?> placement(s)</small></li><?php endforeach; ?>
      <?php foreach ($usage['templates'] as $t): ?><li><a href="<?= e(admin_url('templates/' . $t['id'])) ?>"><?= e($t['name']) ?></a> <small class="muted">template<?= $t['active'] ? ', in use' : '' ?></small></li><?php endforeach; ?>
      <?php foreach ($usage['components'] as $o): ?><li><a href="<?= e(admin_url('components/' . $o['name'])) ?>"><?= e($o['label']) ?></a> <small class="muted">component</small></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</section>

<section class="card">
  <div class="card-head"><h2>Delete</h2></div>
  <div class="card-pad row-between">
    <p class="muted small"><?= $used ? 'Pages using it keep their last look but stop following the design, and lose its CSS.' : 'Nothing uses this component.' ?></p>
    <form method="post" action="<?= e(admin_url('components/' . $c['name'] . '/delete')) ?>"><?= csrf_field() ?>
      <button class="btn btn-danger" type="submit" data-confirm="<?= e('Delete the component “' . $c['label'] . '”?' . ($used ? ' It is used in ' . $used . ' place(s).' : '') . ' This cannot be undone.') ?>"><?= icon('trash', 16) ?> Delete component</button>
    </form>
  </div>
</section>
<?php endif; ?>
