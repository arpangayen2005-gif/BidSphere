<?php
declare(strict_types=1);

function icon(string $name,int $size=19): string {
    $paths=[
        'arrow'=>'M5 12h14m-6-6 6 6-6 6',
        'diagonal'=>'M5 19 19 5M6 5h13v13',
        'back'=>'M19 12H5m6-6-6 6 6 6',
        'clock'=>'M12 7v5l3 2M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0',
        'heart'=>'M20.8 4.9a5.5 5.5 0 0 0-7.8 0l-1 1-1-1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.3a5.5 5.5 0 0 0 0-7.8Z',
        'search'=>'M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 1 1 15 0M16 16l5 5',
        'bell'=>'M5 10a7 7 0 0 1 14 0c0 5 2 7 2 7H3s2-2 2-7M10 20a2.3 2.3 0 0 0 4 0',
        'gavel'=>'M14 13 6 5l3-3 8 8-3 3Zm-4-4-8 8a2 2 0 0 0 3 3l8-8M12 21h10m-8-3h6',
        'spark'=>'M12 2c1 6 4 9 10 10-6 1-9 4-10 10-1-6-4-9-10-10 6-1 9-4 10-10Z',
        'sort'=>'M7 20V4L3 8m14-4v16l4-4',
        'plus'=>'M12 5v14m-7-7h14',
        'user'=>'M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21v-2a6 6 0 0 1 6-5h4a6 6 0 0 1 6 5v2',
        'lock'=>'M7 10V7a5 5 0 0 1 10 0v3M5 10h14v11H5zM12 14v3',
        'menu'=>'M3 7h18M3 12h18M3 17h18',
        'close'=>'m6 6 12 12M18 6 6 18'
    ];
    return '<svg aria-hidden="true" width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path d="'.$paths[$name].'"/></svg>';
}

function button(string $label,string $action,array $fields=[],string $class='btn',string $confirm=''): void { ?>
<form class="inline" data-action="<?= esc($action) ?>" <?php if($confirm): ?>data-confirm="<?= esc($confirm) ?>"<?php endif ?>>
    <?php foreach($fields as $k=>$v): ?>
    <input type="hidden" name="<?= esc($k) ?>" value="<?= esc($v) ?>"><?php endforeach ?>
    <button class="<?= esc($class) ?>"><?= esc($label) ?></button>
</form>
<?php }

function watchButton(array $a): void {
    global $uid,$watchIds;
    $on=in_array($a['id'],$watchIds,true);
    $title=$on?'Remove from watchlist':'Add to watchlist';
    if(!$uid){ ?><a class="heart" href="?page=login&lot=<?= $a['id'] ?>" aria-label="Sign in to watch this lot"><?= icon('heart',18) ?></a><?php return; } ?>
<form data-action="watch">
    <input type="hidden" name="lot" value="<?= $a['id'] ?>">
    <input type="hidden" name="save" value="<?= $on?0:1 ?>">
    <button class="heart <?= $on?'saved':'' ?>" title="<?= $title ?>" aria-label="<?= $title ?>"><?= icon('heart',18) ?></button>
</form>
<?php }

function timer(array $a): string {
    return '<span class="timer" data-end="'.$a['ends_at'].'">'.gmdate('H:i:s',max(0,$a['ends_at']-time())).'</span>';
}

function card(array $a): void {
    $href='?page=lot&id='.$a['id']; ?>
<article class="card" data-category="<?= esc($a['category']) ?>" data-title="<?= esc(strtolower($a['title'].' '.$a['category'].' '.lotCode($a['id']))) ?>" data-price="<?= $a['price'] ?>" data-count="<?= $a['bid_count'] ?>" data-time="<?= $a['ends_at'] ?>" data-id="<?= $a['id'] ?>">
    <div class="cover">
        <a class="fill" href="<?= $href ?>" tabindex="-1"><img src="<?= photo($a) ?>" alt="<?= esc($a['title']) ?>"></a>
        <?php watchButton($a); ?>
        <span class="remaining"><?= icon('clock',14) ?> <?= $a['state']==='live'?timer($a):esc(ucfirst($a['state'])) ?></span>
    </div>
    <div class="card-body">
        <div class="kicker"><?= esc($a['category']) ?> <span> / </span> <?= lotCode($a['id']) ?>
        </div>
        <h3><a href="<?= $href ?>"><?= esc($a['title']) ?></a></h3>
        <div class="between">
            <div><small><?= $a['bid_count']?'Current bid':'Starting bid' ?></small><strong><?= money($a['price']) ?></strong>
            </div>
            <span class="count"><?= icon('gavel',16) ?> <?= $a['bid_count'] ?> <?= $a['bid_count']===1?'bid':'bids' ?></span>
        </div>
    </div>
</article>
<?php }

function paymentRows(array $payments,bool $showUser=false): void {
    global $config;
    if(!$payments){echo '<p class="muted">No payments yet.</p>';return;}
    foreach($payments as $p){
        $a=lot($p['lot_id']); ?>
<div class="row">
    <div class="grow">
        <a class="bold" href="?page=lot&id=<?= $a['id'] ?>"><?= esc($a['title']) ?></a>
        <small><?= ucfirst($p['purpose']) ?> · <?= $p['gateway']==='demo'?'Simulation':'Razorpay test' ?> · <?= dateLabel($p['created']) ?></small>
        <small><?= esc($p['order_ref']) ?> <?= $showUser?' · '.bidder($p['user_id']):'' ?></small>
    </div>
    <div><b><?= money($p['amount']) ?></b><small><?= esc(ucfirst(str_replace('_',' ',$p['status']))) ?></small>
    </div>
    <div class="actions">
        <?php if($p['paid_at']): ?><a class="btn light sm" href="?page=receipt&id=<?= $p['id'] ?>">Receipt</a><?php endif;
        if($p['gateway']==='razorpay_test' && $config['mode']==='razorpay_test' && $p['status']!=='refunded') button('Sync','sync',['payment'=>$p['id']],'btn light sm');
        if(refundable($p,$a)) {
        if($showUser) button('Refund deposit','refund',['payment'=>$p['id']],'btn sm','Return this entire deposit to the original payment?');
        else echo '<span class="tag">Refund due</span>';
        } elseif(!$showUser && $p['status']==='created' && (($p['purpose']==='purchase' && $a['state']==='closed') || ($p['purpose']==='deposit' && $a['state']==='live'))){ ?>
        <a class="btn sm" href="?page=lot&id=<?= $a['id'] ?>">Resume</a>
        <?php } ?>
    </div>
</div>
<?php }
}
