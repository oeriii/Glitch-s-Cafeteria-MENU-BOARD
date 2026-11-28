<?php
/** Live feed for the POS (polled every few seconds). Staff + manager. */
require __DIR__ . '/../../src/bootstrap.php';

require_role(['staff', 'manager']);
expire_due_orders();

$active = q_all("SELECT * FROM orders WHERE status IN ('NEW','READY') ORDER BY created_at ASC");
$history = q_all("SELECT * FROM orders WHERE status IN ('CLAIMED','CANCELLED','EXPIRED') AND order_date = CURDATE()
                  ORDER BY updated_at DESC LIMIT 40");
$counts = ['NEW' => 0, 'READY' => 0];
foreach ($active as $o) $counts[$o['status']]++;

json_out([
    'ok' => true,
    'orders' => array_map(fn($o) => order_public($o, true), $active),
    'history' => array_map(fn($o) => order_public($o, true) + ['updated_time' => date('g:i A', strtotime($o['updated_at']))], $history),
    'counts' => $counts,
    'accepting' => setting('accepting_orders', '1') === '1',
]);
