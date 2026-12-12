<?php
$sections = [
'User Account' => 'Guests must provide accurate information when registering and keep their login credentials secure. Guests should not share their accounts or use another person’s account without permission.',
'Booking and Reservations' => 'Guests must verify their accommodation, dates, guest count and total price before confirming a reservation. Reservations are subject to availability and the applicable accommodation rules.',
'Payment' => 'Bookings are confirmed after successful simulated payment. Pending or failed payments do not guarantee a reservation. Guests should review the total amount before proceeding.',
'Check-in and Check-out' => 'For nightly stays, guests may check in from 3:00 PM on their arrival date and must check out by 12:00 PM on their departure date. Guests complete check-in and check-out through MyHome. Monthly rental arrangements may differ.',
'Security Deposit' => 'Where applicable, refundable security deposits are scheduled to be returned to the original payment account within 14 days after check-out confirmation, subject to applicable deductions. All refunds on this demonstration platform are simulated.',
'Late Check-out' => 'Late check-out may result in additional charges according to the applicable booking policy. Guests should check the conditions of their reservation before completing their booking.',
'Cancellation and Refunds' => 'Cancellation and refund eligibility depend on the applicable booking conditions. Removing a booking or payment record from your account does not automatically initiate a refund.',
'Discounts and Promotions' => 'Promotions are subject to eligibility, availability and their stated validity periods. Discounts cannot be combined. The highest eligible discount applies to the booking.',
'Guest Responsibilities' => 'Guests must respect accommodation rules, maintain cleanliness, avoid damaging property and behave responsibly towards property owners, staff and other guests.',
'Monthly Rentals' => 'Guests selecting monthly accommodation must review the minimum rental period, rental charges and any available instalment arrangements before confirming their booking.',
'Reviews and Ratings' => 'Guests may voluntarily submit honest ratings and reviews after completing their stay. Comments should be relevant and respectful. Guests may update or remove their reviews using the available account functions.',
'AI Assistant (Hom)' => 'Hom provides travel and accommodation suggestions for reference. Guests should independently verify prices, availability, attraction information and transport arrangements before making decisions.',
'Platform Disclaimer' => 'MyHome is an academic demonstration platform. Payments, receipts and refunds are simulated. No actual funds are transferred through the demonstration payment system.',
'Changes to Terms' => 'These terms may be updated as MyHome develops. Guests should review the current terms before using the platform or confirming a reservation.'
];
function terms_escape($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
// Set this to the exact mountain image path used by your booking page.
$mountainBackground = 'assets/approved-kinabalu-summit.png';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Terms &amp; Conditions | MyHome</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}html{scroll-behavior:smooth;scroll-padding-top:110px}body{margin:0;min-height:100vh;color:#25364c;font:14px/1.65 Inter,Arial,sans-serif;background:#91a9c0 linear-gradient(145deg,#536e8c,#c3d5e5) fixed}body::before{content:"";position:fixed;inset:0;z-index:-1;background:linear-gradient(#172c4433,#172c4422),url('<?= terms_escape($mountainBackground) ?>') center/cover no-repeat}a{color:inherit;text-decoration:none}header{position:sticky;top:12px;z-index:10;margin:16px auto;max-width:94%;border:1px solid #ffffff55;border-radius:24px;background:rgba(20,34,53,.82);backdrop-filter:blur(18px);color:white}.nav{padding:14px 4%;display:flex;align-items:center;justify-content:space-between;gap:12px}.brand{display:flex;align-items:center;gap:8px;font:700 22px Fraunces,Georgia,serif}.brand svg{width:32px;height:32px}.back{border:1px solid #ffffff66;border-radius:30px;padding:7px 18px;font-size:13px;background:#ffffff18}.back:hover{background:#ffffff35}main{max-width:1250px;margin:22px auto;padding:24px;background:rgba(220,235,247,.34);backdrop-filter:blur(18px);border:1px solid #ffffff88;border-radius:28px;width:92%}.hero{padding:4px 6px 18px;text-align:left;color:#15263b}.hero small{font-size:11px;letter-spacing:1.4px;text-transform:uppercase}.hero h1{font:600 26px/1.2 Fraunces,Georgia,serif;margin:6px 0}.hero p{margin:0}.layout{display:grid;grid-template-columns:265px minmax(0,1fr);gap:20px;align-items:start}.toc,.content{border:1px solid #ffffff80;border-radius:20px;padding:22px}.toc{background:rgba(30,48,70,.78);color:white;position:sticky;top:105px;max-height:calc(100vh - 125px);overflow:auto}.toc h2{font-size:15px;margin:0 0 10px}.toc a{display:flex;gap:9px;padding:6px 9px;border-radius:9px;font-size:12px;line-height:1.45}.toc a:hover,.toc a:focus-visible,.toc a.active{background:#ffffff30}.toc span{color:#d5e1ed;font-variant-numeric:tabular-nums}.content{background:rgba(250,253,255,.92);padding:26px 32px}.intro{color:#536477;margin:0 0 8px}.term{padding:18px 0;border-bottom:1px solid #25364c22;scroll-margin-top:8px}.term:last-of-type{border-bottom:0}.term h2{font:600 18px/1.35 Fraunces,Georgia,serif;margin:0 0 8px}.term h2 span{font:600 12px Inter,Arial,sans-serif;color:#65758a;margin-right:10px}.term p{margin:0;color:#354458}.times{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:14px}.times div{background:#dce7f0aa;border:1px solid #25364c15;border-radius:14px;padding:12px}.times small{display:block;color:#536477}.times strong{font-size:19px}.foot{text-align:center;color:#25364c;font-size:12px;padding:20px 0 0}.top{display:inline-block;margin-top:16px;font-size:13px;font-weight:600}a:focus-visible{outline:2px solid #ec6940;outline-offset:3px}@media(max-width:760px){main{padding:14px;margin:18px auto}.layout{grid-template-columns:1fr}.toc{position:static;max-height:none}.toc,.content{padding:18px}.nav{padding:12px 16px}.hero h1{font-size:24px}}@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
</style>
</head>
<body id="top">
<header><div class="nav"><a class="brand" href="index.php"><svg viewBox="0 0 120 120" aria-hidden="true"><path d="M16 106 L16 24 L43 51 L77 17 L104 44 M104 24 L104 106" fill="none" stroke="currentColor" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/><circle cx="60" cy="100" r="8" fill="#ec6940"/></svg>MyHome</a><a class="back" href="index.php">&larr; Back to Home</a></div></header>
<main>
<section class="hero"><small>MyHome &middot; Guest information</small><h1>Terms &amp; Conditions</h1><p>Everything you need to know before your stay.</p></section>
<div class="layout">
<nav class="toc" aria-label="Table of contents"><h2>Contents</h2><?php $i=0; foreach($sections as $title=>$body): $i++; ?><a href="#section-<?= $i ?>"><span><?= sprintf('%02d',$i) ?></span><?= terms_escape($title) ?></a><?php endforeach; ?></nav>
<article class="content"><p class="intro">Welcome to MyHome. Please read these terms carefully before using our services or confirming a reservation.</p>
<?php $i=0; foreach($sections as $title=>$body): $i++; ?>
<section class="term" id="section-<?= $i ?>"><h2><span><?= sprintf('%02d',$i) ?></span><?= terms_escape($title) ?></h2><p><?= terms_escape($body) ?></p><?php if($i===4): ?><div class="times"><div><small>Check-in from</small><strong>3:00 PM</strong></div><div><small>Check-out by</small><strong>12:00 PM</strong></div></div><?php endif; ?></section>
<?php endforeach; ?><a class="top" href="#top">&uarr; Back to top</a></article>
</div><footer class="foot">&copy; <?= date('Y') ?> MyHome Sabah. Find your place. Feel at home.</footer>
</main><script>
const links=[...document.querySelectorAll('.toc a')];
function highlight(){let current=links[0];for(const link of links){const section=document.getElementById(link.hash.slice(1));if(section.getBoundingClientRect().top<=135)current=link;}links.forEach(link=>{link.classList.toggle('active',link===current);if(link===current)link.setAttribute('aria-current','location');else link.removeAttribute('aria-current');});}
window.addEventListener('scroll',highlight,{passive:true});window.addEventListener('resize',highlight);highlight();
</script></body></html>
