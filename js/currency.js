(() => {
'use strict';

const names={MYR:'Malaysian Ringgit',AED:'United Arab Emirates Dirham',AUD:'Australian Dollar',BHD:'Bahraini Dinar',BRL:'Brazilian Real',CAD:'Canadian Dollar',CHF:'Swiss Franc',CNY:'Chinese Yuan',DKK:'Danish Krone',EUR:'Euro',GBP:'British Pound',HKD:'Hong Kong Dollar',IDR:'Indonesian Rupiah',INR:'Indian Rupee',JPY:'Japanese Yen',KRW:'South Korean Won',NZD:'New Zealand Dollar',PHP:'Philippine Peso',SAR:'Saudi Riyal',SGD:'Singapore Dollar',THB:'Thai Baht',TWD:'New Taiwan Dollar',USD:'US Dollar',VND:'Vietnamese Dong'};

const body = document.body;
const path = location.pathname;
if (body.hasAttribute('data-currency-fixed') || /\/(?:payment|booking)\//i.test(path)) {
    document.querySelectorAll('[data-currency-open]').forEach(trigger => {
        trigger.removeAttribute('data-currency-open');
        trigger.textContent = 'MYR';
        trigger.disabled = true;
        trigger.title = 'Amounts on this page use MYR.';
    });
    return;
}
const triggers = document.querySelectorAll('[data-currency-open]');
const rates = new Map([['MYR', 1]]);
const originalPrices = new WeakMap();
const pricePattern = /\b(?:RM|MYR)[ \t\u00a0]*(-?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)/g;
let accountCurrency = body.dataset.preferredCurrency;
let overrideKey = accountCurrency ? 'myhome-currency-' + body.dataset.currencyAccount + '-' + accountCurrency : '';
let selected = Object.hasOwn(names, accountCurrency) ? accountCurrency : 'MYR';
try {
    const preferred = overrideKey ? sessionStorage.getItem(overrideKey) : localStorage.getItem('myhome-currency');
    if (Object.hasOwn(names, preferred)) selected = preferred;
} catch {}

let displayed = 'MYR';
let requestId = 0;
let dialog;
let status;

function formatPrice(amount, currency) {
    if (currency === 'MYR') return 'RM ' + amount.toLocaleString('en-MY', {maximumFractionDigits: 2});
    return new Intl.NumberFormat('en-MY', {
        style: 'currency',
        currency,
        currencyDisplay: 'code'
    }).format(amount * rates.get(currency));
}

// Work on rendered text so prices can change without touching form values,
// payment payloads, or the other markup inside a price row.
function updateText(node) {
    const previous = originalPrices.get(node);
    const original = previous && node.data === previous.rendered ? previous.original : node.data;
    const rendered = displayed === 'MYR' ? original : original.replace(pricePattern, (_, amount) =>
        formatPrice(Number(amount.replaceAll(',', '')), displayed)
    );
    if (original !== rendered || previous) originalPrices.set(node, {original, rendered});
    if (node.data !== rendered) node.data = rendered;
}

function updateBranch(root) {
    if (root.nodeType === Node.TEXT_NODE) {
        if (root.parentElement && !root.parentElement.closest('script, style, textarea, option, [contenteditable], dialog')) updateText(root);
        return;
    }
    if (root.nodeType !== Node.ELEMENT_NODE || root.closest('script, style, textarea, option, [contenteditable], dialog')) return;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) updateBranch(walker.currentNode);
}

const observe = () => observer.observe(body, {childList: true, characterData: true, subtree: true});
const observer = new MutationObserver(records => {
    observer.disconnect();
    for (const record of records) {
        if (record.type === 'characterData') updateBranch(record.target);
        else for (const node of record.addedNodes) if (node.isConnected) updateBranch(node);
    }
    observe();
});

function showPrices(currency) {
    displayed = currency;
    observer.disconnect();
    updateBranch(body);
    triggers.forEach(trigger => {
        trigger.textContent = currency + ' ▾';
        trigger.title = selected === currency ? names[currency] : 'Selected rate unavailable. Showing ' + currency;
    });
    document.querySelectorAll('[data-display-currency]').forEach(label => {
        label.textContent = currency === 'MYR' ? 'RM' : currency;
    });
    observe();
    document.dispatchEvent(new CustomEvent('myhome:currency', {
        detail: {rate: rates.get(currency), format: amount => formatPrice(amount, currency)}
    }));
}

async function load(currency) {
    const request = ++requestId;
    if (status) status.textContent = currency === 'MYR' ? 'MYR is the booking currency.' : 'Loading reference rate…';
    try {
        if (!rates.has(currency)) {
            const response = await fetch('https://api.frankfurter.dev/v2/rate/myr/' + currency.toLowerCase(), {
                signal: AbortSignal.timeout(10000)
            });
            if (!response.ok) throw new Error('Rate request failed');
            const data = await response.json();
            if (data.base !== 'MYR' || data.quote !== currency || !Number.isFinite(data.rate) || data.rate <= 0) {
                throw new Error('Invalid reference rate');
            }
            rates.set(currency, data.rate);
        }
        if (request !== requestId) return false;
        showPrices(currency);
        if (status && currency !== 'MYR') status.textContent = 'Reference rate: 1 MYR = ' + rates.get(currency) + ' ' + currency;
        return true;
    } catch {
        if (request !== requestId) return false;
        showPrices('MYR');
        if (status) status.textContent = currency + ' rate unavailable. Prices are shown in MYR.';
        return false;
    }
}

function renderOptions() {
    const grid = dialog.querySelector('.mh-currency-grid');
    grid.replaceChildren();
    const top = dialog.querySelector('.currency-top');
    if (top) { top.innerHTML = ''; const chosen = document.createElement('button'); chosen.type='button';chosen.className='mh-currency-option';chosen.textContent=selected+' – '+names[selected];chosen.onclick=()=>{dialog.close()};top.append(chosen); }
    for (const [currency, name] of Object.entries(names)) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'mh-currency-option';
        button.setAttribute('aria-pressed', String(currency === selected));
        const code = document.createElement('b');
        code.textContent = currency;
        button.append(code, ' – ' + name);
        button.onclick = async () => {
            selected = currency;
            try {
                if (overrideKey) sessionStorage.setItem(overrideKey, currency);
                else localStorage.setItem('myhome-currency', currency);
            } catch {}
            renderOptions();
            if (await load(currency)) dialog.close();
        };
        grid.append(button);
    }
}

if (triggers.length) {
    dialog = document.createElement('dialog');
    dialog.className = 'currency-dialog mh-currency-grid-dialog';
    dialog.setAttribute('aria-labelledby', 'currencyTitle');
    dialog.innerHTML = '<div class="currency-heading"><div class="currency-tabs"><strong id="currencyTitle">Currency</strong></div><button type="button" data-close aria-label="Close currency selector">×</button></div><h3 class="currency-subhead">Top currencies</h3><div class="currency-top"></div><h3 class="currency-subhead">All currencies</h3><div class="mh-currency-grid"></div><p class="currency-rate" aria-live="polite"></p><p class="currency-disclaimer">Converted prices are for display. Payments are processed in MYR.</p>';
    status = dialog.querySelector('.currency-rate');
    body.append(dialog);
    triggers.forEach(trigger => trigger.addEventListener('click', () => {
        renderOptions();
        dialog.showModal();
        load(selected);
    }));
    dialog.querySelector('[data-close]').onclick = () => dialog.close();
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
    });
}

showPrices('MYR');
const asset = document.currentScript;
if (!accountCurrency && asset && triggers.length && /\/(?:index\.php|stays\.php|accommodation\.php)?$/i.test(path)) {
    const url = new URL('../customer/settings.php?display_currency=1', asset.src);
    fetch(url, { credentials: 'same-origin', signal: AbortSignal.timeout(4000) })
        .then(response => response.ok ? response.json() : null)
        .then(account => {
            if (requestId !== 0 || !account || !Object.hasOwn(names, account.currency) || !Number.isSafeInteger(account.account)) return;
            accountCurrency = account.currency;
            overrideKey = 'myhome-currency-' + account.account + '-' + accountCurrency;
            selected = accountCurrency;
            try {
                const override = sessionStorage.getItem(overrideKey);
                if (Object.hasOwn(names, override)) selected = override;
            } catch {}
        })
        .catch(() => {})
        .finally(() => {
            if (requestId === 0) load(selected);
        });
} else if (selected !== 'MYR') {
    load(selected);
}
})();
