<?php
require __DIR__ . '/../../src/bootstrap.php';

try {
    if (!empty($_GET['error'])) throw new AppError('Google sign-in was cancelled.');
    $code = (string) ($_GET['code'] ?? '');
    $state = (string) ($_GET['state'] ?? '');
    if ($code === '' || $state === '') throw new AppError('Invalid sign-in response.');
    if (rate_limited('oauth:' . client_ip(), 20, 600)) throw new AppError('Too many sign-in attempts. Please wait.');
    rate_hit('oauth:' . client_ip());
    $identity = google_verify_callback($code, $state);
    $user = login_student_from_identity($identity);
    redirect(home_for($user));
} catch (AppError $e) {
    $_SESSION['login_error'] = $e->getMessage();
    redirect('login.php');
} catch (Throwable $e) {
    error_log('OAuth error: ' . $e->getMessage());
    $_SESSION['login_error'] = 'Sign-in failed. Please try again.';
    redirect('login.php');
}
