<div class="narrow">
    <div class="panel auth"><span class="kicker">BidSphere account</span>
        <h1>Sign in</h1>
        <form data-action="login" class="stack">
            <input type="hidden" name="next" value="<?= esc(value($_GET,'next')) ?>">
            <input type="hidden" name="lot" value="<?= (int)($_GET['lot']??0) ?>">
            <label>Email address<input autofocus required name="email" type="email" autocomplete="email"></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button class="btn">Sign in <?= icon('arrow') ?></button>
        </form>
        <p>New here? <a href="?page=register&next=<?= rawurlencode(value($_GET,'next')) ?>&lot=<?= (int)($_GET['lot']??0) ?>">Create an account</a></p>
    </div>
</div>
