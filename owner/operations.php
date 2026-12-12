<?php
require_once '../includes/owner_data.php';
require_once '../includes/layout.php';
$u = user('owner');
$uid = (int)$u['user_id'];
$arrivals=owner_rows("SELECT b.booking_id,b.check_in,b.check_out,a.accommodation_name,u.full_name FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id JOIN users u ON u.user_id=b.customer_id WHERE a.owner_id=? AND b.booking_status='Confirmed' AND b.check_in=CURDATE() ORDER BY a.accommodation_name",'i',[$uid]);
$departures=owner_rows("SELECT b.booking_id,b.check_in,b.check_out,a.accommodation_name,u.full_name FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id JOIN users u ON u.user_id=b.customer_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed') AND b.check_out=CURDATE() ORDER BY a.accommodation_name",'i',[$uid]);
begin_page('Daily Operations','owner',$u);?>
<style>
.owner-stay-list {
    overflow: hidden;
    border-radius: 16px;
}
.owner-stay-list .owner-action {
    padding: 14px 16px;
}
</style>
<div class="panel">
    <h2>Guest Arrival &amp; Checkout Assistant</h2>
    <p class="muted">Live confirmed arrivals and departures for today. Check-in and check-out times follow each property's rules.</p>
    <div class="owner-two-col">
        <?php foreach (['Arriving today' => $arrivals, 'Departing today' => $departures] as $heading => $stays): ?>
            <section>
                <h3><?=esc($heading)?> (<?=count($stays)?>)</h3>
                <?php if ($stays): ?>
                    <div class="owner-stay-list">
                        <?php foreach ($stays as $stay): ?>
                            <div class="owner-action">
                                <strong><?=esc($stay['full_name'])?></strong>
                                <small><?=esc($stay['accommodation_name'])?> · Booking #<?=(int)$stay['booking_id']?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="muted"><?=$heading === 'Arriving today' ? 'No arrivals today.' : 'No departures today.'?></p>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
<?php end_page(); ?>
