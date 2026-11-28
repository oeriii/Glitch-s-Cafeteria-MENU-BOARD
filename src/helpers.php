<?php
declare(strict_types=1);

/** User-facing error (message is safe to show). */
class AppError extends RuntimeException
{
    public function __construct(string $message, public int $status = 422)
    {
        parent::__construct($message);
    }
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Base path derived from APP_URL (supports installs in a sub-folder, e.g. XAMPP). */
function base_path(): string
{
    static $b = null;
    if ($b === null) {
        $p = parse_url((string) env('APP_URL', ''), PHP_URL_PATH) ?: '';
        $b = rtrim($p, '/');
    }
    return $b;
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = PUBLIC_ROOT . '/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 1;
    return url($path) . '?v=' . $v;
}

function img_url(?string $path): string
{
    if (!$path) return url('assets/img/menu/student-meal.svg');
    return url($path);
}

function redirect(string $path): never
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(): array
{
    static $data = null;
    if ($data !== null) return $data;
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($ct, 'application/json')) {
        $data = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    } else {
        $data = $_POST;
    }
    return $data;
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function peso($amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function peso0($amount): string
{
    $a = (float) $amount;
    return '₱' . (fmod($a, 1.0) == 0.0 ? number_format($a, 0) : number_format($a, 2));
}

/** 2023-00123 -> ••••0123 (last 4 visible). */
function mask_student_number(?string $sn): string
{
    if (!$sn) return '—';
    $clean = preg_replace('/\D/', '', $sn);
    $last = substr($clean ?: $sn, -4);
    return '••••' . $last;
}

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? (input()['_csrf'] ?? '');
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            json_out(['ok' => false, 'error' => 'Your session expired. Please refresh the page.'], 419);
        }
        http_response_code(419);
        exit('Security token mismatch. Please go back and refresh the page.');
    }
}

// ---------- Flash ----------
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------- Audit ----------
function audit(string $action, ?string $entityType = null, $entityId = null, array $details = [], ?array $actor = null): void
{
    $u = $actor ?? current_user();
    q('INSERT INTO audit_logs (user_id, user_email, role_code, action, entity_type, entity_id, details, ip_address)
       VALUES (?,?,?,?,?,?,?,?)', [
        $u['id'] ?? null, $u['email'] ?? null, $u['role_code'] ?? null, $action, $entityType,
        $entityId === null ? null : (string) $entityId,
        $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
        PHP_SAPI === 'cli' ? 'cli' : client_ip(),
    ]);
}

// ---------- Generic DB-backed rate limiting ----------
/** Returns true if the bucket already has >= $max hits in the last $windowSeconds. */
function rate_limited(string $bucket, int $max, int $windowSeconds): bool
{
    $n = (int) q_val('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND created_at > (NOW() - INTERVAL ? SECOND)',
        [$bucket, $windowSeconds]);
    return $n >= $max;
}

function rate_hit(string $bucket): void
{
    q('INSERT INTO rate_limits (bucket) VALUES (?)', [$bucket]);
    if (random_int(1, 50) === 1) q('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 2 DAY)');
}

function is_uuid(string $s): bool
{
    return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $s);
}

function uuid4(): string
{
    $d = random_bytes(16);
    $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
    $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}

function status_label(string $s): string
{
    return ['NEW' => 'New', 'READY' => 'Ready for pickup', 'CLAIMED' => 'Claimed',
            'CANCELLED' => 'Cancelled', 'EXPIRED' => 'Expired'][$s] ?? $s;
}

function render(string $view, array $vars = []): void
{
    extract($vars);
    require APP_ROOT . '/src/views/' . $view . '.php';
}
