<?php
require __DIR__ . '/../src/bootstrap.php';

if ($u = current_user()) redirect(home_for($u));
$error = null;
if (is_post()) {
    verify_csrf();
    try {
        $u = attempt_staff_login((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
        redirect(home_for($u));
    } catch (AppError $e) {
        $error = $e->getMessage();
    }
}
render('head', ['title' => 'Staff login', 'bodyClass' => '']);
?>
<div class="auth">
  <section class="auth-art">
    <div class="brand"><img src="<?= e(asset('assets/img/logo.svg')) ?>" alt=""><div><b>WHOOW SABAW</b><small>Glitch's Cafeteria · Staff</small></div></div>
    <h1>Counter & <em>kitchen</em> console.</h1>
    <p>Staff open the tablet POS to receive orders. Managers open the dashboard for menu, reports and settings.</p>
    <div class="pattern"></div>
  </section>
  <section class="auth-panel">
    <form class="auth-box" method="post" autocomplete="on">
      <?= csrf_field() ?>
      <div class="eyebrow">Cafeteria team</div>
      <h2>Staff login</h2>
      <p class="muted" style="margin:0 0 20px">Use the account given by your manager.</p>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <label class="field"><span>Email</span><input class="input" type="email" name="email" required autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>"></label>
      <label class="field"><span>Password</span><input class="input" type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-primary btn-lg btn-block">Sign in</button>
      <p class="small muted" style="margin-top:18px"><a href="<?= e(url('login.php')) ?>">← Student sign-in</a></p>
      <?php if (env('APP_ENV', 'local') === 'local'): ?>
        <div class="alert alert-info small" style="margin-top:14px">
          <b>Local demo accounts</b><br>
          Staff: staff.demo@glitchscafeteria.test / StaffDemo123!<br>
          Manager: manager.demo@glitchscafeteria.test / ManagerDemo123!
        </div>
      <?php endif; ?>
    </form>
  </section>
</div>
</body></html>
