<?php
use Slate\Auth;
use Slate\ContentModel;
use Slate\Media;
use Slate\Posts;
use Slate\Terms;

$slug = $type['slug'];
$p = $post ?? ['id' => 0, 'title' => '', 'slug' => '', 'content' => '', 'excerpt' => '', 'status' => 'draft', 'parent_id' => null, 'menu_order' => 0,
    'featured_media_id' => null, 'template' => null, 'fields' => [], 'seo' => [], 'published_at' => null, 'author_id' => Auth::id(), 'type' => $slug];
$supports = static fn(string $f) => in_array($f, $type['supports'] ?? [], true);
$permalink = $post ? Posts::permalink($post, true) : site_url(Posts::trail(($slug === 'page' ? '' : ($slug === 'post' ? '' : '/' . $type['rewrite'])) . '/your-slug'));
$base = $post ? preg_replace('#[^/]+/?$#', '', $permalink) : preg_replace('#your-slug/?$#', '', $permalink);
$canPublish = Auth::can('publish_posts');
$featured = $p['featured_media_id'] ? Media::find((int)$p['featured_media_id']) : null;
$mainGroups = array_filter($groups, static fn($g) => ($g['position'] ?? 'main') === 'main');
$sideGroups = array_filter($groups, static fn($g) => ($g['position'] ?? 'main') === 'side');
$pubLocal = $p['published_at'] ? local_date($p['published_at'], 'Y-m-d\TH:i') : '';
?>
<?php $designed = $post && \Slate\HtmlPages::active($post); ?>
<form method="post" action="<?= e(admin_url("content/$slug/save")) ?>" class="editor-form" data-post-form data-type="<?= e($slug) ?>" data-ai="<?= \Slate\Ai::enabled() && Auth::can('use_ai') ? '1' : '0' ?>" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">

  <div class="page-head page-head-sticky">
    <div class="page-head-left">
      <a class="icon-btn" href="<?= e(admin_url("content/$slug")) ?>" aria-label="Back to <?= e($type['plural']) ?>"><?= icon('chevron-left') ?></a>
      <div>
        <small class="muted"><?= e($type['plural']) ?></small>
        <h1 class="h-compact"><?= e($title) ?></h1>
      </div>
      <span class="status status-<?= e($p['status']) ?>" data-status-badge><?= e(Posts::STATUSES[$p['status']] ?? '') ?></span>
      <span class="save-state muted" data-save-state></span>
    </div>
    <div class="page-actions">
      <?php if (Auth::can('use_ai') && $supports('editor') && !$designed): ?>
        <button type="button" class="btn btn-ghost gor-guide-btn" data-gor-guide aria-haspopup="dialog" title="Write with Goraiya"><?= icon('sparrow', 16) ?> <span class="hide-sm">Goraiya</span></button>
      <?php endif; ?>
      <?php if ($post): ?>
        <a class="btn btn-ghost" href="<?= e(Posts::permalink($post) . ($post['status'] !== 'publish' ? '?preview=' . $post['id'] : '')) ?>" target="_blank" rel="noopener" data-view-link><?= icon('eye', 16) ?> <span class="hide-sm"><?= $post['status'] === 'publish' ? 'View' : 'Preview' ?></span></a>
      <?php endif; ?>
      <button class="btn" type="submit" name="status" value="draft" data-save="draft"><?= $p['status'] === 'publish' ? 'Switch to draft' : 'Save draft' ?></button>
      <button class="btn btn-primary" type="submit" name="status" value="<?= $canPublish ? 'publish' : 'pending' ?>" data-save="publish">
        <?= $canPublish ? ($p['status'] === 'publish' ? 'Update' : 'Publish') : 'Submit for review' ?>
      </button>
    </div>
  </div>

  <div class="editor-layout">
    <div class="editor-main">
      <?php if ($supports('title')): ?>
      <input class="title-input" name="title" value="<?= e($p['title']) ?>" placeholder="Add title" aria-label="Title" data-title autofocus>
      <div class="permalink">
        <?= icon('link', 14) ?>
        <span class="muted" data-permalink-base><?= e($base) ?></span><input class="slug-input" name="slug" value="<?= e($p['slug']) ?>" placeholder="auto" data-slug aria-label="URL slug" spellcheck="false"><?= \Slate\Options::get('permalink_trailing_slash', true) ? '<span class="muted">/</span>' : '' ?>
        <button type="button" class="link" data-copy="<?= e($permalink) ?>"><?= icon('copy', 13) ?></button>
      </div>
      <?php endif; ?>

      <?php if ($supports('editor') && $designed):
          $onPage = \Slate\PageEditor::canEdit($post) && \Slate\Options::get('admin_bar_frontend', true);
          $onPageUrl = Posts::permalink($post) . ($post['status'] !== 'publish' ? '?preview=' . (int)$post['id'] . '&se-edit=1' : '?se-edit=1'); ?>
      <section class="card page-source" data-page-source>
        <div class="card-head"><h2>Page content</h2><small class="muted">This page has its own design, so it is edited on the page or as code.</small></div>
        <div class="card-pad">
          <div class="source-choices">
            <?php if ($onPage): ?>
            <a class="source-choice" href="<?= e($onPageUrl) ?>" target="_blank" rel="noopener">
              <span class="source-icon"><?= icon('monitor', 20) ?></span><span><strong>Edit on the page</strong><small>Click any text, image, button or section on the live page and change it.</small></span><?= icon('external', 15) ?></a>
            <?php endif; ?>
            <button type="button" class="source-choice" data-code-toggle aria-expanded="false" aria-controls="page-code">
              <span class="source-icon"><?= icon('code', 20) ?></span><span><strong>Edit as code</strong><small>Change the page's HTML and CSS directly.</small></span><?= icon('chevron-down', 15) ?></button>
          </div>
          <div class="source-code" id="page-code" data-code-panel hidden>
            <textarea class="source-textarea" name="html_code" spellcheck="false" autocomplete="off" disabled aria-label="Page HTML"><?= e(\Slate\HtmlPages::toCode((array)\Slate\HtmlPages::data($post))) ?></textarea>
            <small class="help">The whole page: styles in <code>&lt;head&gt;</code>, content in <code>&lt;body&gt;</code>. Saved with <?= $canPublish && $p['status'] === 'publish' ? 'Update' : 'Save' ?>; the previous version is kept in Revisions.<?= Auth::can('unfiltered_html') ? '' : ' Scripts are removed for your role.' ?></small>
          </div>
        </div>
      </section>
      <script>(function(){var b=document.querySelector('[data-code-toggle]'),p=document.querySelector('[data-code-panel]'),t=p.querySelector('textarea');b.addEventListener('click',function(){var o=p.hidden;p.hidden=!o;b.setAttribute('aria-expanded',o);b.classList.toggle('is-open',o);if(o){t.disabled=false;var c=window.SlateCode&&SlateCode.attach(t);if(c)c.render();t.focus();t.setSelectionRange(0,0)}})})();</script>
      <?php elseif ($supports('editor')): ?>
      <div class="editor" data-editor data-main-editor>
        <textarea name="content" hidden><?= e($p['content']) ?></textarea>
      </div>
      <?php endif; ?>

      <?php foreach ($mainGroups as $g): ?>
      <section class="card">
        <div class="card-head"><h2><?= e($g['title']) ?></h2></div>
        <div class="card-pad field-grid">
          <?php foreach ($g['fields'] as $f): admin_field($f, $p['fields'][$f['name']] ?? null, 'fields[' . $f['name'] . ']'); endforeach; ?>
        </div>
      </section>
      <?php endforeach; ?>

      <?php if ($supports('excerpt')): ?>
      <section class="card">
        <div class="card-head"><h2>Excerpt</h2><?php if (\Slate\Ai::enabled()): ?><button type="button" class="btn btn-ghost btn-sm" data-ai-excerpt><?= icon('sparrow', 14) ?> Write with Goraiya</button><?php endif; ?></div>
        <div class="card-pad"><textarea class="input" name="excerpt" rows="3" placeholder="A short summary shown in listings and used as the default meta description."><?= e($p['excerpt']) ?></textarea></div>
      </section>
      <?php endif; ?>

      <?php if ($supports('seo')): ?>
        <?php $seo = $p['seo']; $kind = 'post'; $previewUrl = $permalink; $previewTitle = $post ? \Slate\Seo::postTitle($post) : site_name(); require __DIR__ . '/partials/seo-panel.php'; ?>
      <?php endif; ?>
    </div>

    <aside class="editor-side">
      <section class="card">
        <div class="card-head"><h2>Publish</h2></div>
        <div class="card-pad stack-sm">
          <div class="field">
            <label>Status</label>
            <select class="input" name="status_select" data-status-select>
              <?php foreach (['draft' => 'Draft', 'pending' => 'Pending review', 'publish' => 'Published', 'private' => 'Private'] as $k => $l):
                if (!$canPublish && in_array($k, ['publish', 'private'], true) && $p['status'] !== $k) continue; ?>
                <option value="<?= $k ?>"<?= $p['status'] === $k || ($p['status'] === 'scheduled' && $k === 'publish') ? ' selected' : '' ?>><?= $l ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Publish date</label>
            <input class="input" type="datetime-local" name="published_at" value="<?= e($pubLocal) ?>">
            <small class="help">Pick a future date to schedule.</small>
          </div>
          <div class="field">
            <label>Last reviewed</label>
            <input class="input" type="date" name="seo[reviewed_at]" value="<?= e((string)($p['seo']['reviewed_at'] ?? '')) ?>" max="<?= e(local_date(now(), 'Y-m-d')) ?>">
            <small class="help">When the content was last checked for accuracy. Templates show it with {{reviewed}}.</small>
          </div>
          <?php if ($authors && $supports('author')): ?>
          <div class="field">
            <label>Author</label>
            <select class="input" name="author_id">
              <?php foreach ($authors as $a): ?><option value="<?= (int)$a['id'] ?>"<?= (int)$p['author_id'] === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['display_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
          <?php if ($post): ?>
          <div class="meta-list">
            <div><span>Created</span><span><?= e(local_date($post['created_at'], 'M j, Y g:i a')) ?></span></div>
            <div><span>Updated</span><span data-updated><?= e(time_ago($post['updated_at'])) ?></span></div>
            <?php if ($revCount = \Slate\Revisions::count((int)$post['id'])): ?>
            <div><span>Revisions</span><span><a href="<?= e(admin_url("content/$slug/{$post['id']}/revisions")) ?>"><?= $revCount ?> · compare</a></span></div>
            <?php endif; ?>
          </div>
          <div class="side-links">
            <button type="submit" class="link" formaction="<?= e(admin_url("content/$slug/{$post['id']}/duplicate")) ?>"><?= icon('copy', 14) ?> Duplicate</button>
            <?php if ($post['status'] !== 'trash'): ?>
            <input type="hidden" name="ids[]" value="<?= (int)$post['id'] ?>">
            <button type="submit" class="link link-danger" formaction="<?= e(admin_url("content/$slug/bulk")) ?>" name="action" value="trash" data-confirm="Move to trash?" data-trash-id="<?= (int)$post['id'] ?>"><?= icon('trash', 14) ?> Move to trash</button>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      </section>

      <?php if ($post && !in_array($post['status'], ['publish', 'trash'], true) && !empty(\Slate\ContentModel::type($slug)['public'])): $plinks = \Slate\PreviewLinks::listFor((int)$post['id']); ?>
      <section class="card" id="preview-links" data-preview-links>
        <div class="card-head"><h2>Share preview</h2></div>
        <div class="card-pad stack-sm">
          <small class="help">A link anyone can open without signing in, to see this <?= e(strtolower((string)(\Slate\ContentModel::type($slug)['singular'] ?? 'item'))) ?> as visitors will. Never indexed by search engines.</small>
          <?php foreach ($plinks as $pl): ?>
          <div class="stack-sm" data-preview-link="<?= e($pl['id']) ?>">
            <div style="display:flex;gap:6px"><input class="input" value="<?= e($pl['url']) ?>" readonly aria-label="Preview link" onclick="this.select()"><button type="button" class="btn btn-sm" data-copy="<?= e($pl['url']) ?>"><?= icon('copy', 13) ?></button></div>
            <small class="muted">Expires <?= e(local_date(str_replace(['T', 'Z'], [' ', ''], $pl['expires_at']), 'M j, g:i a')) ?> ·
              <button type="submit" class="link link-danger" formaction="<?= e(admin_url("content/$slug/{$post['id']}/preview-links/revoke")) ?>" name="link_id" value="<?= e($pl['id']) ?>" formnovalidate>Revoke</button></small>
          </div>
          <?php endforeach; ?>
          <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
            <select class="input" name="preview_hours" aria-label="Valid for" style="width:auto"><?php foreach ([24 => '24 hours', 72 => '3 days', 168 => '7 days', 720 => '30 days'] as $h => $l): ?><option value="<?= $h ?>"><?= $l ?></option><?php endforeach; ?></select>
            <button type="submit" class="btn btn-sm" formaction="<?= e(admin_url("content/$slug/{$post['id']}/preview-links")) ?>" formnovalidate data-create-preview><?= icon('link', 13) ?> <?= $plinks ? 'New link' : 'Create link' ?></button>
          </div>
        </div>
      </section>
      <?php endif; ?>

      <?php /* Goraiya works inside the editor: the button in the header and the sparrow next to selected text. */ ?>

      <?php if ($post && \Slate\HtmlPages::active($post)): $dmode = \Slate\HtmlPages::design((array)\Slate\HtmlPages::data($post)); $src = (string)(\Slate\HtmlPages::data($post)['import']['url'] ?? ''); ?>
      <section class="card" data-page-design>
        <div class="card-head"><h2>Design</h2></div>
        <div class="card-pad stack-sm">
          <?php $dparts = \Slate\HtmlPages::parts((array)\Slate\HtmlPages::data($post)) ?: ['typography']; foreach (\Slate\HtmlPages::DESIGNS as $k => $label): ?>
          <label class="choice-card"><input type="radio" name="html_design" value="<?= e($k) ?>"<?= $dmode === $k ? ' checked' : '' ?>> <?= icon($k === 'keep' ? 'layers' : 'palette', 15) ?> <?= e($label) ?></label>
          <?php if ($k === 'partial'): ?>
          <div class="page-design-parts choice-list">
            <?php foreach (\Slate\HtmlPages::PARTS as $pk => [$plabel, $phelp]): ?>
            <label class="choice" title="<?= e($phelp) ?>"><input type="checkbox" name="html_parts[]" value="<?= e($pk) ?>"<?= in_array($pk, $dparts, true) ? ' checked' : '' ?>> <?= e($plabel) ?></label>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php endforeach; ?>
          <small class="help">"Keep the original design" uses the page's own CSS. "Use my site's styles for..." keeps it and applies your design system (Appearance &rsaquo; Styles) only to what you tick. "Completely" removes the page's CSS and uses your styles and global classes. Texts and images stay the same; switch back any time.</small>
          <?php if ($src !== ''): ?><small class="help"><?= icon('link', 12) ?> Imported from <a href="<?= e($src) ?>" target="_blank" rel="noopener noreferrer"><?= e($src) ?></a></small><?php endif; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php if ($supports('page_attributes') || $type['hierarchical'] || !empty($templates)): ?>
      <section class="card">
        <div class="card-head"><h2>Attributes</h2></div>
        <div class="card-pad stack-sm">
          <?php if ($type['hierarchical']): ?>
          <div class="field">
            <label>Parent</label>
            <select class="input" name="parent_id">
              <option value="">(no parent)</option>
              <?php foreach ($parents as $par): ?><option value="<?= (int)$par['id'] ?>"<?= (int)$p['parent_id'] === (int)$par['id'] ? ' selected' : '' ?>><?= e($par['title'] ?: '(no title)') ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label>Order</label><input class="input" type="number" name="menu_order" value="<?= (int)$p['menu_order'] ?>"></div>
          <?php endif; ?>
          <?php if (!empty($templates)): ?>
          <div class="field">
            <label>Template</label>
            <select class="input" name="template">
              <option value="">Default</option>
              <?php foreach ($templates as $k => $l): ?><option value="<?= e($k) ?>"<?= $p['template'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php foreach (ContentModel::taxonomiesFor($slug) as $tx => $tdef): $selected = array_column($postTerms[$tx] ?? [], 'id'); ?>
      <section class="card">
        <div class="card-head"><h2><?= e($tdef['plural']) ?></h2><?php if (Auth::can('manage_terms')): ?><a class="btn btn-ghost btn-sm" href="<?= e(admin_url("terms/$tx")) ?>" target="_blank">Manage</a><?php endif; ?></div>
        <div class="card-pad">
          <?php if ($tdef['hierarchical']): ?>
            <?php $tree = Terms::tree($tx); ?>
            <input type="hidden" name="terms[<?= e($tx) ?>][]" value="">
            <?php if (count($tree) > 8): ?>
            <label class="term-find"><?= icon('search', 14) ?><input class="input input-sm" type="search" placeholder="Find <?= e(strtolower($tdef['plural'])) ?>" data-term-find aria-label="Find <?= e(strtolower($tdef['plural'])) ?>"></label>
            <?php endif; ?>
            <div class="term-checklist" data-term-list>
              <?php foreach ($tree as $t): ?>
                <label class="choice" data-term-id="<?= (int)$t['id'] ?>" data-depth="<?= (int)($t['depth'] ?? 0) ?>" style="padding-left:<?= (int)$t['depth'] * 18 ?>px"><input type="checkbox" name="terms[<?= e($tx) ?>][]" value="<?= (int)$t['id'] ?>"<?= in_array($t['id'], $selected, true) ? ' checked' : '' ?>> <?= e($t['name']) ?></label>
              <?php endforeach; ?>
              <p class="muted small term-none" hidden data-term-none>Nothing matches.</p>
            </div>
            <details class="add-term" data-add-term="<?= e($tx) ?>">
              <summary><?= icon('plus', 14) ?> Add new <?= e(strtolower($tdef['singular'])) ?></summary>
              <div class="add-term-form">
                <input class="input input-sm" placeholder="Name" data-new-term aria-label="Name of the new <?= e(strtolower($tdef['singular'])) ?>">
                <select class="input input-sm" data-new-term-parent aria-label="Parent">
                  <option value="0">No parent (top level)</option>
                  <?php foreach ($tree as $t): ?><option value="<?= (int)$t['id'] ?>"><?= str_repeat('- ', (int)($t['depth'] ?? 0)) . e($t['name']) ?></option><?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-sm" data-new-term-add>Add</button>
              </div>
            </details>
          <?php else: ?>
            <div class="tag-input" data-tags>
              <input type="hidden" name="terms[<?= e($tx) ?>]" value="<?= e(implode(',', array_column($postTerms[$tx] ?? [], 'name'))) ?>">
              <div class="chips" data-chips></div>
              <input class="input input-sm" placeholder="Add <?= e(strtolower($tdef['plural'])) ?>, separated by commas" data-tag-entry data-taxonomy="<?= e($tx) ?>" autocomplete="off">
              <div class="suggest" data-suggest hidden></div>
            </div>
          <?php endif; ?>
        </div>
      </section>
      <?php endforeach; ?>

      <?php if ($supports('featured_image')): ?>
      <section class="card">
        <div class="card-head"><h2>Featured image</h2></div>
        <div class="card-pad">
          <div class="media-field media-field-lg" data-media-field data-kind="image">
            <input type="hidden" name="featured_media_id" value="<?= e($featured['id'] ?? '') ?>">
            <div class="media-field-preview"><?php if ($featured): ?><figure data-id="<?= (int)$featured['id'] ?>"><img src="<?= e(Media::url($featured)) ?>" alt=""></figure><?php endif; ?></div>
            <div class="media-field-actions">
              <button type="button" class="btn btn-sm" data-media-choose><?= icon('image', 15) ?> <?= $featured ? 'Replace' : 'Set featured image' ?></button>
              <button type="button" class="btn btn-sm btn-ghost" data-media-remove<?= $featured ? '' : ' hidden' ?>>Remove</button>
            </div>
          </div>
        </div>
      </section>
      <?php endif; ?>

      <?php foreach ($sideGroups as $g): ?>
      <section class="card">
        <div class="card-head"><h2><?= e($g['title']) ?></h2></div>
        <div class="card-pad field-grid">
          <?php foreach ($g['fields'] as $f): admin_field($f, $p['fields'][$f['name']] ?? null, 'fields[' . $f['name'] . ']'); endforeach; ?>
        </div>
      </section>
      <?php endforeach; ?>
    </aside>
  </div>
</form>
<?php $scripts = $designed ? ['editor.js', 'code-editor.js'] : ['editor.js']; ?>
