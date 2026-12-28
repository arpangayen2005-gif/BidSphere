<div class="page-head">
    <h1>Notifications</h1>
</div>
<div data-sync id="notifications" class="panel">
    <div class="between">
        <h3><?= $unread ?> unread</h3><?php if($unread) button('Mark all as read','read',[],'btn light sm'); ?>
    </div>
    <?php $alerts=rows('SELECT n.*,l.title FROM notices n JOIN lots l ON n.lot_id=l.id WHERE n.user_id=? ORDER BY n.id DESC LIMIT 100',[$uid]);
    foreach($alerts as $n): ?>
    <a class="row" href="?page=lot&id=<?= $n['lot_id'] ?>">
    <div class="grow"><b><?= esc($n['title']) ?></b>
        <p><?= esc($n['body']) ?></p><small><?= dateLabel($n['created']) ?></small>
    </div><?= $n['seen']?'':'<span class="tag">New</span>' ?><?= icon('arrow') ?></a>
    <?php endforeach; if(!$alerts): ?>
    <p>You’re all caught up.</p><?php endif; ?>
</div>
