<?php
/** Manager: order details (GET ?id=), actions (POST action=ready|claim|cancel), permanent delete (POST action=delete). */
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['manager']);
try {
    $in = input();
    $id = (int) ($_GET['id'] ?? $in['id'] ?? 0);
    if (is_post()) {
        verify_csrf();
        $action = (string) ($in['action'] ?? '');
        if ($action === 'delete') {
            delete_order_permanently($user, $id, (string) ($in['code'] ?? ''), (string) ($in['reason'] ?? ''));
            json_out(['ok' => true, 'deleted' => true]);
        }
        if (!in_array($action, ['ready', 'claim', 'cancel'], true)) throw new AppError('Unknown action.', 400);
        staff_order_action($user, $id, $action, ['payment_confirmed' => !empty($in['payment_confirmed']), 'reason' => (string) ($in['reason'] ?? '')]);
    }
    expire_due_orders();
    $o = q_one('SELECT o.*, pay.amount paid_amount, pay.received_at, s.full_name handled_name, c.full_name cancelled_name, u.email
                  FROM orders o LEFT JOIN payments pay ON pay.order_id = o.id LEFT JOIN users s ON s.id = o.handled_by
                  LEFT JOIN users c ON c.id = o.cancelled_by LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id]);
    if (!$o) throw new AppError('Order not found.', 404);
    $pub = order_public($o, false); // managers may see the full student number
    $fmt = fn($d) => $d ? date('M j, g:i A', strtotime($d)) : null;
    json_out(['ok' => true, 'order' => $pub + [
        'email' => $o['email'], 'paid_amount' => $o['paid_amount'] === null ? null : (float) $o['paid_amount'],
        'timeline' => array_values(array_filter([
            ['Placed', $fmt($o['created_at'])], ['Ready for pickup', $fmt($o['ready_at'])],
            ['Claimed & paid' . ($o['handled_name'] ? ' · ' . $o['handled_name'] : ''), $fmt($o['claimed_at'])],
            ['Cancelled' . ($o['cancelled_name'] ? ' · ' . $o['cancelled_name'] : '') . ($o['cancel_reason'] ? ' — ' . $o['cancel_reason'] : ''), $fmt($o['cancelled_at'])],
            ['Expired (not claimed in time)', $fmt($o['expired_at'])],
        ], fn($t) => $t[1] !== null)),
        'expires_label' => $fmt($o['expires_at']),
    ]]);
} catch (AppError $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], $e->status);
}
