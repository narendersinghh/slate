<?php
/**
 * SEO panel used for posts and terms.
 * @var array $seo  current values
 * @var string $kind 'post'|'term'
 * @var string $previewUrl
 * @var string $previewTitle
 */
use Slate\Media;
use Slate\Seo;

$seo += ['title' => '', 'description' => '', 'focus_keyword' => '', 'canonical' => '', 'robots_index' => 'default', 'nofollow' => false,
    'og_title' => '', 'og_description' => '', 'og_image' => null, 'schema_type' => '', 'schema_custom' => ''];
$ogm = $seo['og_image'] ? Media::find((int)$seo['og_image']) : null;
$seoObject ??= ($kind === 'post' ? ($post ?? null) : null);
// What the page uses while the fields are empty, and the variables it can use (core ones plus those modules add).
if ($kind === 'term' && $seoObject) {
    $seoDef = Seo::termDefaults($seoObject);
    $titleTemplate = $seoDef['title_template'];
    $descTemplate = $seoDef['description_template'];
    $descAuto = $seoDef['description_auto'];
} else {
    $titleTemplate = $seoObject && !empty($seoObject['type']) ? (Seo::typeDefaults($seoObject['type'])['title_template'] ?: (string)\Slate\Options::get('seo_title_template'))
        : (string)\Slate\Options::get('seo_title_template');
    $descTemplate = '';
    $descAuto = '';
}
$seoVars = Seo::variables($kind, $seoObject);
$varExamples = array_map(static fn($v) => (string)($v[1] ?? ''), $seoVars);
// Extra tabs from modules: [key => ['label' => 'Countries', 'render' => fn(): string]].
$seoTabs = (array)\Slate\Hooks::filter('seo_panel_tabs', [], $kind, $seoObject);
$varChips = static function (string $for) use ($seoVars): string {
    $h = '<div class="seo-vars" data-seo-vars-for="' . e($for) . '"><span class="seo-vars-label">Insert</span>';
    foreach ($seoVars as $tok => [$label, $ex]) {
        $h .= '<button type="button" class="seo-var" data-seo-var="' . e($tok) . '" title="' . e($label . ($ex !== '' ? ': ' . $ex : '')) . '">' . e($label) . '</button>';
    }
    return $h . '</div>';
};
?>
<section class="card seo-panel" data-seo-panel data-seo-kind="<?= e($kind) ?>" data-seo-sep="<?= e((string)\Slate\Options::get('seo_separator', '-')) ?>"
  data-seo-vars="<?= e(json_encode($varExamples, JSON_UNESCAPED_UNICODE)) ?>" data-seo-desc-template="<?= e($descTemplate) ?>" data-seo-desc-auto="<?= e($descAuto) ?>">
  <div class="card-head">
    <h2><?= icon('search', 16) ?> SEO</h2>
    <div class="tabs-pill tabs-sm" data-tabs>
      <button type="button" class="active" data-tab="seo-general">General</button>
      <button type="button" data-tab="seo-social">Social</button>
      <button type="button" data-tab="seo-advanced">Advanced</button>
      <?php foreach ($seoTabs as $key => $tab): ?><button type="button" data-tab="seo-x-<?= e((string)$key) ?>"><?= e((string)($tab['label'] ?? $key)) ?></button><?php endforeach; ?>
    </div>
  </div>
  <div class="card-pad">
    <div data-tab-panel="seo-general">
      <div class="serp" aria-label="Google preview">
        <div class="serp-site"><span class="serp-fav"></span><span><span data-serp-site><?= e(site_name()) ?></span><small data-serp-url><?= e($previewUrl) ?></small></span></div>
        <div class="serp-title" data-serp-title><?= e($previewTitle) ?></div>
        <div class="serp-desc" data-serp-desc></div>
      </div>
      <div class="field">
        <label for="seo_title">Meta title <span class="counter" data-counter-for="seo_title" data-max="60"></span></label>
        <input class="input" name="seo[title]" id="seo_title" value="<?= e($seo['title']) ?>" placeholder="<?= e($previewTitle) ?>" data-template="<?= e($titleTemplate) ?>">
        <?= $varChips('seo_title') ?>
        <small class="help">Empty uses the default template: <code><?= e($titleTemplate) ?></code></small>
      </div>
      <div class="field">
        <label for="seo_description">Meta description <span class="counter" data-counter-for="seo_description" data-max="160"></span></label>
        <textarea class="input" name="seo[description]" id="seo_description" rows="3" placeholder="<?= e($kind === 'term' ? ($descTemplate !== '' ? 'Empty uses the description template' : ($descAuto !== '' ? 'Empty uses the description above' : 'Add a description so this page has a summary in search results')) : 'Empty uses the excerpt or the start of the content') ?>"><?= e($seo['description']) ?></textarea>
        <?= $varChips('seo_description') ?>
        <?php if ($kind === 'term' && $descTemplate !== ''): ?><small class="help">Empty uses the template: <code><?= e($descTemplate) ?></code></small><?php endif; ?>
      </div>
      <?php if ($kind === 'post'): ?>
      <div class="field">
        <label>Focus keyphrase</label>
        <input class="input" name="seo[focus_keyword]" id="seo_focus" value="<?= e($seo['focus_keyword']) ?>" placeholder="e.g. best running shoes">
      </div>
      <ul class="seo-checks" data-seo-checks></ul>
      <?php endif; ?>
      <?php if (\Slate\Ai::enabled() && \Slate\Auth::can('use_ai')): ?>
        <button type="button" class="btn btn-sm" data-ai-seo><?= icon('sparrow', 15) ?> Write with Goraiya</button>
      <?php endif; ?>
      <?php if ($kind === 'post' && !empty($post['id']) && \Slate\Indexing::enabled() && \Slate\Auth::can('publish_posts')):
        $idxLast = \Slate\Indexing::lastFor((int)$post['id']);
        $idxBlocked = \Slate\Indexing::blocked($post); ?>
        <link rel="stylesheet" href="<?= e(asset_url('admin/assets/seo.css')) ?>">
        <script src="<?= e(asset_url('admin/assets/seo.js')) ?>" defer></script>
        <div class="seo-request-row">
          <button type="button" class="btn btn-sm" data-seo-request data-id="<?= (int)$post['id'] ?>" data-url="<?= e(admin_url('seo/tools/request')) ?>"<?= $idxBlocked ? ' disabled title="' . e($idxBlocked) . '"' : '' ?>><?= icon('globe', 15) ?> Request indexing</button>
          <span class="small muted" data-seo-request-out><?php if ($idxBlocked): ?><?= e($idxBlocked) ?><?php elseif ($idxLast): ?>Last <?= $idxLast['engine'] === 'google' ? 'Google' : 'IndexNow' ?> submission: <?= e($idxLast['status'] === 'pending' ? 'waiting' : $idxLast['status']) ?>, <?= e(time_ago($idxLast['sent_at'] ?: $idxLast['created_at'])) ?>.<?php else: ?>Ask search engines to crawl this page now.<?php endif; ?></span>
        </div>
      <?php endif; ?>
    </div>

    <div data-tab-panel="seo-social" hidden>
      <div class="field"><label>Social title</label><input class="input" name="seo[og_title]" value="<?= e($seo['og_title']) ?>" placeholder="Defaults to the meta title"></div>
      <div class="field"><label>Social description</label><textarea class="input" name="seo[og_description]" rows="2" placeholder="Defaults to the meta description"><?= e($seo['og_description']) ?></textarea></div>
      <div class="field">
        <label>Social image <small class="muted">1200×630 recommended</small></label>
        <div class="media-field" data-media-field data-kind="image">
          <input type="hidden" name="seo[og_image]" value="<?= e($ogm['id'] ?? '') ?>">
          <div class="media-field-preview"><?php if ($ogm): ?><figure data-id="<?= (int)$ogm['id'] ?>"><img src="<?= e(Media::url($ogm, 'thumb')) ?>" alt=""></figure><?php endif; ?></div>
          <div class="media-field-actions"><button type="button" class="btn btn-sm" data-media-choose>Choose image</button><button type="button" class="btn btn-sm btn-ghost" data-media-remove<?= $ogm ? '' : ' hidden' ?>>Remove</button></div>
        </div>
        <small class="help">Falls back to the featured image, then the default share image.</small>
      </div>
    </div>

    <div data-tab-panel="seo-advanced" hidden>
      <?php if (\Slate\Options::get('seo_noindex_site')): ?>
        <div class="alert alert-error"><?= icon('alert', 16) ?><span>The whole website is set to noindex, so this page is hidden from search engines whatever is chosen here. <a href="<?= e(\Slate\Settings::url('seo', 'indexing')) ?>">Turn it off in SEO › Indexing</a>.</span></div>
      <?php endif; ?>
      <div class="grid-form">
        <div class="field">
          <label>Search engine indexing</label>
          <select class="input" name="seo[robots_index]">
            <option value="default"<?= $seo['robots_index'] === 'default' ? ' selected' : '' ?>>Default for this type</option>
            <option value="index"<?= $seo['robots_index'] === 'index' ? ' selected' : '' ?>>Index</option>
            <option value="noindex"<?= $seo['robots_index'] === 'noindex' ? ' selected' : '' ?>>Noindex</option>
          </select>
        </div>
        <div class="field">
          <label>&nbsp;</label>
          <label class="switch-row"><input type="checkbox" class="switch" name="seo[nofollow]" value="1"<?= $seo['nofollow'] ? ' checked' : '' ?>><span>Nofollow links on this page</span></label>
        </div>
      </div>
      <div class="field"><label>Canonical URL</label><input class="input" type="url" name="seo[canonical]" value="<?= e($seo['canonical']) ?>" placeholder="<?= e($previewUrl) ?>"></div>
      <?php if ($kind === 'post'): ?>
      <div class="field">
        <label>Schema type</label>
        <select class="input" name="seo[schema_type]">
          <option value="">Default for this type</option>
          <?php foreach (Seo::SCHEMA_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $seo['schema_type'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php if (\Slate\Auth::can('unfiltered_html')): ?>
      <div class="field">
        <label>Custom JSON-LD schema</label>
        <textarea class="input code" name="seo[schema_custom]" rows="6" spellcheck="false" placeholder='{"@type":"FAQPage","mainEntity":[...]}'><?= e($seo['schema_custom']) ?></textarea>
        <small class="help">Added to the page’s schema graph. Must be valid JSON.</small>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    </div>
    <?php foreach ($seoTabs as $key => $tab): ?>
    <div data-tab-panel="seo-x-<?= e((string)$key) ?>" hidden><?= is_callable($tab['render'] ?? null) ? (string)($tab['render'])() : '' ?></div>
    <?php endforeach; ?>
  </div>
</section>
