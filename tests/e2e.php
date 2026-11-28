<?php
/**
 * End-to-end workflow test against a running server.
 *   php -S 127.0.0.1:8000 -t public   (in another terminal)
 *   php tests/e2e.php [http://127.0.0.1:8000]
 * Uses the local dev student login (APP_ENV=local, no Google credentials).
 * WARNING: resets the database (runs bin/install.php --yes).
 */
require __DIR__ . '/../src/bootstrap.php';

$BASE = $argv[1] ?? 'http://127.0.0.1:8000';
passthru('php ' . escapeshellarg(APP_ROOT . '/bin/install.php') . ' --yes > /dev/null');

final class Client
{
    private string $jar;
    public string $csrf = '';
    public function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'jar'); }
    public function req(string $method, string $path, $body = null, bool $json = false): array
    {
        $ch = curl_init($this->base . '/' . ltrim($path, '/'));
        $h = ['Accept: ' . ($json ? 'application/json' : 'text/html'), 'X-CSRF-Token: ' . $this->csrf];
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HEADER => false]);
        if ($body !== null) {
            if ($json) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
            else curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($body + ['_csrf' => $this->csrf]));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $loc = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        if (preg_match('/name="csrf-token" content="([^"]+)"/', (string) $res, $m)) $this->csrf = $m[1];
        elseif (preg_match('/name="_csrf" value="([^"]+)"/', (string) $res, $m)) $this->csrf = $m[1];
        return ['code' => $code, 'body' => (string) $res, 'json' => json_decode((string) $res, true), 'loc' => $loc];
    }
    public function get(string $p, bool $json = false) { return $this->req('GET', $p, null, $json); }
    public function post(string $p, array $b) { return $this->req('POST', $p, $b, false); }
    public function api(string $p, ?array $b = null) { return $this->req($b === null ? 'GET' : 'POST', $p, $b, true); }
}

$pass = 0; $fail = 0;
function check(string $label, bool $ok, string $extra = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? "  \033[32m✔\033[0m " : "  \033[31m✘\033[0m ") . $label . ($ok || !$extra ? '' : "  → $extra") . "\n";
}
function studentLogin(Client $c, string $email, string $name, string $sn): void
{
    $c->get('login.php');
    $c->post('auth/dev-login.php', ['email' => $email, 'name' => $name]);
    $c->get('register.php');
    $c->post('register.php', ['student_number' => $sn, 'consent' => 1]);
    $c->get('index.php');
}

echo "\n1. Student sign-in\n";
$bad = new Client($BASE);
$bad->get('login.php');
$r = $bad->post('auth/dev-login.php', ['email' => 'someone@gmail.com', 'name' => 'Outsider']);
check('Non-CIIT email is rejected', (bool) ($bad->get('login.php')['body'] && str_contains($bad->get('login.php')['body'], 'school account')) || $r['code'] === 302);
$row = q_one("SELECT * FROM users WHERE email = 'someone@gmail.com'");
check('No account created for non-CIIT domain', $row === null);

$stu = new Client($BASE);
$stu->get('login.php');
$r = $stu->post('auth/dev-login.php', ['email' => 'hiero.villacorta@ciit.edu.ph', 'name' => 'Hiero Villacorta']);
check('CIIT student redirected to registration', str_ends_with((string) $r['loc'], 'register.php'), (string) $r['loc']);
$stu->get('register.php');
$r = $stu->post('register.php', ['student_number' => '2024-00123', 'consent' => 1]);
check('Student number saved → redirected to homepage', str_ends_with((string) $r['loc'], 'index.php'), (string) $r['loc']);
$dupStu = new Client($BASE);
$dupStu->get('login.php'); $dupStu->post('auth/dev-login.php', ['email' => 'other@ciit.ehu.ph', 'name' => 'Other Student']);
$dupStu->get('register.php'); $r = $dupStu->post('register.php', ['student_number' => '2024-00123', 'consent' => 1]);
check('Duplicate student number blocked (and @ciit.ehu.ph domain accepted)', $r['code'] === 200 && str_contains($r['body'], 'already registered'));

echo "\n2. Browse menu\n";
$home = $stu->get('index.php');
check('Homepage loads with products', $home['code'] === 200 && substr_count($home['body'], 'p-card') >= 10);
check('Only Meals / Snacks / Drinks categories', !preg_match('/Party Tray|Catering|Sizzling|Paluto/i', $home['body']) && str_contains($home['body'], 'Snacks'));
check('₱80 meal shown', str_contains($home['body'], '₱80'));

echo "\n3. Meal with two ulam\n";
$r = $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 1, 'qty' => 1, 'components' => [1]]);
check('Meal with 1 ulam rejected', $r['code'] === 422, json_encode($r['json']));
$r = $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 1, 'qty' => 1, 'components' => [2, 2]]);
check('Same ulam twice rejected', $r['code'] === 422);
$r = $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 1, 'qty' => 1, 'components' => [1, 2, 3]]);
check('Three ulam rejected', $r['code'] === 422);
$r = $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 1, 'qty' => 1, 'components' => [1, 2]]);
check('Meal with Sinigang + Adobo added', $r['code'] === 200 && $r['json']['cart']['total'] == 80, json_encode($r['json']));
$r = $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 8, 'qty' => 6]);
check('More than 5 units of one product rejected', $r['code'] === 422);
$stu->api('api/cart.php', ['action' => 'add', 'product_id' => 8, 'qty' => 1]);   // Mango shake 65
$r = $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 2, 'qty' => 2]); // Musubi 2×55
check('Cart total = 80 + 65 + 110 = ₱255', $r['json']['cart']['total'] == 255, (string) ($r['json']['cart']['total'] ?? ''));
q('UPDATE products SET is_available = 0 WHERE id = 3');
$r = $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 3, 'qty' => 1]);
check('Sold-out product cannot be added', $r['code'] === 422);
q('UPDATE products SET is_available = 1 WHERE id = 3');

echo "\n4–5. Checkout + order number\n";
$stockBefore = (int) q_val('SELECT stock_qty FROM inventory WHERE product_id = 2');
$ulamBefore = (int) q_val('SELECT stock_qty FROM meal_components WHERE id = 1');
$key = uuid4();
$r = $stu->api('api/checkout.php', ['idempotency_key' => $key, 'notes' => 'less rice']);
check('Checkout succeeds', $r['code'] === 200 && !empty($r['json']['order']['code']), json_encode($r['json']));
$orderId = (int) ($r['json']['order']['id'] ?? 0);
$code = $r['json']['order']['code'] ?? '';
check("Order number format (got $code)", (bool) preg_match('/^[A-HJ-NP-Z]\d{3}$/', $code));
$r2 = $stu->api('api/checkout.php', ['idempotency_key' => $key]);
check('Duplicate submission returns the same order (no 2nd order)', ($r2['json']['order']['id'] ?? 0) === $orderId && (int) q_val('SELECT COUNT(*) FROM orders') === 1);
$o = q_one('SELECT * FROM orders WHERE id = ?', [$orderId]);
check('Order saved: total ₱255, status NEW', (float) $o['total_amount'] === 255.0 && $o['status'] === 'NEW');
$mins = (int) q_val('SELECT TIMESTAMPDIFF(MINUTE, created_at, expires_at) FROM orders WHERE id = ?', [$orderId]);
check('Server-side expiry = 60 minutes', $mins === 60, (string) $mins);
$ulam = array_column(q_all('SELECT oic.component_name FROM order_item_components oic JOIN order_items oi ON oi.id = oic.order_item_id WHERE oi.order_id = ?', [$orderId]), 'component_name');
check('Selected ulam stored with order', $ulam === ['Pork Sinigang', 'Chicken Adobo'] || $ulam === ['Chicken Adobo', 'Pork Sinigang'], implode(',', $ulam));
check('Stock reserved (musubi −2, sinigang −1)', (int) q_val('SELECT stock_qty FROM inventory WHERE product_id = 2') === $stockBefore - 2 && (int) q_val('SELECT stock_qty FROM meal_components WHERE id = 1') === $ulamBefore - 1);
$conf = $stu->get('order.php?id=' . $orderId);
check('Confirmation page shows big order number + countdown', str_contains($conf['body'], 'order-no') && str_contains($conf['body'], $code) && str_contains($conf['body'], 'id="timer"'));
$stu->api('api/cart.php', ['action' => 'add', 'product_id' => 10, 'qty' => 1]);
$r = $stu->api('api/checkout.php', ['idempotency_key' => uuid4()]);
check('Second active order blocked', $r['code'] === 409, json_encode($r['json']));

echo "\n6. Staff POS sees order\n";
$staff = new Client($BASE);
$staff->get('staff-login.php');
$r = $staff->post('staff-login.php', ['email' => 'staff.demo@glitchscafeteria.test', 'password' => 'StaffDemo123!']);
check('Staff login → POS', str_ends_with((string) $r['loc'], 'pos/index.php'), (string) $r['loc']);
$staff->get('pos/index.php');
$feed = $staff->api('api/pos-orders.php');
$card = $feed['json']['orders'][0] ?? [];
check('Order appears in live POS feed', ($card['code'] ?? '') === $code);
check('Student number masked on POS', ($card['student_number'] ?? '') === '••••0123', $card['student_number'] ?? '');
check('Countdown provided by server', ($card['seconds_left'] ?? 0) > 3500);
check('Staff blocked from manager dashboard', $staff->get('admin/index.php')['code'] === 403);
check('Staff blocked from manager order API', $staff->api('api/admin-order.php?id=' . $orderId)['code'] === 403);
$r = $staff->api('api/admin-order.php', ['id' => $orderId, 'action' => 'delete', 'code' => 'GLITCH-DELETE-2026', 'reason' => 'trying to bypass']);
check('Staff cannot delete via direct API call', $r['code'] === 403 && q_val('SELECT 1 FROM orders WHERE id = ?', [$orderId]));
check('Staff blocked from CSV export', $staff->get('admin/export.php')['code'] === 403);
$staff2csrf = $staff->csrf; $staff->csrf = 'bad';
$r = $staff->api('api/pos-action.php', ['id' => $orderId, 'action' => 'ready']);
check('Request without valid CSRF token rejected', $r['code'] === 419);
$staff->csrf = $staff2csrf;

echo "\n7. READY FOR PICKUP\n";
$r = $staff->api('api/pos-action.php', ['id' => $orderId, 'action' => 'ready']);
check('Marked READY', ($r['json']['order']['status'] ?? '') === 'READY', json_encode($r['json']));
$r = $stu->api('api/my-order.php', ['id' => $orderId, 'action' => 'cancel']);
check('Student cannot cancel once READY', $r['code'] === 409);

echo "\n8–9. Pay at counter + CLAIMED\n";
$r = $staff->api('api/pos-action.php', ['id' => $orderId, 'action' => 'claim']);
check('CLAIMED without payment confirmation rejected', $r['code'] === 422);
$r = $staff->api('api/pos-action.php', ['id' => $orderId, 'action' => 'claim', 'payment_confirmed' => true, 'amount' => 1]);
check('CLAIMED with payment confirmation', ($r['json']['order']['status'] ?? '') === 'CLAIMED');
$pay = q_one('SELECT * FROM payments WHERE order_id = ?', [$orderId]);
check('Payment recorded = order total (amount not editable)', $pay && (float) $pay['amount'] === 255.0);
$r = $staff->api('api/pos-action.php', ['id' => $orderId, 'action' => 'cancel']);
check('Completed transaction cannot be altered', $r['code'] === 409);
$r = $stu->api('api/my-order.php?id=' . $orderId);
check('Student sees CLAIMED', ($r['json']['order']['status'] ?? '') === 'CLAIMED');

echo "\n10. 60-minute expiry\n";
$stu->api('api/cart.php', ['action' => 'set', 'line_id' => (int) q_val('SELECT id FROM cart_items LIMIT 1'), 'qty' => 0]);
$stu->api('api/cart.php', ['action' => 'add', 'product_id' => 1, 'qty' => 2, 'components' => [4, 7]]);
$r = $stu->api('api/checkout.php', ['idempotency_key' => uuid4()]);
$exp = (int) ($r['json']['order']['id'] ?? 0);
check('New order placed after claim', $exp > 0, json_encode($r['json']));
$cal = (int) q_val('SELECT stock_qty FROM meal_components WHERE id = 4');
q('UPDATE orders SET created_at = created_at - INTERVAL 61 MINUTE, expires_at = expires_at - INTERVAL 61 MINUTE WHERE id = ?', [$exp]);
$feed = $staff->api('api/pos-orders.php');
check('Expired order removed from staff queue', !in_array($exp, array_column($feed['json']['orders'], 'id'), true));
check('Order status = EXPIRED and kept in history', q_val('SELECT status FROM orders WHERE id = ?', [$exp]) === 'EXPIRED');
check('Reserved ulam stock restored (+2 Caldereta)', (int) q_val('SELECT stock_qty FROM meal_components WHERE id = 4') === $cal + 2);
check('Expiry recorded in audit log', (bool) q_val("SELECT 1 FROM audit_logs WHERE action = 'order.expired'"));

echo "\nAbuse prevention\n";
save_setting('checkout_rate_limit', '50', null);
for ($i = 0; $i < 3; $i++) {
    $stu->api('api/cart.php', ['action' => 'add', 'product_id' => 14, 'qty' => 1]);
    $r = $stu->api('api/checkout.php', ['idempotency_key' => uuid4()]);
    $stu->api('api/my-order.php', ['id' => $r['json']['order']['id'] ?? 0, 'action' => 'cancel']);
}
$stu->api('api/cart.php', ['action' => 'add', 'product_id' => 14, 'qty' => 1]);
$r = $stu->api('api/checkout.php', ['idempotency_key' => uuid4()]);
check('Cooldown after 3 cancellations', $r['code'] === 429 && str_contains($r['json']['error'] ?? '', 'cancelled'), json_encode($r['json']));
save_setting('checkout_rate_limit', '2', null);
$rl = new Client($BASE); studentLogin($rl, 'rate.test@ciit.edu.ph', 'Rate Tester', '2023-99999');
for ($i = 0; $i < 2; $i++) $rl->api('api/checkout.php', ['idempotency_key' => uuid4()]);   // empty-cart attempts still count
$rl->api('api/cart.php', ['action' => 'add', 'product_id' => 14, 'qty' => 1]);
$r = $rl->api('api/checkout.php', ['idempotency_key' => uuid4()]);
check('Checkout rate limit (2 per window) enforced', $r['code'] === 429 && str_contains($r['json']['error'] ?? '', 'Too many'), json_encode($r['json']));
save_setting('checkout_rate_limit', '5', null);
check('Cancelled orders preserved', (int) q_val("SELECT COUNT(*) FROM orders WHERE status = 'CANCELLED'") === 3);
$r = $stu->get('admin/index.php');
check('Student blocked from manager pages', $r['code'] === 403);
check('Student blocked from POS API', $stu->api('api/pos-orders.php')['code'] === 403);
$atk = new Client($BASE); $atk->get('staff-login.php');
for ($i = 0; $i < 5; $i++) $atk->post('staff-login.php', ['email' => 'manager.demo@glitchscafeteria.test', 'password' => 'wrong' . $i]);
$atk->get('staff-login.php');
$r = $atk->post('staff-login.php', ['email' => 'manager.demo@glitchscafeteria.test', 'password' => 'ManagerDemo123!']);
check('Login rate limiting locks after 5 failures', $r['code'] === 200 && str_contains($r['body'], 'Too many failed attempts'));
q('DELETE FROM login_attempts');

echo "\n11. Manager reports + protected deletion\n";
$mgr = new Client($BASE);
$mgr->get('staff-login.php');
$r = $mgr->post('staff-login.php', ['email' => 'manager.demo@glitchscafeteria.test', 'password' => 'ManagerDemo123!']);
check('Manager login → dashboard', str_ends_with((string) $r['loc'], 'admin/index.php'));
$ov = $mgr->get('admin/index.php');
check('Overview shows today\'s sales ₱255.00', str_contains($ov['body'], '₱255.00'));
check('Top sellers list Student Meal', str_contains($ov['body'], 'Student Meal'));
foreach (['admin/orders.php', 'admin/orders.php?status=CLAIMED&q=' . $code, 'admin/menu.php', 'admin/availability.php', 'admin/settings.php', 'pos/index.php'] as $p) {
    $x = $mgr->get($p);
    check("Manager page OK: $p", $x['code'] === 200 && !preg_match('/(Fatal error|Warning:|Notice:|Deprecated:)/', $x['body']), substr(strip_tags($x['body']), 0, 200));
}
$csv = $mgr->get('admin/export.php');
check('CSV export contains claimed order', str_contains($csv['body'], $code) && str_contains($csv['body'], 'CLAIMED'));
$d = $mgr->api('api/admin-order.php?id=' . $orderId);
check('Manager order details show full student number', ($d['json']['order']['student_number'] ?? '') === '2024-00123');
$r = $mgr->api('api/admin-order.php', ['id' => $exp, 'action' => 'delete', 'code' => 'wrong-code', 'reason' => 'test cleanup']);
check('Delete with wrong authorization code refused', $r['code'] === 403 && q_val('SELECT 1 FROM orders WHERE id = ?', [$exp]));
$r = $mgr->api('api/admin-order.php', ['id' => $exp, 'action' => 'delete', 'code' => 'GLITCH-DELETE-2026', 'reason' => 'duplicate test order']);
check('Delete with correct code succeeds', ($r['json']['deleted'] ?? false) === true && !q_val('SELECT 1 FROM orders WHERE id = ?', [$exp]));
$log = q_one("SELECT * FROM audit_logs WHERE action = 'order.deleted_permanently' ORDER BY id DESC LIMIT 1");
check('Deletion audited with manager, order no., reason', $log && $log['user_email'] === 'manager.demo@glitchscafeteria.test' && str_contains($log['details'], 'duplicate test order'));

echo "\nMenu management\n";
$mgr->get('admin/menu.php');
$r = $mgr->post('admin/menu.php', ['action' => 'save_product', 'id' => 1, 'name' => 'Student Meal', 'category_id' => 1, 'price' => 120, 'is_available' => 1]);
check('Standard meal price stays ₱80 even if edited', (float) q_val('SELECT price FROM products WHERE id = 1') === 80.0);
$r = $mgr->post('admin/menu.php', ['action' => 'save_product', 'name' => 'Chicken Empanada', 'category_id' => 2, 'price' => 38, 'stock_qty' => 10, 'is_available' => 1]);
check('Manager can add a snack', (bool) q_val("SELECT 1 FROM products WHERE name = 'Chicken Empanada' AND price = 38"));
$r = $mgr->api('api/availability.php', ['type' => 'product', 'id' => 9, 'available' => false]);
check('Availability toggle → SOLD OUT', (int) q_val('SELECT is_available FROM products WHERE id = 9') === 0);
$r = $staff->api('api/availability.php', ['type' => 'component', 'id' => 5, 'available' => false]);
check('Staff can mark ulam SOLD OUT', (int) q_val('SELECT is_available FROM meal_components WHERE id = 5') === 0);

echo "\n" . ($fail ? "\033[31m$fail failed\033[0m, " : '') . "\033[32m$pass passed\033[0m\n";
exit($fail ? 1 : 0);
