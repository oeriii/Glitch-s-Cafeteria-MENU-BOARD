<?php
require __DIR__ . '/../src/bootstrap.php';

$user = require_role(['student']);
expire_due_orders();
$orders = q_all("SELECT o.*, (SELECT GROUP_CONCAT(CONCAT(qty, '× ', product_name) SEPARATOR ', ') FROM order_items WHERE order_id = o.id) AS summary
                   FROM orders o WHERE o.user_id = ? ORDER BY o.created_at DESC LIMIT 50", [$user['id']]);
render('head', ['title' => 'My orders', 'bodyClass' => 'store', 'css' => ['store']]);
render('store_header', ['user' => $user, 'navActive' => 'orders']);
?>
<div class="confirm-wrap">
  <?php foreach (take_flash() as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endforeach; ?>
  <div class="sec-head"><h2>My orders</h2><a class="btn btn-primary" href="<?= e(url('index.php')) ?>">Order food</a></div>
  <div class="card">
    <?php if (!$orders): ?><div class="empty">No orders yet. Your ₱80 meal is waiting!</div><?php endif; ?>
    <?php foreach ($orders as $o): ?>
      <a class="hist-row" href="<?= e(url('order.php?id=' . $o['id'])) ?>">
        <span class="code"><?= e($o['order_code']) ?></span>
        <div style="flex:1;min-width:0">
          <div style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($o['summary']) ?></div>
          <div class="small muted"><?= e(date('M j, Y · g:i A', strtotime($o['created_at']))) ?></div>
        </div>
        <span class="pill st-<?= e($o['status']) ?>"><?= e(status_label($o['status'])) ?></span>
        <b><?= peso0($o['total_amount']) ?></b>
      </a>
    <?php endforeach; ?>
  </div>
</div>
</body></html>
