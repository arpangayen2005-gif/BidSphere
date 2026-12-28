<?php
$catalogue=rows("SELECT ".LOT_FIELDS." FROM lots WHERE state='live' ORDER BY ends_at,id");
$feature=null;
foreach($catalogue as $candidate) if($candidate['featured']) $feature=$candidate;
?>
<section data-sync id="spotlight">
    <?php if($feature): $a=$feature; ?>
    <div class="hero">
        <img src="<?= photo($a) ?>" alt="Steel chronograph with a grey dial">
        <div class="hero-copy">
            <div class="eyebrow"><span><?= icon('spark',15) ?> Featured auction</span> <?= lotCode($a['id']) ?>
            </div>
            <h1><?= esc($a['title']) ?></h1>
            <p>Planet Ocean chronograph &nbsp;·&nbsp; Stainless steel</p>
            <div class="figures">
                <div><small>Current bid</small><strong><?= money($a['price']) ?></strong>
                </div>
                <div><small>Ends in</small><strong><?= timer($a) ?></strong>
                </div>
            </div>
            <a class="btn white" href="?page=lot&id=<?= $a['id'] ?>">View auction <?= icon('diagonal',17) ?></a>
        </div>
    </div>
    <?php endif; ?>
</section>
<div class="between heading">
    <h2>Live auctions <span data-sync id="total"><?= count($catalogue) ?></span></h2>
    <div class="actions filters">
        <label class="search"><?= icon('search',18) ?>
            <input type="search" id="search" placeholder="Search auctions" aria-label="Search auctions"></label>
        <label class="sort"><?= icon('sort',16) ?><select id="sort" aria-label="Sort auctions"><option value="time">Ending soon</option><option value="id">Newest first</option><option value="count">Most bids</option><option value="price">Price, low first</option><option value="high">Price, high first</option></select></label>
    </div>
</div>
<div class="pills" id="filters"><?php foreach(array_merge(['All'],CATEGORIES) as $c): ?>
    <button data-category="<?= esc($c) ?>" class="<?= $c==='All'?'selected':'' ?>" aria-pressed="<?= $c==='All'?'true':'false' ?>"><?= $c ?></button><?php endforeach; ?>
</div>
<div class="grid" data-sync id="catalogue"><?php foreach($catalogue as $a) card($a); ?>
</div>
<div id="empty" hidden class="empty">
    <h3>No matching auctions</h3>
    <p>Try another search or category, or list the first item.</p><a href="?page=sell" class="btn">Sell an item</a>
</div>
