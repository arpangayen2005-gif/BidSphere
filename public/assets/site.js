'use strict';

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const body = document.body;
const csrf = $('meta[name="csrf"]').content;
let revision = body.dataset.revision;
let offset = Number(body.dataset.now) * 1000 - Date.now();
let toastTimer;
const currency = (n) => '₹' + Number(n).toLocaleString('en-IN');

function toast(message, error = false) {
    if (!message) return;
    const el = $('#toast');
    el.textContent = message;
    el.classList.toggle('error', error);
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => (el.hidden = true), error ? 7000 : 4000);
}
toast(sessionStorage.getItem('flash'));
sessionStorage.removeItem('flash');

$('#menu').onclick = (ev) => {
    const open = $('#nav').classList.toggle('open');
    ev.currentTarget.setAttribute('aria-expanded', String(open));
};
document.addEventListener('click', (e) => {
    if (!e.target.closest('.user')) $('.user')?.removeAttribute('open');
});
$('#print')?.addEventListener('click', () => window.print());
const photo = $('#photo');
if (photo) {
    const file = $('input[name=image]');
    let localUrl;
    function preview() {
        if (localUrl) URL.revokeObjectURL(localUrl);
        localUrl = file.files[0] ? URL.createObjectURL(file.files[0]) : null;
        $('#preview').src = localUrl || 'assets/photos/' + photo.value + '.jpg';
    }
    photo.onchange = file.onchange = preview;
}

function filterLots() {
    const list = $('#catalogue');
    if (!list) return;
    const category = $('#filters .selected').dataset.category;
    const search = $('#search').value.trim().toLowerCase();
    const sort = $('#sort').value;
    const key = sort === 'high' ? 'price' : sort;
    const direction = ['high', 'count', 'id'].includes(sort) ? -1 : 1;
    let visible = 0;
    const cards = $$('.card', list);
    cards.sort((a, b) => direction * (Number(a.dataset[key]) - Number(b.dataset[key])));
    for (const card of cards) {
        card.hidden =
            (category !== 'All' && card.dataset.category !== category) ||
            !card.dataset.title.includes(search);
        if (!card.hidden) visible++;
        list.append(card);
    }
    $('#empty').hidden = visible > 0;
    $('#total').textContent = visible;
}
$('#search')?.addEventListener('input', filterLots);
$('#sort')?.addEventListener('change', filterLots);
$('#filters')?.addEventListener('click', (ev) => {
    if (ev.target.tagName !== 'BUTTON') return;
    for (const tab of $$('#filters button')) {
        tab.classList.toggle('selected', tab === ev.target);
        tab.setAttribute('aria-pressed', String(tab === ev.target));
    }
    filterLots();
});

function showBidMode() {
    const form = $('form[data-action=bid]');
    if (!form) return;
    const auto = form.elements.type.value === 'auto';
    const lead = form.dataset.leading === '1';
    const min = currency(form.elements.amount.min);
    $('.field-label', form).textContent =
        (lead ? 'Raise private maximum' : auto ? 'Private maximum' : 'Your bid') + ' (₹)';
    $('.bid-hint', form).textContent =
        'Minimum ' +
        min +
        '. ' +
        (auto
            ? 'Your limit stays private. We bid only as needed.'
            : 'This is the exact amount you are offering.');
    $('button span', form).textContent = lead ? 'Raise maximum' : auto ? 'Set maximum' : 'Place bid';
}
document.addEventListener('change', (ev) => {
    if (ev.target.name === 'type') showBidMode();
});
document.addEventListener('input', (ev) => {
    if (ev.target.name === 'amount') ev.target.dataset.edited = '1';
});

function tick() {
    const now = Math.floor((Date.now() + offset) / 1000);
    let expired = false;
    for (const timer of $$('.timer')) {
        const seconds = Math.max(0, Number(timer.dataset.end) - now);
        const numbers = [Math.floor(seconds / 3600), Math.floor((seconds % 3600) / 60), seconds % 60];
        timer.textContent = numbers.map((n) => String(n).padStart(2, '0')).join(':');
        timer.classList.toggle('urgent', seconds < 300);
        if (!seconds) expired = true;
    }
    if (expired) pulse();
}

// Replace only data panels. Preserve filters and the bidder's in-progress draft.
let refreshing = false,
    refreshAgain = false;
async function reloadPanels() {
    if (refreshing) {
        refreshAgain = true;
        return;
    }
    refreshing = true;
    try {
        const response = await fetch(location.href, { cache: 'no-store' });
        if (!response.ok) throw Error('Refresh failed.');
        const incoming = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (incoming.body.dataset.user !== body.dataset.user) {
            location.reload();
            return;
        }
        const old = $('form[data-action=bid]');
        const draft = old && {
            lead: old.dataset.leading,
            type: old.elements.type.value,
            amount: old.elements.amount.value,
            edited: old.elements.amount.dataset.edited,
            focus: document.activeElement === old.elements.amount,
        };
        for (const panel of $$('[data-sync]')) {
            const replacement = incoming.getElementById(panel.id);
            if (replacement) panel.replaceWith(replacement);
        }
        revision = incoming.body.dataset.revision;
        const bid = $('form[data-action=bid]');
        if (draft && bid && draft.lead === bid.dataset.leading) {
            if (draft.lead === '0') bid.elements.type.value = draft.type;
            if (draft.edited) {
                bid.elements.amount.value = draft.amount;
                bid.elements.amount.dataset.edited = '1';
            }
            if (draft.focus) bid.elements.amount.focus({ preventScroll: true });
        }
        showBidMode();
        filterLots();
        tick();
    } catch (e) {
        toast('Could not refresh. Check your connection.', true);
    } finally {
        refreshing = false;
        if (refreshAgain) {
            refreshAgain = false;
            reloadPanels();
        }
    }
}

let pinging = false;
let socket;
const statusEl = $('#connection');
function connected() {
    return socket && socket.readyState === WebSocket.OPEN;
}
async function pulse() {
    if (pinging || document.hidden) return;
    pinging = true;
    try {
        const response = await fetch('pulse.php', { cache: 'no-store' });
        const data = await response.json();
        if (String(data.uid) !== body.dataset.user) {
            location.reload();
            return;
        }
        offset = data.now * 1000 - Date.now();
        statusEl.classList.remove('off');
        statusEl.textContent = connected() ? 'Live updates' : 'Auto refresh';
        if (String(data.revision) !== revision) {
            if ($('#bidbox') && !$('#toast').classList.contains('error')) $('#toast').hidden = true;
            await reloadPanels();
        }
    } catch {
        statusEl.textContent = 'Reconnecting';
        statusEl.classList.add('off');
    } finally {
        pinging = false;
    }
}
function liveChannel() {
    const port = Number(body.dataset.port);
    if (!port || location.protocol !== 'http:' || !['127.0.0.1', 'localhost'].includes(location.hostname))
        return;
    socket = new WebSocket('ws://127.0.0.1:' + port + '/live');
    socket.onopen = socket.onmessage = pulse;
    socket.onclose = () => {
        statusEl.textContent = 'Auto refresh';
        setTimeout(liveChannel, 30000);
    };
}
function polling() {
    setTimeout(
        async () => {
            await pulse();
            polling();
        },
        connected() ? 12000 : 3000,
    );
}

function ask(question) {
    const dialog = $('#confirm');
    $('p', dialog).textContent = question;
    dialog.returnValue = 'no';
    return new Promise((resolve) => {
        dialog.onclose = () => resolve(dialog.returnValue === 'yes');
        for (const btn of $$('button', dialog)) btn.onclick = () => dialog.close(btn.value);
        dialog.showModal();
    });
}

async function send(data) {
    const response = await fetch('action.php', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: data,
    });
    const result = await response.json();
    if (!result.ok) throw Error(result.message || 'Could not complete request.');
    if (result.url) {
        if (result.message) sessionStorage.setItem('flash', result.message);
        location.href = result.url;
    } else if (result.checkout) {
        await launchCheckout(result);
    } else {
        toast(result.message);
        await reloadPanels();
    }
}
async function launchCheckout(payload) {
    if (!window.Razorpay) {
        await new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://checkout.razorpay.com/v1/checkout.js';
            script.onload = resolve;
            script.onerror = () =>
                reject(Error('Could not load Razorpay Checkout. Check your internet connection.'));
            document.head.append(script);
        });
    }
    const checkout = new window.Razorpay({
        ...payload.checkout,
        theme: { color: '#264be0' },
        modal: {
            ondismiss: () => {
                toast('Checkout closed. Check My bids before retrying.');
                reloadPanels();
            },
        },
        handler: async (fields) => {
            const form = new FormData();
            form.set('action', 'verify');
            form.set('payment', String(payload.payment));
            for (const key of ['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature'])
                form.set(key, fields[key]);
            try {
                await send(form);
            } catch (e) {
                toast(e.message + ' Check My bids → Sync.', true);
            }
        },
    });
    checkout.on('payment.failed', () => toast('Payment failed. Check My bids for the order status.', true));
    checkout.open();
}
document.addEventListener('submit', async (ev) => {
    const form = ev.target;
    if (!form.dataset.action) return;
    ev.preventDefault();
    const button = $('button', form);
    if (button.disabled) return;
    const data = new FormData(form);
    data.set('action', form.dataset.action);
    let question = form.dataset.confirm;
    if (form.dataset.action === 'bid') {
        const auto = data.get('type') === 'auto';
        question =
            (auto ? 'Set your private maximum to ' : 'Place a bid of ') +
            currency(data.get('amount')) +
            '? Submitted offers cannot be withdrawn.';
    }
    button.disabled = true;
    try {
        if (question && !(await ask(question))) return;
        if (form.dataset.action === 'bid') delete form.elements.amount.dataset.edited;
        await send(data);
    } catch (e) {
        toast(e.message || 'Request failed. Refresh and check your activity.', true);
        await pulse();
    } finally {
        button.disabled = false;
    }
});

showBidMode();
filterLots();
tick();
setInterval(tick, 1000);
if (!['login', 'register', 'guide', 'receipt'].includes(body.dataset.page)) {
    document.addEventListener('visibilitychange', pulse);
    liveChannel();
    polling();
}
