<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit();
}
chdir(dirname(__DIR__));
if (!is_file('config/local.php')) {
    copy('config/example.php', 'config/local.php');
}
require 'app/bootstrap.php';
try {
    check(extension_loaded('pdo_mysql'), 'Enable pdo_mysql in your php.ini first.');
    $server = connection(true);
    $name = $config['database'];
    $server->exec(
        "CREATE DATABASE IF NOT EXISTS \x60$name\x60 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
    );
    foreach (explode(';', file_get_contents('database/schema.sql')) as $sql) {
        if (trim($sql) !== '') {
            db()->exec($sql);
        }
    }
    if (one('SELECT id FROM users LIMIT 1')) {
        echo "Existing data preserved. Use your saved sign-ins.\n";
    } else {
        $credentials = atomic(function () {
            $info = [];
            foreach (
                [
                    'buyer' => 'Ananya Sen',
                    'seller' => 'Studio North',
                    'admin' => 'Auction desk',
                    'ravi' => 'Ravi Das',
                    'neha' => 'Neha Singh',
                    'joel' => 'Joel Paul',
                ]
                as $key => $name
            ) {
                $pwd = bin2hex(random_bytes(7));
                $email = $key . '@bidsphere.test';
                query('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)', [
                    $name,
                    $email,
                    password_hash($pwd, PASSWORD_DEFAULT),
                    $key === 'admin' ? 'admin' : 'member',
                ]);
                $ids[$key] = (int) db()->lastInsertId();
                if (in_array($key, ['buyer', 'seller', 'admin'])) {
                    $info[] = "$email    $pwd";
                }
            }
            return [$info, $ids];
        });
        [$info, $ids] = $credentials;
        echo "\nLocal practice accounts. Save these passwords now. They are shown once.\n" .
            implode("\n", $info) .
            "\n\n";
        require __DIR__ . '/seed.php';
        seed($ids);
    }
    echo "Database ready. Run php -S 127.0.0.1:8098 -t public\n";
} catch (Throwable $e) {
    fwrite(
        STDERR,
        'Setup failed: ' .
            $e->getMessage() .
            "\nStart MySQL and check config/local.php (host, port, username, password).\n",
    );
    exit(1);
}
