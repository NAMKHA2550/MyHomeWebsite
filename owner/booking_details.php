<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/owner_data.php';
require_once __DIR__ . '/../includes/stay_completion.php';
require_once __DIR__ . '/../includes/payment_status.php';

header('Cache-Control: private, no-store');
$owner = user('owner');
$bookingId = (int)($_GET['booking_id'] ?? 0);
$booking = stay_booking($bookingId, (int)$owner['user_id'], 'owner');
if (!$booking) {
    http_response_code(404);
    begin_page('Booking details', 'owner', $owner);
    echo '<section class="panel"><p>Booking not found.</p><a href="history.php">← Back to Reservations</a></section>';
    end_page();
    exit;
}
mh_expire_pending_payments($conn, 'booking', $bookingId);
$booking['booking_status'] = owner_one('SELECT booking_status FROM bookings WHERE booking_id=?', 'i', [$bookingId])['booking_status'];
$contact = $conn->query("SHOW TABLES LIKE 'booking_contact_details'")->num_rows
    ? owner_one('SELECT full_name, email, phone_number FROM booking_contact_details WHERE booking_id=?', 'i', [$bookingId]) : [];
$payments = owner_rows('SELECT * FROM payments WHERE booking_id=? ORDER BY payment_id DESC', 'i', [$bookingId]);
$monthly = stay_is_apartment($booking);
$in = $monthly ? 'Move-in' : 'Check-in';
$out = $monthly ? 'Move-out' : 'Check-out';
[, $label, $reason] = stay_guest_progress($booking, $monthly);
$actualIn = $booking['customer_checked_in_at'] ?? $booking['actual_checkin_at'] ?? $booking['owner_checked_in_at'] ?? null;
$actualOut = $booking['customer_confirmed_at'] ?? $booking['actual_checkout_at']
    ?? $booking['owner_confirmed_at'] ?? $booking['owner_checkout_confirmed_at'] ?? null;
$dates = [
    "Scheduled $in" => stay_schedule($booking, 'checkin')?->format('d M Y, g:i A'),
    "Scheduled $out" => stay_schedule($booking, 'checkout')?->format('d M Y, g:i A'),
    "Actual $in" => $actualIn ? date('d M Y, g:i A', strtotime($actualIn)) : null,
    "Actual $out" => $actualOut ? date('d M Y, g:i A', strtotime($actualOut)) : null,
];
begin_page('Booking details', 'owner', $owner);
?>
<link rel="stylesheet" href="../css/owner-record-status.css?v=20261209">
<style>
.booking-detail-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr)); gap:16px; }
.booking-detail-grid dt { font-weight:700; }
.booking-detail-grid dd { margin:3px 0 0; overflow-wrap:anywhere; }
</style>
<section class="panel">
    <a href="history.php">← Back to Reservations</a>
    <h2>Booking #<?= $bookingId ?></h2>
    <p><?= esc($booking['accommodation_name']) ?> · <?= esc($booking['accommodation_address']) ?></p>
    <?= owner_status($label) ?>
    <?php if ($reason !== ''): ?><small class="owner-record-note"><?= esc($reason) ?></small><?php endif; ?>
    <dl class="booking-detail-grid">
        <?php foreach ($dates as $heading => $date): ?>
            <div><dt><?= esc($heading) ?></dt><dd><?= esc($date ?? '—') ?></dd></div>
        <?php endforeach; ?>
        <div><dt>Guests</dt><dd><?= (int)$booking['number_of_guests'] ?></dd></div>
        <div><dt>Booking value</dt><dd><?= owner_money($booking['total_price']) ?></dd></div>
    </dl>
    <small>All times are in Malaysia time.</small>
</section>
<section class="panel">
    <h2>Guest details</h2>
    <dl class="booking-detail-grid">
        <div><dt>Name</dt><dd><?= esc($contact['full_name'] ?? $booking['customer_name']) ?></dd></div>
        <div><dt>Email</dt><dd><?= esc($contact['email'] ?? $booking['customer_email']) ?></dd></div>
        <div><dt>Phone</dt><dd><?= esc(($contact['phone_number'] ?? $booking['customer_phone']) ?: '—') ?></dd></div>
    </dl>
</section>
<section class="panel">
    <h2>Payment details</h2>
    <?php if (!$payments): ?><p>No payment records for this booking.</p><?php else: ?>
    <div class="owner-table-wrap"><table class="owner-table">
        <thead><tr><th>Payment</th><th>Method</th><th>Amount</th><th>Deposit</th><th>Status</th><th>Receipt</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $payment):
            [$paymentLabel, $paymentNote] = mh_payment_display($payment['payment_status'] ?? '');
        ?>
            <tr>
                <td>#<?= (int)$payment['payment_id'] ?><br><small><?= esc($payment['payment_date']) ?></small></td>
                <td><?= esc($payment['payment_method']) ?></td>
                <td><?= owner_money($payment['payment_amount']) ?></td>
                <td>
                    <?= owner_money($payment['security_deposit'] ?? 0) ?>
                    <?php if ((float)($payment['security_deposit'] ?? 0) > 0 && $paymentLabel === 'Completed'): ?>
                        <small class="owner-record-note"><?= esc($payment['deposit_status'] ?? '') ?></small>
                        <?php if ((float)($payment['deposit_refund_amount'] ?? 0) > 0): ?>
                            <small class="owner-record-note">Refund amount <?= owner_money($payment['deposit_refund_amount']) ?></small>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
                <td><?= owner_status($paymentLabel) ?><small class="owner-record-note"><?= esc($paymentNote) ?></small></td>
                <td><?php if ($paymentLabel === 'Completed'): ?><a href="receipt.php?id=<?= (int)$payment['payment_id'] ?>">View receipt</a><?php else: ?>—<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php end_page(); ?>
