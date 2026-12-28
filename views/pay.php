<?php $p=ownedPayment($id,$uid);check($p['gateway']==='demo' && $config['mode']==='demo','Simulator unavailable.');$a=lot($p['lot_id']); ?>
<div class="narrow">
    <div class="panel" data-sync id="checkout">
        <span class="tag">Local simulation · No money moves</span>
        <h1><?= ucfirst($p['purpose']) ?></h1>
        <h3><?= esc($a['title']) ?></h3>
        <p><?= lotCode($a['id']) ?> · <?= money($p['amount']) ?></p>
        <?php if($p['status']==='created') button('Simulate payment · '.money($p['amount']),'simulate',['payment'=>$id],'btn wide');
        else echo '<p>Payment '.esc($p['status']).'</p>'; ?>
        <p><a href="?page=lot&id=<?= $p['lot_id'] ?>">Return to lot</a></p>
    </div>
</div>
