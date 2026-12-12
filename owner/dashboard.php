<?php
require_once '../includes/owner_calendar.php';require_once '../includes/layout.php';$u=user('owner');$id=(int)$u['user_id'];
$properties=owner_one('SELECT COUNT(*) AS total FROM accommodations WHERE owner_id=?','i',[$id]);
$stats=owner_one("SELECT COUNT(*) AS reservations, SUM(CASE WHEN b.booking_status='Pending' THEN 1 ELSE 0 END) AS pending, SUM(CASE WHEN b.booking_status='Confirmed' AND b.check_in BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS arriving FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=?",'i',[$id]);
$money=owner_one("SELECT COALESCE(SUM(CASE WHEN p.payment_status='Successful' AND p.payment_date >= DATE_FORMAT(CURDATE(),'%Y-%m-01') AND p.payment_date < DATE_FORMAT(CURDATE()+INTERVAL 1 MONTH,'%Y-%m-01') THEN p.payment_amount ELSE 0 END),0) AS revenue FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=?",'i',[$id]);
$ratings=owner_one('SELECT ROUND(AVG(r.rating),1) AS rating,COUNT(*) AS reviews FROM reviews r JOIN accommodations a ON a.accommodation_id=r.accommodation_id WHERE a.owner_id=?','i',[$id]);
$unread=owner_one('SELECT COUNT(*) AS total FROM accommodation_messages m JOIN accommodation_conversations c ON c.conversation_id=m.conversation_id WHERE c.owner_id=? AND m.sender_id<>? AND m.message_id>c.owner_read_message_id','ii',[$id,$id]);
$upcoming=owner_rows("SELECT b.check_in,b.check_out,a.accommodation_name,u.full_name FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id JOIN users u ON u.user_id=b.customer_id WHERE a.owner_id=? AND b.check_out>=CURDATE() AND b.booking_status IN ('Pending','Confirmed') ORDER BY b.check_in ASC LIMIT 6",'i',[$id]);
$today=owner_one("SELECT SUM(CASE WHEN b.check_in=CURDATE() THEN 1 ELSE 0 END) AS arrivals,SUM(CASE WHEN b.check_out=CURDATE() THEN 1 ELSE 0 END) AS departures FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed')",'i',[$id]);begin_page('Overview','owner',$u,true);?>
<link rel="stylesheet" href="../css/owner-record-status.css?v=20261206">
<?php if (!empty($_SESSION['guest_reactivation_success'])): ?>
    <?php unset($_SESSION['guest_reactivation_success']); ?>
    <p class="note" role="status">Your owner account has been reactivated.</p>
<?php endif; ?>
<div class="owner-draft-greeting"><div><span class="section-kicker">OWNER WORKSPACE</span><h1>Good <?=date('G')<12?'morning':(date('G')<17?'afternoon':'evening')?>, <?=esc($u['full_name'])?></h1><p class="muted"><?=esc(date('l, j F Y'))?> · Here's what's happening across your properties.</p></div></div>
<div class="owner-stats"><div class="panel"><span>Paid revenue · <?=esc(date('F'))?></span><strong><?=owner_money($money['revenue']??0)?></strong><small>Successful payments only</small></div><div class="panel"><span>Total reservations</span><strong><?= (int)($stats['reservations']??0)?></strong><small>Across <?= (int)($properties['total']??0)?> properties</small></div><div class="panel"><span>Pending reservations</span><strong><?= (int)($stats['pending']??0)?></strong><small>Need review</small></div><div class="panel"><span>Average rating</span><strong><?=isset($ratings['rating'])&&$ratings['rating']!==null?esc($ratings['rating']).' / 5':'—'?></strong><small><?= (int)($ratings['reviews']??0)?> reviews</small></div></div>
<div class="owner-two-col"><section class="panel"><div class="owner-section-title"><h2>Today's Operations</h2></div><div class="owner-action"><a href="operations.php"><strong><?= (int)($today['arrivals']??0)?> arrivals · <?= (int)($today['departures']??0)?> departures</strong><small>Guest arrival & checkout assistant →</small></a></div><div class="owner-action"><a href="growth.php"><strong>Revenue targets & booking gaps</strong><small>Open Business Growth →</small></a></div></section><section class="panel"><div class="owner-section-title"><h2>Action Centre</h2><span class="soft-pill">Live tasks</span></div><div class="owner-action"><a href="history.php"><strong><?= (int)($stats['pending']??0)?> pending reservations</strong><small>Review your bookings →</small></a></div><div class="owner-action"><a href="messages.php"><strong><?= (int)($unread['total']??0)?> unread messages</strong><small>Respond to guest enquiries →</small></a></div><div class="owner-action"><a href="history.php"><strong><?= (int)($stats['arriving']??0)?> check-ins in the next 7 days</strong><small>Prepare for guest arrivals →</small></a></div><div class="owner-action"><a href="../reviews/owner.php"><strong>Review insights</strong><small>See ratings and reply to feedback →</small></a></div></section></div>
<style>
.owner-upcoming-table .owner-table { table-layout: fixed; min-width: 510px; }
.owner-upcoming-table .owner-table :is(th, td) { padding-inline: 16px; }
.owner-upcoming-table .owner-table tbody :is(th, td) { padding-block: 14px; }
.owner-upcoming-table .owner-table .upcoming-guest { width: 23%; }
.owner-upcoming-table .owner-table .upcoming-property { width: 43%; }
.owner-upcoming-table .owner-table .upcoming-date { width: 17%; }
.owner-upcoming-table .owner-table td { overflow-wrap: anywhere; }
.owner-upcoming-table .owner-table time { white-space: nowrap; font-variant-numeric: tabular-nums; }
</style>
<section class="panel">
    <div class="owner-section-title"><h2>Upcoming reservations</h2></div>
    <div class="owner-table-wrap owner-upcoming-table">
        <table class="owner-table">
            <thead>
                <tr>
                    <th scope="col" class="upcoming-guest">Guest</th>
                    <th scope="col" class="upcoming-property">Accommodation</th>
                    <th scope="col" class="upcoming-date">Check-in</th>
                    <th scope="col" class="upcoming-date">Check-out</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($upcoming as $reservation): ?>
                    <tr>
                        <td><?= esc($reservation['full_name']) ?></td>
                        <td><?= esc($reservation['accommodation_name']) ?></td>
                        <td><time datetime="<?= esc($reservation['check_in']) ?>"><?= esc($reservation['check_in']) ?></time></td>
                        <td><time datetime="<?= esc($reservation['check_out']) ?>"><?= esc($reservation['check_out']) ?></time></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$upcoming): ?><tr><td colspan="4">No upcoming reservations.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<section class="panel" style="margin-top:22px">
    <div class="owner-section-title">
        <div>
            <h2>Availability Calendar</h2>
            <p class="muted">Each color represents a property. Booking status appears beside its name.</p>
        </div>
        <a href="calendar.php">Open full calendar →</a>
    </div>
    <?php $calendarStart = new DateTimeImmutable('first day of this month'); ?>
    <h3><?=esc($calendarStart->format('F Y'))?></h3>
    <?php owner_calendar_grid($id, $calendarStart, owner_calendar_properties($id)); ?>
    <p class="muted">Booking dates are shown here. Open the full calendar to filter by property or month.</p>
</section>
<section class="panel" style="margin-top:22px"><div class="owner-section-title"><h2>Quick Access</h2><span class="muted">Frequently used owner tools</span></div><div class="owner-shortcuts"><a href="../accommodation/manage_accomodation.php">Accommodation ↗</a><a href="history.php">Reservations ↗</a><a href="operations.php">Daily Operations ↗</a><a href="growth.php">Business Growth ↗</a><a href="calendar.php">Availability Calendar ↗</a><a href="report.php">Summary Report ↗</a><a href="invoices.php">Receipts & Invoices ↗</a><a href="notifications.php">Notifications ↗</a></div></section>
<?php end_page(); ?>