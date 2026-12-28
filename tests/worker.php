<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || count($argv) !== 4 || !preg_match('/^bidsphere_qa_[a-f0-9]{12}$/D', $argv[1])) {
    exit(2);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$config['database'] = $argv[1];
$config['mode'] = 'demo';
db();
echo "ready\n";
if (trim((string) fgets(STDIN)) !== 'go') {
    exit(3);
}
try {
    submitBid((int) $argv[2], (int) $argv[3], 10000, false);
    echo "accepted\n";
} catch (Rule $e) {
    echo "rejected\n";
}
