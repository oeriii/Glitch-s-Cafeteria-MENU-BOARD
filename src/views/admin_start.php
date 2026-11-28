<?php
/** @var array $user  @var string $active  @var string $title  @var string $crumb */
$pendingCount = (int) q_val("SELECT COUNT(*) FROM orders WHERE status IN ('NEW','READY')");
$accepting = setting('accepting_orders', '1') === '1';
render('head', ['title' => $title, 'bodyClass' => 'admin-body', 'css' => []]);
$nav = [
    'overview'     => ['Overview', 'admin/index.php', 'home'],
    'orders'       => ['Orders', 'admin/orders.php', 'orders'],
    'menu'         => ['Menu', 'admin/menu.php', 'menu'],
    'availability' => ['Availability', 'admin/availability.php', 'avail'],
    'settings'     => ['Settings', 'admin/settings.php', 'settings'],
];
$initials = strtoupper(implode('', array_map(fn($w) => $w[0] ?? '', array_slice(explode(' ', $user['full_name']), 0, 2))));
?>
<div class="admin">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <img src="<?= e(asset('assets/img/logo.svg')) ?>" alt="">
      <div><b>WHOOW SABAW</b><small>Glitch's Cafeteria</small></div>
    </div>
    <div class="branch-box">
      <b><?= e(setting('branch_name')) ?></b>
      <div class="accepting <?= $accepting ? '' : 'off' ?>"><span class="dot"></span><?= $accepting ? 'Accepting orders · Open' : 'Online ordering paused' ?></div>
    </div>
    <div class="nav-label">Manage</div>
    <nav class="nav">
      <?php foreach ($nav as $key => [$label, $href, $ic]): ?>
        <a href="<?= e(url($href)) ?>" class="<?= $active === $key ? 'active' : '' ?>">
          <?= icon($ic) ?><?= e($label) ?>
          <?php if ($key === 'orders' && $pendingCount): ?><span class="badge"><?= $pendingCount ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="nav-label" style="margin-top:14px">Quick links</div>
    <nav class="nav">
      <a href="<?= e(url('pos/index.php')) ?>"><?= icon('pos') ?>Staff POS</a>
    </nav>
    <div class="sidebar-foot">
      <div class="me">
        <div class="avatar"><?= e($initials) ?></div>
        <div><b><?= e($user['full_name']) ?></b><small><?= e(ucfirst($user['role_code'])) ?></small></div>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button title="Sign out" aria-label="Sign out"><?= icon('logout') ?></button></form>
      </div>
    </div>
  </aside>
  <div class="overlay" id="sideOverlay" onclick="document.getElementById('sidebar').classList.remove('open');this.classList.remove('open')"></div>
  <main class="main">
    <div class="topbar">
      <button class="icon-btn mobile-menu" aria-label="Menu" onclick="document.getElementById('sidebar').classList.add('open');document.getElementById('sideOverlay').classList.add('open')"><?= icon('bars') ?></button>
      <div>
        <div class="crumbs"><?= e($crumb) ?></div>
        <h1><?= e($title) ?></h1>
      </div>
      <div class="spacer"></div>
      <?= $topRight ?? '' ?>
    </div>
    <?php foreach (take_flash() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
