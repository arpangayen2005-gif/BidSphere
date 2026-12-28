<?php
$a=lot($id);
$owner=$a['seller']===$uid;
check(!in_array($a['state'],['review','rejected'],true) || $owner || $admin,'This listing is private.');
$leading=$a['leader']===$uid;
$mine=$uid?ceilingFor($id,$uid):0;
$deposit=paymentFor($id,$uid,'deposit');
$purchase=paymentFor($id,$uid,'purchase');
$next=$leading ? $mine+100 : nextBid($a);
$live=$a['state']==='live';
$seller=one('SELECT name FROM users WHERE id=?',[$a['seller']]);
?>
<a class="crumb" href="./"><?= icon('back',16) ?> All auctions</a>
<div class="split">
    <section>
        <div class="large-photo"><img src="<?= photo($a) ?>" alt="<?= esc($a['title']) ?>">
            <div data-sync id="fav"><?php if(!in_array($a['state'],['review','rejected'])) watchButton($a); ?>
            </div>
        </div>
        <div class="description">
            <h2>About this lot</h2>
            <p><?= nl2br(esc($a['details'])) ?></p>
            <dl>
                <dt>Condition</dt><dd><?= esc($a['item_condition']) ?></dd>
                <dt>Seller</dt><dd><?= esc($seller['name']) ?></dd>
                <dt>Starting bid</dt><dd><?= money($a['opening']) ?></dd>
                <dt>Bid increment</dt><dd><?= money($a['increment_by']) ?></dd>
                <dt>Refundable deposit</dt><dd><?= $a['deposit']?money($a['deposit']):'None' ?></dd>
            </dl>
        </div>
    </section>
    <section>
        <div class="panel bidbox" data-sync id="bidbox">
            <div class="between"><span class="kicker"><?= lotCode($id) ?> / <?= esc($a['category']) ?></span><span class="tag <?= $live?'green':'' ?>"><?= ucfirst($a['state']) ?></span>
            </div>
            <h1><?= esc($a['title']) ?></h1>
            <div class="figures">
                <div><small><?= $a['bid_count']?($live?'Current bid':'Final bid'):'Starting bid' ?></small><strong><?= money($a['price']) ?></strong>
                </div>
                <?php if($live): ?>
                <div><small>Ends in</small><strong><?= timer($a) ?></strong>
                </div><?php else: ?>
                <div><small>Public bids</small><strong><?= $a['bid_count'] ?></strong>
                </div><?php endif; ?>
            </div>
            <?php if($live): ?>
            <small class="closing">Closes <?= dateLabel($a['ends_at']) ?> · <?= $a['extensions'] ?>/3 extensions</small>
            <?php if($owner): ?>
            <p>You listed this item. You can follow the auction here.</p>
            <?php elseif(!$uid): ?><a class="btn wide" href="?page=login&lot=<?= $id ?>">Sign in to bid <?= icon('arrow') ?></a>
            <?php elseif($a['deposit'] && ($deposit['status']??'')!=='paid'): ?>
            <p>A refundable deposit of <?= money($a['deposit']) ?> unlocks bidding. The winner pays the full bid separately.</p>
            <?php button('Pay deposit · '.money($a['deposit']),'checkout',['lot'=>$id,'purpose'=>'deposit'],'btn wide'); ?>
            <?php elseif($next>LIMIT_PAISE): ?>
            <p>The bidding limit for this room has been reached.</p>
            <?php else: ?>
            <?php if($mine): ?>
            <p class="info"><?= $leading?'You are leading.':'You have been outbid.' ?> Your last limit was <?= money($mine) ?>.</p><?php endif; ?>
            <form class="stack" data-action="bid" data-leading="<?= (int)$leading ?>">
                <input name="lot" type="hidden" value="<?= $id ?>">
                <?php if(!$leading): ?>
                <div class="switch">
                    <label>
                        <input type="radio" name="type" value="manual" checked>Bid now</label>
                    <label>
                        <input type="radio" name="type" value="auto">Automatic bid</label>
                </div>
                <?php else: ?>
                <input name="type" type="hidden" value="auto"><?php endif; ?>
                <label><span class="field-label"><?= $leading?'Raise private maximum':'Your bid' ?> (₹)</span>
                    <input type="number" name="amount" step="1" min="<?= $next/100 ?>" max="100000" required value="<?= $next/100 ?>" inputmode="numeric"></label>
                <small class="bid-hint"></small>
                <button class="btn"><?= icon('gavel') ?> <span><?= $leading?'Raise maximum':'Place bid' ?></span></button>
            </form>
            <?php endif; ?>
            <?php elseif($a['state']==='closed'): ?>
            <?php if(!$a['leader']): ?>
            <p>This auction closed without bids.</p>
            <?php elseif($leading): ?>
            <h3>You won this lot</h3>
            <?php if($purchase && $purchase['paid_at']): ?>
            <p>Payment <?= esc($purchase['status']) ?>.</p><a href="?page=receipt&id=<?= $purchase['id'] ?>" class="btn">View receipt</a>
            <?php else: ?>
            <p>Pay the final bid to complete checkout. Any deposit is refunded separately by the auction desk.</p>
            <?php button('Checkout · '.money($a['price']),'checkout',['lot'=>$id,'purpose'=>'purchase'],'btn wide'); endif; ?>
            <?php else: ?>
            <p><?= bidder($a['leader']) ?> won at <?= money($a['price']) ?>.</p><?php endif; ?>
            <?php elseif($a['state']==='review'): ?>
            <p>The auction clock starts after approval.</p>
            <?php else: ?>
            <p>This listing is no longer accepting bids.</p><?php endif; ?>
            <?php if($deposit): ?>
            <p>Deposit <?= esc($deposit['status']) ?> · <a href="?page=account#ledger">Payment history</a></p><?php endif; ?>
            <?php if($admin && $a['state']==='review'): ?><a class="btn" href="?page=admin">Review at auction desk</a><?php endif; ?>
            <a class="helper" href="?page=guide"><?= icon('lock',14) ?> How bidding and deposits work</a>
        </div>
        <div class="panel history" data-sync id="history">
            <div class="between">
                <h3>Bid history</h3><span class="tag"><?= $a['bid_count'] ?> total</span>
            </div>
            <?php foreach(rows('SELECT * FROM bids WHERE lot_id=? ORDER BY id DESC LIMIT 30',[$id]) as $bid): ?>
            <div class="row">
                <div class="grow"><b><?= $uid===$bid['user_id']?'You':bidder($bid['user_id']) ?></b> <?= $bid['automatic']?'<small class="tag">Auto</small>':'' ?><small><?= date('d M, H:i:s',$bid['created']) ?> IST</small>
                </div><b><?= money($bid['amount']) ?></b>
            </div>
            <?php endforeach; if(!$a['bid_count']): ?>
            <p>No bids yet.</p><?php endif; ?>
            <?php if($a['bid_count']>30): ?><small>Showing the latest 30 results.</small><?php endif; ?>
        </div>
    </section>
</div>
