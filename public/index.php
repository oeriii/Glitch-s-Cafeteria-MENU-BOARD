<?php
require __DIR__ . '/../src/bootstrap.php';

$user = current_user();
if (!$user) redirect('login.php');
if ($user['role_code'] !== 'student') redirect(home_for($user));
$user = require_role(['student']);

$cat = in_array($_GET['cat'] ?? '', ['meals', 'snacks', 'drinks'], true) ? $_GET['cat'] : null;
$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
$categories = q_all('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_archived = 0) n
                       FROM menu_categories c WHERE c.is_active = 1 ORDER BY c.sort_order');
$products = catalogue($cat, $search);
$all = ($cat || $search !== '') ? catalogue() : $products;
$meal = null;
foreach ($all as $p) if ((int) $p['is_standard_meal'] === 1) { $meal = $p; break; }
$featured = array_values(array_filter($all, fn($p) => (int) $p['is_featured'] === 1 && !(int) $p['is_meal']));
$components = available_components();
$active = active_order_for((int) $user['id']);
$activeSecs = $active ? (int) q_val('SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), ?))', [$active['expires_at']]) : 0;
$cart = cart_summary((int) $user['id']);
$mealPrice = setting_int('standard_meal_price', 80);
$catIcon = ['meals' => '🍛', 'snacks' => '🥟', 'drinks' => '🥤'];
$firstName = explode(' ', $user['full_name'])[0];
$initials = strtoupper(substr($user['full_name'], 0, 1));

function product_card(array $p): string
{
    $sold = $p['sold_out'];
    $btn = (int) $p['is_meal'] === 1
        ? '<button class="add-btn" data-meal="' . (int) $p['id'] . '"' . ($sold ? ' disabled' : '') . '>' . ($sold ? 'Sold out' : 'Build meal') . '</button>'
        : '<button class="add-btn" data-add="' . (int) $p['id'] . '"' . ($sold ? ' disabled' : '') . '>' . ($sold ? 'Sold out' : '+ Add') . '</button>';
    $low = (!$sold && $p['stock_qty'] !== null && (int) $p['stock_qty'] <= 5) ? '<span class="tag">Only ' . (int) $p['stock_qty'] . ' left</span>' : '';
    return '<article class="p-card">
      <div class="p-img"><img loading="lazy" src="' . e(img_url($p['image_path'])) . '" alt="' . e($p['name']) . '">' . $low
        . ($sold ? '<div class="soldout">SOLD OUT</div>' : '') . '</div>
      <div class="p-body">
        <div class="p-cat">' . e($p['category_name']) . '</div>
        <div class="p-name">' . e($p['name']) . '</div>
        <div class="p-desc">' . e($p['description']) . '</div>
        <div class="p-foot"><span class="p-price">' . peso0($p['price']) . '</span>' . $btn . '</div>
      </div></article>';
}

render('head', ['title' => 'Order', 'bodyClass' => 'store', 'css' => ['store']]);
?>
<header class="s-header">
  <div class="s-header-in">
    <a class="s-brand" href="<?= e(url('index.php')) ?>">
      <img src="<?= e(asset('assets/img/logo.svg')) ?>" alt="">
      <div><b>WHOOW SABAW</b><small>Glitch's Cafeteria · 9F</small></div>
    </a>
    <nav class="s-nav">
      <a href="<?= e(url('index.php')) ?>" class="<?= !$cat && $search === '' ? 'active' : '' ?>">Home</a>
      <?php foreach ($categories as $c): ?>
        <a href="<?= e(url('index.php?cat=' . $c['slug'])) ?>" class="<?= $cat === $c['slug'] ? 'active' : '' ?>"><?= e($c['name']) ?></a>
      <?php endforeach; ?>
      <a href="<?= e(url('orders.php')) ?>">My orders</a>
    </nav>
    <div class="spacer"></div>
    <form class="s-search" action="<?= e(url('index.php')) ?>" role="search">
      <?= icon('search') ?>
      <input name="q" value="<?= e($search) ?>" placeholder="Search the menu…" aria-label="Search the menu">
    </form>
    <button class="cart-btn" id="openCart" type="button"><?= icon('cart') ?> Cart <span class="n" data-cart-count><?= (int) $cart['count'] ?></span></button>
    <div class="user-chip">
      <div class="avatar"><?php if ($user['avatar_url']): ?><img src="<?= e($user['avatar_url']) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><?= e($initials) ?><?php endif; ?></div>
      <div><b><?= e($user['full_name']) ?></b><small><?= e(mask_student_number($user['student_number'])) ?></small></div>
      <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button title="Sign out">Sign out</button></form>
    </div>
  </div>
</header>

<div class="s-layout">
  <!-- Left category sidebar -->
  <aside class="s-side">
    <div class="card">
      <div class="nav-label">Menu</div>
      <a class="cat <?= !$cat && $search === '' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>"><span class="ic">🏠</span>Home</a>
      <?php foreach ($categories as $c): ?>
        <a class="cat <?= $cat === $c['slug'] ? 'active' : '' ?>" href="<?= e(url('index.php?cat=' . $c['slug'])) ?>">
          <span class="ic"><?= $catIcon[$c['slug']] ?? '🍽️' ?></span><?= e($c['name']) ?><span class="n"><?= (int) $c['n'] ?></span>
        </a>
      <?php endforeach; ?>
      <a class="cat" href="<?= e(url('orders.php')) ?>"><span class="ic">🧾</span>My orders</a>
    </div>
    <div class="awake">
      <small>Pick-up counter</small>
      <h4>We’re open.</h4>
      <p><?= e(setting('opening_hours')) ?><br><?= e(setting('branch_name')) ?></p>
    </div>
  </aside>

  <!-- Center content -->
  <main>
    <?php if (setting('accepting_orders', '1') !== '1'): ?>
      <div class="alert alert-error">Online ordering is paused right now. You can still browse the menu.</div>
    <?php endif; ?>

    <?php if (!$cat && $search === ''): ?>
      <section class="hero">
        <div style="position:relative;z-index:1">
          <div class="eyebrow">Hello, <?= e($firstName) ?> · <?= e(setting('branch_name')) ?></div>
          <h1>What are you <em>craving</em> today?</h1>
          <p>Order online, then pay and claim at the 9th-floor counter. Your ₱<?= $mealPrice ?> student meal comes with rice, two ulam, fruit and a drink.</p>
          <div class="cta">
            <?php if ($meal): ?><button class="btn btn-yellow btn-lg" data-meal="<?= (int) $meal['id'] ?>" <?= $meal['sold_out'] ? 'disabled' : '' ?>>Build my ₱<?= $mealPrice ?> meal →</button><?php endif; ?>
            <a class="btn btn-lg btn-ghost-dark" href="#favorites">See favorites</a>
          </div>
        </div>
        <div class="hero-plate">
          <img src="<?= e(img_url($meal['image_path'] ?? null)) ?>" alt="Student meal">
          <div class="price-badge"><div><b>₱<?= $mealPrice ?></b><small>Student meal</small></div></div>
          <div class="hero-tag">🕐<div><b>Claim within <?= setting_int('order_expiry_minutes', 60) ?> min</b>Pay cash at the counter</div></div>
        </div>
      </section>

      <?php if ($meal): ?>
      <section class="meal-feature">
        <img src="<?= e(img_url($meal['image_path'])) ?>" alt="">
        <div class="body">
          <div class="eyebrow">Meals · Today’s ulam</div>
          <h3>Student Meal — ₱<?= $mealPrice ?></h3>
          <div class="includes"><span>🍚 Rice</span><span>🍲 Two ulam</span><span>🍉 Fruit slice</span><span>🥤 Drink</span></div>
          <p class="muted small" style="margin:0 0 10px">Available ulam today:
            <?= e(implode(' · ', array_map(fn($c) => $c['name'] . ((int) $c['can_order'] ? '' : ' (sold out)'), $components))) ?></p>
          <button class="btn btn-primary" data-meal="<?= (int) $meal['id'] ?>" <?= $meal['sold_out'] ? 'disabled' : '' ?>>Choose 2 ulam</button>
        </div>
      </section>
      <?php endif; ?>

      <div class="sec-head"><h2>Browse by category</h2></div>
      <div class="cat-chips">
        <a class="chip active" href="<?= e(url('index.php')) ?>">All</a>
        <?php foreach ($categories as $c): ?><a class="chip" href="<?= e(url('index.php?cat=' . $c['slug'])) ?>"><?= $catIcon[$c['slug']] ?? '' ?> <?= e($c['name']) ?> <span class="n"><?= (int) $c['n'] ?></span></a><?php endforeach; ?>
      </div>

      <?php if ($featured): ?>
        <div class="sec-head" id="favorites"><h2>Customer favorites</h2><span class="muted small">Most ordered this week</span></div>
        <div class="p-grid"><?php foreach ($featured as $p) echo product_card($p); ?></div>
      <?php endif; ?>

      <?php foreach ($categories as $c): $items = array_filter($all, fn($p) => $p['category_slug'] === $c['slug']); if (!$items) continue; ?>
        <div class="sec-head"><h2><?= e($c['name']) ?></h2><a class="small" href="<?= e(url('index.php?cat=' . $c['slug'])) ?>">See all →</a></div>
        <div class="p-grid"><?php foreach ($items as $p) echo product_card($p); ?></div>
      <?php endforeach; ?>

    <?php else: ?>
      <?php $curCat = null; foreach ($categories as $c) if ($c['slug'] === $cat) $curCat = $c; ?>
      <div class="sec-head">
        <div>
          <div class="eyebrow"><?= $search !== '' ? 'Search results' : 'The full menu' ?></div>
          <h2><?= $search !== '' ? '“' . e($search) . '”' : e($curCat['name'] ?? '') ?></h2>
          <?php if ($curCat && $search === ''): ?><p class="muted" style="margin:4px 0 0"><?= e($curCat['description']) ?></p><?php endif; ?>
        </div>
        <span class="muted small"><?= count($products) ?> item<?= count($products) === 1 ? '' : 's' ?></span>
      </div>
      <div class="cat-chips">
        <a class="chip <?= !$cat ? 'active' : '' ?>" href="<?= e(url('index.php' . ($search !== '' ? '?q=' . urlencode($search) : ''))) ?>">All</a>
        <?php foreach ($categories as $c): ?><a class="chip <?= $cat === $c['slug'] ? 'active' : '' ?>" href="<?= e(url('index.php?cat=' . $c['slug'] . ($search !== '' ? '&q=' . urlencode($search) : ''))) ?>"><?= $catIcon[$c['slug']] ?? '' ?> <?= e($c['name']) ?></a><?php endforeach; ?>
      </div>
      <?php if ($products): ?>
        <div class="p-grid"><?php foreach ($products as $p) echo product_card($p); ?></div>
      <?php else: ?>
        <div class="card empty">Nothing matches your search. Try another word.</div>
      <?php endif; ?>
    <?php endif; ?>
  </main>

  <!-- Right persistent cart -->
  <aside class="s-cart">
    <?php if ($active): ?>
      <a class="active-order-card" href="<?= e(url('order.php?id=' . $active['id'])) ?>">
        <small>Your active order · <?= e(status_label($active['status'])) ?></small>
        <b><?= e($active['order_code']) ?></b>
        <span class="t" data-countdown="<?= $activeSecs ?>"><?= sprintf('%02d:%02d', intdiv($activeSecs, 60), $activeSecs % 60) ?></span> left to pay & claim →
      </a>
    <?php endif; ?>
    <div class="card">
      <div class="card-head">
        <div><div class="eyebrow">Your order</div><h3><span data-cart-count><?= (int) $cart['count'] ?></span> item(s) in cart</h3></div>
      </div>
      <div class="cart-lines" data-cart-lines></div>
      <div class="cart-foot">
        <div class="row"><span>Payment</span><span>Cash at counter</span></div>
        <div class="row total"><span>Total</span><span data-cart-total><?= peso0($cart['total']) ?></span></div>
        <button class="btn btn-primary btn-lg btn-block" data-checkout <?= $cart['count'] ? '' : 'disabled' ?>>Checkout →</button>
        <div class="pickup-note">🕐 After checkout you have <b><?= setting_int('order_expiry_minutes', 60) ?> minutes</b> to pay and claim at the counter. Bring your student number.</div>
      </div>
    </div>
  </aside>
</div>

<button class="m-cartbar" id="mCartBar" type="button"><?= icon('cart') ?> <span><span data-cart-count><?= (int) $cart['count'] ?></span> item(s)</span><span class="spacer"></span><span data-cart-total><?= peso0($cart['total']) ?></span> · Checkout</button>

<!-- Ulam picker -->
<div class="overlay" id="pickerOverlay"></div>
<div class="modal" id="picker" role="dialog" aria-modal="true" aria-labelledby="pickerTitle">
  <div class="modal-card">
    <div class="picker-head">
      <div class="eyebrow">Meals · ₱<?= $mealPrice ?></div>
      <h3 id="pickerTitle">Choose your 2 ulam</h3>
      <p class="muted small" style="margin:4px 0 0">Includes rice, one slice of fruit and one drink. Pick exactly two different ulam.</p>
    </div>
    <div class="ulam-grid" id="ulamGrid"></div>
    <div class="picker-foot">
      <span class="picker-count" id="pickCount">0 of 2 selected</span>
      <span style="flex:1"></span>
      <button class="btn btn-ghost" type="button" data-close-picker>Cancel</button>
      <button class="btn btn-primary" type="button" id="addMeal" disabled>Add meal · ₱<?= $mealPrice ?></button>
    </div>
  </div>
</div>

<!-- Cart / checkout drawer -->
<div class="overlay" id="drawerOverlay"></div>
<aside class="drawer" id="drawer" aria-label="Checkout">
  <div class="drawer-head">
    <div><div class="eyebrow">Checkout</div><h3>Your cart</h3></div>
    <button class="icon-btn" type="button" data-close-drawer aria-label="Close"><?= icon('x') ?></button>
  </div>
  <div class="drawer-body">
    <div class="seg"><span class="on">Pick-up at counter</span><span>Pay cash on claim</span></div>
    <div class="co-summary" data-cart-lines></div>
    <div class="total-row" style="border-top:1px solid var(--line);margin-top:6px"><span>Total due at counter</span><span data-cart-total><?= peso0($cart['total']) ?></span></div>

    <div class="section-title" style="margin-top:22px">Customer details</div>
    <div class="form-grid">
      <label class="field"><span>Full name</span><input class="input" value="<?= e($user['full_name']) ?>" readonly></label>
      <label class="field"><span>Student number</span><input class="input" value="<?= e($user['student_number']) ?>" readonly></label>
      <label class="field full"><span>Special instructions (optional)</span><textarea class="input" id="coNotes" maxlength="200" placeholder="e.g. less rice, no ice"></textarea></label>
    </div>
    <div class="policy">
      <b>No online payment.</b> Pay in cash when you claim. Your order expires <?= setting_int('order_expiry_minutes', 60) ?> minutes after you place it.
      Max <?= max_units() ?> per item · one active order at a time.
    </div>
    <label class="check"><input type="checkbox" id="coAgree"> <span>I will pay and claim my order at the counter within <?= setting_int('order_expiry_minutes', 60) ?> minutes, and show my student number and order number.</span></label>
  </div>
  <div class="drawer-foot">
    <button class="btn btn-primary btn-lg btn-block" id="placeOrder" <?= $active ? 'disabled' : '' ?>>Place order</button>
    <?php if ($active): ?><p class="small muted" style="margin:8px 0 0;text-align:center">You already have an active order (<?= e($active['order_code']) ?>).</p><?php endif; ?>
  </div>
</aside>

<script>
window.STORE = {
  cart: <?= json_encode($cart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
  components: <?= json_encode(array_map(fn($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'description' => $c['description'], 'image' => img_url($c['image_path']), 'can_order' => (bool) $c['can_order']], $components), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
  hasActive: <?= $active ? 'true' : 'false' ?>
};
</script>
<script src="<?= e(asset('assets/js/store.js')) ?>" defer></script>
</body>
</html>
