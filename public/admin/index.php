<?php
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['manager']);
expire_due_orders();

$sales = (float) q_val('SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE DATE(p.received_at) = CURDATE()');
$salesYday = (float) q_val('SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE DATE(p.received_at) = CURDATE() - INTERVAL 1 DAY');
$totalToday = (int) q_val('SELECT COUNT(*) FROM orders WHERE order_date = CURDATE()');
$pending = (int) q_val("SELECT COUNT(*) FROM orders WHERE status IN ('NEW','READY')");
$readyN = (int) q_val("SELECT COUNT(*) FROM orders WHERE status = 'READY'");
$claimed = (int) q_val("SELECT COUNT(*) FROM orders WHERE status = 'CLAIMED' AND order_date = CURDATE()");
$expiredToday = (int) q_val("SELECT COUNT(*) FROM orders WHERE status = 'EXPIRED' AND order_date = CURDATE()");
$cancelledToday = (int) q_val("SELECT COUNT(*) FROM orders WHERE status = 'CANCELLED' AND order_date = CURDATE()");
$live = q_all("SELECT * FROM orders WHERE status IN ('NEW','READY') ORDER BY created_at DESC LIMIT 6");
$topRange = 'today';
$top = q_all("SELECT oi.product_name, SUM(oi.qty) qty, SUM(oi.line_total) revenue
                FROM order_items oi JOIN orders o ON o.id = oi.order_id
               WHERE o.status = 'CLAIMED' AND o.order_date = CURDATE()
               GROUP BY oi.product_name ORDER BY qty DESC LIMIT 6");
if (!$top) {
    $topRange = 'last 7 days';
    $top = q_all("SELECT oi.product_name, SUM(oi.qty) qty, SUM(oi.line_total) revenue
                    FROM order_items oi JOIN orders o ON o.id = oi.order_id
                   WHERE o.status = 'CLAIMED' AND o.order_date >= CURDATE() - INTERVAL 7 DAY
                   GROUP BY oi.product_name ORDER BY qty DESC LIMIT 6");
}
$topUlam = q_all("SELECT oic.component_name, SUM(oi.qty) qty FROM order_item_components oic
                    JOIN order_items oi ON oi.id = oic.order_item_id JOIN orders o ON o.id = oi.order_id
                   WHERE o.status = 'CLAIMED' AND o.order_date >= CURDATE() - INTERVAL 7 DAY
                   GROUP BY oic.component_name ORDER BY qty DESC LIMIT 5");
$maxQty = max(1, ...array_map(fn($r) => (int) $r['qty'], $top ?: [['qty' => 1]]));
$maxUlam = max(1, ...array_map(fn($r) => (int) $r['qty'], $topUlam ?: [['qty' => 1]]));
$lowStock = q_all('SELECT p.name, i.stock_qty FROM inventory i JOIN products p ON p.id = i.product_id
                    WHERE p.is_archived = 0 AND i.stock_qty IS NOT NULL AND i.stock_qty <= ? ORDER BY i.stock_qty LIMIT 6',
                  [setting_int('low_stock_threshold', 5)]);
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$delta = $salesYday > 0 ? round(($sales - $salesYday) / $salesYday * 100) : null;

render('admin_start', ['user' => $user, 'active' => 'overview', 'title' => 'Overview', 'crumb' => 'Whoow Sabaw · Overview',
    'topRight' => '<a class="btn btn-primary" href="' . e(url('admin/orders.php?status=active')) . '">Review orders</a>']);
?>
<section class="welcome">
  <div style="position:relative;z-index:1">
    <div class="eyebrow"><?= e(date('l, F j')) ?></div>
    <h2><?= $greet ?>, <?= e(explode(' ', $user['full_name'])[0]) ?>.</h2>
    <p>Here’s how <?= e(setting('cafeteria_name')) ?> is doing today. <?= $pending ? "$pending order" . ($pending > 1 ? 's are' : ' is') . ' waiting to be claimed.' : 'No orders waiting right now.' ?></p>
  </div>
  <div class="meta">
    <div><small>Online ordering</small><b><?= setting('accepting_orders', '1') === '1' ? '● Open' : '● Paused' ?></b></div>
    <div><small>Claim window</small><b><?= setting_int('order_expiry_minutes', 60) ?> minutes</b></div>
  </div>
</section>

<section class="stats">
  <div class="card stat"><div class="top"><span class="lbl">Daily sales</span><span class="ic"><?= icon('cash') ?></span></div>
    <div class="val"><?= peso($sales) ?></div><div class="lbl"><?= $delta === null ? 'Cash collected at counter' : ($delta >= 0 ? "▲ $delta%" : "▼ " . abs($delta) . '%') . ' vs yesterday' ?></div></div>
  <div class="card stat"><div class="top"><span class="lbl">Total orders</span><span class="ic"><?= icon('receipt') ?></span></div>
    <div class="val"><?= $totalToday ?></div><div class="lbl">Placed today · <?= $cancelledToday ?> cancelled · <?= $expiredToday ?> expired</div></div>
  <div class="card stat"><div class="top"><span class="lbl">Pending orders</span><span class="ic"><?= icon('clock') ?></span></div>
    <div class="val"><?= $pending ?></div><div class="lbl"><?= $readyN ?> ready for pickup</div></div>
  <div class="card stat"><div class="top"><span class="lbl">Claimed orders</span><span class="ic"><?= icon('check') ?></span></div>
    <div class="val"><?= $claimed ?></div><div class="lbl">Paid & released today</div></div>
</section>

<section class="grid-2">
  <div class="card">
    <div class="card-head"><h3>Live orders</h3><a class="small" href="<?= e(url('admin/orders.php?status=active')) ?>">Open queue →</a></div>
    <?php if (!$live): ?><div class="empty">No active orders right now.</div><?php endif; ?>
    <?php foreach ($live as $o): $p = order_public($o); ?>
      <div class="live-row">
        <span class="code"><?= e($o['order_code']) ?></span>
        <div style="min-width:0">
          <div class="who"><?= e($o['customer_name']) ?> <span class="muted small">· <?= e($p['student_number']) ?></span></div>
          <div class="items"><?= e(implode(', ', array_map(fn($i) => $i['qty'] . '× ' . $i['name'] . ($i['components'] ? ' (' . implode(' + ', $i['components']) . ')' : ''), $p['items']))) ?></div>
        </div>
        <div class="right">
          <b><?= peso0($o['total_amount']) ?></b>
          <span class="pill st-<?= e($o['status']) ?>"><?= e(status_label($o['status'])) ?></span>
          <span class="small muted"><?= floor($p['seconds_left'] / 60) ?> min left</span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div style="display:flex;flex-direction:column;gap:16px">
    <div class="card">
      <div class="card-head"><h3>Top sellers</h3><span class="small muted"><?= e($topRange) ?></span></div>
      <?php if (!$top): ?><div class="empty">No claimed orders yet.</div><?php endif; ?>
      <?php foreach ($top as $t): ?>
        <div class="bar-row"><div class="lbl"><span><?= e($t['product_name']) ?></span><b><?= (int) $t['qty'] ?> sold</b></div>
          <div class="bar"><span style="width:<?= round($t['qty'] / $maxQty * 100) ?>%"></span></div></div>
      <?php endforeach; ?>
      <div style="height:10px"></div>
    </div>
    <div class="card">
      <div class="card-head"><h3>Most chosen ulam</h3><span class="small muted">last 7 days</span></div>
      <?php if (!$topUlam): ?><div class="empty">No meal orders claimed yet.</div><?php endif; ?>
      <?php foreach ($topUlam as $t): ?>
        <div class="bar-row"><div class="lbl"><span><?= e($t['component_name']) ?></span><b><?= (int) $t['qty'] ?></b></div>
          <div class="bar"><span style="width:<?= round($t['qty'] / $maxUlam * 100) ?>%;background:var(--yellow)"></span></div></div>
      <?php endforeach; ?>
      <div style="height:10px"></div>
    </div>
    <?php if ($lowStock && setting('notify_low_stock', '1') === '1'): ?>
      <div class="card">
        <div class="card-head"><h3>Low stock</h3><a class="small" href="<?= e(url('admin/availability.php')) ?>">Manage →</a></div>
        <?php foreach ($lowStock as $l): ?>
          <div class="bar-row" style="display:flex;justify-content:space-between"><span><?= e($l['name']) ?></span><span class="pill <?= (int) $l['stock_qty'] === 0 ? 'pill-red' : 'st-NEW' ?>"><?= (int) $l['stock_qty'] ?> left</span></div>
        <?php endforeach; ?>
        <div style="height:8px"></div>
      </div>
    <?php endif; ?>
  </div>
</section>
<script>setTimeout(() => location.reload(), 30000);</script>
<?php render('admin_end'); ?>
