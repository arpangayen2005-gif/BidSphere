<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/web.php';
session_write_close();
closeDue();
jsonOut([
    'revision' => one('SELECT revision FROM changes WHERE id=1')['revision'],
    'now' => time(),
    'uid' => $uid,
]);
