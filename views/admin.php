<div class="page-head">
    <h1>Auction desk</h1>
    <p>Review submissions, inspect unusual bidding and release deposits.</p>
</div>
<div class="panel between">
    <div>
        <h3>Practice round</h3><small>Start a 90-second camera auction at ₹100.</small>
    </div>
    <form data-action="practice" class="actions">
        <label class="check">
            <input type="checkbox" name="deposit" value="1"> ₹10 deposit</label>
        <button class="btn sm">Start round</button>
    </form>
</div>
<div id="desk" data-sync>
    <?php $review=rows("SELECT ".LOT_FIELDS." FROM lots WHERE state='review' ORDER BY id");
    $open=rows("SELECT ".LOT_FIELDS." FROM lots WHERE state='live' ORDER BY ends_at");
    $flags=rows('SELECT * FROM flags WHERE reviewed=0 ORDER BY id DESC');
    $payments=rows('SELECT * FROM payments ORDER BY id DESC');
    $sales=one("SELECT COALESCE(SUM(amount),0) total FROM payments WHERE status='paid' AND purpose='purchase' AND gateway=?",[$config['mode']]); ?>
    <div class="stats"><?php foreach(['Live lots'=>count($open),'Awaiting review'=>count($review),'Open flags'=>count($flags),'Paid sales in this mode'=>money((int)$sales['total'])] as $title=>$count): ?>
        <div><small><?= $title ?></small><strong><?= $count ?></strong>
        </div><?php endforeach; ?>
    </div>
    <div class="panel">
        <h2>Review queue</h2>
        <?php foreach($review as $a): ?>
        <div class="row"><img class="thumb" src="<?= photo($a) ?>" alt="">
            <div class="grow"><a class="bold" href="?page=lot&id=<?= $a['id'] ?>"><?= esc($a['title']) ?></a><small>Starts at <?= money($a['opening']) ?> · Deposit <?= money($a['deposit']) ?> · <?= $a['duration']/60 ?> min</small>
            </div>
            <?php button('Approve','moderate',['lot'=>$a['id'],'decision'=>'live'],'btn sm');button('Reject','moderate',['lot'=>$a['id'],'decision'=>'rejected'],'btn light sm','Reject this submission?'); ?>
        </div>
        <?php endforeach; if(!$review): ?>
        <p>All submissions have been reviewed.</p><?php endif; ?>
    </div>
    <div class="panel">
        <h2>Activity flags</h2>
        <?php foreach($flags as $f): ?>
        <div class="row">
            <div class="grow"><a class="bold" href="?page=lot&id=<?= $f['lot_id'] ?>"><?= lotCode($f['lot_id']) ?> · <?= esc($f['reason']) ?></a><small><?= bidder($f['user_id']) ?> · <?= dateLabel($f['created']) ?></small>
            </div>
            <?php button('Mark reviewed','review',['flag'=>$f['id']],'btn light sm'); ?>
        </div>
        <?php endforeach; if(!$flags): ?>
        <p>No flagged activity awaiting review.</p><?php endif; ?>
    </div>
    <div class="panel">
        <h2>Payments &amp; deposits</h2><?php paymentRows($payments,true); ?>
    </div>
    <div class="panel">
        <h2>Active auctions</h2>
        <?php foreach($open as $a): ?>
        <div class="row">
            <div class="grow"><a class="bold" href="?page=lot&id=<?= $a['id'] ?>"><?= esc($a['title']) ?></a>
                <small><?= lotCode($a['id']) ?> · <?= $a['bid_count'] ?> bids · <?= timer($a) ?></small>
            </div>
            <?php button('Cancel lot','moderate',['lot'=>$a['id'],'decision'=>'cancelled'],'btn light sm','Cancel this auction? Bids will close and deposits will be eligible for refund.'); ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
