<?php use Slate\Roles; ?>
<?= \Slate\AdminUi::header('Users', 'Your team and registered members: who can sign in, and what each of them can do.', 'users', ['Add user' => [admin_url('users/new'), 'primary', 'plus']]) ?>

<?= $table->render($rows, $total) ?>

<details class="card disclosure" id="roles">
  <summary class="card-head"><h2>Roles & capabilities</h2><span class="muted small">What each role can do</span></summary>
  <div class="table-wrap"><table class="table table-compact caps-table">
    <thead><tr><th>Capability</th><?php foreach (Roles::all() as $r): ?><th class="center"><?= e($r['label']) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach (Roles::CAPS as $cap => $label): ?>
      <tr><td><?= e($label) ?></td><?php foreach (Roles::all() as $key => $r): ?><td class="center"><?= in_array($cap, $r['caps'], true) ? '<span class="cap-yes">' . icon('check', 14) . '</span>' : '<span class="muted">-</span>' ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</details>
