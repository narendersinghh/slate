<?php
/** Author profile fields (Users › edit and Profile): job title, photo, author page, profile links. Expects $meta and $authorPages. */
use Slate\Media;

$avatar = !empty($meta['avatar']) ? Media::find((int)$meta['avatar']) : null;
?>
      <div class="field"><label>Job title</label><input class="input" name="job_title" maxlength="120" value="<?= e($meta['job_title'] ?? '') ?>" placeholder="e.g. Editor, Leadership coach">
        <small class="help">Shown with {{author.job_title}}.</small></div>
      <div class="field"><label>Author page</label>
        <select class="input" name="author_page">
          <option value="">None (link to the website)</option>
          <?php foreach ($authorPages as $ap): ?><option value="<?= (int)$ap['id'] ?>"<?= (int)($meta['author_page'] ?? 0) === (int)$ap['id'] ? ' selected' : '' ?>><?= e($ap['title']) ?></option><?php endforeach; ?>
        </select>
        <small class="help">A page about this author, e.g. "About the author". It becomes the author's link ({{author.url}}).</small></div>
      <div class="field"><label>Photo</label>
        <div class="media-field" data-media-field data-kind="image">
          <input type="hidden" name="avatar" value="<?= e((string)($avatar['id'] ?? '')) ?>">
          <div class="media-field-preview"><?php if ($avatar): ?><figure data-id="<?= (int)$avatar['id'] ?>"><img src="<?= e(Media::url($avatar, 'thumb')) ?>" alt=""></figure><?php endif; ?></div>
          <div class="media-field-actions"><button type="button" class="btn btn-sm" data-media-choose>Choose image</button><button type="button" class="btn btn-sm btn-ghost" data-media-remove<?= $avatar ? '' : ' hidden' ?>>Remove</button></div>
        </div>
        <small class="help">A square photo for author boxes ({{author.image}}).</small></div>
      <div class="field"><label>Profile links</label><textarea class="input" name="same_as" rows="3" placeholder="https://www.linkedin.com/in/…"><?= e(implode("\n", (array)($meta['same_as'] ?? []))) ?></textarea>
        <small class="help">One address per line (LinkedIn, X, a publication…). Used as sameAs in the author schema.</small></div>
