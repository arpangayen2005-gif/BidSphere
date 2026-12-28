<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');
session_name('bidsphere');
$started = session_start([
    'cookie_samesite' => 'Lax',
    'cookie_httponly' => true,
    'use_strict_mode' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
if (!$started) {
    http_response_code(503);
    exit(
        'PHP cannot start a session. Set session.save_path in php.ini to an existing writable folder and restart PHP.'
    );
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$uid = (int) ($_SESSION['uid'] ?? 0);
$me = $uid ? one('SELECT id,name,email,role FROM users WHERE id=?', [$uid]) : null;
$admin = ($me['role'] ?? '') === 'admin';
if (!$me) {
    $uid = 0;
}

function esc(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function value(array $data, string $key): string
{
    return is_string($data[$key] ?? null) ? $data[$key] : '';
}

function post(string $key): string
{
    return trim(value($_POST, $key));
}

function jsonOut(array $data, int $http = 200): never
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($http);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit();
}

function success(string $message = '', string $url = ''): never
{
    jsonOut(['ok' => true, 'message' => $message, 'url' => $url]);
}

function photo(array $a): string
{
    return isset(PHOTOS[$a['photo']]) ? 'assets/photos/' . $a['photo'] . '.jpg' : 'image.php?id=' . $a['id'];
}

function dateLabel(int $time): string
{
    return date('j M Y, g:i A', $time) . ' IST';
}

function lengthOk(string $s, int $min, int $max): bool
{
    return preg_match('/^.{' . $min . ',' . $max . '}$/usD', $s) === 1;
}

function listLot(int $seller): int
{
    $title = post('title');
    $details = post('details');
    $category = post('category');
    $condition = post('condition');
    $photo = post('photo');
    $duration = (int) post('duration');
    check(
        lengthOk($title, 4, 90) && lengthOk($details, 15, 2000),
        'Use 4–90 characters for the title and 15–2,000 for the description.',
    );
    check(
        in_array($category, CATEGORIES, true) &&
            in_array($condition, CONDITIONS, true) &&
            isset(PHOTOS[$photo]),
        'Choose a category, condition and photo.',
    );
    check(in_array($duration, [90, 300, 3600, 21600, 86400, 259200], true), 'Invalid duration.');
    $opening = rupees(post('opening'));
    $deposit = rupees(post('deposit'), 0);
    $step = rupees(post('increment'));
    check(
        $deposit <= $opening && $step <= $opening && $opening + $step <= LIMIT_PAISE,
        'Deposit and increment must be at most the starting bid. Leave room for one increment within ₹1,00,000.',
    );
    $image = null;
    $file = $_FILES['image'] ?? [];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        check(
            $file['error'] === UPLOAD_ERR_OK &&
                $file['size'] <= 1800000 &&
                is_uploaded_file($file['tmp_name']),
            'Upload a JPEG or PNG below 1.8 MB.',
        );
        $info = @getimagesize($file['tmp_name']);
        check(
            $info &&
                $info[0] * $info[1] <= 18000000 &&
                in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true),
            'Use a JPEG or PNG up to 18 megapixels.',
        );
        $image = file_get_contents($file['tmp_name']);
        $photo = $info[2] === IMAGETYPE_PNG ? 'upload_png' : 'upload_jpeg';
    }
    return createLot(
        $seller,
        compact('title', 'details', 'category', 'photo', 'duration', 'opening', 'deposit') + [
            'increment_by' => $step,
            'item_condition' => $condition,
        ],
        $image,
    );
}
