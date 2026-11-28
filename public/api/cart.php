<?php
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['student']);
$uid = (int) $user['id'];
try {
    if (is_post()) {
        verify_csrf();
        $in = input();
        if (rate_limited('cart:' . $uid, 60, 60)) throw new AppError('Slow down a little.', 429);
        rate_hit('cart:' . $uid);
        switch ($in['action'] ?? '') {
            case 'add':
                cart_add($uid, (int) ($in['product_id'] ?? 0), (int) ($in['qty'] ?? 1),
                    is_array($in['components'] ?? null) ? $in['components'] : []);
                break;
            case 'set':
                cart_set_qty($uid, (int) ($in['line_id'] ?? 0), (int) ($in['qty'] ?? 0));
                break;
            case 'clear':
                q('DELETE FROM cart_items WHERE user_id = ?', [$uid]);
                break;
            default:
                throw new AppError('Unknown action.', 400);
        }
    }
    json_out(['ok' => true, 'cart' => cart_summary($uid)]);
} catch (AppError $e) {
    json_out(['ok' => false, 'error' => $e->getMessage(), 'cart' => cart_summary($uid)], $e->status);
}
