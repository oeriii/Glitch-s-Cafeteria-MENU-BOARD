<?php
declare(strict_types=1);

function settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        foreach (q_all('SELECT setting_key, setting_value FROM system_settings') as $r) {
            $cache[$r['setting_key']] = $r['setting_value'];
        }
    }
    return $cache;
}

function setting(string $key, $default = null)
{
    return settings()[$key] ?? $default;
}

function setting_int(string $key, int $default): int
{
    $v = setting($key);
    return is_numeric($v) ? (int) $v : $default;
}

function save_setting(string $key, string $value, ?int $userId): void
{
    q('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?,?,?)
       ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)',
       [$key, $value, $userId]);
}

/** Allowed Google Workspace domains for student sign-in. */
function allowed_domains(): array
{
    $raw = env('ALLOWED_EMAIL_DOMAINS', 'ciit.edu.ph,ciit.ehu.ph');
    return array_values(array_filter(array_map(fn($d) => strtolower(trim($d, " @\t")), explode(',', $raw))));
}

function email_domain_allowed(string $email): bool
{
    $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
    return $domain !== '' && in_array($domain, allowed_domains(), true);
}

function dev_student_login_enabled(): bool
{
    return env('APP_ENV', 'local') === 'local'
        && env('GOOGLE_CLIENT_ID', '') === ''
        && filter_var(env('DEV_STUDENT_LOGIN', 'false'), FILTER_VALIDATE_BOOLEAN);
}
