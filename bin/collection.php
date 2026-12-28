<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit();
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/seed.php';
closeDue();
if (one("SELECT id FROM lots WHERE featured=1 AND state='live' LIMIT 1")) {
    exit("The current featured collection is still open. Use Admin > Start round for a short auction.\n");
}
$ids = [];
foreach (['seller', 'ravi', 'neha', 'joel'] as $key) {
    $person = one('SELECT id FROM users WHERE email=?', [$key . '@bidsphere.test']);
    if (!$person) {
        exit("Sample accounts missing. Run bin/install.php on a new database first.\n");
    }
    $ids[$key] = $person['id'];
}
seed($ids);
echo "Added a new sample collection. Earlier lots and payments are unchanged.\n";
