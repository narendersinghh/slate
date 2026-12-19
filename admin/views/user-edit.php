<?php
use Slate\Auth;
use Slate\Roles;
use Slate\Totp;

$profile = $profile ?? false;
$u = $user ?? ['id' => 0, 'username' => '', 'email' => '', 'display_name' => '', 'role' => (string)\Slate\Options::get('default_role', 'subscriber'), 'status' => 'active', 'meta' => '{}', 'totp_secret' => null];
$meta = json_decode((string)$u['meta'], true) ?: [];
$authorPages = \Slate\DB::all("SELECT id, title, type FROM {{posts}} WHERE status = 'publish' AND type = 'page' ORDER BY title LIMIT 500");
if (!empty($meta['author_page']) && !in_array((int)$meta['author_page'], array_map('intval', array_column($authorPages, 'id')), true)
    && ($ap = \Slate\Posts::find((int)$meta['author_page']))) {
    $authorPages[] = ['id' => $ap['id'], 'title' => $ap['title'], 'type' => $ap['type']];
}
$isSelf = (int)$u['id'] === Auth::id();
?>
<div class="page-head">
  <div><h1><?= e($title) ?></h1><?php if ($user): ?><p class="muted">@<?= e($u['username']) ?> · member since <?= e(local_date($u['created_at'])) ?></p><?php endif; ?></div>
  <?php if (!$profile): ?><div class="page-actions"><a class="btn" href="<?= e(admin_url('users')) ?>"><?= icon('arrow-left', 15) ?> All users</a></div><?php endif; ?>
</div>

<?php if ($profile): ?>
<div class="profile-layout">
  <div class="profile-col">
  <form class="card" method="post" action="<?= e($profile ? admin_url('profile') : admin_url('users/save')) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
    <div class="card-head"><h2>Account</h2></div>
    <div class="card-pad grid-form">
      <div class="field"><label>Username</label><input class="input" name="username" value="<?= e($u['username']) ?>" <?= $user ? 'disabled' : 'required' ?> autocomplete="off"></div>
      <div class="field"><label>Email</label><input class="input" type="email" name="email" value="<?= e($u['email']) ?>" required></div>
      <div class="field"><label>Display name</label><input class="input" name="display_name" value="<?= e($u['display_name']) ?>"></div>
      <div class="field"><label>Website</label><input class="input" type="url" name="website" value="<?= e($meta['website'] ?? '') ?>"></div>
      <?php if (!$profile): ?>
      <div class="field"><label>Role</label>
        <select class="input" name="role"<?= $isSelf ? ' disabled' : '' ?>>
          <?php foreach (Roles::all() as $k => $r): ?><option value="<?= e($k) ?>"<?= $u['role'] === $k ? ' selected' : '' ?>><?= e($r['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Status</label>
        <select class="input" name="status"<?= $isSelf ? ' disabled' : '' ?>>
          <option value="active"<?= $u['status'] === 'active' ? ' selected' : '' ?>>Active</option>
          <option value="suspended"<?= $u['status'] === 'suspended' ? ' selected' : '' ?>>Suspended</option>
        </select></div>
      <?php endif; ?>
      <div class="field span-2"><label>Bio</label><textarea class="input" name="bio" rows="3"><?= e($meta['bio'] ?? '') ?></textarea>
        <small class="help">A short description for author boxes ({{author.bio}}) and author schema.</small></div>
      <?php include __DIR__ . '/partials/author-fields.php'; ?>
    </div>
    <div class="card-head"><h2><?= $user ? 'Change password' : 'Password' ?></h2></div>
    <div class="card-pad grid-form">
      <?php if ($profile): ?><div class="field"><label>Current password</label><input class="input" type="password" name="current_password" autocomplete="current-password"></div><?php endif; ?>
      <div class="field">
        <label><?= $user ? 'New password' : 'Password' ?></label>
        <span class="input-group"><input class="input" type="password" name="password" autocomplete="new-password" <?= $user ? '' : 'required' ?> data-password>
        <button class="btn btn-ghost" type="button" data-generate-password>Generate</button></span>
        <div class="strength" data-strength><i></i></div>
        <small class="help">At least <?= (int)\Slate\Options::get('security_min_password', 10) ?> characters.<?= $user ? ' Leave empty to keep the current password.' : '' ?></small>
      </div>
    </div>
    <div class="card-foot">
      <button class="btn btn-primary" type="submit"><?= $user ? 'Save changes' : 'Create user' ?></button>
      <?php if ($user && !$profile && !$isSelf): ?>
        <button class="btn btn-ghost btn-danger" type="submit" formaction="<?= e(admin_url('users/' . $u['id'] . '/delete')) ?>" data-confirm="Delete this user? Their content will be reassigned to you.">Delete user</button>
      <?php endif; ?>
    </div>
  </form>
  <?php if (\Slate\Api::enabled() || \Slate\Mcp::enabled() || \Slate\Api::keys((int)$u['id'])): $keys = \Slate\Api::keys((int)$u['id']); $newKey = \Slate\Session::takeValue('new_api_key'); ?>
  <section class="card" id="api-keys">
    <div class="card-head"><h2><?= icon('link', 16) ?> API keys</h2></div>
    <div class="card-pad stack">
      <?php if (!\Slate\Api::enabled() && !\Slate\Mcp::enabled()): ?><div class="alert"><?= icon('info', 16) ?> The REST API and the AI agents (MCP) server are switched off (Settings › Integrations › REST API, or AI › Connect AI apps). Existing keys do nothing until one is on.</div><?php endif; ?>
      <?php if ($newKey): ?>
        <div class="alert alert-success stack-sm"><strong><?= icon('check', 16) ?> Copy your new key now, it will not be shown again.</strong>
          <code class="secret" style="user-select:all;word-break:break-all"><?= e($newKey) ?></code></div>
      <?php endif; ?>
      <p class="muted">Keys let apps and scripts use the site as you, with your permissions (<code>Authorization: Bearer &lt;key&gt;</code>). To connect Claude, ChatGPT or another AI app use <a href="<?= e(\Slate\Settings::url('ai', 'connect')) ?>">AI › Connect AI apps</a>.</p>
      <?php if ($keys): ?>
      <ul class="list list-compact key-list">
        <?php foreach ($keys as $k): ?>
          <li><span class="list-main"><span><strong><?= e($k['name']) ?></strong>
            <small><code>slt_<?= e($k['prefix']) ?>_…</code> · <?= $k['scope'] === 'write' ? 'Read &amp; write' : 'Read only' ?> · created <?= e(time_ago($k['created_at'])) ?> · <?= $k['last_used'] ? 'used ' . e(time_ago($k['last_used'])) : 'never used' ?></small></span></span>
            <form method="post" action="<?= e(admin_url('profile/api-keys/' . (int)$k['id'] . '/revoke')) ?>"><?= csrf_field() ?>
              <button class="btn btn-sm btn-danger" data-confirm="Revoke “<?= e($k['name']) ?>”? Apps using it stop working immediately.">Revoke</button></form></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <form method="post" action="<?= e(admin_url('profile/api-keys')) ?>" class="key-form">
        <?= csrf_field() ?>
        <input class="input" name="name" placeholder="What is it for? e.g. Mobile app" maxlength="100" required>
        <select class="input" name="scope"><option value="read">Read only</option><option value="write">Read &amp; write</option></select>
        <button class="btn btn-primary" type="submit">Create key</button>
      </form>
    </div>
  </section>
  <?php endif; ?>
  </div>
  <aside class="profile-col">
  <section class="card" id="2fa">
    <div class="card-head"><h2><?= icon('lock', 16) ?> Two-factor authentication</h2></div>
    <div class="card-pad stack">
      <?php if (!empty($u['totp_secret'])): ?>
        <div class="alert alert-success"><?= icon('check', 16) ?> 2FA is active on your account.</div>
        <form method="post" action="<?= e(admin_url('profile/2fa')) ?>" class="stack-sm">
          <?= csrf_field() ?><input type="hidden" name="disable" value="1">
          <label class="field"><span>Confirm your password to disable</span><input class="input" type="password" name="password" required></label>
          <button class="btn btn-danger" type="submit">Disable 2FA</button>
        </form>
      <?php else: $secret = $_SESSION['totp_setup']; $uri = Totp::uri($secret, $u['email'], site_name()); ?>
        <p>Protect your account with an authenticator app (Google Authenticator, 1Password, Authy…).</p>
        <div class="qr-box">
          <div class="qr-icon"><?= icon('lock', 28) ?></div>
          <div class="stack-sm">
            <small class="muted">Add a new account in your authenticator app and enter this setup key (time-based):</small>
            <code class="secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code>
            <a class="btn btn-sm" href="<?= e($uri) ?>">Open in authenticator app</a>
          </div>
        </div>
        <form method="post" action="<?= e(admin_url('profile/2fa')) ?>" class="inline-form">
          <?= csrf_field() ?>
          <input class="input otp" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="123 456" required maxlength="7">
          <button class="btn btn-primary" type="submit">Verify & enable</button>
        </form>
      <?php endif; ?>
    </div>
  </section>

  <section class="card" id="passkeys">
    <div class="card-head"><h2><?= icon('lock', 16) ?> Passkeys</h2></div>
    <div class="card-pad stack">
      <p class="muted">Sign in with your fingerprint, face or device PIN instead of a password, phishing-proof, and it counts as two-factor authentication.
        Passkeys are tied to this address (<code><?= e(\Slate\Passkeys::rpId()) ?></code>).</p>
      <?php $pks = \Slate\Passkeys::forUser((int)$u['id']); if ($pks): ?>
      <ul class="list list-compact">
        <?php foreach ($pks as $pk): ?>
          <li><span class="list-main"><span><strong><?= e($pk['name']) ?></strong>
            <small>added <?= e(time_ago($pk['created_at'])) ?> · <?= $pk['last_used'] ? 'used ' . e(time_ago($pk['last_used'])) : 'not used yet' ?></small></span></span>
            <form method="post" action="<?= e(admin_url('profile/passkeys/' . (int)$pk['id'] . '/remove')) ?>"><?= csrf_field() ?>
              <button class="btn btn-sm btn-danger" data-confirm="Remove “<?= e($pk['name']) ?>”? You will no longer be able to sign in with it.">Remove</button></form></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <div class="inline-form">
        <input class="input" data-passkey-name placeholder="Name, e.g. MacBook Touch ID" maxlength="100">
        <button class="btn btn-primary" type="button" data-passkey-add data-options="<?= e(admin_url('profile/passkeys/options')) ?>"
          data-submit="<?= e(admin_url('profile/passkeys')) ?>" data-csrf="<?= e(\Slate\Csrf::token()) ?>">Add a passkey</button>
      </div>
      <div class="alert" data-passkey-add-msg hidden role="alert"></div>
      <script src="<?= e(asset_url('admin/assets/passkeys.js')) ?>" defer></script>
    </div>
  </section>
  </aside>
</div>
<?php else: ?>
<div class="user-edit-single">
  <form class="card" method="post" action="<?= e($profile ? admin_url('profile') : admin_url('users/save')) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
    <div class="card-head"><h2>Account</h2></div>
    <div class="card-pad grid-form">
      <div class="field"><label>Username</label><input class="input" name="username" value="<?= e($u['username']) ?>" <?= $user ? 'disabled' : 'required' ?> autocomplete="off"></div>
      <div class="field"><label>Email</label><input class="input" type="email" name="email" value="<?= e($u['email']) ?>" required></div>
      <div class="field"><label>Display name</label><input class="input" name="display_name" value="<?= e($u['display_name']) ?>"></div>
      <div class="field"><label>Website</label><input class="input" type="url" name="website" value="<?= e($meta['website'] ?? '') ?>"></div>
      <?php if (!$profile): ?>
      <div class="field"><label>Role</label>
        <select class="input" name="role"<?= $isSelf ? ' disabled' : '' ?>>
          <?php foreach (Roles::all() as $k => $r): ?><option value="<?= e($k) ?>"<?= $u['role'] === $k ? ' selected' : '' ?>><?= e($r['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label>Status</label>
        <select class="input" name="status"<?= $isSelf ? ' disabled' : '' ?>>
          <option value="active"<?= $u['status'] === 'active' ? ' selected' : '' ?>>Active</option>
          <option value="suspended"<?= $u['status'] === 'suspended' ? ' selected' : '' ?>>Suspended</option>
        </select></div>
      <?php endif; ?>
      <div class="field span-2"><label>Bio</label><textarea class="input" name="bio" rows="3"><?= e($meta['bio'] ?? '') ?></textarea>
        <small class="help">A short description for author boxes ({{author.bio}}) and author schema.</small></div>
      <?php include __DIR__ . '/partials/author-fields.php'; ?>
    </div>
    <div class="card-head"><h2><?= $user ? 'Change password' : 'Password' ?></h2></div>
    <div class="card-pad grid-form">
      <?php if ($profile): ?><div class="field"><label>Current password</label><input class="input" type="password" name="current_password" autocomplete="current-password"></div><?php endif; ?>
      <div class="field">
        <label><?= $user ? 'New password' : 'Password' ?></label>
        <span class="input-group"><input class="input" type="password" name="password" autocomplete="new-password" <?= $user ? '' : 'required' ?> data-password>
        <button class="btn btn-ghost" type="button" data-generate-password>Generate</button></span>
        <div class="strength" data-strength><i></i></div>
        <small class="help">At least <?= (int)\Slate\Options::get('security_min_password', 10) ?> characters.<?= $user ? ' Leave empty to keep the current password.' : '' ?></small>
      </div>
    </div>
    <div class="card-foot">
      <button class="btn btn-primary" type="submit"><?= $user ? 'Save changes' : 'Create user' ?></button>
      <?php if ($user && !$profile && !$isSelf): ?>
        <button class="btn btn-ghost btn-danger" type="submit" formaction="<?= e(admin_url('users/' . $u['id'] . '/delete')) ?>" data-confirm="Delete this user? Their content will be reassigned to you.">Delete user</button>
      <?php endif; ?>
    </div>
  </form>
</div>
<?php endif; ?>
