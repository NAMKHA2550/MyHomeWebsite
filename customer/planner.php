<?php
require_once '_insights.php';
require_once __DIR__ . '/../includes/stay_completion.php';
$bookings=mh_customer_bookings();
$payments=mh_customer_payments();
$paidIds=[];
foreach($payments as $p){if(mh_paid($p))$paidIds[(int)$p['booking_id']]=true;}
$selected=(int)($_GET['booking_id']??0);
$active=null;
foreach($bookings as $b){if((int)$b['booking_id']===$selected){$active=$b;break;}}
if(!$active){foreach($bookings as $b){if(!in_array(strtolower((string)$b['booking_status']),['cancelled','expired','completed'],true)){$active=$b;break;}}}
if(!$active && $bookings)$active=$bookings[0];
begin_page('My Stay Journey','customer',$u);
?>
<style>
.journey-panel{background:#fff;border:1px solid #e5e9ef;border-radius:18px;padding:26px;margin:18px 0;color:#142747}.journey-panel h2{font-family:Georgia,serif;margin:0 0 12px}.journey-muted{color:#75839b}.journey-row{display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap;align-items:center}.journey-btn{display:inline-block;padding:11px 16px;border-radius:9px;background:#142747;color:white!important;text-decoration:none;font-size:13px}.journey-select{padding:10px;border:1px solid #dce4ee;border-radius:9px;max-width:100%;background:white}.journey-track{height:13px;border-radius:20px;background:#e9eef5;overflow:hidden;margin:16px 0}.journey-fill{height:100%;background:#cc7957;border-radius:20px}.journey-steps{list-style:none;padding:0;margin:24px 0}.journey-steps li{display:flex;gap:16px;padding:0 0 25px;position:relative}.journey-steps li:not(:last-child):before{content:'';position:absolute;left:15px;top:33px;bottom:3px;width:2px;background:#e1e8f0}.journey-icon{flex:none;display:grid;place-items:center;width:32px;height:32px;border-radius:50%;background:#edf1f6;color:#77849b;font-weight:700}.journey-done .journey-icon{background:#e1f3e8;color:#237849}.journey-current .journey-icon{background:#fce9dc;color:#b55b34}.journey-steps strong{display:block;margin:3px 0 5px}.journey-steps small{color:#74839b}.journey-summary{background:#f6f8fc;border-radius:12px;padding:18px}.journey-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}
</style>
<div class="journey-panel"><div class="journey-row"><div><h2>My Stay Journey</h2><p class="journey-muted">Follow your booking, payment and stay progress in one place.</p></div><?php if($bookings):?><form method="get"><label for="booking_id">Choose reservation</label> <select class="journey-select" name="booking_id" id="booking_id" onchange="this.form.submit()" aria-label="Choose booking"><?php foreach($bookings as $b):?><option value="<?=(int)$b['booking_id']?>" <?= $active && (int)$b['booking_id']===(int)$active['booking_id']?'selected':''?>>#<?=(int)$b['booking_id']?> — <?=esc($b['accommodation_name']??'Accommodation')?></option><?php endforeach;?></select><noscript><button type="submit">Show journey</button></noscript></form><?php endif;?></div></div>
<?php if(!$active):?><div class="journey-panel"><h2>No bookings yet</h2><p>Your stay journey will appear after you make a reservation.</p><a class="journey-btn" href="../index.php">Explore stays</a></div><?php else:
$id=(int)$active['booking_id'];$status=strtolower((string)$active['booking_status']);$paid=isset($paidIds[$id]);
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
$in = $active['check_in'] ?? null;
$out = $active['check_out'] ?? null;
$cancelled = in_array($status, ['cancelled', 'expired'], true);
$confirmed = in_array($status, ['confirmed', 'completed'], true);
$stay = stay_ready() ? stay_booking($id, (int)$u['user_id'], 'customer') : null;
$finished = !empty($stay['owner_confirmed_at']);
$checkedIn = !empty($stay['owner_checked_in_at']) || $finished;
$checkin = stay_schedule($active, 'checkin');
$checkout = stay_schedule($active, 'checkout');
$stages = [
    ['Booking confirmed', $confirmed, 'Reservation status: ' . ucfirst($status)],
    ['Payment completed', $paid, $paid ? 'Successful payment recorded' : 'Waiting for a successful payment record'],
    ['Preparing for check-in', $checkedIn, $in ? 'Scheduled arrival: ' . mh_date($in) : 'Check booking dates'],
    ['Check-in', $checkedIn, !empty($stay['owner_checked_in_at']) ? 'Confirmed by the owner' : ($finished ? 'Stay checked out' : ($checkin ? 'Scheduled for ' . (mh_guest_date($checkin) . ' · ' . mh_guest_time($checkin)) : 'Check-in date unavailable'))],
    ['Stay completed', $finished, $finished ? 'Checkout confirmed by the owner' : ($checkout ? 'Scheduled checkout: ' . (mh_guest_date($checkout) . ' · ' . mh_guest_time($checkout)) : 'Checkout date unavailable')],
];
$done = count(array_filter(array_column($stages, 1)));
$percent = (int)round($done / count($stages) * 100);
$current = array_search(false, array_column($stages, 1), true);
if ($current === 2 && $checkin && stay_due($active, 'checkin')) $current = 3;
?><div class="journey-panel"><div class="journey-row"><div><h2><?=esc($active['accommodation_name']??'Accommodation')?></h2><p class="journey-muted"><?=esc($active['address']??'')?> · <?=esc($active['accommodation_type']??'Accommodation')?></p><p><?=mh_date($in)?> – <?=mh_date($out)?> · <?= (int)($active['number_of_guests']??0)?> guest(s)</p></div><div><strong><?= $percent?>% recorded milestones</strong><p class="journey-muted">Booking #<?=$id?></p></div></div><div class="journey-track" role="progressbar" aria-valuenow="<?=$percent?>" aria-valuemin="0" aria-valuemax="100" aria-label="Recorded journey milestones"><div class="journey-fill" style="width:<?=$percent?>%"></div></div><?php if($cancelled):?><p class="journey-summary">This booking is <?=esc($status)?>. The journey cannot continue. You can still view the reservation details.</p><?php elseif(!$paid):?><p class="journey-summary">Your payment is not yet recorded as successful. Please check Payments & Receipts before travelling.</p><?php elseif($in&&$today<$in):?><p class="journey-summary">Your arrival is in <?= (int)((new DateTimeImmutable('today'))->diff(new DateTimeImmutable($in))->days)?> day(s). Review your booking details and contact the owner for arrival arrangements.</p><?php elseif(!$checkedIn && $checkin && stay_due($active, 'checkin')):?><p class="journey-summary">Waiting for your owner to confirm check-in.</p><?php endif;?><ol class="journey-steps"><?php foreach($stages as $i=>$s):?><li class="<?= $s[1]?'journey-done':(!$cancelled&&$i===$current?'journey-current':'')?>"><span class="journey-icon"><?= $s[1]?'✓':($i+1)?></span><div><strong><?=esc($s[0])?></strong><small><?=esc($s[2])?></small></div></li><?php endforeach;?></ol><p class="journey-muted">Your owner confirms check-in and checkout here.</p><div class="journey-actions"><?php if($finished && empty($stay['review_id'])):?><a class="journey-btn" href="checkout.php?booking_id=<?=$id?>">Write review</a><?php endif;?><a class="journey-btn" href="../booking/view_booking.php?booking_id=<?=$id?>">View booking details</a><a class="journey-btn" href="payments.php">Payments & Receipts</a><a class="journey-btn" href="messages.php">Contact owner</a></div></div><?php endif;end_page(); ?>
