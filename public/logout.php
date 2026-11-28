<?php
require __DIR__ . '/../src/bootstrap.php';

if (!is_post()) redirect('login.php');
verify_csrf();
$u = current_user();
$staff = $u && $u['role_code'] !== 'student';
if ($u) audit('auth.logout', 'user', $u['id'], [], $u);
logout_user();
redirect($staff ? 'staff-login.php' : 'login.php');
