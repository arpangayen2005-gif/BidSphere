<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');
define('BASE', dirname(__DIR__));
$config = require BASE . (is_file(BASE . '/config/local.php') ? '/config/local.php' : '/config/example.php');
const CATEGORIES = ['Watches', 'Cameras', 'Audio', 'Sneakers', 'Design', 'Other'];
const PHOTOS = [
    'omega' => 'Steel watch',
    'fuji' => 'Rangefinder',
    'runner' => 'Red runner',
    'lamp' => 'Desk lamp',
    'phones' => 'Headphones',
    'instant' => 'Instant camera',
    'dial' => 'Leather watch',
    'cognac' => 'Suede sneaker',
    'chair' => 'Armchair',
    'canon' => 'Digital SLR',
    'guitar' => 'Guitar',
];
const CONDITIONS = ['New', 'Like new', 'Excellent', 'Good', 'Fair'];
const LIMIT_PAISE = 10000000;

class Rule extends RuntimeException {}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new Rule($message);
    }
}

function connection(bool $serverOnly = false): PDO
{
    global $config;
    check(
        preg_match('/^\w+$/D', $config['database']) === 1,
        'Use only letters, digits and underscores in the database name.',
    );
    $dsn = "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4";
    if (!$serverOnly) {
        $dsn .= ';dbname=' . $config['database'];
    }
    return new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function db(): PDO
{
    static $pdo;
    return $pdo ??= connection();
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function one(string $sql, array $params = []): ?array
{
    return query($sql, $params)->fetch() ?: null;
}

function rows(string $sql, array $params = []): array
{
    return query($sql, $params)->fetchAll();
}

function atomic(callable $work): mixed
{
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}

function changed(): void
{
    query('UPDATE changes SET revision=revision+1 WHERE id=1');
}

function money(int $paise): string
{
    $n = (string) intdiv($paise, 100);
    $prefix = substr($n, 0, -3);
    return '₹' .
        ($prefix !== '' ? preg_replace('/(\d)(?=(\d{2})+$)/', '$1,', $prefix) . ',' : '') .
        substr($n, -3);
}

function rupees(string $value, int $min = 1): int
{
    check(
        ctype_digit($value) &&
            strlen($value) <= 6 &&
            (int) $value >= $min &&
            (int) $value <= intdiv(LIMIT_PAISE, 100),
        'Enter whole rupees from ₹' . $min . ' to ₹1,00,000.',
    );
    return (int) $value * 100;
}

function bidder(int $id): string
{
    return 'Bidder ' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

function lotCode(int $id): string
{
    return 'Lot ' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

function notice(int $uid, int $lot, string $text): void
{
    query('INSERT INTO notices(user_id,lot_id,body,created) VALUES(?,?,?,?)', [$uid, $lot, $text, time()]);
}
require_once __DIR__ . '/auction.php';
require_once __DIR__ . '/payments.php';
