<?php
require __DIR__ . '/../../src/bootstrap.php';

$user = require_role(['manager']);

function save_upload(?array $file): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) throw new AppError('Image upload failed (code ' . $file['error'] . ').');
    if ($file['size'] > 3 * 1024 * 1024) throw new AppError('Image must be 3 MB or smaller.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($file['tmp_name'])) throw new AppError('Upload a JPG, PNG or WEBP image.');
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    $dir = PUBLIC_ROOT . '/uploads/products';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (!move_uploaded_file($file['tmp_name'], "$dir/$name")) throw new AppError('Could not save the image.');
    return "uploads/products/$name";
}

if (is_post()) {
    verify_csrf();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'save_product') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $desc = trim((string) ($_POST['description'] ?? ''));
            $cat = (int) ($_POST['category_id'] ?? 0);
            $price = round((float) ($_POST['price'] ?? 0), 2);
            $stockRaw = trim((string) ($_POST['stock_qty'] ?? ''));
            $stock = $stockRaw === '' ? null : max(0, min(9999, (int) $stockRaw));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 120) throw new AppError('Name must be 2–120 characters.');
            if (!q_val('SELECT 1 FROM menu_categories WHERE id = ?', [$cat])) throw new AppError('Choose a category.');
            if ($price <= 0 || $price > 10000) throw new AppError('Enter a valid price.');
            $existing = $id ? q_one('SELECT * FROM products WHERE id = ? AND is_archived = 0', [$id]) : null;
            if ($id && !$existing) throw new AppError('Item not found.');
            if ($existing && (int) $existing['is_standard_meal'] === 1) {
                $price = (float) setting_int('standard_meal_price', 80);   // standard meal stays ₱80
                $cat = (int) $existing['category_id'];
            }
            $isMeal = $existing ? (int) $existing['is_meal'] : ((int) q_val("SELECT slug = 'meals' FROM menu_categories WHERE id = ?", [$cat]));
            $img = save_upload($_FILES['image'] ?? null);
            tx(function () use ($id, $existing, $name, $desc, $cat, $price, $stock, $img, $isMeal, $user) {
                $vals = [$cat, $name, mb_substr($desc, 0, 500) ?: null, $price, !empty($_POST['is_available']) ? 1 : 0, !empty($_POST['is_featured']) ? 1 : 0];
                if ($existing) {
                    q('UPDATE products SET category_id=?, name=?, description=?, price=?, is_available=?, is_featured=?' . ($img ? ', image_path=?' : '') . ' WHERE id=?',
                      array_merge($vals, $img ? [$img] : [], [$id]));
                    if ((float) $existing['price'] !== $price) {
                        audit('product.price_changed', 'product', $id, ['name' => $name, 'from' => (float) $existing['price'], 'to' => $price], $user);
                    }
                } else {
                    q('INSERT INTO products (category_id, name, description, price, is_available, is_featured, image_path, is_meal) VALUES (?,?,?,?,?,?,?,?)',
                      array_merge($vals, [$img, $isMeal]));
                    $id = (int) db()->lastInsertId();
                }
                q('INSERT INTO inventory (product_id, stock_qty) VALUES (?,?) ON DUPLICATE KEY UPDATE stock_qty = VALUES(stock_qty)', [$id, $stock]);
                audit($existing ? 'product.updated' : 'product.created', 'product', $id, ['name' => $name, 'price' => $price], $user);
            });
            flash('success', 'Saved “' . $name . '”.');
        } elseif ($a === 'archive_product') {
            $p = q_one('SELECT * FROM products WHERE id = ?', [(int) $_POST['id']]);
            if (!$p) throw new AppError('Item not found.');
            if ((int) $p['is_standard_meal'] === 1) throw new AppError('The standard ₱80 student meal cannot be removed. Mark it sold out instead.');
            q('UPDATE products SET is_archived = 1, is_available = 0 WHERE id = ?', [$p['id']]);
            q('DELETE FROM cart_items WHERE product_id = ?', [$p['id']]);
            audit('product.archived', 'product', $p['id'], ['name' => $p['name']], $user);
            flash('success', 'Removed “' . $p['name'] . '” from the menu. Past orders keep their records.');
        } elseif ($a === 'save_component') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $stockRaw = trim((string) ($_POST['stock_qty'] ?? ''));
            $stock = $stockRaw === '' ? null : max(0, min(9999, (int) $stockRaw));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 120) throw new AppError('Ulam name must be 2–120 characters.');
            $img = save_upload($_FILES['image'] ?? null);
            $desc = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 255) ?: null;
            $avail = !empty($_POST['is_available']) ? 1 : 0;
            if ($id) {
                q('UPDATE meal_components SET name=?, description=?, stock_qty=?, is_available=?' . ($img ? ', image_path=?' : '') . ' WHERE id=? AND is_archived=0',
                  array_merge([$name, $desc, $stock, $avail], $img ? [$img] : [], [$id]));
            } else {
                q('INSERT INTO meal_components (name, description, stock_qty, is_available, image_path) VALUES (?,?,?,?,?)', [$name, $desc, $stock, $avail, $img]);
                $id = (int) db()->lastInsertId();
            }
            audit('component.saved', 'component', $id, ['name' => $name], $user);
            flash('success', 'Saved ulam “' . $name . '”.');
        } elseif ($a === 'archive_component') {
            $c = q_one('SELECT * FROM meal_components WHERE id = ?', [(int) $_POST['id']]);
            if (!$c) throw new AppError('Ulam not found.');
            q('UPDATE meal_components SET is_archived = 1, is_available = 0 WHERE id = ?', [$c['id']]);
            q('DELETE ci FROM cart_items ci JOIN cart_item_components cic ON cic.cart_item_id = ci.id WHERE cic.component_id = ?', [$c['id']]);
            audit('component.archived', 'component', $c['id'], ['name' => $c['name']], $user);
            flash('success', 'Removed ulam “' . $c['name'] . '”.');
        } elseif ($a === 'save_category') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 60) throw new AppError('Category name must be 2–60 characters.');
            q('UPDATE menu_categories SET name = ?, description = ?, sort_order = ?, is_active = ? WHERE id = ?',
              [$name, mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 255), (int) ($_POST['sort_order'] ?? 0), !empty($_POST['is_active']) ? 1 : 0, $id]);
            audit('category.updated', 'category', $id, ['name' => $name], $user);
            flash('success', 'Category updated.');
        }
    } catch (AppError $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/menu.php' . (!empty($_GET['cat']) ? '?cat=' . urlencode($_GET['cat']) : ''));
}

$catFilter = $_GET['cat'] ?? 'all';
$categories = q_all('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_archived = 0) n FROM menu_categories c ORDER BY sort_order');
$products = q_all('SELECT p.*, c.name category, c.slug, i.stock_qty FROM products p JOIN menu_categories c ON c.id = p.category_id
                     LEFT JOIN inventory i ON i.product_id = p.id WHERE p.is_archived = 0'
                  . ($catFilter !== 'all' ? ' AND c.slug = ?' : '') . ' ORDER BY c.sort_order, p.sort_order, p.name',
                  $catFilter !== 'all' ? [$catFilter] : []);
$components = q_all('SELECT * FROM meal_components WHERE is_archived = 0 ORDER BY sort_order, name');
$mealPrice = setting_int('standard_meal_price', 80);
$allCount = array_sum(array_column($categories, 'n'));

render('admin_start', ['user' => $user, 'active' => 'menu', 'title' => 'Menu', 'crumb' => 'Whoow Sabaw · Menu',
    'topRight' => '<button class="btn btn-primary" data-new-product>' . icon('plus') . ' New item</button>']);
?>
<div class="card" style="margin-bottom:16px">
  <div class="toolbar">
    <div class="filters">
      <a class="chip <?= $catFilter === 'all' ? 'active' : '' ?>" href="?">All <span class="n"><?= $allCount ?></span></a>
      <?php foreach ($categories as $c): ?><a class="chip <?= $catFilter === $c['slug'] ? 'active' : '' ?>" href="?cat=<?= e($c['slug']) ?>"><?= e($c['name']) ?> <span class="n"><?= (int) $c['n'] ?></span></a><?php endforeach; ?>
    </div>
    <div class="spacer"></div>
    <label class="search-box"><?= icon('search') ?><input id="menuSearch" placeholder="Search items"></label>
  </div>
  <div class="table-wrap">
    <table class="table" id="menuTable">
      <thead><tr><th>Item</th><th>Category</th><th>Price</th><th>Stock</th><th>Available</th><th style="text-align:right">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($products as $p): $price = (int) $p['is_standard_meal'] ? $mealPrice : $p['price']; ?>
        <tr data-name="<?= e(strtolower($p['name'])) ?>">
          <td><div style="display:flex;gap:12px;align-items:center"><img class="thumb" src="<?= e(img_url($p['image_path'])) ?>" alt="">
            <div><b><?= e($p['name']) ?></b><?php if ((int) $p['is_featured']): ?> <span class="pill st-NEW" style="font-size:10px">Featured</span><?php endif; ?>
              <div class="small muted" style="max-width:360px"><?= e($p['description']) ?></div></div></div></td>
          <td><?= e($p['category']) ?><?= (int) $p['is_meal'] ? '<div class="small muted">2 ulam required</div>' : '' ?></td>
          <td><b><?= peso0($price) ?></b><?= (int) $p['is_standard_meal'] ? '<div class="small muted">Fixed price</div>' : '' ?></td>
          <td><?= $p['stock_qty'] === null ? '<span class="muted">Not tracked</span>' : ((int) $p['stock_qty'] === 0 ? '<span class="pill pill-red">0</span>' : (int) $p['stock_qty']) ?></td>
          <td><label class="switch"><input type="checkbox" data-toggle="product" data-id="<?= (int) $p['id'] ?>" <?= (int) $p['is_available'] ? 'checked' : '' ?>><span class="slider"></span></label></td>
          <td style="text-align:right;white-space:nowrap">
            <button class="icon-btn" title="Edit" data-edit-product='<?= e(json_encode(['id' => (int) $p['id'], 'name' => $p['name'], 'description' => $p['description'], 'category_id' => (int) $p['category_id'], 'price' => (float) $price, 'stock_qty' => $p['stock_qty'], 'is_available' => (int) $p['is_available'], 'is_featured' => (int) $p['is_featured'], 'standard' => (int) $p['is_standard_meal'], 'image' => img_url($p['image_path'])])) ?>'><?= icon('edit') ?></button>
            <?php if (!(int) $p['is_standard_meal']): ?>
            <form method="post" style="display:inline" data-confirm="Remove “<?= e($p['name']) ?>” from the menu? Past orders keep their records.">
              <?= csrf_field() ?><input type="hidden" name="action" value="archive_product"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <button class="icon-btn" title="Delete" style="color:var(--red)"><?= icon('trash') ?></button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$products): ?><tr><td colspan="6" class="empty">No items in this category yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head"><div><h3>Meal ulam (₱<?= $mealPrice ?> student meal)</h3><div class="small muted">Students pick exactly two per meal</div></div>
      <button class="btn btn-ghost btn-sm" data-new-component><?= icon('plus') ?> Add ulam</button></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Ulam</th><th>Servings left</th><th>Available</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($components as $c): ?>
        <tr>
          <td><div style="display:flex;gap:10px;align-items:center"><img class="thumb" src="<?= e(img_url($c['image_path'])) ?>" alt=""><div><b><?= e($c['name']) ?></b><div class="small muted"><?= e($c['description']) ?></div></div></div></td>
          <td><?= $c['stock_qty'] === null ? '<span class="muted">Not tracked</span>' : (int) $c['stock_qty'] ?></td>
          <td><label class="switch"><input type="checkbox" data-toggle="component" data-id="<?= (int) $c['id'] ?>" <?= (int) $c['is_available'] ? 'checked' : '' ?>><span class="slider"></span></label></td>
          <td style="text-align:right;white-space:nowrap">
            <button class="icon-btn" data-edit-component='<?= e(json_encode(['id' => (int) $c['id'], 'name' => $c['name'], 'description' => $c['description'], 'stock_qty' => $c['stock_qty'], 'is_available' => (int) $c['is_available']])) ?>'><?= icon('edit') ?></button>
            <form method="post" style="display:inline" data-confirm="Remove ulam “<?= e($c['name']) ?>”?"><?= csrf_field() ?><input type="hidden" name="action" value="archive_component"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="icon-btn" style="color:var(--red)"><?= icon('trash') ?></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Categories</h3><div class="small muted">The menu uses three categories: Meals, Snacks and Drinks</div></div></div>
    <div class="card-pad">
      <?php foreach ($categories as $c): ?>
        <form method="post" class="toggle-row" style="gap:8px;flex-wrap:wrap">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_category"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <input class="input" name="name" value="<?= e($c['name']) ?>" style="flex:1;min-width:110px" aria-label="Category name">
          <input class="input" name="sort_order" type="number" value="<?= (int) $c['sort_order'] ?>" style="width:70px" aria-label="Sort order" title="Sort order">
          <label class="switch" title="Visible to students"><input type="checkbox" name="is_active" value="1" <?= (int) $c['is_active'] ? 'checked' : '' ?>><span class="slider"></span></label>
          <input class="input" name="description" value="<?= e($c['description']) ?>" style="flex-basis:100%" aria-label="Description">
          <button class="btn btn-ghost btn-sm">Save</button>
        </form>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Product modal -->
<div class="overlay" id="mOverlay"></div>
<div class="modal" id="productModal">
  <form class="modal-card" method="post" enctype="multipart/form-data">
    <div class="drawer-head"><h3 id="pmTitle">New item</h3><button type="button" class="icon-btn" data-close-modal><?= icon('x') ?></button></div>
    <div class="drawer-body">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_product"><input type="hidden" name="id" id="pmId">
      <div class="form-grid">
        <label class="field full"><span>Name</span><input class="input" name="name" id="pmName" required maxlength="120"></label>
        <label class="field"><span>Category</span><select class="input" name="category_id" id="pmCat"><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Price (₱)</span><input class="input" name="price" id="pmPrice" type="number" step="0.01" min="1" required></label>
        <label class="field full"><span>Description</span><textarea class="input" name="description" id="pmDesc" maxlength="500"></textarea></label>
        <label class="field"><span>Stock (blank = not tracked)</span><input class="input" name="stock_qty" id="pmStock" type="number" min="0"></label>
        <label class="field"><span>Image (JPG/PNG/WEBP, ≤3 MB)</span><input class="input" name="image" type="file" accept="image/jpeg,image/png,image/webp"></label>
      </div>
      <p class="small muted hidden" id="pmStdNote">This is the standard student meal — its price is fixed at ₱<?= $mealPrice ?> and is set in Settings.</p>
      <div class="toggle-row"><div><b>Available</b><small>Students can order it now</small></div><label class="switch"><input type="checkbox" name="is_available" id="pmAvail" value="1" checked><span class="slider"></span></label></div>
      <div class="toggle-row"><div><b>Featured</b><small>Show under “Customer favorites”</small></div><label class="switch"><input type="checkbox" name="is_featured" id="pmFeat" value="1"><span class="slider"></span></label></div>
    </div>
    <div class="drawer-foot" style="display:flex;gap:10px;justify-content:flex-end"><button type="button" class="btn btn-ghost" data-close-modal>Cancel</button><button class="btn btn-primary">Save item</button></div>
  </form>
</div>

<!-- Ulam modal -->
<div class="modal" id="componentModal">
  <form class="modal-card" method="post" enctype="multipart/form-data">
    <div class="drawer-head"><h3 id="cmTitle">Add ulam</h3><button type="button" class="icon-btn" data-close-modal><?= icon('x') ?></button></div>
    <div class="drawer-body">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_component"><input type="hidden" name="id" id="cmId">
      <label class="field"><span>Ulam name</span><input class="input" name="name" id="cmName" required maxlength="120"></label>
      <label class="field"><span>Short description</span><input class="input" name="description" id="cmDesc" maxlength="255"></label>
      <div class="form-grid">
        <label class="field"><span>Servings left (blank = not tracked)</span><input class="input" type="number" min="0" name="stock_qty" id="cmStock"></label>
        <label class="field"><span>Image</span><input class="input" type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
      </div>
      <div class="toggle-row"><div><b>Available today</b></div><label class="switch"><input type="checkbox" name="is_available" id="cmAvail" value="1" checked><span class="slider"></span></label></div>
    </div>
    <div class="drawer-foot" style="display:flex;gap:10px;justify-content:flex-end"><button type="button" class="btn btn-ghost" data-close-modal>Cancel</button><button class="btn btn-primary">Save ulam</button></div>
  </form>
</div>
<?php render('admin_end'); ?>
