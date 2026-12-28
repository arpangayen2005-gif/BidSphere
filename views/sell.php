<div class="between page-head">
    <div>
        <h1>Seller studio</h1>
        <p>Submit a lot for review and track your listings.</p>
    </div><a class="btn" href="#new"><?= icon('plus') ?> New listing</a>
</div>
<div class="panel" id="listings" data-sync>
    <h2>Your lots</h2>
    <?php $listings=rows('SELECT '.LOT_FIELDS.' FROM lots WHERE seller=? ORDER BY id DESC',[$uid]);
    foreach($listings as $a):
    $sale=$a['leader']?paymentFor($a['id'],$a['leader'],'purchase'):null; ?>
    <a class="row" href="?page=lot&id=<?= $a['id'] ?>"><img class="thumb" alt="" src="<?= photo($a) ?>">
    <div class="grow"><b><?= esc($a['title']) ?></b><small><?= lotCode($a['id']) ?> · <?= $a['bid_count'] ?> bids <?= $a['state']==='live'?' · '.timer($a):'' ?></small>
    </div>
    <b><?= money($a['price']) ?></b> <span class="tag"><?= esc(ucfirst($sale['status']??$a['state'])) ?></span><?= icon('arrow') ?></a>
    <?php endforeach; if(!$listings): ?>
    <p>You have no listings yet.</p><?php endif; ?>
</div>
<div class="panel" id="new">
    <h2>List an item</h2>
    <form data-action="submit" class="stack">
        <label>Title<input required name="title" minlength="4" maxlength="90" placeholder="Model, edition or year"></label>
        <div class="pair">
            <label>Category<select name="category"><?php foreach(CATEGORIES as $c): ?><option><?= $c ?></option><?php endforeach; ?></select></label>
            <label>Condition<select name="condition"><?php foreach(CONDITIONS as $c): ?><option><?= $c ?></option><?php endforeach; ?></select></label>
        </div>
        <label>Description<textarea required rows="4" name="details" minlength="15" maxlength="2000" placeholder="Include wear, accessories and collection details."></textarea></label>
        <div class="pair">
            <label>Photo from gallery<select name="photo" id="photo"><?php foreach(PHOTOS as $key=>$label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?></select></label>
            <label>Or upload a JPEG or PNG under 1.8 MB<input type="file" name="image" accept="image/png,image/jpeg"></label>
        </div>
        <img id="preview" class="thumb" alt="Listing preview" src="assets/photos/omega.jpg">
        <div class="pair">
            <label>Starting bid (₹)<input type="number" name="opening" min="1" max="99999" required value="100"></label>
            <label>Bid increment (₹)<input type="number" name="increment" min="1" max="100000" required value="10"></label>
            <label>Refundable deposit (₹)<input type="number" name="deposit" min="0" max="100000" required value="0"></label>
            <label>Duration after approval<select name="duration"><option value="90">90 seconds</option><option value="300">5 minutes</option><option value="3600">1 hour</option><option value="21600">6 hours</option><option value="86400" selected>1 day</option><option value="259200">3 days</option></select></label>
        </div><small>Leave deposit at zero for free participation. The room accepts whole rupees up to ₹1,00,000.</small>
        <button class="btn">Submit for review <?= icon('arrow') ?></button>
    </form>
</div>
