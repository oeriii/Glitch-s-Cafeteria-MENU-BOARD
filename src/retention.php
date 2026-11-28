<?php
declare(strict_types=1);

/**
 * Student data retention / secure removal (pilot condition).
 * Anonymises student personal data while keeping aggregate sales records:
 *  - orders: customer_name -> 'Removed student', student_number -> NULL, notes -> NULL, user link removed
 *  - student users + profiles are deleted (cart rows cascade)
 *  - audit entries referencing the student email are scrubbed
 * Active (NEW/READY) orders are never purged.
 *
 * @param bool $all  true = purge every student (end of pilot); false = only students inactive past retention
 */
function purge_student_data(bool $all, ?array $actor = null): array
{
    $days = max(0, setting_int('retention_days_after_pilot', 30));
    $sql = "SELECT u.id, u.email FROM users u WHERE u.role_code = 'student'
              AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.user_id = u.id AND o.status IN ('NEW','READY'))";
    $params = [];
    if (!$all) {
        $sql .= ' AND COALESCE(u.last_login_at, u.created_at) < (NOW() - INTERVAL ? DAY)';
        $params[] = $days;
    }
    $students = q_all($sql, $params);
    $orders = 0;
    foreach ($students as $s) {
        tx(function () use ($s, &$orders) {
            $st = q("UPDATE orders SET customer_name = 'Removed student', student_number = NULL, notes = NULL,
                                       user_id = NULL, cancelled_by = IF(cancelled_by = ?, NULL, cancelled_by)
                      WHERE user_id = ?", [$s['id'], $s['id']]);
            $orders += $st->rowCount();
            q("UPDATE audit_logs SET user_email = NULL, details = NULL WHERE user_id = ? OR user_email = ?", [$s['id'], $s['email']]);
            q('DELETE FROM users WHERE id = ?', [$s['id']]);
        });
    }
    q('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 30 DAY)');
    q('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 2 DAY)');
    $result = ['students_removed' => count($students), 'orders_anonymized' => $orders, 'mode' => $all ? 'all' : "inactive>{$days}d"];
    audit('retention.purge', 'system', null, $result, $actor ?? ['id' => null, 'email' => 'system', 'role_code' => 'system']);
    return $result;
}
