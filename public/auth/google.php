<?php
require __DIR__ . '/../../src/bootstrap.php';

if (env('GOOGLE_CLIENT_ID', '') === '') {
    $_SESSION['login_error'] = 'Google sign-in is not configured.';
    redirect('login.php');
}
header('Location: ' . google_auth_url());
exit;
