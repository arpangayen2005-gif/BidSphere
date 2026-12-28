<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/web.php';
try {
    check(
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
            hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''),
        'Refresh the page and try again.',
    );
    closeDue();
    $action = post('action');
    $id = (int) post('lot');
    $pid = (int) post('payment');
    if (in_array($action, ['login', 'register'], true)) {
        $email = strtolower(post('email'));
        $password = value($_POST, 'password');
        check(
            filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 190,
            'Enter a valid email.',
        );
        if ($action === 'register') {
            $name = post('name');
            check(
                lengthOk($name, 2, 70) && strlen($password) >= 10 && strlen($password) <= 72,
                'Enter a name and a password of 10–72 bytes.',
            );
            check(
                !one('SELECT id FROM users WHERE email=?', [$email]),
                'That address is already registered. Try signing in.',
            );
            query('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)', [
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
            ]);
            $user = (int) db()->lastInsertId();
        } else {
            $account = one('SELECT * FROM users WHERE email=?', [$email]);
            check(
                $account && password_verify($password, $account['password_hash']),
                'Incorrect email or password.',
            );
            $user = $account['id'];
        }
        session_regenerate_id(true);
        $_SESSION = ['uid' => $user, 'csrf' => bin2hex(random_bytes(32))];
        $next = in_array(post('next'), ['account', 'watch', 'sell', 'alerts'], true) ? post('next') : 'home';
        success('Welcome to BidSphere.', $id ? '?page=lot&id=' . $id : '?page=' . $next);
    }
    check($uid > 0, 'Please sign in first.');
    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        success('', '?page=home');
    }
    session_write_close();
    switch ($action) {
        case 'submit':
            $new = listLot($uid);
            success('Submitted for review.', '?page=lot&id=' . $new);
        case 'watch':
            $a = lot($id);
            check(!in_array($a['state'], ['review', 'rejected'], true), 'This lot is private.');
            if (post('save') === '1') {
                query('INSERT IGNORE INTO watches VALUES (?,?)', [$uid, $id]);
            } else {
                query('DELETE FROM watches WHERE user_id=? AND lot_id=?', [$uid, $id]);
            }
            changed();
            success(post('save') === '1' ? 'Added to watchlist.' : 'Removed from watchlist.');
        case 'bid':
            success(submitBid($id, $uid, rupees(post('amount')), post('type') === 'auto'));
        case 'read':
            query('UPDATE notices SET seen=1 WHERE user_id=?', [$uid]);
            changed();
            success('All notifications marked as read.');
        case 'checkout':
            $p = startPayment($id, $uid, post('purpose'));
            if ($p['gateway'] === 'demo') {
                success('', '?page=pay&id=' . $p['id']);
            }
            jsonOut([
                'ok' => true,
                'checkout' => [
                    'key' => $config['key_id'],
                    'order_id' => $p['order_ref'],
                    'amount' => $p['amount'],
                    'currency' => 'INR',
                    'name' => 'BidSphere',
                    'description' => lotCode($id) . ' • ' . $p['purpose'],
                    'prefill' => ['email' => $me['email'], 'name' => $me['name']],
                ],
                'payment' => $p['id'],
            ]);
        case 'simulate':
            simulate($pid, $uid);
            success('Simulation complete.', '?page=lot&id=' . ownedPayment($pid, $uid)['lot_id']);
        case 'verify':
            verifyCheckout(
                $pid,
                $uid,
                post('razorpay_order_id'),
                post('razorpay_payment_id'),
                post('razorpay_signature'),
            );
            success('Payment confirmed.');
        case 'sync':
            syncOrder(ownedPayment($pid, $uid, $admin));
            success('Payment status synced.');
    }
    check($admin, 'Administrator access required.');
    switch ($action) {
        case 'moderate':
            moderate($id, post('decision'));
            success('Listing updated.');
        case 'refund':
            refundDeposit($pid);
            success('Refund request recorded. Check the ledger for its status.');
        case 'review':
            query('UPDATE flags SET reviewed=1 WHERE id=?', [(int) post('flag')]);
            changed();
            success('Activity reviewed.');
        case 'practice':
            $seller = one("SELECT id FROM users WHERE email='seller@bidsphere.test'");
            check($seller !== null, 'The practice seller is missing.');
            $new = createLot($seller['id'], [
                'title' => 'Studio camera • practice auction',
                'category' => 'Cameras',
                'item_condition' => 'Excellent',
                'details' =>
                    'A short auction for trying out bids and checkout. This sample camera is not for sale.',
                'opening' => 10000,
                'increment_by' => 1000,
                'deposit' => post('deposit') === '1' ? 1000 : 0,
                'duration' => 90,
                'photo' => 'canon',
            ]);
            moderate($new, 'live');
            success('Practice auction opened.', '?page=lot&id=' . $new);
        default:
            throw new Rule('Unknown action.');
    }
} catch (Rule $e) {
    jsonOut(['ok' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('BidSphere action: ' . get_class($e) . ' ' . $e->getCode());
    jsonOut(
        [
            'ok' => false,
            'message' => 'Unable to complete the action. Refresh and check your account before retrying.',
        ],
        500,
    );
}
