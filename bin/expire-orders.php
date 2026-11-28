<?php
/**
 * Expires unclaimed orders whose server-side deadline has passed and restores stock.
 * The app also does this on every order-related request; run this via cron so it
 * happens even when nobody has the site open:
 *   * * * * * php /path/to/glitchs-cafeteria/bin/expire-orders.php >/dev/null 2>&1
 */
require __DIR__ . '/../src/bootstrap.php';
$n = expire_due_orders();
echo date('c') . " expired $n order(s)\n";
