<?php
declare(strict_types=1);

function paymentFor(int $lot, int $user, string $purpose): ?array
{
    return one('SELECT * FROM payments WHERE lot_id=? AND user_id=? AND purpose=?', [$lot, $user, $purpose]);
}

function requireTestKeys(): void
{
    global $config;
    check(
        $config['mode'] === 'razorpay_test' &&
            str_starts_with($config['key_id'], 'rzp_test_') &&
            $config['key_secret'] !== '',
        'Set Razorpay test keys in config/local.php. Live keys are disabled.',
    );
}

/**
 * Store only the retry deadline and the recent count, outside the public folder.
 * The database transaction is rolled back on a gateway error, so its tables
 * cannot reliably carry this short-lived cooldown.
 */
function razorLimitFile(string $keyId): string
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bidsphere-' .
        hash('sha256', __DIR__ . '|' . $keyId) . '.json';
}

function razorLimitState(string $file, int $now): array
{
    $state = json_decode((string) @file_get_contents($file), true);
    $deadline = (int) ($state['until'] ?? 0);
    if ($deadline > $now) {
        $remaining = $deadline - $now;
        throw new Rule("Razorpay rate limit. Wait {$remaining} seconds. No new request was sent.");
    }
    // Treat throttles separated by more than 15 quiet minutes as independent incidents.
    return ['count' => $deadline + 900 < $now ? 0 : (int) ($state['count'] ?? 0)];
}

function razorRetrySeconds(string $header, int $now, int $count): int
{
    $value = trim($header);
    $seconds = 0;
    if (preg_match('/^[0-9]{1,9}$/D', $value)) {
        $seconds = (int) $value;
    } elseif ($value !== '') {
        $timestamp = strtotime($value, $now);
        if ($timestamp !== false) {
            $seconds = $timestamp - $now;
        }
    }
    // A local fallback, not an estimate of Razorpay's account-specific limit.
    $backoff = 60 * (2 ** min(4, max(0, $count - 1)));
    return max($seconds, $backoff) + random_int(0, 3);
}

function razorThrottled(string $path, string $file, int $previous, string $header): never
{
    $now = time();
    $count = min(5, max(0, $previous) + 1);
    $delay = razorRetrySeconds($header, $now, $count);
    $until = $now + $delay;
    $saved = @file_put_contents($file, json_encode(compact('until', 'count')), LOCK_EX);
    $operation = $path === 'orders' ? 'create order' :
        (str_ends_with($path, '/refund') ? 'request refund' : 'check status');
    error_log("BidSphere: Razorpay HTTP 429 during {$operation}. Wait {$delay}s." .
        ($saved === false ? ' The PHP temp folder is not writable.' : ''));
    $next = match ($operation) {
        'create order' => 'Checkout did not open. Check the Test dashboard before trying again.',
        'request refund' => 'Check the refund in the Test dashboard before retrying.',
        default => 'Check the Test dashboard and use Sync after the wait. Do not pay again.',
    };
    throw new Rule("Razorpay HTTP 429. Wait {$delay} seconds. " . $next);
}

function razor(string $path, ?array $body = null, ?string $retryKey = null): array
{
    global $config;
    requireTestKeys();
    check(function_exists('curl_init'), 'Enable the PHP curl extension.');
    $limitFile = razorLimitFile($config['key_id']);
    $limit = razorLimitState($limitFile, time());
    $retryAfter = '';
    $ch = curl_init('https://api.razorpay.com/v1/' . $path);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($retryKey) {
        $headers[] = 'X-Refund-Idempotency: ' . $retryKey;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$retryAfter): int {
            if (stripos($line, 'Retry-After:') === 0) {
                $retryAfter = trim(substr($line, 12));
            }
            return strlen($line);
        },
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERPWD => $config['key_id'] . ':' . $config['key_secret'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    }
    $raw = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    check(
        $raw !== false,
        'Cannot reach Razorpay. Check internet access and PHP’s CA certificate settings, then sync before retrying.',
    );
    if ($http === 429) {
        razorThrottled($path, $limitFile, $limit['count'], $retryAfter);
    }
    $data = json_decode($raw, true);
    if ($http === 401) {
        throw new Rule('Razorpay HTTP 401. Verify that both credentials belong to the same Test Mode key.');
    }
    check(
        $http >= 200 && $http < 300 && is_array($data),
        'Razorpay returned HTTP ' .
            $http .
            '. Check test keys and the order in your dashboard. Sync before retrying.',
    );
    if ($limit['count'] > 0) {
        // Clear only an expired cooldown, preserving any new one from another request.
        $state = json_decode((string) @file_get_contents($limitFile), true);
        if ((int) ($state['until'] ?? 0) <= time()) {
            @unlink($limitFile);
        }
    }
    return $data;
}

function startPayment(int $id, int $user, string $purpose): array
{
    global $config;
    $mode = $config['mode'];
    if ($mode !== 'demo') {
        requireTestKeys();
    }
    return atomic(function () use ($id, $user, $purpose, $mode) {
        $a = lot($id, true);
        check($a['seller'] !== $user, 'Sellers cannot check out their own lot.');
        if ($purpose === 'deposit') {
            check(
                $a['state'] === 'live' && $a['ends_at'] > time() && $a['deposit'] > 0,
                'No deposit is due.',
            );
            $amount = $a['deposit'];
        } else {
            check(
                $purpose === 'purchase' && $a['state'] === 'closed' && $a['leader'] === $user,
                'Only the winner can check out.',
            );
            if ($a['deposit']) {
                $deposit = paymentFor($id, $user, 'deposit');
                check(
                    ($deposit['gateway'] ?? '') === $mode && $deposit['status'] === 'paid',
                    'Return to the original payment mode for this deposit.',
                );
            }
            $amount = $a['price'];
        }
        $p = paymentFor($id, $user, $purpose);
        if ($p) {
            check(
                $p['gateway'] === $mode && $p['amount'] === $amount && $p['status'] === 'created',
                'This checkout is already settled or belongs to a different mode.',
            );
            return $p;
        }
        $receipt = 'bs_' . bin2hex(random_bytes(12));
        $order = 'sim_' . $receipt;
        if ($mode === 'razorpay_test') {
            $remote = razor('orders', [
                'amount' => $amount,
                'currency' => 'INR',
                'receipt' => $receipt,
                'notes' => ['lot' => (string) $id, 'purpose' => $purpose],
            ]);
            check(
                ($remote['amount'] ?? null) === $amount &&
                    ($remote['currency'] ?? '') === 'INR' &&
                    preg_match('/^order_[a-zA-Z0-9]+$/D', $remote['id'] ?? '') === 1,
                'Invalid order response.',
            );
            $order = $remote['id'];
        }
        query(
            'INSERT INTO payments(lot_id,user_id,purpose,amount,gateway,receipt,order_ref,created) VALUES(?,?,?,?,?,?,?,?)',
            [$id, $user, $purpose, $amount, $mode, $receipt, $order, time()],
        );
        changed();
        return paymentFor($id, $user, $purpose);
    });
}

function verifySignature(string $data, string $signature, string $secret): void
{
    check(
        $secret !== '' && hash_equals(hash_hmac('sha256', $data, $secret), $signature),
        'Signature verification failed.',
    );
}
// Caller holds a transaction. Only a matching capture can settle a local order.
function recordCapture(array $entity, string $mode): void
{
    $p = one('SELECT * FROM payments WHERE order_ref=? FOR UPDATE', [$entity['order_id'] ?? '']);
    check(
        $p !== null &&
            $p['gateway'] === $mode &&
            ($entity['amount'] ?? null) === $p['amount'] &&
            ($entity['currency'] ?? '') === 'INR' &&
            ($entity['status'] ?? '') === 'captured' &&
            !empty($entity['captured']) &&
            preg_match('/^pay_[a-zA-Z0-9_]+$/D', $entity['id'] ?? '') === 1,
        'Capture not confirmed. Use Sync in your account.',
    );
    if ($p['status'] !== 'created') {
        check($p['payment_ref'] === $entity['id'], 'Order already has a different payment.');
        return;
    }
    query("UPDATE payments SET status='paid',payment_ref=?,paid_at=? WHERE id=?", [
        $entity['id'],
        time(),
        $p['id'],
    ]);
    notice($p['user_id'], $p['lot_id'], ucfirst($p['purpose']) . ' paid • ' . money($p['amount']) . '.');
    if ($p['purpose'] === 'purchase') {
        notice(lot($p['lot_id'])['seller'], $p['lot_id'], 'Winner checkout complete.');
    }
    changed();
}

function ownedPayment(int $pid, int $uid, bool $admin = false): array
{
    $p = one('SELECT * FROM payments WHERE id=?', [$pid]);
    check($p && ($p['user_id'] === $uid || $admin), 'Order unavailable.');
    return $p;
}

function simulate(int $pid, int $uid): void
{
    check($GLOBALS['config']['mode'] === 'demo', 'Simulation is disabled.');
    $p = ownedPayment($pid, $uid);
    check($p['gateway'] === 'demo', 'This order cannot be simulated.');
    atomic(
        fn() => recordCapture(
            [
                'order_id' => $p['order_ref'],
                'amount' => $p['amount'],
                'status' => 'captured',
                'captured' => true,
                'currency' => 'INR',
                'id' => 'pay_' . $p['receipt'],
            ],
            'demo',
        ),
    );
}

function verifyCheckout(int $pid, int $uid, string $order, string $payment, string $sig): void
{
    global $config;
    requireTestKeys();
    $p = ownedPayment($pid, $uid);
    check(
        $p['gateway'] === 'razorpay_test' &&
            $order === $p['order_ref'] &&
            preg_match('/^pay_[a-zA-Z0-9]+$/D', $payment) === 1,
        'Invalid payment reference.',
    );
    verifySignature($p['order_ref'] . '|' . $payment, $sig, $config['key_secret']);
    $entity = razor('payments/' . $payment);
    check(($entity['id'] ?? '') === $payment && ($entity['order_id'] ?? '') === $order, 'Payment mismatch.');
    atomic(fn() => recordCapture($entity, 'razorpay_test'));
}

function refundable(array $p, array $a): bool
{
    if ($p['status'] !== 'paid' || $p['purpose'] !== 'deposit') {
        return false;
    }
    if ($a['state'] === 'cancelled') {
        return true;
    }
    if ($a['state'] !== 'closed') {
        return false;
    }
    return $a['leader'] !== $p['user_id'] ||
        (paymentFor($a['id'], $p['user_id'], 'purchase')['status'] ?? '') === 'paid';
}

function recordRefund(array $r, string $mode): void
{
    $p = one('SELECT * FROM payments WHERE payment_ref=? FOR UPDATE', [$r['payment_id'] ?? '']);
    check(
        $p &&
            $p['gateway'] === $mode &&
            ($r['amount'] ?? null) === $p['amount'] &&
            ($r['currency'] ?? '') === 'INR' &&
            !empty($r['id']) &&
            (!$p['refund_ref'] || $p['refund_ref'] === $r['id']),
        'Refund does not match a full payment.',
    );
    $status = match ($r['status'] ?? '') {
        'processed' => 'refunded',
        'pending' => 'refunding',
        'failed' => 'refund_failed',
        default => throw new Rule('Unexpected refund status.'),
    };
    if (
        $p['status'] === 'refunded' ||
        $p['status'] === $status ||
        ($p['status'] === 'refund_failed' && $status === 'refunding')
    ) {
        return;
    }
    query('UPDATE payments SET status=?,refund_ref=? WHERE id=?', [$status, $r['id'], $p['id']]);
    notice(
        $p['user_id'],
        $p['lot_id'],
        ucfirst($p['purpose']) . ' • ' . str_replace('_', ' ', $status) . '.',
    );
    changed();
}

function refundDeposit(int $pid): void
{
    atomic(function () use ($pid) {
        $p = one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$pid]);
        check($p && refundable($p, lot($p['lot_id'])), 'This deposit is not eligible for a refund.');
        check($p['gateway'] === $GLOBALS['config']['mode'], 'Switch to the original payment mode.');
        $key = 'ref_' . $p['receipt'];
        $r =
            $p['gateway'] === 'demo'
                ? [
                    'payment_id' => $p['payment_ref'],
                    'amount' => $p['amount'],
                    'currency' => 'INR',
                    'status' => 'processed',
                    'id' => $key,
                ]
                : razor(
                    'payments/' . rawurlencode($p['payment_ref']) . '/refund',
                    ['amount' => $p['amount'], 'speed' => 'normal', 'receipt' => $key],
                    $key,
                );
        check(($r['payment_id'] ?? '') === $p['payment_ref'], 'Refund reference mismatch.');
        recordRefund($r, $p['gateway']);
    });
}

function syncOrder(array $p): void
{
    check($p['gateway'] === 'razorpay_test', 'Only Razorpay orders can be synced.');
    if ($p['refund_ref']) {
        $r = razor('refunds/' . rawurlencode($p['refund_ref']));
        check(($r['payment_id'] ?? '') === $p['payment_ref'], 'Payment mismatch.');
        atomic(fn() => recordRefund($r, 'razorpay_test'));
        return;
    }
    $response = razor('orders/' . rawurlencode($p['order_ref']) . '/payments');
    foreach ($response['items'] ?? [] as $item) {
        if (($item['order_id'] ?? '') !== $p['order_ref']) {
            continue;
        }
        if ($item['status'] === 'captured' && empty($item['amount_refunded'])) {
            atomic(fn() => recordCapture($item, 'razorpay_test'));
            return;
        }
        if (!empty($item['amount_refunded']) || $item['status'] === 'refunded') {
            $refunds = razor('payments/' . rawurlencode($item['id']) . '/refunds');
            foreach ($refunds['items'] ?? [] as $r) {
                if (($r['payment_id'] ?? '') === $p['payment_ref'] && $r['amount'] === $p['amount']) {
                    atomic(fn() => recordRefund($r, 'razorpay_test'));
                    return;
                }
            }
        }
    }
    throw new Rule('No verified capture or full refund found. Check the Razorpay dashboard before retrying.');
}

function acceptWebhook(string $raw, string $sig, string $eventId): void
{
    global $config;
    requireTestKeys();
    verifySignature($raw, $sig, $config['webhook_secret']);
    check($eventId !== '' && strlen($eventId) <= 160, 'Missing event ID.');
    $event = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    $type = $event['event'] ?? '';
    if (!in_array($type, ['payment.captured', 'order.paid', 'refund.processed', 'refund.failed'], true)) {
        return;
    }
    atomic(function () use ($eventId, $type, $event) {
        if (
            !query('INSERT IGNORE INTO webhook_events VALUES(?,?,?)', [$eventId, $type, time()])->rowCount()
        ) {
            return;
        }
        if (str_starts_with($type, 'refund.')) {
            $r = $event['payload']['refund']['entity'] ?? [];
            recordRefund($r, 'razorpay_test');
        } else {
            $p = $event['payload']['payment']['entity'] ?? [];
            recordCapture($p, 'razorpay_test');
        }
    });
}
