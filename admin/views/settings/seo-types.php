<?php
/**
 * SEO › Content types: how the title and description of each kind of page are written when the page has none of its own.
 * One row per post type and taxonomy; open a row to edit its templates with a search-result preview. Modules can add
 * their own section inside a row (filter seo_type_settings_extra) and save it (action seo_types_saved).
 */
use Slate\ContentModel;
use Slate\Hooks;
use Slate\Options;
use Slate\Seo;
use Slate\Terms;

$globalTitle = (string)Options::get('seo_title_template', '%title% %sep% %site%');
$host = (string)(parse_url(url(''), PHP_URL_HOST) ?: '');
$siteName = (string)Options::get('site_title');

$rows = [];
foreach (ContentModel::types() as $slug => $t) {
    if (empty($t['public'])) {
        continue;
    }
    $d = Seo::typeDefaults($slug);
    $ex = ['title' => 'Example ' . strtolower((string)$t['singular']), 'type' => $slug];
    $rows['types'][] = ['kind' => 'post', 'slug' => $slug, 't' => $t, 'd' => $d, 'name' => 'seo_types[' . $slug . ']', 'vars' => Seo::variables('post', $ex, $slug),
        'path' => ltrim(trim((string)($t['rewrite'] ?? $slug), '/') . '/example', '/'), 'desc' => false];
}
foreach (ContentModel::taxonomies() as $slug => $t) {
    if (empty($t['public'])) {
        continue;
    }
    $d = Seo::taxDefaults($slug);
    $ex = Terms::all($slug)[0] ?? ['name' => (string)$t['singular'], 'taxonomy' => $slug];
    $link = isset($ex['id']) ? (string)Terms::link($ex) : url($slug . '/example/');
    $rows['taxonomies'][] = ['kind' => 'term', 'slug' => $slug, 't' => $t, 'd' => $d, 'name' => 'seo_taxonomies[' . $slug . ']', 'vars' => Seo::variables('term', $ex, $slug),
        'path' => trim((string)(parse_url($link, PHP_URL_PATH) ?: ''), '/'), 'desc' => true, 'auto' => str_limit(Seo::stripCodes((string)($ex['description'] ?? '')), 158)];
}
$sections = ['types' => ['Pages and posts', 'Each item of these types: posts, pages and your own content types.'],
    'taxonomies' => ['Category and tag pages', 'The archive page of each term: a category, a tag or a term of your own taxonomies.']];
?>
<div class="card-pad seo-types" data-seo-tpl-root data-sep="<?= e((string)Options::get('seo_separator', '-')) ?>">
  <?php if (Options::get('seo_noindex_site')): ?>
    <div class="alert alert-error"><?= icon('alert', 16) ?><span>The whole website is set to noindex, which overrides the indexing chosen here and on each item. <a href="<?= e(\Slate\Settings::url('seo', 'indexing')) ?>">Turn it off in SEO › Indexing</a>.</span></div>
  <?php endif; ?>

  <ol class="seo-order" aria-label="Where a page's title comes from">
    <li><span class="seo-order-n">1</span><div><strong>The page's own SEO</strong><small>Set in the SEO panel of the item or term. Always wins.</small></div></li>
    <li class="is-here"><span class="seo-order-n">2</span><div><strong>The template on this screen</strong><small>Used when the page has no title or description of its own.</small></div></li>
    <li><span class="seo-order-n">3</span><div><strong>The site default</strong><small><a href="<?= e(\Slate\Settings::url('seo', 'titles')) ?>">SEO › Titles &amp; meta</a>: <code><?= e($globalTitle) ?></code></small></div></li>
  </ol>

  <?php foreach ($sections as $key => [$label, $intro]): if (empty($rows[$key])) continue; ?>
  <section class="seo-types-group">
    <header class="seo-types-group-head"><h3><?= e($label) ?></h3><p class="muted"><?= e($intro) ?></p></header>
    <div class="seo-types-list">
    <?php foreach ($rows[$key] as $r):
        $d = $r['d'];
        $fid = 'seo-' . $r['kind'] . '-' . $r['slug'];
        $map = Seo::previewMap($r['vars']);
        $extra = (string)Hooks::filter('seo_type_settings_extra', '', $r['kind'], $r['slug'], $r['t']);
        $indexed = $d['robots'] !== 'noindex'; ?>
      <details class="seo-type" data-seo-tpl data-vars="<?= e(json_encode($map, JSON_UNESCAPED_UNICODE)) ?>" data-fallback="<?= e($globalTitle) ?>"<?= $r['desc'] ? ' data-auto="' . e($r['auto'] ?: 'Each page\'s own description') . '"' : '' ?>>
        <summary class="seo-type-head">
          <span class="seo-type-name"><strong><?= e($r['t']['plural']) ?></strong><code><?= e($r['slug']) ?></code></span>
          <span class="seo-type-peek" data-seo-peek></span>
          <span class="seo-type-flags">
            <span class="seo-flag <?= $indexed ? 'is-on' : 'is-off' ?>" data-seo-flag-index><?= $indexed ? 'Indexed' : 'Hidden from search' ?></span>
            <?php if ($extra !== ''): ?><span class="seo-flag is-extra"><?= icon('layers', 12) ?> Extra settings</span><?php endif; ?>
          </span>
          <span class="seo-type-chev"><?= icon('chevron-down', 16) ?></span>
        </summary>
        <div class="seo-type-body">
          <div class="seo-type-edit">
            <div class="seo-type-field">
              <div class="seo-type-label"><label for="<?= e($fid) ?>-t">Title template</label><span class="seo-count" data-seo-count="60"></span></div>
              <input class="input" id="<?= e($fid) ?>-t" name="<?= e($r['name']) ?>[title_template]" value="<?= e($d['title_template']) ?>" placeholder="<?= e($globalTitle) ?> (site default)" data-seo-tpl-field="title" autocomplete="off">
            </div>
            <?php if ($r['desc']): ?>
            <div class="seo-type-field">
              <div class="seo-type-label"><label for="<?= e($fid) ?>-d">Description template</label><span class="seo-count" data-seo-count="160"></span></div>
              <textarea class="input" id="<?= e($fid) ?>-d" rows="3" name="<?= e($r['name']) ?>[description_template]" placeholder="Empty: each page uses its own description" data-seo-tpl-field="description"><?= e($d['description_template']) ?></textarea>
            </div>
            <?php endif; ?>
            <div class="seo-vars seo-type-vars" data-seo-vars-shared>
              <span class="seo-vars-label">Insert into the selected field</span>
              <?php foreach ($r['vars'] as $tok => [$vl, $vx]): ?>
                <button type="button" class="seo-var" data-seo-var="<?= e($tok) ?>" title="<?= e($tok . ($vx !== '' ? ' = ' . $vx : '')) ?>"><?= e($vl) ?></button>
              <?php endforeach; ?>
            </div>
          </div>
          <aside class="seo-type-side">
            <div class="seo-serp" aria-live="polite">
              <span class="seo-serp-label">Search result preview</span>
              <div class="seo-serp-site"><span class="seo-serp-icon"><?= e(mb_strtoupper(mb_substr($siteName, 0, 1))) ?></span><span><b><?= e($siteName) ?></b><small><?= e($host . ($r['path'] !== '' ? ' › ' . str_replace('/', ' › ', $r['path']) : '')) ?></small></span></div>
              <div class="seo-serp-title" data-seo-serp-title></div>
              <div class="seo-serp-desc" data-seo-serp-desc><?= $r['desc'] ? '' : 'Each item\'s own description, or the start of its text.' ?></div>
            </div>
            <div class="seo-type-vis">
              <div class="seo-type-vis-row"><label for="<?= e($fid) ?>-r">In search results</label>
                <select class="input input-sm" id="<?= e($fid) ?>-r" name="<?= e($r['name']) ?>[robots]" data-seo-robots>
                  <option value="index"<?= $indexed ? ' selected' : '' ?>>Show (index)</option>
                  <option value="noindex"<?= $indexed ? '' : ' selected' ?>>Hide (noindex)</option>
                </select></div>
              <?php if ($r['kind'] === 'post'): ?>
              <div class="seo-type-vis-row"><label for="<?= e($fid) ?>-s">Schema</label>
                <select class="input input-sm" id="<?= e($fid) ?>-s" name="<?= e($r['name']) ?>[schema]"><?php foreach (Seo::SCHEMA_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $d['schema'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
              <?php endif; ?>
              <label class="seo-type-switch"><input type="checkbox" class="switch" name="<?= e($r['name']) ?>[sitemap]" value="1"<?= $d['sitemap'] ? ' checked' : '' ?>><span>Include in the sitemap</span></label>
            </div>
          </aside>
          <?php if ($extra !== ''): ?><div class="seo-type-extra"><?= $extra ?></div><?php endif; ?>
        </div>
      </details>
    <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
</div>
<script>
(function () {
  var root = document.querySelector('[data-seo-tpl-root]');
  if (!root) return;
  var sep = root.dataset.sep || '-';
  var esc = sep.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  var trim = new RegExp('^(\\s*' + esc + '\\s*)+|(\\s*' + esc + '\\s*)+$', 'g');
  root.querySelectorAll('[data-seo-tpl]').forEach(function (box) {
    var vars = {};
    try { vars = JSON.parse(box.dataset.vars || '{}'); } catch (e) {}
    var fill = function (t) {
      var s = t;
      Object.keys(vars).sort(function (a, b) { return b.length - a.length; }).forEach(function (k) { s = s.split(k).join(vars[k]); });
      return s.replace(/\s+/g, ' ').replace(trim, '').trim();
    };
    var title = box.querySelector('[data-seo-tpl-field="title"]');
    var desc = box.querySelector('[data-seo-tpl-field="description"]');
    var serpT = box.querySelector('[data-seo-serp-title]'), serpD = box.querySelector('[data-seo-serp-desc]'), peek = box.querySelector('[data-seo-peek]');
    var count = function (f, s) {
      var c = f.closest('.seo-type-field').querySelector('[data-seo-count]'), max = +c.dataset.seoCount;
      c.textContent = s.length + ' / ' + max;
      c.className = 'seo-count' + (s.length > max ? ' is-long' : s.length < max / 3 ? ' is-short' : ' is-ok');
    };
    var last = title;
    var up = function () {
      var t = fill(title.value || box.dataset.fallback || '');
      serpT.textContent = t; peek.textContent = t; count(title, t);
      if (desc) {
        var d = desc.value ? fill(desc.value) : '';
        serpD.textContent = d || box.dataset.auto || '';
        serpD.classList.toggle('is-auto', !d);
        count(desc, d);
      }
    };
    [title, desc].forEach(function (f) {
      if (!f) return;
      f.addEventListener('input', up);
    });
    // The insert buttons go into the field focused last: the templates, or a module's field marked data-seo-insert.
    box.addEventListener('focusin', function (e) {
      var f = e.target;
      if (!f.matches || !f.matches('[data-seo-tpl-field], [data-seo-insert]')) return;
      last = f;
      box.querySelectorAll('[data-seo-tpl-field], [data-seo-insert]').forEach(function (x) { x.classList.toggle('is-target', x === f); });
    });
    var robots = box.querySelector('[data-seo-robots]'), flag = box.querySelector('[data-seo-flag-index]');
    robots.addEventListener('change', function () {
      var on = robots.value !== 'noindex';
      flag.textContent = on ? 'Indexed' : 'Hidden from search';
      flag.className = 'seo-flag ' + (on ? 'is-on' : 'is-off');
    });
    box.querySelectorAll('[data-seo-vars-shared] [data-seo-var]').forEach(function (b) {
      b.addEventListener('click', function () {
        var f = last, tok = b.dataset.seoVar;
        var a = f.selectionStart == null ? f.value.length : f.selectionStart, z = f.selectionEnd == null ? a : f.selectionEnd;
        var before = f.value.slice(0, a), pad = before && !/\s$/.test(before) ? ' ' : '';
        f.value = before + pad + tok + f.value.slice(z);
        f.focus(); f.setSelectionRange(a + pad.length + tok.length, a + pad.length + tok.length);
        f.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
    up();
  });
})();
</script>
