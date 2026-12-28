<div class="narrow">
    <div class="panel auth"><span class="kicker">BidSphere account</span>
        <h1>Join BidSphere</h1>
        <form data-action="register" class="stack">
            <input type="hidden" name="next" value="<?= esc(value($_GET,'next')) ?>">
            <input type="hidden" name="lot" value="<?= (int)($_GET['lot']??0) ?>">
            <label>Full name<input autofocus required name="name" autocomplete="name" maxlength="70" minlength="2"></label>
            <label>Email address<input required name="email" type="email" autocomplete="email"></label>
            <label>Password<input type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required placeholder="At least 10 characters"></label>
            <button class="btn">Create account <?= icon('arrow') ?></button>
        </form>
        <p>Already registered? <a href="?page=login&next=<?= rawurlencode(value($_GET,'next')) ?>&lot=<?= (int)($_GET['lot']??0) ?>">Sign in</a></p>
    </div>
</div>
