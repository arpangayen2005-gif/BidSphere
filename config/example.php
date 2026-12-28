<?php
// The installer copies this to local.php. Only edit local.php on your machine.
return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'bidsphere',
    'username' => 'root',
    'password' => '',
    'mode' => 'demo', // demo or razorpay_test
    'key_id' => '',
    'key_secret' => '',
    'webhook_secret' => '',
    'websocket_port' => 8099, // 0 for polling only
];
