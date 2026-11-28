<?php
require __DIR__ . '/../src/bootstrap.php';

$user = require_role(['student']);
expire_due_orders();
$o = q_one('SELECT * FROM orders WHERE id = ? AND user_id = ?', [(int) ($_GET['id'] ?? 0), $user['id']]);
if (!$o) { flash('error', 'Order not found.'); redirect('orders.php'); }
$pub = order_public($o, false);
$expiry = setting_int('order_expiry_minutes', 60);
$totalSecs = max(1, (int) q_val('SELECT TIMESTAMPDIFF(SECOND, created_at, expires_at) FROM orders WHERE id = ?', [$o['id']]));
$isActive = in_array($o['status'], ACTIVE_STATUSES, true);
render('head', ['title' => 'Order ' . $o['order_code'], 'bodyClass' => 'store', 'css' => ['store']]);
render('store_header', ['user' => $user]);
?>
<div class="confirm-wrap">
  <section class="confirm-hero">
    <div>
      <div class="eyebrow"><?= $isActive ? 'Order placed · show this at the counter' : 'Order ' . e(strtolower(status_label($o['status']))) ?></div>
      <div class="order-no" aria-label="Order number"><?= e($o['order_code']) ?></div>
      <p>Order number · placed <?= e(date('M j, g:i A', strtotime($o['created_at']))) ?></p>
      <p style="margin-top:14px;font-size:15px">Student no. <b style="color:#fff;letter-spacing:.04em"><?= e($user['student_number']) ?></b></p>
    </div>
    <div class="timer-box">
      <div class="eyebrow" style="color:#cfe3d6">Time left to pay & claim</div>
      <div class="timer" id="timer" data-secs="<?= (int) $pub['seconds_left'] ?>" data-total="<?= $totalSecs ?>"><?= sprintf('%02d:%02d', intdiv($pub['seconds_left'], 60), $pub['seconds_left'] % 60) ?></div>
      <div class="timer-bar"><span id="timerBar" style="width:<?= round($pub['seconds_left'] / $totalSecs * 100) ?>%"></span></div>
      <div class="small" style="color:#cfe3d6" id="expiresAt">Expires at <?= e(date('g:i A', strtotime($o['expires_at']))) ?></div>
    </div>
  </section>

  <div class="status-steps" id="steps">
    <div data-step="NEW"><i>1</i>Order received</div>
    <div data-step="READY"><i>2</i>Ready for pickup</div>
    <div data-step="CLAIMED"><i>3</i>Paid & claimed</div>
  </div>

  <div id="finalBanner" class="final-banner <?= e($o['status']) ?> <?= $isActive ? 'hidden' : '' ?>">
    <?php if ($o['status'] === 'CLAIMED'): ?>✅ Claimed — enjoy your meal! Paid <?= peso0($o['total_amount']) ?> at the counter.
    <?php elseif ($o['status'] === 'EXPIRED'): ?>⏱️ This order expired because it wasn’t claimed within <?= $expiry ?> minutes. You can place a new order.
    <?php elseif ($o['status'] === 'CANCELLED'): ?>✖ This order was cancelled<?= $o['cancel_reason'] ? ': ' . e($o['cancel_reason']) : '' ?>.
    <?php endif; ?>
  </div>

  <div class="confirm-grid" style="margin-top:16px">
    <div class="card">
      <div class="card-head"><h3>Order details</h3><span class="pill st-<?= e($o['status']) ?>" id="statusPill"><?= e(status_label($o['status'])) ?></span></div>
      <div class="card-pad" style="padding-top:6px">
        <?php foreach ($pub['items'] as $it): ?>
          <div class="line-item">
            <span class="q"><?= (int) $it['qty'] ?>×</span>
            <div><b><?= e($it['name']) ?></b>
              <?php if ($it['components']): ?><div class="comps">Ulam: <?= e(implode(' + ', $it['components'])) ?> · rice, fruit & drink</div><?php endif; ?>
              <div class="comps"><?= peso0($it['unit_price']) ?> each</div>
            </div>
            <span class="amt"><?= peso0($it['line_total']) ?></span>
          </div>
        <?php endforeach; ?>
        <?php if ($o['notes']): ?><p class="small muted">Note: <?= e($o['notes']) ?></p><?php endif; ?>
        <div class="total-row"><span>Total — pay at counter</span><span><?= peso0($o['total_amount']) ?></span></div>
      </div>
    </div>
    <div class="card card-pad">
      <h3 style="margin-bottom:10px">How to claim</h3>
      <ol class="how" style="padding-left:18px;margin:0 0 14px">
        <li>Go to the cafeteria counter, <?= e(setting('branch_name')) ?>.</li>
        <li>Show your <b>order number <?= e($o['order_code']) ?></b> and your <b>student number</b>.</li>
        <li>Pay <b><?= peso0($o['total_amount']) ?></b> in cash and get your food.</li>
      </ol>
      <div class="policy" style="margin:0 0 14px">Unclaimed orders expire automatically after <?= $expiry ?> minutes. No online payment is collected.</div>
      <?php if ($o['status'] === 'NEW'): ?>
        <button class="btn btn-danger btn-block" id="cancelBtn">Cancel this order</button>
        <p class="small muted" style="margin:6px 0 0">Repeated cancellations trigger a temporary ordering cooldown.</p>
      <?php endif; ?>
      <a class="btn btn-ghost btn-block" style="margin-top:10px" href="<?= e(url('index.php')) ?>">Back to menu</a>
    </div>
  </div>
</div>
<script>window.ORDER = { id: <?= (int) $o['id'] ?>, status: <?= json_encode($o['status']) ?> };</script>
<script src="<?= e(asset('assets/js/confirm.js')) ?>" defer></script>
</body></html>
