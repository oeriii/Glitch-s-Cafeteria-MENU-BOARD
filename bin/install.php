<?php
/**
 * Creates all tables and loads seed data.
 *   php bin/install.php          (asks for confirmation — this DROPS existing tables)
 *   php bin/install.php --yes
 */
require __DIR__ . '/../src/bootstrap.php';

if (PHP_SAPI !== 'cli') exit("CLI only\n");
if (!in_array('--yes', $argv, true)) {
    echo "This will DROP and recreate all tables in database '" . env('DB_NAME') . "'. Type YES to continue: ";
    if (trim((string) fgets(STDIN)) !== 'YES') exit("Aborted.\n");
}
foreach (['schema.sql', 'seed.sql'] as $f) {
    $sql = file_get_contents(APP_ROOT . '/sql/' . $f);
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
        if (trim($stmt) !== '') db()->exec($stmt);
    }
    echo "✔ $f\n";
}
echo "Done. Demo logins:\n  staff.demo@glitchscafeteria.test / StaffDemo123!\n  manager.demo@glitchscafeteria.test / ManagerDemo123!\n";
