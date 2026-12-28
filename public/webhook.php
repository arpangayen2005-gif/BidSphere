<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
header('Content-Type: application/json');
try {
    check($_SERVER['REQUEST_METHOD'] === 'POST', 'POST required.');
    acceptWebhook(
        file_get_contents('php://input'),
        $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '',
        $_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? '',
    );
    echo '{"ok":true}';
} catch (Throwable $e) {
    http_response_code($e instanceof Rule ? 400 : 500);
    echo '{"ok":false}';
}
