<?php $p=ownedPayment($id,$uid,$admin);check((bool)$p['paid_at'],'Payment is not captured.');$a=lot($p['lot_id']); ?>
<div class="receipt panel">
    <div class="between">
        <h2>BidSphere</h2><span class="tag"><?= $p['gateway']==='demo'?'Simulated':'Razorpay test' ?></span>
    </div>
    <h1>Payment receipt</h1>
    <h3><?= esc($a['title']) ?></h3>
    <dl><?php foreach(['Reference'=>$p['receipt'],'Buyer'=>bidder($p['user_id']),'Captured'=>dateLabel($p['paid_at']),'Type'=>ucfirst($p['purpose']),'Order ID'=>$p['order_ref'],'Payment ID'=>$p['payment_ref'],'Refund ID'=>$p['refund_ref']?:'—','Status'=>ucfirst($p['status']),'Original amount'=>money($p['amount'])] as $k=>$v): ?>
        <dt><?= $k ?></dt><dd><?= esc($v) ?></dd><?php endforeach; ?>
    </dl>
    <p>Test transaction only. No real funds were collected.</p>
    <button class="btn" id="print">Print or save PDF</button>
</div>
