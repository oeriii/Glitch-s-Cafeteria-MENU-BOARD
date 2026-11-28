<?php
require __DIR__ . '/../../src/bootstrap.php';
require APP_ROOT . '/src/order_filters.php';

$user = require_role(['manager']);
expire_due_orders();
[$where, $params, $f] = order_filters($_GET);
$rows = q_all("SELECT o.*, pay.amount paid_amount, pay.received_at, s.full_name handled_name
                 FROM orders o LEFT JOIN payments pay ON pay.order_id = o.id LEFT JOIN users s ON s.id = o.handled_by
                WHERE $where ORDER BY o.created_at DESC LIMIT 20000", $params);
audit('orders.export', 'order', null, ['filters' => $f, 'rows' => count($rows)], $user);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="glitchs-cafeteria-orders-' . date('Ymd-His') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel (₱ sign)
$csv = function (array $r) use ($out) {
    // Neutralise spreadsheet formula injection
    fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r));
};
$csv(['Order no.', 'Date', 'Placed at', 'Customer', 'Student no.', 'Status', 'Items', 'Total (PHP)', 'Paid (PHP)',
      'Paid at', 'Handled by', 'Cancel reason', 'Expires at']);
foreach ($rows as $o) {
    $items = implode(' | ', array_map(fn($i) => $i['qty'] . 'x ' . $i['product_name'] . ' @' . $i['unit_price']
        . ($i['components'] ? ' [' . implode(' + ', $i['components']) . ']' : ''), order_items_full((int) $o['id'])));
    $csv([$o['order_code'], $o['order_date'], $o['created_at'], $o['customer_name'], $o['student_number'], $o['status'],
          $items, $o['total_amount'], $o['paid_amount'], $o['received_at'], $o['handled_name'], $o['cancel_reason'], $o['expires_at']]);
}
fclose($out);
