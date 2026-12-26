<?php
use Slate\Icons;
use Slate\Options;

$pageTitle = 'Sign in ‹ ' . Options::get('site_title');
$quote = 'Content that’s <em>fast</em>, findable &amp; beautifully simple.';
require __DIR__ . '/partials/auth-head.php';
?>
  <div class="auth-card">
    <div class="auth-brand">
      <?= Icons::logo(48) ?>
      <span class="eyebrow"><?= e(Options::get('site_title')) ?></span>
      <h1><?= $step === '2fa' ? 'One more <em>step</em>' : 'Welcome <em>back</em>' ?></h1>
      <p class="muted"><?= $step === '2fa' ? 'Enter the 6-digit code from your authenticator app.' : 'Sign in to manage your website.' ?></p>
    </div>
    <?php if (!empty($error)): ?><div class="alert alert-error" role="alert"><?= icon('alert', 16) ?> <?= e($error) ?></div><?php endif; ?>
    <?php if (\Slate\Session::exists()) { \Slate\Session::start(); foreach (\Slate\Session::takeFlash() as $f): ?><div class="alert alert-<?= $f['type'] === 'error' ? 'error' : 'success' ?>" role="status"><?= icon($f['type'] === 'error' ? 'alert' : 'check', 16) ?> <?= e($f['message']) ?></div><?php endforeach; } ?>
    <?php if (isset($_GET['reset']) && empty($error)): ?><div class="alert alert-success" role="status"><?= icon('check', 16) ?> Password changed. Sign in with your new password.</div><?php endif; ?>
    <form method="post" action="<?= e(admin_url('login')) ?>" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="<?= e($_GET['redirect'] ?? $_POST['redirect'] ?? '') ?>">
      <?php if ($step === '2fa'): ?>
        <label class="field"><span>Authentication code</span>
          <input class="input input-lg otp" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus>
        </label>
      <?php else: ?>
        <label class="field"><span>Username or email</span>
          <input class="input input-lg" name="login" value="<?= e($login ?? '') ?>" autocomplete="username" required autofocus>
        </label>
        <label class="field"><span>Password <a class="small" href="<?= e(admin_url('forgot')) ?>" tabindex="-1">Forgot password?</a></span>
          <span class="pw-field">
            <input class="input input-lg" type="password" name="password" autocomplete="current-password" required>
            <button class="pw-eye" type="button" aria-label="Show password" title="Show password" onclick="var i=this.previousElementSibling,s=i.type==='password';i.type=s?'text':'password';this.classList.toggle('is-shown',s);this.setAttribute('aria-label',s?'Hide password':'Show password');this.title=this.getAttribute('aria-label')"><?= icon('eye', 18) ?><?= icon('eye-off', 18) ?></button>
          </span>
        </label>
      <?php endif; ?>
      <button class="btn btn-primary btn-lg btn-block" type="submit"><?= $step === '2fa' ? 'Verify' : 'Sign in' ?> <?= icon('arrow-right', 16) ?></button>
    </form>
    <?php if ($step !== '2fa' && \Slate\Passkeys::supported()): ?>
      <div class="auth-or"><span>or</span></div>
      <button class="btn btn-lg btn-block" type="button" data-passkey-login data-options="<?= e(admin_url('passkey/options')) ?>"
        data-submit="<?= e(admin_url('passkey/login')) ?>" data-csrf="<?= e(\Slate\Csrf::token()) ?>"
        data-redirect="<?= e(($r = (string)($_GET['redirect'] ?? '')) !== '' && str_starts_with($r, '/') && !str_starts_with($r, '//') ? $r : admin_url()) ?>"><?= icon('lock', 16) ?> Sign in with a passkey</button>
      <div class="alert" data-passkey-msg hidden role="alert"></div>
      <script src="<?= e(asset_url('admin/assets/passkeys.js')) ?>" defer></script>
    <?php endif; ?>
    <p class="auth-foot"><a href="<?= e(url()) ?>"><?= icon('arrow-left', 15) ?> Back to <?= e(Options::get('site_title')) ?></a></p>
  </div>
</main>
</body>
</html>
