<?php
/** Marketing → Popups → edit: content (designed HTML or rich text), look, triggers, frequency, where it shows, schedule. */
use Slate\ContentModel;
use Slate\Popups;

$p = $popup;
$isNew = ($p['id'] ?? '') === '';
$slug = (string)$p['slug'];
$sel = static fn(array $opts, string $cur): string => implode('', array_map(static fn($k, $l) => '<option value="' . e($k) . '"' . ((string)$k === $cur ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($opts), $opts));
$chk = static fn(string $name, bool $on, string $label, string $attrs = ''): string => '<label class="switch-row"><input type="checkbox" class="switch" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . $attrs . '><span>' . $label . '</span></label>';
$snippet = $slug !== '' ? $slug : 'your-slug';
?>
<div class="page-head">
  <div class="page-head-left">
    <a class="icon-btn" href="<?= e(admin_url('popups')) ?>" aria-label="Back to popups" title="All popups"><?= icon('chevron-left') ?></a>
    <div><small class="muted">Popups</small><h1 class="h-compact"><?= $isNew ? 'New popup' : e($p['name']) ?></h1></div>
  </div>
  <?php if (!$isNew): ?><div class="page-actions">
    <a class="btn btn-ghost" href="<?= e(Popups::previewUrl($p['id'])) ?>" target="_blank" rel="noopener"><?= icon('eye', 16) ?> View saved</a>
  </div><?php endif; ?>
</div>

<?php if (!empty($error)): ?><div class="alert alert-error" role="alert" style="margin-bottom:18px"><?= e($error) ?></div><?php endif; ?>

<form method="post" action="<?= e(admin_url('popups/save')) ?>" class="popup-form" data-popup-form data-preview-url="<?= e(admin_url('popups/preview')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= e($p['id']) ?>">
  <div class="editor-layout">
    <div class="editor-main">
      <section class="card">
        <div class="card-pad grid-form">
          <label class="field"><span>Name</span>
            <input class="input" name="name" value="<?= e($p['name']) ?>" required maxlength="120" placeholder="Newsletter sign-up" autocomplete="off">
            <small class="help">For you and your team; screen readers hear it when the popup has no heading.</small></label>
          <label class="field"><span>Slug</span>
            <input class="input" name="slug" value="<?= e($slug) ?>" maxlength="60" pattern="[a-z0-9][a-z0-9-]*" placeholder="newsletter" autocomplete="off" spellcheck="false">
            <small class="help">Used to open it: <code>data-popup="slug"</code>. Made from the name when empty.</small></label>
        </div>
      </section>

      <section class="card">
        <div class="card-head"><h2><?= icon('edit', 17) ?> Content</h2>
          <div class="seg" role="radiogroup" aria-label="Kind of content">
            <?php foreach (Popups::FORMATS as $k => $l): ?><label><input type="radio" name="format" value="<?= e($k) ?>"<?= $p['format'] === $k ? ' checked' : '' ?> data-format><?= e($l) ?></label><?php endforeach; ?>
          </div>
        </div>
        <div class="card-pad stack" data-when-format="html"<?= $p['format'] === 'html' ? '' : ' hidden' ?>>
          <label class="field"><span>HTML</span>
            <textarea class="input code" name="content_html" rows="14" spellcheck="false" data-content-html><?= e($p['format'] === 'html' ? $p['content'] : '') ?></textarea>
            <small class="help">Design it like a designed page: design-system classes (<code>btn</code>, <code>btn-outline</code>, <code>container</code>…) and variables (<code>var(--color-primary)</code>) work here.
              Template tags too: <code>{{form:contact}}</code> puts a form in the popup, <code>{{site.name}}</code>, <code>{{#query type=post limit=3}}…{{/query}}</code>.
              An element with <code>data-popup-close</code> closes it.</small></label>
          <label class="field"><span>CSS</span>
            <textarea class="input code" name="css" rows="6" spellcheck="false" placeholder="/* Only loaded with this popup. Start selectors with .slate-popup-<?= e($snippet) ?> to keep them inside it. */"><?= e($p['css']) ?></textarea></label>
        </div>
        <div class="card-pad" data-when-format="text"<?= $p['format'] === 'text' ? '' : ' hidden' ?>>
          <div class="editor editor-sm" data-editor>
            <textarea name="content_text" hidden><?= e($p['format'] === 'text' ? $p['content'] : '') ?></textarea>
          </div>
          <small class="help">Forms from the Forms module can be inserted here too (or type <code>[form slug="contact"]</code>).</small>
        </div>
      </section>

      <section class="card">
        <div class="card-head"><h2><?= icon('link', 17) ?> Open it from anywhere</h2></div>
        <div class="card-pad stack-sm small">
          <p class="muted" style="margin:0">Any button or link on any page opens this popup (it is added to the page automatically):</p>
          <code>&lt;button type="button" data-popup="<?= e($snippet) ?>"&gt;Subscribe&lt;/button&gt;</code>
          <code>&lt;a href="#popup-<?= e($snippet) ?>"&gt;Subscribe&lt;/a&gt;</code>
          <p class="muted" style="margin:0">In a template or designed page, <code>{{popup:<?= e($snippet) ?>}}</code> places it on that page (with its automatic triggers); in content use <code>[popup slug="<?= e($snippet) ?>"]</code>. The address <code>/any-page/#popup-<?= e($snippet) ?></code> opens it.</p>
        </div>
      </section>
    </div>

    <aside class="editor-side">
      <section class="card">
        <div class="card-head"><h2>Publish</h2></div>
        <div class="card-pad stack-sm">
          <?= $chk('active', !empty($p['active']), 'On: visitors can see it') ?>
          <div class="grid-form">
            <label class="field"><span>Starts</span><input class="input" type="date" name="starts_at" value="<?= e($p['starts_at']) ?>"></label>
            <label class="field"><span>Ends</span><input class="input" type="date" name="ends_at" value="<?= e($p['ends_at']) ?>"></label>
          </div>
          <small class="help">Optional. Dates in the site's time zone, both days included.</small>
          <label class="field"><span>Preview on</span><input class="input input-sm" name="preview_path" value="/" data-preview-path aria-label="Address to preview on" spellcheck="false"></label>
          <div class="row-between">
            <button type="button" class="btn btn-ghost btn-sm" data-preview><?= icon('eye', 15) ?> Preview</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save</button>
          </div>
          <p class="muted small" data-preview-msg hidden></p>
        </div>
      </section>

      <section class="card">
        <div class="card-head"><h2>Look</h2></div>
        <div class="card-pad stack-sm">
          <label class="field"><span>Layout</span><select class="input" name="layout" data-layout><?= $sel(Popups::LAYOUTS, $p['layout']) ?></select></label>
          <label class="field" data-when-layout="slide-in"><span>Corner</span><select class="input" name="position"><?= $sel(Popups::POSITIONS, $p['position']) ?></select></label>
          <label class="field" data-when-layout="modal slide-in"><span>Size</span><select class="input" name="size"><?= $sel(Popups::SIZES, $p['size']) ?></select></label>
          <label class="field" data-when-layout="modal slide-in"><span>Exact width (px)</span><input class="input" type="number" name="width" min="0" max="1600" step="10" value="<?= $p['width'] ? (int)$p['width'] : '' ?>" placeholder="Use the size">
            </label>
          <div data-when-layout="modal slide-in"><?= $chk('overlay', !empty($p['overlay']), 'Dim the page behind it (modal: the page waits until it is closed)') ?></div>
          <div data-when-layout="modal slide-in"><?= $chk('close_overlay', !empty($p['close_overlay']), 'Close by clicking outside it') ?></div>
          <?= $chk('close_button', !empty($p['close_button']), 'Show a close button (×)') ?>
          <small class="help">Esc always closes it. Without the close button, add a button with <code>data-popup-close</code> to the content.</small>
        </div>
      </section>

      <section class="card">
        <div class="card-head"><h2>Open automatically</h2></div>
        <div class="card-pad stack-sm">
          <?= $chk('on_load', !empty($p['on_load']), 'After the page loads') ?>
          <label class="field" data-when-check="on_load"><span>Wait (seconds)</span><input class="input input-sm" type="number" name="delay" min="0" max="3600" value="<?= (int)$p['delay'] ?>"></label>
          <?= $chk('on_scroll', !empty($p['on_scroll']), 'When the visitor scrolls down') ?>
          <label class="field" data-when-check="on_scroll"><span>Scrolled (% of the page)</span><input class="input input-sm" type="number" name="scroll_percent" min="1" max="100" value="<?= (int)$p['scroll_percent'] ?>"></label>
          <?= $chk('on_exit', !empty($p['on_exit']), 'When the visitor is about to leave (mouse leaves the window, desktop)') ?>
          <label class="field"><span>How often</span><select class="input" name="frequency" data-frequency><?= $sel(Popups::FREQUENCY, $p['frequency']) ?></select></label>
          <label class="field" data-when-frequency="days"><span>Days between</span><input class="input input-sm" type="number" name="frequency_days" min="1" max="365" value="<?= (int)$p['frequency_days'] ?>"></label>
          <small class="help">How often applies to the automatic opening; buttons and links always open it.</small>
        </div>
      </section>

      <section class="card">
        <div class="card-head"><h2>Where it shows</h2></div>
        <div class="card-pad stack-sm">
          <div class="seg seg-block" role="radiogroup" aria-label="Where it shows">
            <?php foreach (Popups::SHOW_ON as $k => $l): ?><label class="seg-opt"><input type="radio" name="show_on" value="<?= e($k) ?>"<?= $p['show_on'] === $k ? ' checked' : '' ?>><span><?= e($l) ?></span></label><?php endforeach; ?>
          </div>
          <small class="help" data-when-show="placed">Only on pages with <code>{{popup:<?= e($snippet) ?>}}</code> (automatic triggers work there) and pages with a button or link that opens it.</small>
          <div class="tpe-conds pop-conds" data-when-show="conditions" data-conds="<?= e(json_encode(\Slate\Conditions::uiData((array)$p['conditions'], array_keys(\Slate\Conditions::RULES)), JSON_UNESCAPED_UNICODE)) ?>" data-items-url="<?= e(admin_url('condition-items')) ?>">
            <input type="hidden" name="conditions" value="<?= e(json_encode($p['conditions'])) ?>" data-cond-input>
            <div class="tpe-cond-group"><span class="tpe-cond-title"><?= icon('eye', 14) ?> Show on</span><div data-cond-list="show"></div><button type="button" class="btn btn-sm btn-ghost" data-cond-add="show"><?= icon('plus', 14) ?> Add condition</button></div>
            <div class="tpe-cond-group"><span class="tpe-cond-title"><?= icon('eye-off', 14) ?> Don't show on</span><div data-cond-list="hide"></div><button type="button" class="btn btn-sm btn-ghost" data-cond-add="hide"><?= icon('plus', 14) ?> Add exception</button></div>
            <datalist id="pop-cond-items" data-cond-items></datalist>
            <small class="help">Buttons and links that open it work on every page, whatever is chosen here.</small>
          </div>
        </div>
      </section>

      <?php if (!$isNew): ?>
      <section class="card">
        <div class="card-pad row-between">
          <button class="btn btn-ghost btn-sm" type="submit" formaction="<?= e(admin_url('popups/' . $p['id'] . '/duplicate')) ?>" formnovalidate><?= icon('copy', 14) ?> Duplicate</button>
          <button class="btn btn-ghost btn-sm btn-danger" type="submit" formaction="<?= e(admin_url('popups/' . $p['id'] . '/delete')) ?>" formnovalidate data-confirm="Delete this popup? Buttons that open it will do nothing. This cannot be undone."><?= icon('trash', 14) ?> Delete</button>
        </div>
      </section>
      <?php endif; ?>
    </aside>
  </div>
</form>
<script>
(function () {
  const form = document.querySelector('[data-popup-form]');
  if (!form) return;
  const val = (name) => { const el = form.querySelector('[name="' + name + '"]:checked') || form.querySelector('select[name="' + name + '"]'); return el ? el.value : ''; };
  const sync = () => {
    const format = val('format'), layout = form.elements.layout.value, show = val('show_on'), freq = form.elements.frequency.value;
    form.querySelectorAll('[data-when-format]').forEach((el) => { el.hidden = el.dataset.whenFormat !== format; });
    form.querySelectorAll('[data-when-layout]').forEach((el) => { el.hidden = !el.dataset.whenLayout.split(' ').includes(layout); });
    form.querySelectorAll('[data-when-show]').forEach((el) => { el.hidden = !el.dataset.whenShow.split(' ').includes(show); });
    form.querySelectorAll('[data-when-frequency]').forEach((el) => { el.hidden = el.dataset.whenFrequency !== freq; });
    form.querySelectorAll('[data-when-check]').forEach((el) => { const c = form.elements[el.dataset.whenCheck]; el.hidden = !(c && c.checked); });
  };
  let lastLayout = form.elements.layout.value;
  form.addEventListener('change', (e) => {
    // Modals dim the page by default, slide-ins leave it usable (the switch can still be changed).
    if (e.target === form.elements.layout && lastLayout !== e.target.value && ['modal', 'slide-in'].includes(e.target.value)) {
      form.elements.overlay.checked = e.target.value === 'modal';
    }
    lastLayout = form.elements.layout.value;
    sync();
  });
  sync();
  const conds = form.querySelector('[data-conds]');
  // conditions.js loads after this page's script: start the panel once everything is loaded.
  if (conds) document.addEventListener('DOMContentLoaded', () => { if (window.Slate && window.Slate.conditions) window.Slate.conditions(conds, { empty: (side) => side === 'show' ? 'Every page.' : 'No exceptions.' }); });
  const msg = form.querySelector('[data-preview-msg]');
  form.querySelector('[data-preview]').addEventListener('click', async () => {
    msg.hidden = true;
    const win = window.open('about:blank', '_blank');
    try {
      const res = await fetch(form.dataset.previewUrl, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Preview failed.');
      if (win) win.location = data.url; else location.href = data.url;
    } catch (err) {
      if (win) win.close();
      msg.textContent = err.message;
      msg.hidden = false;
    }
  });
})();
</script>
<?php $scripts = ['editor.js', 'conditions.js']; ?>
