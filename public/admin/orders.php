<?php
require __DIR__ . '/../../src/bootstrap.php';
require APP_ROOT . '/src/order_filters.php';

$user = require_role(['manager']);
expire_due_orders();

[$where, $params, $f] = order_filters($_GET);
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 25;
$total = (int) q_val("SELECT COUNT(*) FROM orders o WHERE $where", $params);
$orders = q_all("SELECT o.*, pay.amount paid_amount,
                        (SELECT GROUP_CONCAT(CONCAT(qty, '× ', product_name) SEPARATOR ', ') FROM order_items WHERE order_id = o.id) summary
                   FROM orders o LEFT JOIN payments pay ON pay.order_id = o.id
                  WHERE $where ORDER BY o.created_at DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
$counts = ['all' => 0];
foreach (q_all('SELECT status, COUNT(*) n FROM orders GROUP BY status') as $r) { $counts[$r['status']] = (int) $r['n']; $counts['all'] += (int) $r['n']; }
$counts['active'] = ($counts['NEW'] ?? 0) + ($counts['READY'] ?? 0);
$chips = ['all' => 'All', 'active' => 'Active', 'NEW' => 'New', 'READY' => 'Ready', 'CLAIMED' => 'Claimed', 'CANCELLED' => 'Cancelled', 'EXPIRED' => 'Expired'];
$qsBase = fn(array $over) => '?' . http_build_query(array_filter(array_merge(['status' => $f['status'], 'from' => $f['from'], 'to' => $f['to'], 'q' => $f['qs']], $over), fn($v) => $v !== null && $v !== ''));
$pages = max(1, (int) ceil($total / $per));

render('admin_start', ['user' => $user, 'active' => 'orders', 'title' => 'Orders', 'crumb' => 'Whoow Sabaw · Orders',
    'topRight' => '<a class="btn btn-primary" href="' . e(url('admin/export.php' . $qsBase([]))) . '">' . icon('download') . ' Export CSV</a>']);
?>
<div class="card">
  <div class="toolbar">
    <div class="filters">
      <?php foreach ($chips as $k => $label): ?>
        <a class="chip <?= $f['status'] === $k ? 'active' : '' ?>" href="<?= e($qsBase(['status' => $k, 'page' => null])) ?>"><?= e($label) ?> <span class="n"><?= $counts[$k] ?? 0 ?></span></a>
      <?php endforeach; ?>
    </div>
    <div class="spacer"></div>
    <form class="filters" method="get" style="align-items:center">
      <input type="hidden" name="status" value="<?= e($f['status']) ?>">
      <input class="input" type="date" name="from" value="<?= e($f['from']) ?>" style="width:150px" aria-label="From date">
      <input class="input" type="date" name="to" value="<?= e($f['to']) ?>" style="width:150px" aria-label="To date">
      <label class="search-box"><?= icon('search') ?><input name="q" value="<?= e($f['qs']) ?>" placeholder="Order no., name or student no."></label>
      <button class="btn btn-ghost">Filter</button>
    </form>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Placed</th><th>Status</th><th>Payment</th></tr></thead>
      <tbody>
        <?php if (!$orders): ?><tr><td colspan="7" class="empty">No orders match these filters.</td></tr><?php endif; ?>
        <?php foreach ($orders as $o): ?>
          <tr class="clickable" data-order="<?= (int) $o['id'] ?>">
            <td><b style="font-size:15px"><?= e($o['order_code']) ?></b><div class="small muted"><?= e(date('M j', strtotime($o['order_date']))) ?></div></td>
            <td><?= e($o['customer_name']) ?><div class="small muted"><?= e(mask_student_number($o['student_number'])) ?></div></td>
            <td style="max-width:320px"><div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($o['summary']) ?></div></td>
            <td><b><?= peso0($o['total_amount']) ?></b></td>
            <td><?= e(date('g:i A', strtotime($o['created_at']))) ?></td>
            <td><span class="pill st-<?= e($o['status']) ?>"><?= e(status_label($o['status'])) ?></span></td>
            <td><?= $o['paid_amount'] !== null ? '<span class="pill pill-green">Paid ' . peso0($o['paid_amount']) . '</span>' : '<span class="pill pill-gray">Unpaid</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <div class="toolbar" style="border-top:1px solid var(--line-2);border-bottom:0">
      <span class="small muted"><?= $total ?> orders · page <?= $page ?> of <?= $pages ?></span><div class="spacer"></div>
      <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($qsBase(['page' => $page - 1])) ?>">← Prev</a><?php endif; ?>
      <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($qsBase(['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<div class="overlay" id="drawerOverlay"></div>
<aside class="drawer" id="drawer" aria-label="Order details">
  <div class="drawer-head"><div><div class="eyebrow">Order details</div><h3 id="dTitle">—</h3></div>
    <button class="icon-btn" data-close aria-label="Close"><?= icon('x') ?></button></div>
  <div class="drawer-body" id="dBody"></div>
</aside>
<?php render('admin_end'); ?>
