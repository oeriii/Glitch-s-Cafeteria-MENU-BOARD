<?php render('head', ['title' => 'Not allowed', 'bodyClass' => '']); ?>
<div style="min-height:100vh;display:grid;place-items:center;padding:20px">
  <div class="card card-pad" style="max-width:420px;text-align:center">
    <div class="eyebrow">403 · Restricted</div>
    <h2 class="serif" style="font-size:28px;margin:8px 0">You can’t open this page</h2>
    <p class="muted">Your account (<?= e($user['email'] ?? '') ?>) doesn’t have access to this area.</p>
    <a class="btn btn-primary" href="<?= e(url(home_for($user))) ?>">Go to my home</a>
  </div>
</div>
</body></html>
