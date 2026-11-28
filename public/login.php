<?php
require __DIR__ . '/../src/bootstrap.php';

if ($u = current_user()) redirect(home_for($u));
$error = $_SESSION['login_error'] ?? null;
unset($_SESSION['login_error']);
$googleReady = env('GOOGLE_CLIENT_ID', '') !== '' && env('GOOGLE_CLIENT_SECRET', '') !== '';
$domains = array_map(fn($d) => '@' . $d, allowed_domains());
render('head', ['title' => 'Sign in', 'bodyClass' => '']);
?>
<div class="auth">
  <section class="auth-art">
    <div class="brand">
      <img src="<?= e(asset('assets/img/logo.svg')) ?>" alt="">
      <div><b>WHOOW SABAW</b><small>Glitch's Cafeteria · 9F CIIT</small></div>
    </div>
    <h1>Skip the line. <em>Order ahead</em>, claim in minutes.</h1>
    <p>Order your ₱80 student meal, snacks and drinks online, then pay and pick up at the 9th-floor counter.</p>
    <div class="pattern"></div>
  </section>
  <section class="auth-panel">
    <div class="auth-box">
      <div class="eyebrow">Students</div>
      <h2>Hello, CIITzen!</h2>
      <p class="muted" style="margin:0 0 24px">Sign in with your school Google account (<?= e(implode(' or ', $domains)) ?>).</p>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

      <?php if ($googleReady): ?>
        <a class="google-btn" href="<?= e(url('auth/google.php')) ?>">
          <svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
          Sign in with Google
        </a>
      <?php else: ?>
        <button class="google-btn" disabled style="opacity:.6;cursor:not-allowed">Sign in with Google</button>
        <div class="alert alert-info" style="margin-top:12px">Google sign-in isn’t configured yet. Add <code>GOOGLE_CLIENT_ID</code> and <code>GOOGLE_CLIENT_SECRET</code> to <code>.env</code> (see README).</div>
        <?php if (dev_student_login_enabled()): ?>
          <form method="post" action="<?= e(url('auth/dev-login.php')) ?>" class="card card-pad" style="margin-top:12px;border-style:dashed">
            <?= csrf_field() ?>
            <div class="eyebrow" style="margin-bottom:8px">Local testing only</div>
            <label class="field"><span>Simulated school email</span><input class="input" name="email" type="email" required placeholder="juan.delacruz@ciit.edu.ph"></label>
            <label class="field"><span>Full name</span><input class="input" name="name" required placeholder="Juan Dela Cruz"></label>
            <button class="btn btn-ghost btn-block">Continue as test student</button>
            <p class="small muted" style="margin:8px 0 0">Disabled automatically once Google credentials are set or APP_ENV=production. Same domain rules apply.</p>
          </form>
        <?php endif; ?>
      <?php endif; ?>

      <div class="divider">Cafeteria team</div>
      <a class="btn btn-ghost btn-block" href="<?= e(url('staff-login.php')) ?>"><?= icon('shield') ?> Staff Login</a>
      <p class="small muted" style="margin-top:22px">By signing in you agree that your name, school email and student number are used only to process cafeteria orders during the pilot.</p>
    </div>
  </section>
</div>
</body></html>
