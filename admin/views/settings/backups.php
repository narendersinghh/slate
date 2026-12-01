<?php
/** Settings › System › Backups: back up, restore (database, files or both), download, move a site between Slate installs. */
use Slate\Backup;
$sets = Backup::sets();
$links = [];
foreach (Backup::links() as $l) {
    $links[$l['name']][] = $l;
}
\Slate\Options::lazy('backup_last');
$last = (int)\Slate\Options::get('backup_last', 0);
$disk = @disk_free_space(SLATE_CONTENT);
$act = static fn(string $path): string => e(admin_url('system/backups/' . $path));
?>
<div class="card-pad stack bk">
  <div class="row-between">
    <div><strong class="small-label">Back up now</strong>
      <p class="muted small">Last backup: <?= $last ? e(time_ago(gmdate('Y-m-d H:i:s', $last))) : 'never' ?><?= $disk ? ' · ' . e(format_bytes($disk)) . ' free on disk' : '' ?></p></div>
    <div class="bk-actions">
      <input class="input input-sm" name="backup_note" maxlength="140" placeholder="Label (optional)" aria-label="Backup label">
      <button class="btn" type="submit" formaction="<?= $act('create') ?>" formnovalidate data-busy-btn="Backing up…"><?= icon('database', 15) ?> Database</button>
      <button class="btn" type="submit" formaction="<?= $act('create?files=1') ?>" formnovalidate data-busy-btn="Backing up…"
        data-confirm="Back up the database and all files (uploads, modules, themes)? This can take a few minutes on large sites."><?= icon('box', 15) ?> Database + files</button>
      <button class="btn" type="submit" formaction="<?= $act('create?package=1') ?>" formnovalidate data-busy-btn="Packing…"
        title="One file with the whole site, to restore here or move the site to another Slate install"><?= icon('upload', 15) ?> Migration package</button>
    </div>
  </div>

  <?php if ($sets): ?>
  <ul class="list bk-list">
    <?php foreach ($sets as $s):
        $has = array_filter(['database' => $s['database'], 'files' => $s['files'], 'package' => $s['package']]);
        $canDb = $s['database'] || $s['package'];
        $canFiles = $s['files'] || $s['package'];
        $when = Backup::label($s['stamp']); ?>
    <li id="backup-<?= e($s['stamp']) ?>">
      <div class="bk-row">
        <span class="list-main"><?= icon($s['package'] ? 'upload' : ($s['files'] ? 'box' : 'database'), 16) ?><span>
          <strong><?= e($when) ?><?= $s['note'] !== '' ? ' · ' . e($s['note']) : '' ?></strong>
          <small><?php foreach (array_keys($has) as $k): ?><span class="pill pill-soft"><?= ['database' => 'Database', 'files' => 'Files', 'package' => 'Migration package'][$k] ?></span> <?php endforeach; ?>
            <?= e(format_bytes($s['size'])) ?> · <?= e(time_ago(gmdate('Y-m-d H:i:s', $s['time']))) ?></small></span></span>
        <span class="bk-actions">
          <span class="dropdown"><button type="button" class="btn btn-sm" data-dropdown><?= icon('refresh', 14) ?> Restore</button>
            <span class="dropdown-menu dropdown-right">
              <?php if ($canDb): ?><button type="submit" name="backup" value="<?= e($s['stamp']) ?>" formaction="<?= $act('restore?mode=database') ?>" formnovalidate
                data-confirm="Replace the whole database (content, settings, users) with the backup of <?= e($when) ?>? A safety backup is made first. You will be signed out."><?= icon('database', 15) ?> Database only</button><?php endif; ?>
              <?php if ($canFiles): ?><button type="submit" name="backup" value="<?= e($s['stamp']) ?>" formaction="<?= $act('restore?mode=files') ?>" formnovalidate
                data-confirm="Put back the files (uploads, modules, themes) of <?= e($when) ?>? Files added since are removed. A safety backup is made first."><?= icon('box', 15) ?> Files only</button><?php endif; ?>
              <?php if ($canDb && $canFiles): ?><button type="submit" name="backup" value="<?= e($s['stamp']) ?>" formaction="<?= $act('restore?mode=all') ?>" formnovalidate
                data-confirm="Restore the complete site (database and files) of <?= e($when) ?>? A safety backup is made first. You will be signed out."><?= icon('refresh', 15) ?> Database + files</button><?php endif; ?>
            </span></span>
          <span class="dropdown"><button type="button" class="btn btn-sm btn-ghost" data-dropdown aria-label="Download"><?= icon('download', 14) ?></button>
            <span class="dropdown-menu dropdown-right">
              <?php foreach ($has as $k => $name): ?><a href="<?= e(admin_url('system/backups/download/' . $name)) ?>"><?= icon('download', 15) ?> <?= e($name) ?></a><?php endforeach; ?>
            </span></span>
          <?php if ($s['package']): ?>
            <button class="btn btn-sm btn-ghost" type="submit" name="backup" value="<?= e($s['package']) ?>" formaction="<?= $act('link') ?>" formnovalidate
              title="A secret link, valid for 24 hours, that another Slate site can download this package from"><?= icon('link', 14) ?> Transfer link</button>
          <?php endif; ?>
          <button class="btn btn-sm btn-ghost btn-danger" type="submit" name="backup" value="<?= e($s['stamp']) ?>" formaction="<?= $act('delete') ?>" formnovalidate
            data-confirm="Delete the backup of <?= e($when) ?> permanently?" aria-label="Delete"><?= icon('trash', 14) ?></button>
        </span>
      </div>
      <?php foreach ($s['package'] ? ($links[$s['package']] ?? []) : [] as $l): ?>
        <div class="bk-link"><?= icon('link', 14) ?><input class="input input-sm code" readonly value="<?= e($l['url']) ?>" onclick="this.select()" aria-label="Transfer link">
          <small class="muted">expires <?= e(gmdate('j M, H:i', (int)$l['expires'])) ?> UTC</small>
          <button class="btn btn-sm btn-ghost" type="submit" name="backup" value="<?= e($s['package']) ?>" formaction="<?= $act('link?revoke=1') ?>" formnovalidate>Revoke</button></div>
      <?php endforeach; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php else: ?><p class="muted small">No backups yet.</p><?php endif; ?>

  <div class="bk-grid">
    <div class="bk-box">
      <strong class="small-label"><?= icon('upload', 15) ?> Upload a backup</strong>
      <p class="muted small">A migration package (<code>…-full.zip</code>), database (<code>…-db.sql.gz</code>) or files backup (<code>…-files.zip</code>) from this or another Slate site.
        Up to <?= e(ini_get('upload_max_filesize') ?: '?') ?> on this server; larger files: use a transfer link, or copy them to <code>content/backups/</code> by FTP.</p>
      <input class="input" type="file" name="backup_file" accept=".zip,.gz,application/zip,application/gzip">
      <div><button class="btn" type="submit" formaction="<?= $act('upload') ?>" formenctype="multipart/form-data" formnovalidate data-busy-btn="Uploading…">Upload</button></div>
    </div>
    <div class="bk-box">
      <strong class="small-label"><?= icon('download', 15) ?> Move a site here</strong>
      <p class="muted small">On the old Slate site: <em>Migration package</em>, then <em>Transfer link</em>. Paste the link here; this server downloads the package directly.
        Then use <em>Restore → Database + files</em> on it. Links are rewritten to this site's address automatically.</p>
      <input class="input" type="url" name="backup_url" placeholder="https://old-site.com/slate-transfer/…" aria-label="Transfer link or package URL">
      <div><button class="btn" type="submit" formaction="<?= $act('fetch') ?>" formnovalidate data-busy-btn="Downloading…">Download package</button></div>
    </div>
  </div>

  <p class="muted small">Backups are stored in <code>content/backups/</code> (never reachable from the web). Download them regularly and keep a copy somewhere else.
    Files backups contain <code>config.php</code> and migration packages contain the site's encryption key, so store them safely.
    Every restore first makes a safety backup of the current site, so it can be undone from this list.
    Over SSH: <code>php bin/slate backup:restore &lt;set&gt; [--files|--all]</code>, <code>php bin/slate backup:import &lt;file|url&gt;</code>.</p>
</div>
<script>document.addEventListener('click',function(e){var b=e.target.closest('[data-busy-btn]');if(!b)return;setTimeout(function(){if(!e.defaultPrevented){b.disabled=true;b.textContent=b.dataset.busyBtn}},0)});</script>
