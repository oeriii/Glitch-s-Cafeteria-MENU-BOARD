<?php
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['student']);
if (!is_post()) json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
verify_csrf();
try {
    $in = input();
    $order = checkout($user, (string) ($in['idempotency_key'] ?? ''), (string) ($in['notes'] ?? ''));
    json_out(['ok' => true, 'order' => ['id' => (int) $order['id'], 'code' => $order['order_code']]]);
} catch (AppError $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], $e->status);
}
