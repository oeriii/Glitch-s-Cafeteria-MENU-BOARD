<?php
/** List / toggle AVAILABLE ⇄ SOLD OUT for products and ulam. Staff + manager. */
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['staff', 'manager']);
try {
    if (is_post()) {
        verify_csrf();
        $in = input();
        $type = $in['type'] ?? '';
        $id = (int) ($in['id'] ?? 0);
        $avail = !empty($in['available']) ? 1 : 0;
        if ($type === 'product') {
            $row = q_one('SELECT p.name, i.stock_qty FROM products p LEFT JOIN inventory i ON i.product_id = p.id WHERE p.id = ? AND p.is_archived = 0', [$id]);
            if (!$row) throw new AppError('Item not found.', 404);
            q('UPDATE products SET is_available = ? WHERE id = ?', [$avail, $id]);
        } elseif ($type === 'component') {
            $row = q_one('SELECT name, stock_qty FROM meal_components WHERE id = ? AND is_archived = 0', [$id]);
            if (!$row) throw new AppError('Ulam not found.', 404);
            q('UPDATE meal_components SET is_available = ? WHERE id = ?', [$avail, $id]);
        } else {
            throw new AppError('Unknown item type.', 400);
        }
        // Optional stock adjustment (staff can restock / zero out)
        if (array_key_exists('stock', $in) && $in['stock'] !== null && $in['stock'] !== '') {
            $stock = max(0, min(9999, (int) $in['stock']));
            if ($type === 'product') q('INSERT INTO inventory (product_id, stock_qty) VALUES (?,?) ON DUPLICATE KEY UPDATE stock_qty = VALUES(stock_qty)', [$id, $stock]);
            else q('UPDATE meal_components SET stock_qty = ? WHERE id = ?', [$stock, $id]);
        }
        audit('availability.' . ($avail ? 'available' : 'sold_out'), $type, $id, ['name' => $row['name']], $user);
    }
    $products = q_all('SELECT p.id, p.name, p.image_path, p.is_available, i.stock_qty, c.name category
                         FROM products p JOIN menu_categories c ON c.id = p.category_id LEFT JOIN inventory i ON i.product_id = p.id
                        WHERE p.is_archived = 0 ORDER BY c.sort_order, p.sort_order, p.name');
    $components = q_all('SELECT id, name, image_path, is_available, stock_qty FROM meal_components WHERE is_archived = 0 ORDER BY sort_order, name');
    $map = fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'image' => img_url($r['image_path']),
        'available' => (int) $r['is_available'] === 1, 'stock' => $r['stock_qty'] === null ? null : (int) $r['stock_qty'],
        'category' => $r['category'] ?? 'Ulam'];
    json_out(['ok' => true, 'products' => array_map($map, $products), 'components' => array_map($map, $components)]);
} catch (AppError $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], $e->status);
}
