<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit();
}
require dirname(__DIR__) . '/app/bootstrap.php';

// Local push channel. The public revision only invalidates the browser cache.
// Authenticated data and all writes still go through the normal HTTP endpoints.
$port = (int) $config['websocket_port'];
if (!$port) {
    exit("Polling mode selected.\n");
}
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $error);
if (!$server) {
    exit("Port unavailable. HTTP polling remains active.\n");
}
stream_set_blocking($server, false);
echo "BidSphere live channel on 127.0.0.1:$port\n";
$clients = [];
$last = -1;
$checkAt = 0;
while (true) {
    $read = [$server];
    foreach ($clients as $c) {
        $read[] = $c['socket'];
    }
    $write = $except = null;
    if (@stream_select($read, $write, $except, 0, 180000) === false) {
        break;
    }
    foreach ($read as $s) {
        if ($s === $server) {
            if ($next = @stream_socket_accept($server, 0)) {
                stream_set_blocking($next, false);
                if (count($clients) >= 100) {
                    fclose($next);
                    continue;
                }
                $clients[(int) $next] = [
                    'socket' => $next,
                    'open' => false,
                    'header' => '',
                    'start' => time(),
                ];
            }
            continue;
        }
        $key = (int) $s;
        $chunk = @fread($s, 4096);
        if (!$chunk || $clients[$key]['open']) {
            // No app messages are accepted. A close frame gets a close reply.
            if ($chunk && (ord($chunk[0]) & 15) === 8) {
                @fwrite($s, "\x88\x00");
            }
            fclose($s);
            unset($clients[$key]);
            continue;
        }
        $h = $clients[$key]['header'] .= $chunk;
        if (!str_contains($h, "\r\n\r\n") && strlen($h) < 8192) {
            continue;
        }
        if (
            preg_match('~^GET /live HTTP/1\.1~', $h) &&
            preg_match('~^Origin: https?://(?:localhost|127\.0\.0\.1)(?::[0-9]+)?\r?$~mi', $h) &&
            preg_match('~^Sec-WebSocket-Key:\s*([a-zA-Z0-9+/]{22}==)\r?$~mi', $h, $m)
        ) {
            $accept = base64_encode(sha1($m[1] . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
            @fwrite(
                $s,
                "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $accept\r\n\r\n",
            );
            $clients[$key]['open'] = true;
        } else {
            fclose($s);
            unset($clients[$key]);
        }
    }
    if (microtime(true) < $checkAt) {
        continue;
    }
    $checkAt = microtime(true) + 0.4;
    closeDue();
    $revision = one('SELECT revision FROM changes WHERE id=1')['revision'];
    foreach ($clients as $key => $c) {
        if (!$c['open']) {
            if (time() - $c['start'] > 5) {
                fclose($c['socket']);
                unset($clients[$key]);
            }
        } elseif ($revision !== $last && @fwrite($c['socket'], "\x81\x06update") !== 8) {
            fclose($c['socket']);
            unset($clients[$key]);
        }
    }
    $last = $revision;
}
