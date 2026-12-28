<div class="page-head">
    <h1>My bids</h1>
    <p>Follow your offers, finish checkout and find your receipts.</p>
</div>
<div id="activity" data-sync>
    <div class="panel">
        <h2>Buying activity</h2>
        <?php $mine=rows('SELECT '.LOT_FIELDS.' FROM lots WHERE id IN (SELECT lot_id FROM offers WHERE user_id=?) ORDER BY ends_at DESC',[$uid]);
        foreach($mine as $a):
        $lead=$a['leader']===$uid;
        $win=$a['state']==='closed' && $lead;
        $paid=paymentFor($a['id'],$uid,'purchase');
        $status=$win?($paid && $paid['paid_at']?ucfirst($paid['status']):'Won · payment due'):($a['state']==='live'?($lead?'Leading':'Outbid'):ucfirst($a['state']));
        ?>
        <div class="row"><img class="thumb" alt="" src="<?= photo($a) ?>">
            <div class="grow"><b><?= esc($a['title']) ?></b>
                <small><?= $status ?> · Your limit <?= money(ceilingFor($a['id'],$uid)) ?></small>
            </div>
            <b><?= money($a['price']) ?></b><a class="btn sm <?= $win?'':'light' ?>" href="?page=lot&id=<?= $a['id'] ?>"><?= $win && empty($paid['paid_at'])?'Checkout':'View lot' ?></a>
        </div>
        <?php endforeach; if(!$mine): ?>
        <p>No bids yet. <a href="./">Browse live auctions</a></p><?php endif; ?>
    </div>
    <div class="panel" id="ledger">
        <h2>Payment history</h2><?php paymentRows(rows('SELECT * FROM payments WHERE user_id=? ORDER BY id DESC',[$uid])); ?>
    </div>
</div>
