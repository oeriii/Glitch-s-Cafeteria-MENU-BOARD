<?php
declare(strict_types=1);

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $u = q_one('SELECT u.id, u.role_code, u.email, u.full_name, u.avatar_url, u.is_active, sp.student_number
                      FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id
                     WHERE u.id = ?', [$_SESSION['uid']]);
        if ($u && (int) $u['is_active'] === 1) {
            $user = $u;
        } else {
            unset($_SESSION['uid']);
        }
    }
    return $user;
}

function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$userId]);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function wants_json(): bool
{
    return str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

/**
 * Server-side route guard.
 * @param string[] $roles allowed role codes
 */
function require_role(array $roles): array
{
    $u = current_user();
    if (!$u) {
        if (wants_json()) json_out(['ok' => false, 'error' => 'Please sign in again.'], 401);
        redirect(in_array('student', $roles, true) ? 'login.php' : 'staff-login.php');
    }
    if (!in_array($u['role_code'], $roles, true)) {
        if (wants_json()) json_out(['ok' => false, 'error' => 'You do not have permission to do that.'], 403);
        http_response_code(403);
        render('forbidden', ['user' => $u]);
        exit;
    }
    // Students must finish registration (student number) before anything else.
    if ($u['role_code'] === 'student' && empty($u['student_number'])
        && !str_ends_with(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', 'register.php')) {
        if (wants_json()) json_out(['ok' => false, 'error' => 'Please finish registration first.'], 403);
        redirect('register.php');
    }
    return $u;
}

function home_for(array $u): string
{
    return match ($u['role_code']) {
        'manager' => 'admin/index.php',
        'staff'   => 'pos/index.php',
        default   => empty($u['student_number']) ? 'register.php' : 'index.php',
    };
}

// ---------- Staff / manager password login with rate limiting ----------
function attempt_staff_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    $ip = client_ip();
    $fails = (int) q_val('SELECT COUNT(*) FROM login_attempts
                           WHERE success = 0 AND attempted_at > (NOW() - INTERVAL 15 MINUTE)
                             AND (email = ? OR ip_address = ?)', [$email, $ip]);
    if ($fails >= 5) {
        throw new AppError('Too many failed attempts. Please wait 15 minutes and try again.', 429);
    }
    $u = q_one("SELECT * FROM users WHERE email = ? AND role_code IN ('staff','manager')", [$email]);
    $ok = $u && $u['password_hash'] && (int) $u['is_active'] === 1 && password_verify($password, $u['password_hash']);
    q('INSERT INTO login_attempts (email, ip_address, success) VALUES (?,?,?)', [$email, $ip, $ok ? 1 : 0]);
    if (!$ok) {
        // Equalise timing when the user doesn't exist
        if (!$u) password_verify($password, '$2y$10$PqoxXclYMKxxVHknknnVwe5nrU6ksTZIYgZYLwsGTTYHOKug84Ak2');
        throw new AppError('Incorrect email or password.', 401);
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    login_user((int) $u['id']);
    audit('auth.login', 'user', $u['id'], [], $u);
    return $u;
}

// ---------- Google OAuth 2.0 (Authorization Code + PKCE) ----------
function google_auth_url(): string
{
    $state = bin2hex(random_bytes(16));
    $nonce = bin2hex(random_bytes(16));
    $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    $_SESSION['oauth'] = ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'at' => time()];
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $domains = allowed_domains();
    $params = [
        'client_id'             => env('GOOGLE_CLIENT_ID'),
        'redirect_uri'          => google_redirect_uri(),
        'response_type'         => 'code',
        'scope'                 => 'openid email profile',
        'state'                 => $state,
        'nonce'                 => $nonce,
        'code_challenge'        => $challenge,
        'code_challenge_method' => 'S256',
        'prompt'                => 'select_account',
    ];
    if (count($domains) === 1) $params['hd'] = $domains[0]; // UI hint only; enforced server-side below
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
}

function google_redirect_uri(): string
{
    return rtrim((string) env('APP_URL', 'http://localhost:8000'), '/') . '/auth/google-callback.php';
}

function http_post_form(string $url, array $fields): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $body, true) ?: []];
}

function http_get_json(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string) $body, true) ?: []];
}

/**
 * Exchanges the code, verifies the ID token with Google, and returns verified claims.
 */
function google_verify_callback(string $code, string $state): array
{
    $o = $_SESSION['oauth'] ?? null;
    unset($_SESSION['oauth']);
    if (!$o || !hash_equals($o['state'], $state) || time() - $o['at'] > 600) {
        throw new AppError('Sign-in session expired. Please try again.', 400);
    }
    [$status, $tok] = http_post_form('https://oauth2.googleapis.com/token', [
        'code' => $code,
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => google_redirect_uri(),
        'grant_type' => 'authorization_code',
        'code_verifier' => $o['verifier'],
    ]);
    if ($status !== 200 || empty($tok['id_token'])) {
        throw new AppError('Google sign-in failed. Please try again.', 400);
    }
    // Verify the ID token signature/claims with Google's tokeninfo endpoint (server-side).
    [$s2, $claims] = http_get_json('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($tok['id_token']));
    if ($s2 !== 200
        || ($claims['aud'] ?? '') !== env('GOOGLE_CLIENT_ID')
        || !in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
        || (int) ($claims['exp'] ?? 0) < time()
        || ($claims['nonce'] ?? '') !== $o['nonce']) {
        throw new AppError('Could not verify your Google account.', 400);
    }
    if (($claims['email_verified'] ?? 'false') !== 'true' && ($claims['email_verified'] ?? false) !== true) {
        throw new AppError('Your Google email address is not verified.', 403);
    }
    return [
        'sub' => (string) $claims['sub'],
        'email' => strtolower((string) $claims['email']),
        'name' => (string) ($claims['name'] ?? $claims['email']),
        'picture' => (string) ($claims['picture'] ?? ''),
        'hd' => (string) ($claims['hd'] ?? ''),
    ];
}

/** Creates or updates the student user from verified identity claims and logs them in. */
function login_student_from_identity(array $id): array
{
    if (!email_domain_allowed($id['email'])) {
        throw new AppError('Please sign in with your CIIT school account (' . implode(', ', array_map(fn($d) => '@' . $d, allowed_domains())) . ').', 403);
    }
    $u = q_one('SELECT * FROM users WHERE google_sub = ? OR email = ? LIMIT 1', [$id['sub'], $id['email']]);
    if ($u && $u['role_code'] !== 'student') {
        throw new AppError('This email belongs to a staff account. Use Staff Login instead.', 403);
    }
    if ($u && (int) $u['is_active'] !== 1) {
        throw new AppError('Your account has been disabled. Please contact the cafeteria.', 403);
    }
    if ($u) {
        q('UPDATE users SET google_sub = ?, email = ?, full_name = ?, avatar_url = ? WHERE id = ?',
          [$id['sub'], $id['email'], $id['name'], $id['picture'] ?: null, $u['id']]);
        $uid = (int) $u['id'];
    } else {
        q("INSERT INTO users (role_code, email, full_name, google_sub, avatar_url) VALUES ('student',?,?,?,?)",
          [$id['email'], $id['name'], $id['sub'], $id['picture'] ?: null]);
        $uid = (int) db()->lastInsertId();
    }
    login_user($uid);
    $user = q_one('SELECT u.*, sp.student_number FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = ?', [$uid]);
    audit('auth.student_login', 'user', $uid, ['email' => $id['email']], $user);
    return $user;
}
