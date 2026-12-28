<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/web.php';
session_write_close();
$a = one('SELECT photo,image_data,seller,state FROM lots WHERE id=?', [(int) ($_GET['id'] ?? 0)]);
if (
    !$a ||
    !$a['image_data'] ||
    (in_array($a['state'], ['review', 'rejected'], true) && !$admin && $a['seller'] !== $uid)
) {
    http_response_code(404);
    exit();
}
header('Content-Security-Policy: default-src \'none\'; sandbox');
header('Content-Type: ' . ($a['photo'] === 'upload_png' ? 'image/png' : 'image/jpeg'));
echo $a['image_data'];
