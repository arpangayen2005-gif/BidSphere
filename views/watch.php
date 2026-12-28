<div class="page-head">
    <h1>Watchlist</h1>
    <p>Lots you saved for a closer look.</p>
</div>
<div id="watched" data-sync>
    <?php if($watchIds): ?>
    <div class="grid">
        <?php foreach(rows('SELECT '.LOT_FIELDS.' FROM lots WHERE id IN (SELECT lot_id FROM watches WHERE user_id=?) ORDER BY ends_at DESC',[$uid]) as $a) card($a); ?>
    </div><?php else: ?>
    <div class="empty">Select the heart on any lot to save it here.<p><a class="btn" href="./">Explore auctions</a></p>
    </div><?php endif; ?>
</div>
