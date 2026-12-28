<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit();
}
require dirname(__DIR__) . '/app/bootstrap.php';
$email = $argv[1] ?? '';
if (!one('SELECT id FROM users WHERE email=?', [$email])) {
    exit("Use php bin/password.php user@example.com for an existing account.\n");
}
$pw = bin2hex(random_bytes(8));
query('UPDATE users SET password_hash=? WHERE email=?', [password_hash($pw, PASSWORD_DEFAULT), $email]);
echo "New password for $email: $pw\n";
