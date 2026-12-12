<?php
require_once __DIR__ . '/_insights.php';
require_once __DIR__ . '/_booking_search.php';
require_once __DIR__ . '/../includes/status_filters.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$statuses = [
    'all' => 'All Payments',
    'successful' => 'Successful',
    'pending' => 'Pending',
    'failed' => 'Failed',
    'refunded' => 'Refunded',
];
$selectedStatus = ($_GET['status'] ?? '') === 'expired' ? 'failed' : mh_selected_status($statuses);
$search = mh_booking_search_query();
$payments = [];
$bookingNotes = [];
$paymentRecords = mh_customer_payments();
foreach ($paymentRecords as $payment) {
    $paymentDate = $payment['payment_date'] ?? $payment['created_at'] ?? '';
    if ($search['date_invalid'] || ($search['date'] !== '' && substr($paymentDate, 0, 10) !== $search['date'])) {
        continue;
    }

    [$label, $paymentNote] = mh_payment_display((string)($payment['payment_status'] ?? ''));
    $label = $label === 'Completed' ? 'Successful' : ucfirst($label);
    if ($selectedStatus !== 'all' && $selectedStatus !== strtolower($label)) continue;

    if (!mh_guest_booking_keyword_matches($search, $payment, $paymentNote)) {
        $bookingId = (int)$payment['booking_id'];
        if (!isset($bookingNotes[$bookingId])) {
            $booking = stay_booking($bookingId, (int)$uid, 'customer');
            $bookingNotes[$bookingId] = $booking ? mh_guest_booking_card_progress($booking, stay_is_apartment($booking))[2] : '';
        }
        if (mb_stripos($bookingNotes[$bookingId], $search['keyword']) === false) continue;
    }
    $payments[] = $payment + ['status_label' => $label];
}

begin_page(
    'Payments & Receipts',
    'customer',
    $u
);
?>

<style>
/* ==========================================
   PAYMENT PAGE
========================================== */

.mh-payment-panel {
    background: #ffffff;
    border: 1px solid #e5e9f1;
    border-radius: 17px;
    padding: 24px;
    margin: 20px 0;
}

.mh-muted {
    color: #74839c;
    font-size: 13px;
    line-height: 1.6;
}

.mh-payment-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 20px 0;
    border-bottom: 1px solid #e6eaf0;
}

.mh-payment-row:last-child {
    border-bottom: none;
}

.mh-payment-info {
    flex: 1;
    min-width: 0;
}

.mh-payment-name {
    font-size: 14px;
    font-weight: 700;
    color: #142747;
}

.mh-payment-meta {
    margin: 9px 0 0;
}

.mh-payment-right {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
}

.mh-payment-amount {
    font-size: 17px;
    font-weight: 800;
    color: #142747;
}

/* ==========================================
   PAYMENT STATUS
========================================== */

.mh-pill {
    display: inline-block;
    border-radius: 18px;
    padding: 6px 12px;
    font-size: 11px;
    font-weight: 700;
}

.mh-pill.paid {
    background: #e5f5e9;
    color: #247a47;
}

.mh-pill.pending {
    background: #fff1d9;
    color: #a46b12;
}

.mh-pill.failed {
    background: #fce8e8;
    color: #b34545;
}

.mh-payment-panel .mh-pill.refunded {
    background: #f0e5fa;
    color: #602b82;
}

.mh-pill.other {
    background: #edf1f5;
    color: #60728b;
}

/* ==========================================
   ACTION BUTTONS
========================================== */

.mh-payment-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 9px;
}

.mh-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 10px 15px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    transition: .2s ease;
    border: 1px solid transparent;
    cursor: pointer;
    font-family: inherit;
}

/* ==========================================
   EMPTY STATE
========================================== */

.mh-empty {
    padding: 45px 20px;
    text-align: center;
    color: #74839c;
}

.mh-empty h3 {
    color: #142747;
    margin-bottom: 8px;
}

/* ==========================================
   RESPONSIVE
========================================== */

@media (max-width: 700px) {
    .mh-payment-panel {
        padding: 18px;
    }

    .mh-payment-row {
        flex-direction: column;
        align-items: flex-start;
    }

    .mh-payment-right {
        width: 100%;
        align-items: flex-start;
    }

    .mh-payment-actions {
        justify-content: flex-start;
    }
}

html,body.account-body{background:linear-gradient(135deg,#f7f7f8,#e3e5e9 55%,#f2f2f3)!important;background-attachment:fixed!important;color:#171717!important;font-family:Inter,Arial,sans-serif}
body.account-body::before{content:none!important}
body.account-body :is(.account-layout,.account-content,.account-page,.account-topbar,.page-intro){background:transparent!important;color:#171717!important}
body.account-body .page-intro h1{color:#171717!important;font-family:Fraunces,Georgia,serif}
.mh-payment-panel{background:transparent!important;border:0!important;padding:0!important;box-shadow:none!important}
.mh-payment-name{font-family:Fraunces,Georgia,serif;color:#171717!important}
.mh-payment-name{font-size:24px;line-height:1.3}
.mh-payment-row,.mh-payment-row:last-child{background:rgba(255,255,255,.48);border:1px solid #17171720;border-radius:26px;padding:26px;margin:20px 0;box-shadow:0 4px 20px #17171705}
.mh-payment-amount{font-size:21px;color:#171717!important}
.mh-muted,.mh-refund-note{color:#555!important}
.mh-refund-note{font-size:13px;line-height:1.6;margin:8px 0}
html body.account-body .account-layout .sidebar {
 background:transparent!important; border:1px solid #d1d1d1!important;
 color:#171717!important;
}
html body.account-body .account-layout .sidebar :is(a,button,summary,span,small,strong,.sidebar-caption) {
 color:#171717!important; text-shadow:none!important;
}
html body.account-body .account-layout .sidebar img {filter:brightness(0)!important;}
html body.account-body .account-layout .sidebar svg {color:inherit!important;}
html body.account-body .account-layout .sidebar :is(a:hover,button:hover,summary:hover) {background:#0a0f1c0c!important;}
html body.account-body .account-layout .sidebar :is(a.active,[aria-current="page"]) {
 background:#0a0f1c!important;color:white!important;border-radius:12px!important;
}
html body.account-body .account-layout .sidebar :is(a.active,[aria-current="page"]) * {color:white!important;}
html body.account-body .account-layout .sidebar :is(a.active,[aria-current="page"]) img {filter:brightness(0) invert(1)!important;}
html body.account-body .account-layout .sidebar :is(.sidebar-caption,summary,.side-group>button) {font-size:12px!important;font-weight:700!important;}
html body.account-body .account-layout .sidebar :is(hr,.side-group,details) {border-color:#d1d1d1!important;}
html body.account-body .account-layout .sidebar :is(a,button,summary):focus-visible {outline:2px solid #0a0f1c;outline-offset:2px;}
html body.account-body .account-topbar :is(nav,.topbar-nav,.topbar-links,.topbar-tabs,.topbar-pill,.nav-pill,.topbar-actions button,.topbar-actions a) {background:rgba(255,255,255,.55)!important;border-color:#17171720!important;color:#171717!important;}
html body.account-body .account-topbar :is(a,button,strong,small,span) {color:#171717!important;text-shadow:none!important;}

html body.account-body .account-page .mh-payment-panel .mh-payment-actions > .mh-btn.view {
    min-width: min(140px, 100%);
    min-height: 30px;
    padding: 0 12px;
    border-radius: 999px;
    background: #29394f !important;
    color: #fff !important;
    border-color: #29394f !important;
    box-shadow: none !important;
}
html body.account-body .account-page .mh-payment-panel .mh-payment-actions > .mh-btn.view:hover {
    background: #40536b !important;
    border-color: #40536b !important;
}
</style>

<!-- ==========================================
     PAYMENT HISTORY
========================================== -->

<link rel="stylesheet" href="../css/status-filters.css?v=1">
<?php mh_guest_booking_search_bar($search, $selectedStatus, 'Search payments and receipts', 'Payment date', $paymentRecords); ?>
<div class="mh-payment-panel">
    <?php mh_status_filter_bar($statuses, $selectedStatus, 'Filter payments by status', $search['query']); ?>

    <?php if (!empty($payments)): ?>

        <?php foreach ($payments as $p): ?>

            <?php
            $paymentId = (int)($p['payment_id'] ?? 0);
            $bookingId = (int)($p['booking_id'] ?? 0);

            $propertyName = $p['accommodation_name']
                ?? 'Accommodation';

            $paymentMethod = $p['payment_method']
                ?? 'Payment method unavailable';

            $paymentDate = $p['payment_date']
                ?? $p['created_at']
                ?? null;

            $amount = mh_amt($p);

            $statusLabel = $p['status_label'];
            $isPaid = $statusLabel === 'Successful';
            $statusClass = match ($statusLabel) {
                'Successful' => 'paid',
                'Pending' => 'pending',
                'Failed' => 'failed',
                'Refunded' => 'refunded',
                default => 'other',
            };
            ?>

            <div class="mh-payment-row">

                <!-- LEFT: PAYMENT INFORMATION -->

                <div class="mh-payment-info">

                    <div class="mh-payment-name">
                        Booking #<?= $bookingId ?>
                        ·
                        <?= esc($propertyName) ?>
                    </div>
                    <?php if ($isPaid && (float)($p['security_deposit'] ?? 0) > 0): ?><p class="mh-refund-note">Any refundable security deposit will be returned to your original payment account within 14 days after check-out.</p><?php endif; ?>

                    <p class="mh-muted mh-payment-meta">
                        <?= esc($paymentMethod) ?>
                        ·
                        <?= esc(mh_date($paymentDate)) ?>
                    </p>

                </div>

                <!-- RIGHT: AMOUNT, STATUS, ACTIONS -->

                <div class="mh-payment-right">

                    <div class="mh-payment-amount">
                        RM <?= number_format($amount, 2) ?>
                    </div>

                    <span class="mh-pill <?= esc($statusClass) ?>">
                        <?= esc($statusLabel) ?>
                    </span>

                    <div class="mh-payment-actions">

                        <a class="mh-btn view" href="../payment/view_payment.php?payment_id=<?= $paymentId ?>">
                            View Details
                        </a>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="mh-empty">

            <p role="status"><?php
                if ($search['date_invalid']) {
                    echo 'Enter a valid payment date.';
                } elseif ($search['query'] || $selectedStatus !== 'all') {
                    echo 'No payments match these filters.';
                } else {
                    echo 'No payment records yet.';
                }
            ?></p>

        </div>

    <?php endif; ?>

</div>

<template id="mh-payment-loader-template">
<style>
#mh-loading{position:fixed;inset:0;z-index:2147483647;background:rgba(16,13,13,.48);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);opacity:0;transition:opacity .55s ease;color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;font-family:Inter,Arial,sans-serif;text-align:center;padding:24px;box-sizing:border-box}
#mh-loading.mh-visible{opacity:1}
#mh-loading.mh-arriving .mh-mark,#mh-loading.mh-arriving .mh-draw,#mh-loading.mh-arriving .mh-dot{animation:none;opacity:1;stroke-dashoffset:0}
#mh-loading[hidden]{display:none!important}
#mh-loading svg{display:block;margin:0 auto;flex-shrink:0}
#mh-loading .mh-draw{stroke-dasharray:100;stroke-dashoffset:101;animation:mhDraw 2.5s linear infinite}
#mh-loading .mh-dot{opacity:0;animation:mhDot 2.5s ease-in-out infinite}
#mh-loading .mh-mark{animation:mhFade 2.5s ease-in-out infinite}
#mh-loading-message{font-size:16px;font-weight:600;margin-top:24px;text-align:center;width:100%}
#mh-loading .mh-wait{font-size:13px;color:#ddd;margin-top:12px}
#mh-loading .mh-brand{position:absolute;bottom:24px;left:0;right:0;text-align:center;padding-left:6px;font-size:10px;letter-spacing:6px;color:#ddd}
@keyframes mhDraw{0%,4%{stroke-dashoffset:101;opacity:0}5%{opacity:1}60%,100%{stroke-dashoffset:0;opacity:1}}
@keyframes mhDot{0%,62%{opacity:0}75%,100%{opacity:1}}
@keyframes mhFade{0%,85%{opacity:1}100%{opacity:0}}
#mh-loading-message,#mh-loading .mh-wait,#mh-loading .mh-brand{text-shadow:0 1px 5px #0008}
@media(prefers-reduced-motion:reduce){#mh-loading{transition:none!important}#mh-loading .mh-draw,#mh-loading .mh-dot,#mh-loading .mh-mark{animation:none;stroke-dashoffset:0;opacity:1}}

</style>
<div id="mh-loading" hidden role="status" aria-live="polite">
<svg width="110" height="110" viewBox="0 0 120 120" aria-hidden="true"><g class="mh-mark" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round">
<path class="mh-draw" pathLength="100" d="M16 106 L16 24 L43 51 L77 17 L104 44"/>
<path class="mh-draw" pathLength="100" d="M104 24 L104 106"/>
<circle class="mh-dot" cx="60" cy="100" r="8" fill="#EC6940" stroke="none"/>
</g></svg>
<div id="mh-loading-message">Loading...</div><div class="mh-wait">Please wait.</div><div class="mh-brand">MYHOME</div>
</div>
</template>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.MyHomeLoading || document.getElementById('mh-loading')) return;
    document.body.appendChild(document.getElementById('mh-payment-loader-template').content.cloneNode(true));

(()=>{
 const overlay=document.getElementById('mh-loading');
 const message=document.getElementById('mh-loading-message');
 let active=false, previousOverflow='', timer=null, hideTimer=null;
 const key='myhome-loading-transition';
 const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
 const delay=2500;
 const loader=window.MyHomeLoading={show(text='Loading...'){if(active)return false;clearTimeout(hideTimer);active=true;if(overlay.hidden)previousOverflow=document.body.style.overflow;message.textContent=text;overlay.hidden=false;overlay.classList.remove('mh-arriving');document.body.style.overflow='hidden';void overlay.offsetWidth;overlay.classList.add('mh-visible');return true;},hide(){clearTimeout(timer);timer=null;if(!active)return;active=false;overlay.classList.remove('mh-visible');hideTimer=setTimeout(()=>{if(!active){overlay.hidden=true;overlay.classList.remove('mh-arriving');document.body.style.overflow=previousOverflow;}},reduced?0:550);},run(text,action){if(typeof action!=='function'||!loader.show(text))return false;timer=setTimeout(()=>{timer=null;try{const result=action();if(result&&typeof result.then==='function')result.then(()=>loader.hide(),err=>{loader.hide();console.error(err);});else if(result===false)loader.hide();}catch(err){loader.hide();console.error(err);}},delay);return true;}};
 document.addEventListener('click',e=>{
 const a=e.target.closest('a[data-loading]');
 if(!a||e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey||a.hasAttribute('download')||(a.target&&a.target!=='_self'))return;
 const url=new URL(a.href,location.href);if(url.origin!==location.origin||!['http:','https:'].includes(url.protocol)||(url.pathname===location.pathname&&url.search===location.search&&url.hash))return;
 e.preventDefault();loader.run(a.dataset.loading||'Loading...',()=>location.assign(url.href));
 });
 const resuming=new WeakSet();
 document.addEventListener('submit',e=>{
 const f=e.target;if(!(f instanceof HTMLFormElement)||resuming.has(f))return;
 const b=e.submitter;const text=b?.dataset.loading??f.dataset.loading;
 if(text===undefined||e.defaultPrevented||(b?.formTarget||f.target||'_self')!=='_self')return;
 e.preventDefault();loader.run(text||'Loading...',()=>{
 resuming.add(f);
 try{let submitted=false;const mark=ev=>{submitted=true;queueMicrotask(()=>{if(ev.defaultPrevented)loader.hide();});};f.addEventListener('submit',mark,{once:true});try{if(b)f.requestSubmit(b);else f.requestSubmit();}finally{f.removeEventListener('submit',mark);}if(!submitted)loader.hide();}finally{resuming.delete(f);}
 });
 });
 // Carry the loading message across same-tab page navigation.
 window.addEventListener('pagehide',()=>{if(active){try{sessionStorage.setItem(key,JSON.stringify({text:message.textContent,time:Date.now()}));}catch(e){}}});
 let arrival=window.__mhArrival||null;
 try{const raw=sessionStorage.getItem(key);sessionStorage.removeItem(key);if(raw){const item=JSON.parse(raw);if(Date.now()-item.time<30000)arrival=item;}}catch(e){}
 if(arrival&&loader.show(arrival.text)){
   overlay.style.transition='none';
   overlay.style.opacity='1';
   document.documentElement.classList.remove('mh-early-arrival');
   void overlay.offsetWidth;
   overlay.style.transition='';
   overlay.style.opacity='';
   overlay.classList.add('mh-arriving');
   const reveal=async()=>{
     try {
       const urls=new Set();
       for(const el of [document.documentElement,document.body,...document.querySelectorAll('body *')]){
         if(el.closest('#mh-loading')||!el.getClientRects().length)continue;
         const r=el.getBoundingClientRect();if(r.bottom<0||r.top>innerHeight)continue;
         for(const m of getComputedStyle(el).backgroundImage.matchAll(/url\([\"']?(.*?)[\"']?\)/g))urls.add(m[1]);
       }
       const ready=Promise.allSettled([...Array.from(urls,u=>{const i=new Image();i.src=u;return i.decode();}),document.fonts?.ready]);
       await Promise.race([ready,new Promise(r=>setTimeout(r,4000))]);
       if(window.__mhViewTransition)await window.__mhViewTransition.finished.catch(()=>{});
     }catch(e){}
     requestAnimationFrame(()=>requestAnimationFrame(()=>loader.hide()));
   };
   if(document.readyState==='complete')reveal();else window.addEventListener('load',reveal,{once:true});
 }
 document.documentElement.classList.remove('mh-early-arrival');
 window.addEventListener('pageshow',e=>{if(e.persisted){try{sessionStorage.removeItem(key);}catch(err){}loader.hide();}});
})();

});
</script>

<?php end_page(); ?>
