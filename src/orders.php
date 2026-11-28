<?php
declare(strict_types=1);

/* =============================================================
 * Order domain logic — every business rule is enforced here,
 * server-side, inside DB transactions.
 * ============================================================= */

const ACTIVE_STATUSES = ['NEW', 'READY'];

// ---------------------------------------------------------------
// Expiration (server-side timestamps). Called lazily on every
// order-related request AND by bin/expire-orders.php via cron.
// ---------------------------------------------------------------
function expire_due_orders(): int
{
    $ids = q_all("SELECT id FROM orders WHERE status IN ('NEW','READY') AND expires_at <= NOW() LIMIT 200");
    $n = 0;
    foreach ($ids as $row) {
        $n += tx(function () use ($row) {
            $o = q_one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$row['id']]);
            if (!$o || !in_array($o['status'], ACTIVE_STATUSES, true)) return 0;
            if (strtotime($o['expires_at']) > (int) q_val('SELECT UNIX_TIMESTAMP(NOW())')) return 0;
            q("UPDATE orders SET status = 'EXPIRED', expired_at = NOW(), active_user_id = NULL WHERE id = ?", [$o['id']]);
            restore_stock((int) $o['id']);
            audit('order.expired', 'order', $o['order_code'], ['order_id' => (int) $o['id']],
                  ['id' => null, 'email' => 'system', 'role_code' => 'system']);
            return 1;
        });
    }
    return $n;
}

/** Puts reserved stock back (idempotent thanks to stock_restored flag). Must run inside a tx. */
function restore_stock(int $orderId): void
{
    $o = q_one('SELECT stock_restored FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
    if (!$o || (int) $o['stock_restored'] === 1) return;
    foreach (q_all('SELECT id, product_id, qty FROM order_items WHERE order_id = ?', [$orderId]) as $it) {
        if ($it['product_id']) {
            q('UPDATE inventory SET stock_qty = stock_qty + ? WHERE product_id = ? AND stock_qty IS NOT NULL',
              [$it['qty'], $it['product_id']]);
        }
        foreach (q_all('SELECT component_id FROM order_item_components WHERE order_item_id = ? AND component_id IS NOT NULL', [$it['id']]) as $c) {
            q('UPDATE meal_components SET stock_qty = stock_qty + ? WHERE id = ? AND stock_qty IS NOT NULL',
              [$it['qty'], $c['component_id']]);
        }
    }
    q('UPDATE orders SET stock_restored = 1 WHERE id = ?', [$orderId]);
}

// ---------------------------------------------------------------
// Catalogue
// ---------------------------------------------------------------
function catalogue(?string $categorySlug = null, string $search = ''): array
{
    $sql = 'SELECT p.*, c.slug AS category_slug, c.name AS category_name, i.stock_qty
              FROM products p
              JOIN menu_categories c ON c.id = p.category_id AND c.is_active = 1
              LEFT JOIN inventory i ON i.product_id = p.id
             WHERE p.is_archived = 0';
    $params = [];
    if ($categorySlug) { $sql .= ' AND c.slug = ?'; $params[] = $categorySlug; }
    if ($search !== '') { $sql .= ' AND (p.name LIKE ? OR p.description LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
    $sql .= ' ORDER BY c.sort_order, p.sort_order, p.name';
    $rows = q_all($sql, $params);
    $mealPrice = (float) setting_int('standard_meal_price', 80);
    foreach ($rows as &$r) {
        if ((int) $r['is_standard_meal'] === 1) $r['price'] = $mealPrice;
        $r['sold_out'] = (int) $r['is_available'] !== 1 || ($r['stock_qty'] !== null && (int) $r['stock_qty'] <= 0);
    }
    return $rows;
}

function available_components(): array
{
    return q_all('SELECT id, name, description, image_path, stock_qty, is_available,
                         (is_available = 1 AND (stock_qty IS NULL OR stock_qty > 0)) AS can_order
                    FROM meal_components WHERE is_archived = 0 ORDER BY sort_order, name');
}

// ---------------------------------------------------------------
// Server-side cart
// ---------------------------------------------------------------
function cart_lines(int $userId): array
{
    $lines = q_all('SELECT ci.id, ci.product_id, ci.qty, ci.combo_key, p.name, p.price, p.image_path, p.is_meal,
                           p.is_standard_meal, p.is_available, p.is_archived, i.stock_qty, c.name AS category
                      FROM cart_items ci
                      JOIN products p ON p.id = ci.product_id
                      JOIN menu_categories c ON c.id = p.category_id
                      LEFT JOIN inventory i ON i.product_id = p.id
                     WHERE ci.user_id = ? ORDER BY ci.id', [$userId]);
    $mealPrice = (float) setting_int('standard_meal_price', 80);
    foreach ($lines as &$l) {
        if ((int) $l['is_standard_meal'] === 1) $l['price'] = $mealPrice;
        $l['components'] = q_all('SELECT mc.id, mc.name FROM cart_item_components cic
                                    JOIN meal_components mc ON mc.id = cic.component_id
                                   WHERE cic.cart_item_id = ? ORDER BY mc.sort_order, mc.name', [$l['id']]);
        $l['line_total'] = round((float) $l['price'] * (int) $l['qty'], 2);
        $l['sold_out'] = (int) $l['is_available'] !== 1 || (int) $l['is_archived'] === 1
            || ($l['stock_qty'] !== null && (int) $l['stock_qty'] <= 0);
    }
    return $lines;
}

function cart_summary(int $userId): array
{
    $lines = cart_lines($userId);
    $total = array_sum(array_column($lines, 'line_total'));
    $count = array_sum(array_map(fn($l) => (int) $l['qty'], $lines));
    return ['lines' => array_map(fn($l) => [
        'id' => (int) $l['id'], 'product_id' => (int) $l['product_id'], 'name' => $l['name'],
        'qty' => (int) $l['qty'], 'price' => (float) $l['price'], 'line_total' => (float) $l['line_total'],
        'image' => img_url($l['image_path']), 'is_meal' => (int) $l['is_meal'] === 1,
        'components' => array_column($l['components'], 'name'), 'sold_out' => $l['sold_out'],
        'category' => $l['category'],
    ], $lines), 'total' => round((float) $total, 2), 'count' => $count];
}

function max_units(): int
{
    return max(1, setting_int('max_units_per_product', 5));
}

/** Units of a product already in cart (all ulam combos summed). */
function cart_units_for_product(int $userId, int $productId, ?int $excludeLine = null): int
{
    return (int) q_val('SELECT COALESCE(SUM(qty),0) FROM cart_items WHERE user_id = ? AND product_id = ? AND id <> ?',
        [$userId, $productId, $excludeLine ?? 0]);
}

function cart_add(int $userId, int $productId, int $qty, array $componentIds): void
{
    if ($qty < 1 || $qty > 50) throw new AppError('Invalid quantity.');
    $p = q_one('SELECT p.*, i.stock_qty FROM products p LEFT JOIN inventory i ON i.product_id = p.id
                 JOIN menu_categories c ON c.id = p.category_id AND c.is_active = 1
                WHERE p.id = ? AND p.is_archived = 0', [$productId]);
    if (!$p) throw new AppError('That item is no longer on the menu.', 404);
    if ((int) $p['is_available'] !== 1 || ($p['stock_qty'] !== null && (int) $p['stock_qty'] <= 0)) {
        throw new AppError($p['name'] . ' is sold out.');
    }
    $comboKey = '';
    if ((int) $p['is_meal'] === 1) {
        $componentIds = array_values(array_unique(array_map('intval', $componentIds)));
        validate_ulam($componentIds);
        sort($componentIds);
        $comboKey = implode('-', $componentIds);
    } elseif ($componentIds) {
        throw new AppError('This item does not take ulam selections.');
    }
    $max = max_units();
    $already = cart_units_for_product($userId, $productId);
    if ($already + $qty > $max) {
        throw new AppError("You can order at most $max of {$p['name']} per checkout.");
    }
    if ($p['stock_qty'] !== null && $already + $qty > (int) $p['stock_qty']) {
        throw new AppError("Only {$p['stock_qty']} {$p['name']} left.");
    }
    tx(function () use ($userId, $productId, $qty, $comboKey, $componentIds) {
        q('INSERT INTO cart_items (user_id, product_id, qty, combo_key) VALUES (?,?,?,?)
           ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)', [$userId, $productId, $qty, $comboKey]);
        $lineId = (int) q_val('SELECT id FROM cart_items WHERE user_id = ? AND product_id = ? AND combo_key = ?',
            [$userId, $productId, $comboKey]);
        foreach ($componentIds as $cid) {
            q('INSERT IGNORE INTO cart_item_components (cart_item_id, component_id) VALUES (?,?)', [$lineId, $cid]);
        }
    });
}

function validate_ulam(array $componentIds): void
{
    if (count($componentIds) !== 2) {
        throw new AppError('Please choose exactly two different ulam for your meal.');
    }
    $place = implode(',', array_fill(0, 2, '?'));
    $rows = q_all("SELECT id, name, is_available, stock_qty FROM meal_components WHERE is_archived = 0 AND id IN ($place)", $componentIds);
    if (count($rows) !== 2) throw new AppError('One of the selected ulam is no longer offered.');
    foreach ($rows as $r) {
        if ((int) $r['is_available'] !== 1 || ($r['stock_qty'] !== null && (int) $r['stock_qty'] <= 0)) {
            throw new AppError($r['name'] . ' is sold out. Please pick another ulam.');
        }
    }
}

function cart_set_qty(int $userId, int $lineId, int $qty): void
{
    $line = q_one('SELECT ci.*, p.name, i.stock_qty FROM cart_items ci JOIN products p ON p.id = ci.product_id
                     LEFT JOIN inventory i ON i.product_id = p.id WHERE ci.id = ? AND ci.user_id = ?', [$lineId, $userId]);
    if (!$line) throw new AppError('Cart item not found.', 404);
    if ($qty <= 0) { q('DELETE FROM cart_items WHERE id = ?', [$lineId]); return; }
    $max = max_units();
    if (cart_units_for_product($userId, (int) $line['product_id'], $lineId) + $qty > $max) {
        throw new AppError("You can order at most $max of {$line['name']} per checkout.");
    }
    if ($line['stock_qty'] !== null && $qty > (int) $line['stock_qty']) {
        throw new AppError("Only {$line['stock_qty']} {$line['name']} left.");
    }
    q('UPDATE cart_items SET qty = ? WHERE id = ?', [$qty, $lineId]);
}

// ---------------------------------------------------------------
// Ordering restrictions
// ---------------------------------------------------------------
function active_order_for(int $userId): ?array
{
    expire_due_orders();
    return q_one("SELECT * FROM orders WHERE user_id = ? AND status IN ('NEW','READY') ORDER BY id DESC LIMIT 1", [$userId]);
}

/** Returns a message if the student is in a cancellation cooldown, else null. */
function cancellation_cooldown(int $userId): ?string
{
    $limit = setting_int('cancel_limit', 3);
    $windowH = setting_int('cancel_window_hours', 24);
    $coolM = setting_int('cancel_cooldown_minutes', 120);
    if ($limit <= 0) return null;
    $r = q_one("SELECT COUNT(*) n, MAX(cancelled_at) last_at FROM orders
                 WHERE user_id = ? AND cancel_source = 'student' AND cancelled_at > (NOW() - INTERVAL ? HOUR)",
               [$userId, $windowH]);
    if ((int) $r['n'] < $limit) return null;
    $until = q_val('SELECT ? + INTERVAL ? MINUTE', [$r['last_at'], $coolM]);
    if ((int) q_val('SELECT ? > NOW()', [$until]) === 1) {
        return 'You cancelled ' . $r['n'] . ' orders recently. You can order again after '
            . date('g:i A', strtotime((string) $until)) . '.';
    }
    return null;
}

function new_order_code(string $date): string
{
    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; // no I/O to avoid confusion with 1/0
    for ($i = 0; $i < 40; $i++) {
        $code = $letters[random_int(0, strlen($letters) - 1)] . random_int(100, 999);
        if (!q_val('SELECT 1 FROM orders WHERE order_code = ? AND order_date = ?', [$code, $date])) return $code;
    }
    throw new AppError('Could not generate an order number. Please try again.', 500);
}

// ---------------------------------------------------------------
// Checkout
// ---------------------------------------------------------------
function checkout(array $user, string $idemKey, string $notes = ''): array
{
    $uid = (int) $user['id'];
    if (!is_uuid($idemKey)) throw new AppError('Invalid request. Please refresh and try again.', 400);

    // Duplicate submission (double tap / retry) — return the order already created.
    $dup = q_one('SELECT * FROM orders WHERE idempotency_key = ?', [$idemKey]);
    if ($dup) {
        if ((int) $dup['user_id'] !== $uid) throw new AppError('Invalid request.', 400);
        return $dup;
    }
    if (setting('accepting_orders', '1') !== '1') {
        throw new AppError('The cafeteria is not accepting online orders right now.');
    }
    // Rate limit repeated submissions
    $bucket = 'checkout:' . $uid;
    $max = setting_int('checkout_rate_limit', 5);
    $win = setting_int('checkout_rate_window_min', 10) * 60;
    if (rate_limited($bucket, $max, $win)) {
        throw new AppError('Too many checkout attempts. Please wait a few minutes.', 429);
    }
    rate_hit($bucket);

    if ($msg = cancellation_cooldown($uid)) throw new AppError($msg, 429);
    if ($a = active_order_for($uid)) {
        throw new AppError("You still have an active order ({$a['order_code']}). Claim or cancel it before placing a new one.", 409);
    }
    $notes = mb_substr(trim(strip_tags($notes)), 0, 200);
    $expiry = max(5, setting_int('order_expiry_minutes', 60));
    $mealPrice = (float) setting_int('standard_meal_price', 80);
    $maxUnits = max_units();

    return tx(function () use ($user, $uid, $idemKey, $notes, $expiry, $mealPrice, $maxUnits) {
        $lines = q_all('SELECT ci.id, ci.product_id, ci.qty FROM cart_items ci WHERE ci.user_id = ? ORDER BY ci.id FOR UPDATE', [$uid]);
        if (!$lines) throw new AppError('Your cart is empty.');

        $perProduct = [];
        $prepared = [];
        $componentNeed = [];
        $total = 0.0;
        foreach ($lines as $l) {
            $p = q_one('SELECT p.*, c.name AS category, c.is_active AS cat_active, i.stock_qty
                          FROM products p JOIN menu_categories c ON c.id = p.category_id
                          LEFT JOIN inventory i ON i.product_id = p.id
                         WHERE p.id = ? FOR UPDATE', [$l['product_id']]);
            if (!$p || (int) $p['is_archived'] === 1 || (int) $p['cat_active'] !== 1) {
                throw new AppError('An item in your cart is no longer on the menu. Please remove it.');
            }
            if ((int) $p['is_available'] !== 1) throw new AppError("{$p['name']} is sold out. Please remove it from your cart.");
            $perProduct[$p['id']] = ($perProduct[$p['id']] ?? 0) + (int) $l['qty'];
            if ($perProduct[$p['id']] > $maxUnits) throw new AppError("Maximum of $maxUnits {$p['name']} per checkout.");
            if ($p['stock_qty'] !== null && $perProduct[$p['id']] > (int) $p['stock_qty']) {
                throw new AppError("Only {$p['stock_qty']} {$p['name']} left. Please reduce the quantity.");
            }
            $comps = [];
            if ((int) $p['is_meal'] === 1) {
                $comps = q_all('SELECT mc.id, mc.name, mc.is_available, mc.is_archived, mc.stock_qty
                                  FROM cart_item_components cic JOIN meal_components mc ON mc.id = cic.component_id
                                 WHERE cic.cart_item_id = ? FOR UPDATE', [$l['id']]);
                if (count($comps) !== 2) throw new AppError('Each meal needs exactly two different ulam.');
                foreach ($comps as $c) {
                    $componentNeed[$c['id']] = ($componentNeed[$c['id']] ?? 0) + (int) $l['qty'];
                    if ((int) $c['is_available'] !== 1 || (int) $c['is_archived'] === 1) {
                        throw new AppError("{$c['name']} is sold out. Please rebuild that meal.");
                    }
                    if ($c['stock_qty'] !== null && $componentNeed[$c['id']] > (int) $c['stock_qty']) {
                        throw new AppError("Not enough {$c['name']} left for your meals.");
                    }
                }
            }
            $price = (int) $p['is_standard_meal'] === 1 ? $mealPrice : (float) $p['price'];
            $lineTotal = round($price * (int) $l['qty'], 2);
            $total += $lineTotal;
            $prepared[] = ['p' => $p, 'qty' => (int) $l['qty'], 'price' => $price, 'total' => $lineTotal, 'comps' => $comps];
        }

        $today = (string) q_val('SELECT CURDATE()');
        $code = new_order_code($today);
        try {
            q('INSERT INTO orders (order_code, order_date, user_id, customer_name, student_number, status, total_amount,
                                   notes, idempotency_key, active_user_id, expires_at)
               VALUES (?,?,?,?,?,\'NEW\',?,?,?,?, NOW() + INTERVAL ? MINUTE)',
              [$code, $today, $uid, $user['full_name'], $user['student_number'], round($total, 2),
               $notes ?: null, $idemKey, $uid, $expiry]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppError('You already have an active order, or this order was already submitted.', 409);
            }
            throw $e;
        }
        $orderId = (int) db()->lastInsertId();

        foreach ($prepared as $it) {
            $p = $it['p'];
            q('INSERT INTO order_items (order_id, product_id, product_name, category, unit_price, qty, line_total, is_meal)
               VALUES (?,?,?,?,?,?,?,?)',
              [$orderId, $p['id'], $p['name'], $p['category'], $it['price'], $it['qty'], $it['total'], (int) $p['is_meal']]);
            $itemId = (int) db()->lastInsertId();
            foreach ($it['comps'] as $c) {
                q('INSERT INTO order_item_components (order_item_id, component_id, component_name) VALUES (?,?,?)',
                  [$itemId, $c['id'], $c['name']]);
            }
            // Reserve stock
            q('UPDATE inventory SET stock_qty = stock_qty - ? WHERE product_id = ? AND stock_qty IS NOT NULL', [$it['qty'], $p['id']]);
        }
        foreach ($componentNeed as $cid => $n) {
            q('UPDATE meal_components SET stock_qty = stock_qty - ? WHERE id = ? AND stock_qty IS NOT NULL', [$n, $cid]);
        }
        q('DELETE FROM cart_items WHERE user_id = ?', [$uid]);
        audit('order.created', 'order', $code, ['order_id' => $orderId, 'total' => round($total, 2)], $user);
        return q_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
    });
}

// ---------------------------------------------------------------
// Order reads
// ---------------------------------------------------------------
function order_items_full(int $orderId): array
{
    $items = q_all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]);
    foreach ($items as &$it) {
        $it['components'] = array_column(
            q_all('SELECT component_name FROM order_item_components WHERE order_item_id = ? ORDER BY id', [$it['id']]),
            'component_name');
    }
    return $items;
}

function order_public(array $o, bool $maskStudent = true): array
{
    $secs = (int) q_val('SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), ?))', [$o['expires_at']]);
    return [
        'id' => (int) $o['id'],
        'code' => $o['order_code'],
        'status' => $o['status'],
        'status_label' => status_label($o['status']),
        'customer' => $o['customer_name'],
        'student_number' => $maskStudent ? mask_student_number($o['student_number']) : ($o['student_number'] ?? '—'),
        'total' => (float) $o['total_amount'],
        'notes' => $o['notes'],
        'created_at' => $o['created_at'],
        'created_time' => date('g:i A', strtotime($o['created_at'])),
        'expires_at' => $o['expires_at'],
        'seconds_left' => in_array($o['status'], ACTIVE_STATUSES, true) ? $secs : 0,
        'items' => array_map(fn($i) => [
            'name' => $i['product_name'], 'qty' => (int) $i['qty'], 'unit_price' => (float) $i['unit_price'],
            'line_total' => (float) $i['line_total'], 'components' => $i['components'], 'is_meal' => (int) $i['is_meal'] === 1,
        ], order_items_full((int) $o['id'])),
    ];
}

// ---------------------------------------------------------------
// Status changes (staff / manager / student)
// ---------------------------------------------------------------
function staff_order_action(array $actor, int $orderId, string $action, array $opts = []): array
{
    if (!in_array($actor['role_code'], ['staff', 'manager'], true)) throw new AppError('Not allowed.', 403);
    expire_due_orders();
    return tx(function () use ($actor, $orderId, $action, $opts) {
        $o = q_one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$o) throw new AppError('Order not found.', 404);
        if (!in_array($o['status'], ACTIVE_STATUSES, true)) {
            throw new AppError("Order {$o['order_code']} is already " . strtolower(status_label($o['status'])) . ' and can no longer be changed.', 409);
        }
        switch ($action) {
            case 'ready':
                if ($o['status'] !== 'NEW') throw new AppError('Order is already marked ready.', 409);
                q("UPDATE orders SET status = 'READY', ready_at = NOW() WHERE id = ?", [$orderId]);
                break;
            case 'claim':
                if (empty($opts['payment_confirmed'])) {
                    throw new AppError('Confirm that payment was received at the counter first.');
                }
                q("UPDATE orders SET status = 'CLAIMED', claimed_at = NOW(), handled_by = ?, active_user_id = NULL WHERE id = ?",
                  [$actor['id'], $orderId]);
                // Payment amount always equals the recorded order total — never editable.
                q("INSERT INTO payments (order_id, amount, method, received_by) VALUES (?,?, 'CASH_AT_COUNTER', ?)",
                  [$orderId, $o['total_amount'], $actor['id']]);
                break;
            case 'cancel':
                $reason = mb_substr(trim((string) ($opts['reason'] ?? '')), 0, 200) ?: 'Cancelled at counter';
                q("UPDATE orders SET status = 'CANCELLED', cancelled_at = NOW(), cancelled_by = ?, cancel_source = ?,
                         cancel_reason = ?, active_user_id = NULL WHERE id = ?",
                  [$actor['id'], $actor['role_code'], $reason, $orderId]);
                restore_stock($orderId);
                break;
            default:
                throw new AppError('Unknown action.', 400);
        }
        audit('order.' . $action, 'order', $o['order_code'], ['order_id' => $orderId, 'from' => $o['status'],
              'amount' => $action === 'claim' ? (float) $o['total_amount'] : null], $actor);
        return q_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
    });
}

function student_cancel(array $user, int $orderId): void
{
    expire_due_orders();
    tx(function () use ($user, $orderId) {
        $o = q_one('SELECT * FROM orders WHERE id = ? AND user_id = ? FOR UPDATE', [$orderId, $user['id']]);
        if (!$o) throw new AppError('Order not found.', 404);
        if ($o['status'] !== 'NEW') {
            throw new AppError($o['status'] === 'READY'
                ? 'Your food is already prepared. Please talk to the counter staff.'
                : 'This order can no longer be cancelled.', 409);
        }
        q("UPDATE orders SET status = 'CANCELLED', cancelled_at = NOW(), cancelled_by = ?, cancel_source = 'student',
                 cancel_reason = 'Cancelled by student', active_user_id = NULL WHERE id = ?", [$user['id'], $orderId]);
        restore_stock($orderId);
        audit('order.student_cancel', 'order', $o['order_code'], ['order_id' => $orderId], $user);
    });
}

/** Manager-only permanent deletion, protected by a separate authorization code. */
function delete_order_permanently(array $actor, int $orderId, string $code, string $reason): void
{
    if ($actor['role_code'] !== 'manager') throw new AppError('Only managers can permanently delete orders.', 403);
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) throw new AppError('Please give a reason (at least 5 characters).');
    $bucket = 'delcode:' . $actor['id'];
    if (rate_limited($bucket, 5, 900)) throw new AppError('Too many wrong codes. Try again in 15 minutes.', 429);
    $hash = (string) env('MANAGER_DELETE_CODE_HASH', '');
    if ($hash === '' || !password_verify($code, $hash)) {
        rate_hit($bucket);
        audit('order.delete_denied', 'order', (string) $orderId, ['reason' => 'bad authorization code'], $actor);
        throw new AppError('Manager authorization code is incorrect.', 403);
    }
    tx(function () use ($actor, $orderId, $reason) {
        $o = q_one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$o) throw new AppError('Order not found.', 404);
        if (in_array($o['status'], ACTIVE_STATUSES, true)) restore_stock($orderId);
        $snapshot = order_public($o, false);
        audit('order.deleted_permanently', 'order', $o['order_code'], [
            'order_id' => $orderId, 'order_date' => $o['order_date'], 'status' => $o['status'],
            'total' => (float) $o['total_amount'], 'reason' => $reason, 'snapshot' => $snapshot,
        ], $actor);
        q('DELETE FROM orders WHERE id = ?', [$orderId]); // items, components, payment cascade
    });
}
