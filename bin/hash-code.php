<?php
/** Generate a bcrypt hash for MANAGER_DELETE_CODE_HASH:  php bin/hash-code.php "MY-SECRET-CODE" */
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("Usage: php bin/hash-code.php \"YOUR-CODE\"\n");
if (strlen($argv[1]) < 8) exit("Use at least 8 characters.\n");
echo "MANAGER_DELETE_CODE_HASH='" . password_hash($argv[1], PASSWORD_DEFAULT) . "'\n";
