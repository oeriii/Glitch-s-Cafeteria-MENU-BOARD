<?php
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['manager']);
$products = q_all('SELECT p.*, c.name category, i.stock_qty FROM products p JOIN menu_categories c ON c.id = p.category_id
                     LEFT JOIN inventory i ON i.product_id = p.id WHERE p.is_archived = 0 ORDER BY c.sort_order, p.sort_order, p.name');
$components = q_all('SELECT * FROM meal_components WHERE is_archived = 0 ORDER BY sort_order, name');
$soldOut = count(array_filter($products, fn($p) => !(int) $p['is_available'] || ($p['stock_qty'] !== null && (int) $p['stock_qty'] === 0)));

render('admin_start', ['user' => $user, 'active' => 'availability', 'title' => 'Availability', 'crumb' => 'Whoow Sabaw · Availability',
    'topRight' => '<span class="pill ' . ($soldOut ? 'pill-red' : 'pill-green') . '" style="font-size:12px;padding:6px 12px">' . $soldOut . ' item(s) sold out</span>']);

$row = function (string $type, array $r, string $sub) { ?>
  <tr>
    <td><div style="display:flex;gap:12px;align-items:center"><img class="thumb" src="<?= e(img_url($r['image_path'])) ?>" alt=""><div><b><?= e($r['name']) ?></b><div class="small muted"><?= e($sub) ?></div></div></div></td>
    <td><form class="filters" data-stock="<?= $type ?>" data-id="<?= (int) $r['id'] ?>" style="align-items:center">
      <input class="input" type="number" min="0" name="stock" value="<?= $r['stock_qty'] === null ? '' : (int) $r['stock_qty'] ?>" placeholder="Not tracked" style="width:120px" aria-label="Stock">
      <button class="btn btn-ghost btn-sm">Update</button></form></td>
    <td>
      <?php $out = !(int) $r['is_available'] || ($r['stock_qty'] !== null && (int) $r['stock_qty'] === 0); ?>
      <span class="pill <?= $out ? 'pill-red' : 'pill-green' ?>" data-state><?= $out ? 'SOLD OUT' : 'AVAILABLE' ?></span>
    </td>
    <td style="text-align:right"><label class="switch"><input type="checkbox" data-toggle="<?= $type ?>" data-id="<?= (int) $r['id'] ?>" <?= (int) $r['is_available'] ? 'checked' : '' ?>><span class="slider"></span></label></td>
  </tr>
<?php };
?>
<div class="grid-2" style="grid-template-columns:1.4fr 1fr">
  <div class="card">
    <div class="card-head"><h3>Menu items</h3><span class="small muted">Toggle = available / sold out · stock auto-reserves on checkout</span></div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Item</th><th>Stock</th><th>Status</th><th style="text-align:right">Available</th></tr></thead>
      <tbody><?php foreach ($products as $p) $row('product', $p, $p['category'] . ' · ' . peso0((int) $p['is_standard_meal'] ? setting_int('standard_meal_price', 80) : $p['price'])); ?></tbody></table></div>
  </div>
  <div class="card">
    <div class="card-head"><h3>Today’s ulam</h3><span class="small muted">Servings left</span></div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Ulam</th><th>Servings</th><th>Status</th><th style="text-align:right">On</th></tr></thead>
      <tbody><?php foreach ($components as $c) $row('component', $c, 'Meal component'); ?></tbody></table></div>
  </div>
</div>
<?php render('admin_end'); ?>
