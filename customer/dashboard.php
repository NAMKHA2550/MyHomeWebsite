<?php
require_once '_portal.php';
$bookings=customer_booking_rows();
$upcoming=array_values(array_filter($bookings,fn($b)=>($b['check_out']??'')>=date('Y-m-d')&&!in_array($b['booking_status']??'',['Cancelled','Expired'],true)));
usort($upcoming,fn($a,$b)=>strcmp($a['check_in']??'', $b['check_in']??''));
$fav=customer_rows('SELECT COUNT(*) n FROM favourites WHERE customer_id=?','i',[$uid]);
$paymentRows=customer_rows('SELECT p.* FROM payments p JOIN bookings b ON b.booking_id=p.booking_id WHERE b.customer_id=? ORDER BY p.payment_id DESC','i',[$uid]);
$pending=count(array_filter($paymentRows,fn($p)=>strtolower($p['payment_status']??'')==='pending'));
$unread=0;
try{$n=customer_rows('SELECT COUNT(*) n FROM messages WHERE receiver_id=? AND is_read=0','i',[$uid]);$unread=(int)($n[0]['n']??0);}catch(Throwable $e){}
begin_page('Overview','customer',$u);
?>
<?php if (!empty($_SESSION['guest_reactivation_success'])): ?>
    <?php unset($_SESSION['guest_reactivation_success']); ?>
    <p class="note" role="status">Your guest account has been reactivated.</p>
<?php endif; ?>
<div class="owner-draft-greeting customer-owner-greeting"><span class="section-kicker"> <?=esc(mh_guest_text('GUEST WORKSPACE'))?></span><h1><?=esc(mh_guest_text(date('G')<12?'Good morning':(date('G')<17?'Good afternoon':'Good evening')))?>, <?=esc($u['full_name'])?>!</h1><p class="muted"><?=esc(mh_guest_date(date('Y-m-d'), 'l, j F Y'))?> · <?=esc(mh_guest_text("Here's what's happening with your stays."))?></p></div>
<div class="customer-card-grid">
<div class="customer-card"><small>Upcoming stays</small><strong><?=count($upcoming)?></strong></div>
<div class="customer-card"><small>Saved stays</small><strong><?=(int)($fav[0]['n']??0)?></strong></div>
<div class="customer-card"><small>Pending payments</small><strong><?=$pending?></strong></div>
<div class="customer-card"><small>Unread messages</small><strong><?=$unread?></strong></div>
</div>
<div class="customer-draft-columns"><section class="customer-panel"><h2>Your Next Stay</h2>
<?php if($upcoming):$b=$upcoming[0];?><div class="customer-row"><div><strong><?=esc($b['accommodation_name']??'Accommodation')?></strong><p><?=customer_booking_date($b)?> · <?=esc($b['district']??'Sabah')?></p><span class="customer-draft-pill"><?=esc($b['booking_status']??'Upcoming')?></span><p>Booking #<?=(int)$b['booking_id']?></p></div><a href="history.php">View details →</a></div><p class="customer-muted">Review your property's check-in instructions and contact the owner if needed.</p>
<?php else:?><p class="customer-draft-empty">You have no upcoming stays.</p><?php endif;?></section>
<section class="customer-panel"><h2>Stay Preparation Checklist</h2><div class="customer-row">Check booking details <a href="history.php">Bookings →</a></div><div class="customer-row">Review payment status <a href="payments.php">Payments →</a></div><div class="customer-row">Confirm arrival with owner <a href="messages.php">Messages →</a></div></section></div>
<section class="customer-panel"><h2>Your Travel Overview</h2><p class="customer-muted">View your completed trips, confirmed spending and travel insights.</p><a class="button secondary" href="report.php">Open My Travel Summary →</a></section>
<section class="customer-panel"><h2>Quick Access</h2><div class="customer-draft-quick"><a href="history.php"><span>▣</span>My Bookings</a><a href="favourites.php"><span>♥</span>My Favourites</a><a href="planner.php"><span>➤</span>My Stay Journey</a><a href="profile.php"><span>♙</span>My Profile</a></div></section>
<?php end_page(); ?>
