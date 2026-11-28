<?php
require __DIR__ . '/../../src/bootstrap.php';
require APP_ROOT . '/src/retention.php';

$user = require_role(['manager']);

if (is_post()) {
    verify_csrf();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'branch') {
            foreach (['cafeteria_name' => 120, 'branch_name' => 120, 'branch_address' => 200, 'contact_number' => 40, 'opening_hours' => 120, 'pickup_note' => 300] as $k => $max) {
                $v = trim((string) ($_POST[$k] ?? ''));
                if ($v === '' && in_array($k, ['cafeteria_name', 'branch_name'], true)) throw new AppError('Cafeteria and branch names are required.');
                save_setting($k, mb_substr($v, 0, $max), (int) $user['id']);
            }
            audit('settings.branch', 'settings', null, [], $user);
            flash('success', 'Branch details saved.');
        } elseif ($a === 'notifications') {
            foreach (['notify_new_order_sound', 'notify_low_stock', 'notify_expiry_warning'] as $k) save_setting($k, !empty($_POST[$k]) ? '1' : '0', (int) $user['id']);
            save_setting('low_stock_threshold', (string) max(0, min(100, (int) ($_POST['low_stock_threshold'] ?? 5))), (int) $user['id']);
            audit('settings.notifications', 'settings', null, [], $user);
            flash('success', 'Notification preferences saved.');
        } elseif ($a === 'rules') {
            $rules = [
                'order_expiry_minutes' => [5, 240], 'max_units_per_product' => [1, 20], 'checkout_rate_limit' => [1, 50],
                'checkout_rate_window_min' => [1, 120], 'cancel_limit' => [0, 20], 'cancel_window_hours' => [1, 168], 'cancel_cooldown_minutes' => [0, 1440],
            ];
            $changes = [];
            foreach ($rules as $k => [$min, $max]) {
                $v = (int) ($_POST[$k] ?? 0);
                if ($v < $min || $v > $max) throw new AppError("Value for “" . str_replace('_', ' ', $k) . "” must be between $min and $max.");
                if ((string) $v !== setting($k)) $changes[$k] = [setting($k), $v];
                save_setting($k, (string) $v, (int) $user['id']);
            }
            $acc = !empty($_POST['accepting_orders']) ? '1' : '0';
            if ($acc !== setting('accepting_orders')) $changes['accepting_orders'] = [setting('accepting_orders'), $acc];
            save_setting('accepting_orders', $acc, (int) $user['id']);
            audit('settings.order_rules', 'settings', null, $changes, $user);
            flash('success', 'Order rules saved. New values apply to new orders.');
        } elseif ($a === 'add_staff') {
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $role = in_array($_POST['role'] ?? '', ['staff', 'manager'], true) ? $_POST['role'] : 'staff';
            $pw = (string) ($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new AppError('Enter a valid email.');
            if (mb_strlen($name) < 2) throw new AppError('Enter the staff member’s name.');
            if (strlen($pw) < 10 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) throw new AppError('Password must be at least 10 characters with letters and numbers.');
            if (q_val('SELECT 1 FROM users WHERE email = ?', [$email])) throw new AppError('That email already has an account.');
            q('INSERT INTO users (role_code, email, full_name, password_hash) VALUES (?,?,?,?)', [$role, $email, $name, password_hash($pw, PASSWORD_DEFAULT)]);
            audit('staff.created', 'user', db()->lastInsertId(), ['email' => $email, 'role' => $role], $user);
            flash('success', "Account created for $name.");
        } elseif ($a === 'toggle_staff') {
            $sid = (int) ($_POST['id'] ?? 0);
            if ($sid === (int) $user['id']) throw new AppError('You cannot deactivate your own account.');
            $s = q_one("SELECT * FROM users WHERE id = ? AND role_code IN ('staff','manager')", [$sid]);
            if (!$s) throw new AppError('Account not found.');
            q('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$sid]);
            audit((int) $s['is_active'] ? 'staff.deactivated' : 'staff.activated', 'user', $sid, ['email' => $s['email']], $user);
            flash('success', ((int) $s['is_active'] ? 'Deactivated ' : 'Reactivated ') . $s['full_name'] . '.');
        } elseif ($a === 'reset_password') {
            $sid = (int) ($_POST['id'] ?? 0);
            $pw = (string) ($_POST['password'] ?? '');
            if (strlen($pw) < 10 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) throw new AppError('New password must be at least 10 characters with letters and numbers.');
            $s = q_one("SELECT * FROM users WHERE id = ? AND role_code IN ('staff','manager')", [$sid]);
            if (!$s) throw new AppError('Account not found.');
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $sid]);
            audit('staff.password_reset', 'user', $sid, ['email' => $s['email']], $user);
            flash('success', 'Password updated for ' . $s['full_name'] . '.');
        } elseif ($a === 'retention') {
            $d = (string) ($_POST['pilot_end_date'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) throw new AppError('Enter the pilot end date.');
            save_setting('pilot_end_date', $d, (int) $user['id']);
            save_setting('retention_days_after_pilot', (string) max(0, min(3650, (int) ($_POST['retention_days_after_pilot'] ?? 30))), (int) $user['id']);
            audit('settings.retention', 'settings', null, ['pilot_end_date' => $d], $user);
            flash('success', 'Retention settings saved.');
        } elseif ($a === 'purge') {
            if (($_POST['confirm'] ?? '') !== 'PURGE') throw new AppError('Type PURGE to confirm.');
            $hash = (string) env('MANAGER_DELETE_CODE_HASH', '');
            if (rate_limited('delcode:' . $user['id'], 5, 900)) throw new AppError('Too many wrong codes. Try again in 15 minutes.');
            if ($hash === '' || !password_verify((string) ($_POST['code'] ?? ''), $hash)) { rate_hit('delcode:' . $user['id']); throw new AppError('Manager authorization code is incorrect.'); }
            $r = purge_student_data(($_POST['scope'] ?? '') === 'all', $user);
            flash('success', "Removed {$r['students_removed']} student account(s) and anonymised {$r['orders_anonymized']} order(s).");
        }
    } catch (AppError $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/settings.php');
}

$s = settings(true);
$staff = q_all("SELECT id, full_name, email, role_code, is_active, last_login_at FROM users WHERE role_code IN ('staff','manager') ORDER BY role_code DESC, full_name");
$studentCount = (int) q_val("SELECT COUNT(*) FROM users WHERE role_code = 'student'");
$audit = q_all('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 15');
$chk = fn($k) => ($s[$k] ?? '0') === '1' ? 'checked' : '';

render('admin_start', ['user' => $user, 'active' => 'settings', 'title' => 'Settings', 'crumb' => 'Whoow Sabaw · Settings']);
?>
<div class="settings-grid">
  <div style="display:flex;flex-direction:column;gap:16px">
    <form class="card card-pad" method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="branch">
      <div class="section-title">Branch details</div>
      <div class="form-grid">
        <label class="field"><span>Cafeteria name</span><input class="input" name="cafeteria_name" value="<?= e($s['cafeteria_name'] ?? '') ?>" required></label>
        <label class="field"><span>Branch</span><input class="input" name="branch_name" value="<?= e($s['branch_name'] ?? '') ?>" required></label>
        <label class="field full"><span>Address / location</span><input class="input" name="branch_address" value="<?= e($s['branch_address'] ?? '') ?>"></label>
        <label class="field"><span>Contact number</span><input class="input" name="contact_number" value="<?= e($s['contact_number'] ?? '') ?>"></label>
        <label class="field"><span>Opening hours</span><input class="input" name="opening_hours" value="<?= e($s['opening_hours'] ?? '') ?>"></label>
        <label class="field full"><span>Pick-up instructions shown to students</span><textarea class="input" name="pickup_note"><?= e($s['pickup_note'] ?? '') ?></textarea></label>
      </div>
      <button class="btn btn-primary">Save changes</button>
    </form>

    <form class="card card-pad" method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="rules">
      <div class="section-title">Order rules & restrictions</div>
      <div class="toggle-row"><div><b>Accept online orders</b><small>Turn off to pause ordering (e.g. sold out or closed)</small></div><label class="switch"><input type="checkbox" name="accepting_orders" value="1" <?= $chk('accepting_orders') ?>><span class="slider"></span></label></div>
      <div class="toggle-row"><div><b>Standard student meal price</b><small>Rice + 2 ulam + fruit + drink — fixed by policy</small></div><b style="font-size:16px">₱<?= e($s['standard_meal_price'] ?? '80') ?></b></div>
      <div class="form-grid" style="margin-top:14px">
        <label class="field"><span>Claim window / expiration (minutes)</span><input class="input" type="number" name="order_expiry_minutes" min="5" max="240" value="<?= e($s['order_expiry_minutes'] ?? '60') ?>"></label>
        <label class="field"><span>Max units per product per checkout</span><input class="input" type="number" name="max_units_per_product" min="1" max="20" value="<?= e($s['max_units_per_product'] ?? '5') ?>"></label>
        <label class="field"><span>Checkout attempts allowed…</span><input class="input" type="number" name="checkout_rate_limit" min="1" max="50" value="<?= e($s['checkout_rate_limit'] ?? '5') ?>"></label>
        <label class="field"><span>…per window (minutes)</span><input class="input" type="number" name="checkout_rate_window_min" min="1" max="120" value="<?= e($s['checkout_rate_window_min'] ?? '10') ?>"></label>
        <label class="field"><span>Cancellations before cooldown (0 = off)</span><input class="input" type="number" name="cancel_limit" min="0" max="20" value="<?= e($s['cancel_limit'] ?? '3') ?>"></label>
        <label class="field"><span>…counted within (hours)</span><input class="input" type="number" name="cancel_window_hours" min="1" max="168" value="<?= e($s['cancel_window_hours'] ?? '24') ?>"></label>
        <label class="field"><span>Cooldown length (minutes)</span><input class="input" type="number" name="cancel_cooldown_minutes" min="0" max="1440" value="<?= e($s['cancel_cooldown_minutes'] ?? '120') ?>"></label>
      </div>
      <p class="small muted" style="margin-top:0">Always enforced: one active unclaimed order per student, stock checks at checkout, duplicate-submission protection.</p>
      <button class="btn btn-primary">Save order rules</button>
    </form>

    <div class="card">
      <div class="card-head"><div><h3>Staff management</h3><div class="small muted">Staff use the POS. Managers have full access.</div></div></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Name</th><th>Role</th><th>Last login</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($staff as $st): ?>
          <tr>
            <td><b><?= e($st['full_name']) ?></b><div class="small muted"><?= e($st['email']) ?></div></td>
            <td><?= e(ucfirst($st['role_code'])) ?></td>
            <td class="small"><?= $st['last_login_at'] ? e(date('M j, g:i A', strtotime($st['last_login_at']))) : '—' ?></td>
            <td><span class="pill <?= (int) $st['is_active'] ? 'pill-green' : 'pill-gray' ?>"><?= (int) $st['is_active'] ? 'Active' : 'Disabled' ?></span></td>
            <td style="white-space:nowrap;text-align:right">
              <details style="display:inline-block;position:relative">
                <summary class="btn btn-ghost btn-sm">Reset password</summary>
                <form method="post" class="card card-pad" style="position:absolute;right:0;z-index:5;width:260px;margin-top:6px">
                  <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int) $st['id'] ?>">
                  <input class="input" type="password" name="password" placeholder="New password (10+ chars)" required minlength="10" autocomplete="new-password">
                  <button class="btn btn-primary btn-sm btn-block" style="margin-top:8px">Update</button>
                </form>
              </details>
              <?php if ((int) $st['id'] !== (int) $user['id']): ?>
                <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_staff"><input type="hidden" name="id" value="<?= (int) $st['id'] ?>">
                  <button class="btn btn-sm <?= (int) $st['is_active'] ? 'btn-danger' : 'btn-ghost' ?>"><?= (int) $st['is_active'] ? 'Deactivate' : 'Reactivate' ?></button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <form method="post" class="card-pad" style="border-top:1px solid var(--line-2)">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_staff">
        <div class="section-title">Add account</div>
        <div class="form-grid">
          <label class="field"><span>Full name</span><input class="input" name="full_name" required></label>
          <label class="field"><span>Email</span><input class="input" type="email" name="email" required></label>
          <label class="field"><span>Temporary password</span><input class="input" type="password" name="password" required minlength="10" autocomplete="new-password"></label>
          <label class="field"><span>Role</span><select class="input" name="role"><option value="staff">Staff (POS only)</option><option value="manager">Manager (full access)</option></select></label>
        </div>
        <button class="btn btn-primary">Create account</button>
      </form>
    </div>
  </div>

  <div style="display:flex;flex-direction:column;gap:16px">
    <form class="card card-pad" method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="notifications">
      <div class="section-title">Notifications</div>
      <div class="toggle-row"><div><b>New-order sound on POS</b><small>Chime on the counter tablet when an order arrives</small></div><label class="switch"><input type="checkbox" name="notify_new_order_sound" value="1" <?= $chk('notify_new_order_sound') ?>><span class="slider"></span></label></div>
      <div class="toggle-row"><div><b>Low-stock alerts</b><small>Show low-stock items on the Overview</small></div><label class="switch"><input type="checkbox" name="notify_low_stock" value="1" <?= $chk('notify_low_stock') ?>><span class="slider"></span></label></div>
      <div class="toggle-row"><div><b>Expiry warning colours</b><small>Highlight orders with under 3 minutes left</small></div><label class="switch"><input type="checkbox" name="notify_expiry_warning" value="1" <?= $chk('notify_expiry_warning') ?>><span class="slider"></span></label></div>
      <label class="field" style="margin-top:12px"><span>Low-stock threshold</span><input class="input" type="number" min="0" max="100" name="low_stock_threshold" value="<?= e($s['low_stock_threshold'] ?? '5') ?>"></label>
      <button class="btn btn-primary">Save preferences</button>
    </form>

    <div class="card card-pad">
      <div class="section-title">Student data retention</div>
      <p class="small muted" style="margin-top:0">Per the pilot approval conditions, student personal data (name, email, student number) is removed after the pilot. Sales totals are kept in anonymised form. <?= $studentCount ?> student account(s) currently stored.</p>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="retention">
        <div class="form-grid">
          <label class="field"><span>Pilot end date</span><input class="input" type="date" name="pilot_end_date" value="<?= e($s['pilot_end_date'] ?? '') ?>"></label>
          <label class="field"><span>Keep data for (days after pilot / inactivity)</span><input class="input" type="number" min="0" name="retention_days_after_pilot" value="<?= e($s['retention_days_after_pilot'] ?? '30') ?>"></label>
        </div>
        <button class="btn btn-ghost">Save retention settings</button>
      </form>
      <form method="post" style="margin-top:16px;border-top:1px dashed var(--line);padding-top:14px">
        <?= csrf_field() ?><input type="hidden" name="action" value="purge">
        <div class="section-title" style="color:var(--red)">Secure removal</div>
        <label class="field"><span>Scope</span><select class="input" name="scope"><option value="inactive">Students inactive longer than the retention period</option><option value="all">ALL students (end of pilot)</option></select></label>
        <div class="form-grid">
          <label class="field"><span>Manager authorization code</span><input class="input" type="password" name="code" required autocomplete="off"></label>
          <label class="field"><span>Type PURGE to confirm</span><input class="input" name="confirm" required autocomplete="off"></label>
        </div>
        <button class="btn btn-danger-solid btn-block">Remove student data</button>
      </form>
    </div>

    <div class="card">
      <div class="card-head"><h3>Recent audit log</h3></div>
      <div class="table-wrap"><table class="table">
        <tbody>
        <?php foreach ($audit as $l): ?>
          <tr><td class="small"><b><?= e($l['action']) ?></b> <?= $l['entity_id'] ? '· ' . e($l['entity_id']) : '' ?><div class="muted"><?= e($l['user_email'] ?? 'system') ?></div></td>
            <td class="small muted" style="white-space:nowrap;text-align:right"><?= e(date('M j, g:i A', strtotime($l['created_at']))) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>
<?php render('admin_end'); ?>
