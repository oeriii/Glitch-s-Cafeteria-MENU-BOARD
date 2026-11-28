<?php /** @var array $user */ ?>
<header class="s-header">
  <div class="s-header-in">
    <a class="s-brand" href="<?= e(url('index.php')) ?>">
      <img src="<?= e(asset('assets/img/logo.svg')) ?>" alt="">
      <div><b>WHOOW SABAW</b><small>Glitch's Cafeteria · 9F</small></div>
    </a>
    <nav class="s-nav" style="display:flex">
      <a href="<?= e(url('index.php')) ?>">Menu</a>
      <a href="<?= e(url('orders.php')) ?>" class="<?= ($navActive ?? '') === 'orders' ? 'active' : '' ?>">My orders</a>
    </nav>
    <div class="spacer"></div>
    <div class="user-chip">
      <div class="avatar"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
      <div><b><?= e($user['full_name']) ?></b><small><?= e(mask_student_number($user['student_number'])) ?></small></div>
      <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button>Sign out</button></form>
    </div>
  </div>
</header>
