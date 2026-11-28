<?php
/**
 * LOCAL TESTING ONLY — simulates a verified Google identity so the student
 * flow can be tested before Google OAuth credentials exist.
 * Hard-disabled when APP_ENV != local or GOOGLE_CLIENT_ID is set.
 */
require __DIR__ . '/../../src/bootstrap.php';

if (!dev_student_login_enabled() || !is_post()) {
    http_response_code(404);
    exit('Not found');
}
verify_csrf();
try {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $name = trim((string) ($_POST['name'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($name) < 2) throw new AppError('Enter a valid email and name.');
    $user = login_student_from_identity([
        'sub' => 'dev-' . substr(hash('sha256', $email), 0, 24),
        'email' => $email, 'name' => mb_substr($name, 0, 150), 'picture' => '',
    ]);
    redirect(home_for($user));
} catch (AppError $e) {
    $_SESSION['login_error'] = $e->getMessage();
    redirect('login.php');
}
