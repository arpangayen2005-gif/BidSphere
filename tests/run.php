<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit();
}
require dirname(__DIR__) . '/app/bootstrap.php';

// Never point fixtures at the configured database. Only drop a schema created by this run.
$name = 'bidsphere_qa_' . bin2hex(random_bytes(6));
$server = connection(true);
$server->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$config['database'] = $name;
$config['mode'] = 'demo';
$total = 0;
function expectTrue(bool $ok, string $label): void
{
    global $total;
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'PASS  ' . $label . PHP_EOL;
    $total++;
}
function blocked(callable $action, string $label): void
{
    try {
        $action();
    } catch (Rule $e) {
        expectTrue(true, $label);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $label);
}
function fixture(int $deposit = 0): int
{
    $id = createLot(1, [
        'title' => 'Test camera',
        'category' => 'Cameras',
        'photo' => 'canon',
        'item_condition' => 'Good',
        'opening' => 10000,
        'increment_by' => 1000,
        'duration' => 90,
        'deposit' => $deposit,
        'details' => 'Sample test lot.',
    ]);
    moderate($id, 'live');
    return $id;
}
function expireLot(int $id): void
{
    query('UPDATE lots SET ends_at=? WHERE id=?', [time() - 1, $id]);
    closeDue();
}

try {
    foreach (explode(';', file_get_contents(BASE . '/database/schema.sql')) as $sql) {
        if (trim($sql) !== '') {
            db()->exec($sql);
        }
    }
    for ($i = 1; $i <= 4; $i++) {
        query('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)', [
            'Sample',
            "user$i@example.test",
            'disabled',
        ]);
    }

    expectTrue(money(10000000) === '₹1,00,000', 'Indian number formatting');
    blocked(fn() => rupees('12.99'), 'Fractional input rejected');
    $id = fixture();
    blocked(fn() => submitBid($id, 1, 10000, false), 'Seller cannot bid');
    blocked(fn() => submitBid($id, 2, 9900, false), 'Opening bid enforced');
    submitBid($id, 2, 20000, true);
    expectTrue(lot($id)['price'] === 10000, 'First automatic offer only shows the opening bid');
    blocked(fn() => submitBid($id, 2, 21000, false), 'No manual self-outbidding');
    submitBid($id, 3, 15000, false);
    expectTrue(lot($id)['leader'] === 2 && lot($id)['price'] === 16000, 'Proxy responds by one increment');
    submitBid($id, 3, 20000, true);
    expectTrue(lot($id)['leader'] === 2 && lot($id)['price'] === 20000, 'Earlier maximum wins a tie');
    submitBid($id, 2, 24000, true);
    expectTrue(
        lot($id)['bid_count'] === 3 && lot($id)['price'] === 20000,
        'Raising a limit produces no public bid',
    );
    submitBid($id, 3, 30000, true);
    expectTrue(
        lot($id)['price'] === 25000 && lot($id)['leader'] === 3,
        'New proxy clears the previous limit by one increment',
    );
    blocked(fn() => submitBid($id, 4, 25000, false), 'Stale offer rejected');
    blocked(fn() => startPayment($id, 3, 'purchase'), 'No early checkout');
    for ($i = 1; $i <= 4; $i++) {
        $end = time() + 9;
        query('UPDATE lots SET ends_at=? WHERE id=?', [$end, $id]);
        submitBid($id, $i % 2 ? 4 : 3, 30000 + $i * 1000, false);
        expectTrue(lot($id)['ends_at'] === $end + ($i <= 3 ? 15 : 0), 'Clock extension policy, round ' . $i);
    }
    expireLot($id);
    $n = one('SELECT COUNT(*) n FROM notices')['n'];
    closeDue();
    expectTrue(
        $n === one('SELECT COUNT(*) n FROM notices')['n'],
        'Closing twice does not repeat notifications',
    );
    blocked(fn() => submitBid($id, 2, 80000, true), 'No bids after close');
    blocked(fn() => startPayment($id, 2, 'purchase'), 'Non-winner denied');
    $p = startPayment($id, 3, 'purchase');
    expectTrue(
        $p['amount'] === lot($id)['price'] && startPayment($id, 3, 'purchase')['id'] === $p['id'],
        'Checkout reuses order and reads price from lot',
    );
    blocked(fn() => simulate($p['id'], 4), 'Cannot pay as another buyer');
    simulate($p['id'], 3);
    simulate($p['id'], 3);
    expectTrue(ownedPayment($p['id'], 3)['status'] === 'paid', 'Repeated simulation is idempotent');

    $id = fixture(1000);
    blocked(fn() => submitBid($id, 2, 10000, false), 'Deposit gate enforced');
    $d1 = startPayment($id, 2, 'deposit');
    $d2 = startPayment($id, 3, 'deposit');
    simulate($d1['id'], 2);
    simulate($d2['id'], 3);
    submitBid($id, 2, 10000, false);
    blocked(fn() => refundDeposit($d1['id']), 'No early deposit refund');
    expireLot($id);
    refundDeposit($d2['id']);
    expectTrue(ownedPayment($d2['id'], 3)['status'] === 'refunded', 'Losing deposit refunded');
    blocked(fn() => refundDeposit($d2['id']), 'Duplicate refund denied');
    blocked(fn() => refundDeposit($d1['id']), 'Winner must settle before refund');
    $p = startPayment($id, 2, 'purchase');
    simulate($p['id'], 2);
    refundDeposit($d1['id']);
    expectTrue(
        ownedPayment($d1['id'], 2)['status'] === 'refunded',
        'Winner deposit released after full checkout',
    );
    blocked(fn() => refundDeposit($p['id']), 'Purchase cannot be refunded as a deposit');
    $id = fixture(1000);
    $late = startPayment($id, 2, 'deposit');
    moderate($id, 'cancelled');
    simulate($late['id'], 2);
    refundDeposit($late['id']);
    expectTrue(
        ownedPayment($late['id'], 2)['status'] === 'refunded',
        'Late capture after cancellation is refundable',
    );

    // Two independent database connections challenge the same opening price.
    if (function_exists('proc_open')) {
        $race = fixture();
        $processes = [];
        $channels = [];
        $spec = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
        foreach ([2, 3] as $user) {
            $processes[$user] = proc_open(
                ['php', __DIR__ . '/worker.php', $name, (string) $race, (string) $user],
                $spec,
                $pipes,
            );
            $channels[$user] = $pipes;
        }
        foreach ($channels as $pipes) {
            if (trim((string) fgets($pipes[1])) !== 'ready') {
                throw new RuntimeException(
                    'Could not launch the competing PHP processes. Check your PHP command path.',
                );
            }
        }
        foreach ($channels as $pipes) {
            fwrite($pipes[0], "go\n");
            fclose($pipes[0]);
        }
        $results = [];
        foreach ($channels as $user => $pipes) {
            $results[] = trim((string) fgets($pipes[1]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($processes[$user]);
        }
        sort($results);
        expectTrue(
            $results === ['accepted', 'rejected'] && lot($race)['bid_count'] === 1,
            'Concurrent opening bids settle once',
        );
    } else {
        echo "SKIP  Race test requires proc_open.\n";
    }

    // Signed fixtures, no external requests. Set secrets only in this process.
    $id = fixture(1000);
    $p = startPayment($id, 2, 'deposit');
    query("UPDATE payments SET gateway='razorpay_test',order_ref='order_Sample' WHERE id=?", [$p['id']]);
    $config['mode'] = 'razorpay_test';
    $config['key_id'] = 'rzp_test_localfixture';
    $config['key_secret'] = 'test-key';
    $config['webhook_secret'] = 'fixture-secret';
    blocked(fn() => simulate($p['id'], 2), 'Simulator disabled in test mode');
    blocked(
        fn() => verifyCheckout($p['id'], 2, 'order_Sample', 'pay_Fixture', 'bad'),
        'Invalid Checkout signature rejected before network request',
    );
    $e = [
        'id' => 'pay_Fixture',
        'order_id' => 'order_Sample',
        'amount' => 1000,
        'currency' => 'INR',
        'status' => 'captured',
        'captured' => true,
    ];
    $raw = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => $e]]]);
    $sig = hash_hmac('sha256', $raw, $config['webhook_secret']);
    blocked(fn() => acceptWebhook($raw . ' ', $sig, 'evt_1'), 'Changed body rejected');
    foreach (
        [
            'amount' => 2000,
            'currency' => 'USD',
            'status' => 'authorized',
            'captured' => false,
            'order_id' => 'order_other',
        ]
        as $field => $bad
    ) {
        $invalid = array_replace($e, [$field => $bad]);
        blocked(
            fn() => atomic(fn() => recordCapture($invalid, 'razorpay_test')),
            'Wrong ' . $field . ' rejected',
        );
    }
    acceptWebhook($raw, $sig, 'evt_1');
    acceptWebhook($raw, $sig, 'evt_1');
    acceptWebhook($raw, $sig, 'evt_2');
    expectTrue(
        ownedPayment($p['id'], 2)['status'] === 'paid' &&
            one('SELECT COUNT(*) n FROM webhook_events')['n'] === 2,
        'Webhook deduplication and equivalent captures',
    );
    $r = [
        'id' => 'rfnd_Test',
        'payment_id' => 'pay_Fixture',
        'status' => 'processed',
        'currency' => 'INR',
        'amount' => 1000,
    ];
    $body = json_encode(['event' => 'refund.processed', 'payload' => ['refund' => ['entity' => $r]]]);
    acceptWebhook($body, hash_hmac('sha256', $body, $config['webhook_secret']), 'evt_3');
    acceptWebhook($raw, $sig, 'evt_4');
    expectTrue(ownedPayment($p['id'], 2)['status'] === 'refunded', 'Late capture cannot reverse a refund');
    echo "$total checks passed. No external payments made.\n";
} finally {
    $server->exec("DROP DATABASE $name");
}
