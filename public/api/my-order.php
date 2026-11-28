<?php
/** Student: poll own order status (GET ?id=) or cancel it (POST {id, action:'cancel'}). */
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['student']);
try {
    if (is_post()) {
        verify_csrf();
        $in = input();
        if (($in['action'] ?? '') !== 'cancel') throw new AppError('Unknown action.', 400);
        student_cancel($user, (int) ($in['id'] ?? 0));
    }
    expire_due_orders();
    $id = (int) ($_GET['id'] ?? input()['id'] ?? 0);
    $o = q_one('SELECT * FROM orders WHERE id = ? AND user_id = ?', [$id, $user['id']]);
    if (!$o) throw new AppError('Order not found.', 404);
    json_out(['ok' => true, 'order' => order_public($o, false)]);
} catch (AppError $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], $e->status);
}
