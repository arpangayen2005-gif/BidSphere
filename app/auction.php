<?php
declare(strict_types=1);

const LOT_FIELDS = 'id,seller,title,category,details,item_condition,photo,opening,increment_by,deposit,duration,state,price,leader,ends_at,extensions,bid_count,featured';
function lot(int $id, bool $lock = false): array
{
    $row = one('SELECT ' . LOT_FIELDS . ' FROM lots WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    check($row !== null, 'This lot does not exist.');
    return $row;
}

function ceilingFor(int $lot, int $user): int
{
    return (int) (one('SELECT ceiling FROM offers WHERE lot_id=? AND user_id=? ORDER BY id DESC LIMIT 1', [
        $lot,
        $user,
    ])['ceiling'] ?? 0);
}

function nextBid(array $lot): int
{
    return $lot['leader'] === null ? $lot['opening'] : $lot['price'] + $lot['increment_by'];
}

// The previous winner already holds the highest ceiling. Only a new challenger can change the ranking.
// Returns [leader, public price, automatic response].
function compete(array $lot, int $user, int $amount, bool $auto, int $standing): array
{
    $leader = $lot['leader'];
    $step = $lot['increment_by'];
    if ($leader === null) {
        return [$user, $auto ? $lot['opening'] : $amount, $auto];
    }
    if ($user === $leader) {
        return [$user, $lot['price'], true];
    }
    if ($amount <= $standing) {
        return [$leader, min($standing, $amount + $step), true];
    }
    $price = $auto ? min($amount, max(nextBid($lot), $standing + $step)) : $amount;
    return [$user, $price, $auto];
}

function submitBid(int $id, int $user, int $amount, bool $auto): string
{
    return atomic(function () use ($id, $user, $amount, $auto) {
        $a = lot($id, true);
        $now = time();
        check($a['state'] === 'live' && $a['ends_at'] > $now, 'Bidding has closed.');
        check($a['seller'] !== $user, 'You cannot bid on your own lot.');
        if ($a['deposit'] > 0) {
            $p = paymentFor($id, $user, 'deposit');
            check(
                ($p['status'] ?? '') === 'paid' &&
                    $p['amount'] === $a['deposit'] &&
                    $p['gateway'] === $GLOBALS['config']['mode'],
                'Pay the participation deposit first in the current payment mode.',
            );
        }
        $old = $a['leader'];
        $standing = $old === null ? 0 : ceilingFor($id, $old);
        $raising = $old === $user;
        check(!$raising || $auto, 'You already lead. Increase your private maximum instead.');
        $minimum = $raising ? $standing + 100 : nextBid($a);
        check(
            $amount >= $minimum && $amount <= LIMIT_PAISE && $amount % 100 === 0,
            'Minimum is ' . money($minimum) . '. The maximum is ₹1,00,000.',
        );
        $recent = (int) one('SELECT COUNT(*) n FROM offers WHERE user_id=? AND lot_id=? AND created>=?', [
            $user,
            $id,
            $now - 20,
        ])['n'];
        check($recent < 10, 'Too many bids. Wait 20 seconds.');
        [$winner, $price, $automatic] = compete($a, $user, $amount, $auto, $standing);
        query('INSERT INTO offers(lot_id,user_id,ceiling,automatic,created) VALUES(?,?,?,?,?)', [
            $id,
            $user,
            $amount,
            (int) $auto,
            $now,
        ]);
        if ($recent === 4 || $price >= 4 * $a['price']) {
            query('INSERT INTO flags(lot_id,user_id,reason,created) VALUES(?,?,?,?)', [
                $id,
                $user,
                $recent === 4 ? 'Five offers in 20 seconds' : 'Public price jumped at least fourfold',
                $now,
            ]);
        }
        if ($raising) {
            changed();
            return 'Private maximum increased to ' . money($amount) . '.';
        }
        // One public record per challenge. A rebid by the standing bidder is folded into this result.
        query('INSERT INTO bids(lot_id,user_id,amount,automatic,created) VALUES(?,?,?,?,?)', [
            $id,
            $winner,
            $price,
            (int) $automatic,
            $now,
        ]);
        $extend = $a['ends_at'] - $now <= 15 && $a['extensions'] < 3 ? 1 : 0;
        query(
            'UPDATE lots SET leader=?,price=?,bid_count=bid_count+1,ends_at=ends_at+?,extensions=extensions+? WHERE id=?',
            [$winner, $price, $extend * 15, $extend, $id],
        );
        if ($old !== null && $winner !== $old) {
            notice($old, $id, 'Outbid at ' . money($price) . '.');
        }
        if ($winner !== $user) {
            notice($user, $id, 'An earlier maximum held the lead at ' . money($price) . '.');
        }
        changed();
        return $winner === $user
            ? 'You lead at ' . money($price) . '.'
            : 'Another bidder’s maximum kept the lead at ' . money($price) . '.';
    });
}

function closeDue(): void
{
    foreach (
        rows("SELECT id FROM lots WHERE state='live' AND ends_at<=? ORDER BY ends_at LIMIT 100", [time()])
        as $r
    ) {
        atomic(function () use ($r) {
            $a = lot($r['id'], true);
            if ($a['state'] !== 'live' || $a['ends_at'] > time()) {
                return;
            }
            query("UPDATE lots SET state='closed' WHERE id=?", [$a['id']]);
            if ($a['leader']) {
                notice($a['leader'], $a['id'], 'You won at ' . money($a['price']) . '. Checkout is ready.');
            }
            notice(
                $a['seller'],
                $a['id'],
                $a['leader'] ? 'Winning bid of ' . money($a['price']) . '.' : 'Closed without bids.',
            );
            changed();
        });
    }
}

function moderate(int $id, string $decision): void
{
    atomic(function () use ($id, $decision) {
        $a = lot($id, true);
        check(
            ($a['state'] === 'review' && in_array($decision, ['live', 'rejected'], true)) ||
                ($decision === 'cancelled' && $a['state'] === 'live' && $a['ends_at'] > time()),
            'This decision is no longer available.',
        );
        query('UPDATE lots SET state=?,ends_at=? WHERE id=?', [
            $decision,
            time() + ($decision === 'live' ? $a['duration'] : 0),
            $id,
        ]);
        notice($a['seller'], $id, 'Listing status changed to ' . $decision . '.');
        if ($decision === 'cancelled') {
            foreach (rows('SELECT DISTINCT user_id FROM offers WHERE lot_id=?', [$id]) as $u) {
                notice($u['user_id'], $id, 'This lot was cancelled. Paid deposits are refundable.');
            }
        }
        changed();
    });
}

function createLot(int $seller, array $data, ?string $image = null): int
{
    $keys = [
        'title',
        'category',
        'details',
        'item_condition',
        'photo',
        'opening',
        'increment_by',
        'deposit',
        'duration',
    ];
    $params = [$seller];
    foreach ($keys as $key) {
        $params[] = $data[$key];
    }
    $params[] = $data['opening'];
    $params[] = $image;
    query(
        'INSERT INTO lots(seller,title,category,details,item_condition,photo,opening,increment_by,deposit,duration,price,image_data) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
        $params,
    );
    $id = (int) db()->lastInsertId();
    changed();
    return $id;
}
