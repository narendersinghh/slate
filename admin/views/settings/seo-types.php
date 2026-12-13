<?php
/** SEO › Content types: the defaults of each post type and taxonomy, with a live preview and the variables each can use. */
use Slate\ContentModel;
use Slate\Options;
use Slate\Seo;
use Slate\Terms;

$globalTitle = (string)Options::get('seo_title_template', '%title% %sep% %site%');
$vars = static function (array $v): string {
    return e(json_encode(array_map(static fn($x) => (string)($x[1] ?? ''), $v), JSON_UNESCAPED_UNICODE));
};
$chips = static function (array $v, string $for): string {
    $h = '<div class="seo-vars" data-seo-vars-for="' . e($for) . '"><span class="seo-vars-label">Insert</span>';
    foreach ($v as $tok => [$label, $ex]) {
        $h .= '<button type="button" class="seo-var" data-seo-var="' . e($tok) . '" title="' . e($label . ($ex !== '' ? ': ' . $ex : '')) . '">' . e($label) . '</button>';
    }
    return $h . '</div>';
};
$robots = static fn(string $name, string $cur) => '<select class="input input-sm" name="' . e($name) . '"><option value="index"' . ($cur === 'index' ? ' selected' : '') . '>Index</option>'
    . '<option value="noindex"' . ($cur === 'noindex' ? ' selected' : '') . '>Noindex</option></select>';
?>
<div class="card-pad" data-seo-tpl-root data-sep="<?= e((string)Options::get('seo_separator', '-')) ?>">
  <?php if (Options::get('seo_noindex_site')): ?>
    <div class="alert alert-error"><?= icon('alert', 16) ?><span>The whole website is set to noindex, which overrides the indexing chosen here and on each item. <a href="<?= e(\Slate\Settings::url('seo', 'indexing')) ?>">Turn it off in SEO › Indexing</a>.</span></div>
  <?php endif; ?>
  <p class="muted">Defaults for each type of page. A single item can still set its own title and description in its SEO panel. The preview under each field shows an example.</p>

  <h3 class="section-title">Post types</h3>
  <div class="seo-tpl-list">
  <?php foreach (ContentModel::types() as $slug => $t): if (empty($t['public'])) continue;
      $d = Seo::typeDefaults($slug);
      $ex = ['title' => 'Example ' . strtolower((string)$t['singular']), 'type' => $slug];
      $v = Seo::variables('post', $ex, $slug);
      $fid = 'seo-type-' . $slug; ?>
    <div class="seo-tpl" data-seo-tpl data-vars="<?= $vars($v) ?>" data-fallback="<?= e($globalTitle) ?>">
      <div class="seo-tpl-name"><strong><?= e($t['plural']) ?></strong><code><?= e($slug) ?></code></div>
      <div class="seo-tpl-main">
        <div>
          <label for="<?= e($fid) ?>-t">Title template</label>
          <input class="input input-sm" id="<?= e($fid) ?>-t" name="seo_types[<?= e($slug) ?>][title_template]" value="<?= e($d['title_template']) ?>" placeholder="<?= e($globalTitle) ?>" data-seo-tpl-field>
          <?= $chips($v, $fid . '-t') ?>
          <div class="seo-tpl-preview">Preview: <b data-seo-tpl-preview></b></div>
        </div>
      </div>
      <div class="seo-tpl-side">
        <div><label>Indexing</label><?= $robots('seo_types[' . $slug . '][robots]', $d['robots']) ?></div>
        <div><label>Schema</label><select class="input input-sm" name="seo_types[<?= e($slug) ?>][schema]"><?php foreach (Seo::SCHEMA_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $d['schema'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <label class="switch-row"><input type="checkbox" class="switch" name="seo_types[<?= e($slug) ?>][sitemap]" value="1"<?= $d['sitemap'] ? ' checked' : '' ?>><span>In the sitemap</span></label>
      </div>
    </div>
  <?php endforeach; ?>
  </div>

  <h3 class="section-title">Taxonomies</h3>
  <div class="seo-tpl-list">
  <?php foreach (ContentModel::taxonomies() as $slug => $t): if (empty($t['public'])) continue;
      $d = Seo::taxDefaults($slug);
      $ex = Terms::all($slug)[0] ?? ['name' => (string)$t['singular'], 'taxonomy' => $slug];
      $v = Seo::variables('term', $ex, $slug);
      $fid = 'seo-tax-' . $slug; ?>
    <div class="seo-tpl" data-seo-tpl data-vars="<?= $vars($v) ?>" data-fallback="<?= e($globalTitle) ?>">
      <div class="seo-tpl-name"><strong><?= e($t['plural']) ?></strong><code><?= e($slug) ?></code></div>
      <div class="seo-tpl-main">
        <div>
          <label for="<?= e($fid) ?>-t">Title template</label>
          <input class="input input-sm" id="<?= e($fid) ?>-t" name="seo_taxonomies[<?= e($slug) ?>][title_template]" value="<?= e($d['title_template']) ?>" placeholder="<?= e($globalTitle) ?>" data-seo-tpl-field>
          <?= $chips($v, $fid . '-t') ?>
          <div class="seo-tpl-preview">Preview: <b data-seo-tpl-preview></b></div>
        </div>
        <div>
          <label for="<?= e($fid) ?>-d">Description template</label>
          <textarea class="input input-sm" id="<?= e($fid) ?>-d" rows="2" name="seo_taxonomies[<?= e($slug) ?>][description_template]" placeholder="Empty uses each term's own description" data-seo-tpl-field><?= e($d['description_template']) ?></textarea>
          <?= $chips($v, $fid . '-d') ?>
          <div class="seo-tpl-preview">Preview: <b data-seo-tpl-preview></b></div>
        </div>
      </div>
      <div class="seo-tpl-side">
        <div><label>Indexing</label><?= $robots('seo_taxonomies[' . $slug . '][robots]', $d['robots']) ?></div>
        <label class="switch-row"><input type="checkbox" class="switch" name="seo_taxonomies[<?= e($slug) ?>][sitemap]" value="1"<?= $d['sitemap'] ? ' checked' : '' ?>><span>In the sitemap</span></label>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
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
      Object.keys(vars).forEach(function (k) { s = s.split(k).join(vars[k]); });
      return s.replace(/%page%/g, '').replace(/\s+/g, ' ').replace(trim, '').trim();
    };
    box.querySelectorAll('[data-seo-tpl-field]').forEach(function (f) {
      var out = f.parentNode.querySelector('[data-seo-tpl-preview]');
      var up = function () {
        var t = f.value || (f.tagName === 'INPUT' ? f.placeholder : '');
        var s = t ? fill(t) : 'the term description';
        out.textContent = s + (t ? '  (' + s.length + ')' : '');
      };
      f.addEventListener('input', up); up();
    });
    box.querySelectorAll('[data-seo-var]').forEach(function (b) {
      b.addEventListener('click', function () {
        var f = document.getElementById(b.closest('[data-seo-vars-for]').dataset.seoVarsFor);
        var tok = b.dataset.seoVar, a = f.selectionStart == null ? f.value.length : f.selectionStart, z = f.selectionEnd == null ? a : f.selectionEnd;
        var before = f.value.slice(0, a), pad = before && !/\s$/.test(before) ? ' ' : '';
        f.value = before + pad + tok + f.value.slice(z);
        f.focus(); f.setSelectionRange(a + pad.length + tok.length, a + pad.length + tok.length);
        f.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
  });
})();
</script>
