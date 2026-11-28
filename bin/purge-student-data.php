<?php
/**
 * Student data retention job.
 *   php bin/purge-student-data.php            → removes students inactive longer than the retention period
 *   php bin/purge-student-data.php --all      → end of pilot: removes ALL student personal data (asks to confirm)
 * Can run daily via cron. "--all" automatically runs only when today > pilot_end_date + retention days,
 * unless --force is given.
 */
require __DIR__ . '/../src/bootstrap.php';
require APP_ROOT . '/src/retention.php';
if (PHP_SAPI !== 'cli') exit;
$all = in_array('--all', $argv, true);
if ($all && !in_array('--force', $argv, true)) {
    $deadline = strtotime(setting('pilot_end_date', '2999-01-01') . ' +' . setting_int('retention_days_after_pilot', 30) . ' days');
    if (time() < $deadline) exit("Pilot retention period has not ended (" . date('Y-m-d', $deadline) . "). Use --force to override.\n");
}
if ($all) { echo "Type PURGE to remove ALL student personal data: "; if (trim((string) fgets(STDIN)) !== 'PURGE') exit("Aborted.\n"); }
print_r(purge_student_data($all));
