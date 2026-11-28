<?php
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['staff', 'manager']);
render('head', ['title' => 'Staff POS', 'bodyClass' => 'pos', 'css' => ['pos']]);
?>
<header class="pos-top">
  <div class="brand"><img src="<?= e(asset('assets/img/logo.svg')) ?>" alt=""><div><b>WHOOW SABAW</b><small>Counter POS · <?= e(setting('branch_name')) ?></small></div></div>
  <span class="clock" id="clock">--:--</span>
  <span class="live" id="live"><span class="dot"></span> Live</span>
  <div class="spacer"></div>
  <button class="link" id="soundBtn" type="button">🔔 Enable sound</button>
  <?php if ($user['role_code'] === 'manager'): ?><a href="<?= e(url('admin/index.php')) ?>">Manager dashboard</a><?php endif; ?>
  <span style="font-size:13px;color:#9fb7a7"><?= e($user['full_name']) ?></span>
  <form method="post" action="<?= e(url('logout.php')) ?>" style="margin:0"><?= csrf_field() ?><button class="link">Sign out</button></form>
</header>

<div class="pos-tabs" role="tablist">
  <button class="pos-tab active" data-tab="active">Active orders <span class="n" id="cAll">0</span></button>
  <button class="pos-tab" data-tab="NEW">New <span class="n" id="cNew">0</span></button>
  <button class="pos-tab" data-tab="READY">Ready <span class="n" id="cReady">0</span></button>
  <button class="pos-tab" data-tab="history">Today’s history</button>
  <button class="pos-tab" data-tab="avail">Availability</button>
  <div class="spacer"></div>
  <label class="pos-search" id="searchWrap"><?= icon('search') ?><input id="search" placeholder="Find order no. e.g. A123" autocomplete="off" inputmode="text" aria-label="Search order number"></label>
</div>

<div id="pausedBanner" class="alert alert-error hidden" style="margin:14px 20px 0">Online ordering is paused by the manager. Existing orders still need to be served.</div>
<section class="pos-grid" id="grid"></section>
<section class="av-wrap hidden" id="avail">
  <div class="card av-list"><div class="card-head"><h3>Menu items</h3><span class="small muted">Tap to switch</span></div><div id="avProducts"></div></div>
  <div class="card av-list"><div class="card-head"><h3>Today’s ulam</h3><span class="small muted">Used in ₱80 meals</span></div><div id="avComponents"></div></div>
</section>

<script>window.POS = { sound: <?= setting('notify_new_order_sound', '1') === '1' ? 'true' : 'false' ?>, expiryWarn: <?= setting('notify_expiry_warning', '1') === '1' ? 'true' : 'false' ?> };</script>
<script src="<?= e(asset('assets/js/pos.js')) ?>" defer></script>
</body></html>
