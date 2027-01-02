<?php
/** Appearance › Fonts: self-hosted families (WOFF2 / WOFF) and which role each plays. */
use Slate\DesignSystem;
use Slate\Fonts;

$fams = Fonts::all();
$ds = DesignSystem::get();
$roles = ['heading' => $ds['fonts']['heading'], 'body' => $ds['fonts']['body'], 'accent' => $ds['fonts']['accent'] ?? ''];
$act = static fn(string $p): string => e(admin_url('design/fonts/' . $p));
?>
<div class="card-pad stack" data-fonts>
  <?php if ($fams): ?>
  <style id="slate-fonts-preview"><?= Fonts::faceCss() ?></style>
  <?php foreach ($fams as $name => $f): $used = array_keys($roles, $name, true); ?>
  <section class="card" data-font-family="<?= e($name) ?>">
    <div class="card-head row-between"><h2 style="font-family:<?= e(Fonts::stack($name)) ?>;font-size:22px"><?= e($name) ?></h2>
      <span><?php foreach ($used as $r): ?><span class="pill pill-success"><?= e(ucfirst($r)) ?></span> <?php endforeach; ?></span></div>
    <div class="card-pad stack-sm">
      <p style="font-family:<?= e(Fonts::stack($name)) ?>;font-size:18px;margin:0">The quick brown fox jumps over the lazy dog 0123456789</p>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Weight</th><th>Style</th><th>File</th><th>Load early</th><th></th></tr></thead>
        <tbody><?php foreach ($f['faces'] as $face): ?>
          <tr><td><?= e($face['weight']) ?><?= str_contains($face['weight'], ' ') ? ' <span class="pill pill-soft">variable</span>' : '' ?></td><td><?= e($face['style']) ?></td>
            <td class="muted"><?= e(basename(\Slate\Media::url((int)$face['media_id']))) ?> (<?= e($face['format']) ?>)</td>
            <td><?php $on = !empty($face['preload']); ?><button class="btn btn-sm<?= $on ? ' btn-primary' : ' btn-ghost' ?>" type="submit" formaction="<?= $act('preload') ?>" formnovalidate name="font_preload" value="<?= e($name . '|' . $face['weight'] . '|' . $face['style'] . '|' . ($on ? '0' : '1')) ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>" title="Fetch this file with the page, so text set in it does not jump when it arrives"><?= $on ? 'On' : 'Off' ?></button></td>
            <td><button class="link link-danger" type="submit" formaction="<?= $act('remove') ?>" formnovalidate name="font_face" value="<?= e($name . '|' . $face['weight'] . '|' . $face['style']) ?>" data-confirm="Remove this file from <?= e($name) ?>?">Remove</button></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php foreach (['heading' => 'Use for headings', 'body' => 'Use for body text', 'accent' => 'Use as accent'] as $r => $label): if ($roles[$r] === $name) continue; ?>
          <button class="btn btn-sm" type="submit" formaction="<?= $act('use') ?>" formnovalidate name="font_use" value="<?= e($r . '|' . $name) ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
        <button class="btn btn-sm btn-ghost btn-danger" type="submit" formaction="<?= $act('remove') ?>" formnovalidate name="font_family" value="<?= e($name) ?>" data-confirm="Remove the family <?= e($name) ?>? Its files stay in the media library.">Remove family</button>
      </div>
    </div>
  </section>
  <?php endforeach; ?>
  <?php else: ?>
  <p class="muted">No self-hosted fonts yet. Google Fonts and system fonts are chosen under Styles.</p>
  <?php endif; ?>

  <section class="card">
    <div class="card-head"><h2>Add a font file</h2></div>
    <div class="card-pad stack-sm">
      <label class="small-label" for="font_name">Family</label>
      <input class="input" id="font_name" name="font_name" list="font-names" maxlength="60" placeholder="e.g. Syne">
      <datalist id="font-names"><?php foreach (array_keys($fams) as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px">
        <div><label class="small-label" for="font_weight">Weight</label><input class="input" id="font_weight" name="font_weight" value="400" placeholder="400 or 100 900" pattern="[0-9]{1,4}( [0-9]{1,4})?"></div>
        <div><label class="small-label" for="font_style">Style</label><select class="input" id="font_style" name="font_style"><option value="normal">Normal</option><option value="italic">Italic</option></select></div>
        <div><label class="small-label" for="font_fallback">Fallback</label><select class="input" id="font_fallback" name="font_fallback"><?php foreach (array_keys(Fonts::FALLBACKS) as $fb): ?><option><?= e($fb) ?></option><?php endforeach; ?></select></div>
      </div>
      <label class="small-label" for="font_file">WOFF2 or WOFF file</label>
      <input class="input" type="file" id="font_file" name="font_file" accept=".woff2,.woff,font/woff2,font/woff">
      <p class="help">For a variable font, enter its weight range, e.g. 100 900. Upload one file per weight and style otherwise.
        The main upright file of the heading and body fonts loads early by itself; switch on "Load early" for other files used near the top of pages (an italic word in a heading), so the text does not jump when they arrive.</p>
      <div><button class="btn btn-primary" type="submit" formaction="<?= $act('add') ?>" formenctype="multipart/form-data" formnovalidate><?= icon('upload', 15) ?> Add to family</button></div>
    </div>
  </section>
</div>
