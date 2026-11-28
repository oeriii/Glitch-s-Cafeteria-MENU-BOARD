<?php
/** POS order actions: ready | claim | cancel. Staff + manager. Never deletes. */
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['staff', 'manager']);
if (!is_post()) json_out(['ok' => false, 'error' => 'Method not allowed'], 405);
verify_csrf();
try {
    $in = input();
    $action = (string) ($in['action'] ?? '');
    if (!in_array($action, ['ready', 'claim', 'cancel'], true)) throw new AppError('Unknown action.', 400);
    $o = staff_order_action($user, (int) ($in['id'] ?? 0), $action, [
        'payment_confirmed' => !empty($in['payment_confirmed']),
        'reason' => (string) ($in['reason'] ?? ''),
    ]);
    json_out(['ok' => true, 'order' => order_public($o, true)]);
} catch (AppError $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], $e->status);
}
