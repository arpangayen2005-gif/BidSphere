<?php
declare(strict_types=1);
try {
    require dirname(__DIR__).'/app/web.php';
    require BASE.'/app/components.php';
    session_write_close();
    closeDue();
    $revision=one('SELECT revision FROM changes WHERE id=1')['revision'];
    $page=value($_GET,'page')?:'home';
    $id=(int)($_GET['id']??0);
    $titles=['home'=>'Auctions','lot'=>'Auction room','login'=>'Sign in','register'=>'Create account',
        'account'=>'My bids','watch'=>'Watchlist','sell'=>'Seller studio','admin'=>'Auction desk',
        'pay'=>'Payment simulator','receipt'=>'Receipt','alerts'=>'Notifications','guide'=>'How bidding works'];
    check(isset($titles[$page]),'Page not found.');
    if(!$uid && !in_array($page,['home','lot','register','login','guide'],true)){
        header('Location: ?page=login&next='.$page);
        exit;
    }
    if($page==='admin') check($admin,'The auction desk is for administrators.');
    $watchIds=$uid ? array_column(rows('SELECT lot_id FROM watches WHERE user_id=?',[$uid]),'lot_id'):[];
    $unread=$uid ? one('SELECT COUNT(*) n FROM notices WHERE user_id=? AND seen=0',[$uid])['n']:0;
    ob_start();
    require BASE.'/views/'.$page.'.php';
    $content=ob_get_clean();
} catch(Throwable $e){
    if(ob_get_level()) ob_clean();
    http_response_code($e instanceof Rule?404:503);
    echo '<!doctype html>
<meta name="viewport" content="width=device-width"><title>BidSphere</title>
<link rel="stylesheet" href="assets/site.css">
<main class="wrap narrow">
    <h1>BidSphere</h1>
    <div class="panel">';
        echo $e instanceof Rule?htmlspecialchars($e->getMessage()):'Check that MySQL is running and run <code>php bin/install.php</code> from the project folder. Verify config/local.php.';
        if(!($e instanceof Rule)) error_log('BidSphere page: '.$e->getMessage());
        exit('<p><a href="./">Back to auctions</a></p>
    </div>
</main>');
}
?>
<!doctype html>
<html lang="en-IN">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf" content="<?= $_SESSION['csrf'] ?>">
        <title><?= esc($titles[$page]) ?> · BidSphere</title>
        <link rel="icon" href="assets/mark.svg">
        <link rel="preload" as="font" href="assets/fonts/Manrope.ttf" type="font/ttf" crossorigin>
        <link rel="stylesheet" href="assets/site.css">
        <script defer src="assets/site.js"></script>
    </head>
    <body data-user="<?= $uid ?>" data-page="<?= $page ?>" data-now="<?= time() ?>" data-port="<?= (int)$config['websocket_port'] ?>" data-revision="<?= $revision ?>">
        <header class="top">
            <div class="wrap header">
                <a class="brand" href="./"><img src="assets/mark.svg" alt="" width="36" height="36">BidSphere</a>
                <nav id="nav">
                    <?php foreach(['home'=>'Auctions','watch'=>'Watchlist','account'=>'My bids','sell'=>'Sell an item']+($admin?['admin'=>'Admin']:[]) as $key=>$text): ?>
                    <a href="?page=<?= $key ?>" class="<?= $page===$key || ($page==='lot' && $key==='home')?'active':'' ?>"><?= $text ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="actions tools">
                    <?php if($uid): ?>
                    <a data-sync id="bell" class="bell" href="?page=alerts" aria-label="Notifications"><?= icon('bell',22) ?><?php if($unread): ?><i><?= $unread ?></i><?php endif; ?></a>
                    <details class="user">
                        <summary><span class="avatar"><?= esc(strtoupper(preg_match('/^[a-z]/i',$me['name'])?$me['name'][0]:'B')) ?></span><b><?= esc(explode(' ',$me['name'])[0]) ?></b></summary>
                        <div class="popup"><strong><?= esc($me['name']) ?></strong><small><?= esc($me['email']) ?></small><a href="?page=account#ledger">Payments</a><a href="?page=guide">How it works</a><?php button('Sign out','logout',[],'link'); ?>
                        </div>
                    </details>
                    <?php else: ?>
                    <a class="bold" href="?page=login">Sign in</a><a class="btn" href="?page=register">Join free <?= icon('arrow',17) ?></a>
                    <?php endif; ?>
                    <button id="menu" class="icon" aria-label="Toggle navigation" aria-expanded="false"><?= icon('menu',23) ?></button>
                </div>
            </div>
        </header>
        <main class="wrap"><?= $content ?>
        </main>
        <footer>
            <div class="wrap between">
                <div class="actions"><b>BidSphere</b><span><?= $config['mode']==='demo'?'Local simulation':'Razorpay test mode' ?></span>
                </div>
                <div class="actions"><span id="connection">Auto refresh</span><a class="bold" href="?page=guide">How bidding works</a>
                </div>
            </div>
        </footer>
        <div id="toast" role="status" hidden>
        </div>
        <dialog id="confirm">
            <h3>Confirm action</h3>
            <p></p>
            <div class="actions">
                <button class="btn light" value="no">Cancel</button>
                <button class="btn" value="yes">Confirm</button>
            </div>
        </dialog>
    </body></html>
