<?php
// booking/view_booking.php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/stay_completion.php';

$customer = user('customer');
$customerId = (int)$customer['user_id'];

$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
if (!$bookingId) { $bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT); }

if (!$bookingId || $bookingId <= 0) {
    header('Location: ../customer/history.php');
    exit;
}

/*
 * Read booking information.
 * Only the customer who owns the booking can view it.
 */
$hasContact = $conn->query("SHOW TABLES LIKE 'booking_contact_details'")->num_rows > 0;
$contactFields = $hasContact
    ? 'COALESCE(c.full_name,u.full_name) AS full_name, COALESCE(c.email,u.email) AS email, COALESCE(c.phone_number,u.phone_number) AS phone_number'
    : 'u.full_name, u.email, u.phone_number';
$contactJoin = $hasContact ? 'LEFT JOIN booking_contact_details c ON c.booking_id=b.booking_id' : '';
$sql = "
    SELECT
        b.booking_id,
        b.customer_id,
        b.accommodation_id,
        b.check_in,
        b.check_out,
        b.number_of_guests,
        b.booking_status,
        b.booking_date,

        a.accommodation_name,
        a.accommodation_type,
        a.address,
        a.district,
        a.rental_period,

        $contactFields

    FROM bookings b

    INNER JOIN accommodations a
        ON b.accommodation_id = a.accommodation_id

    INNER JOIN users u
        ON b.customer_id = u.user_id

    $contactJoin

    WHERE b.booking_id = ?
      AND b.customer_id = ?

    LIMIT 1
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('ii', $bookingId, $customerId);
$stmt->execute();

$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    http_response_code(404);
    exit('Booking not found or access denied.');
}

// Resolve payment for this already ownership-checked reservation.
$paymentStmt = $conn->prepare("SELECT payment_id, payment_status FROM payments WHERE booking_id=? ORDER BY CASE WHEN LOWER(TRIM(payment_status)) IN ('successful','paid','success') THEN 0 ELSE 1 END, payment_id DESC LIMIT 1");
$paymentStmt->bind_param('i', $bookingId);
$paymentStmt->execute();
$bookingPayment = $paymentStmt->get_result()->fetch_assoc();
$paymentStmt->close();
$paymentUrl = null;
if ($bookingPayment) {
    $paymentId = (int)$bookingPayment['payment_id'];
    $paid = in_array(strtolower(trim((string)$bookingPayment['payment_status'])), ['successful','paid','success'], true);
    $paymentUrl = $paid ? '../customer/receipt.php?id='.$paymentId : '../payment/view_payment.php?payment_id='.$paymentId;
}

/*
 * Formatting helpers.
 */
function viewMoney($amount): string
{
    return 'RM ' . number_format((float)$amount, 2);
}

function viewDate($date): string
{
    if (empty($date) || $date === '0000-00-00') {
        return 'Not specified';
    }

    $timestamp = strtotime((string)$date);

    return $timestamp
        ? date('d M Y', $timestamp)
        : 'Not specified';
}

function viewDateTime($date): string
{
    if (empty($date)) {
        return 'Not available';
    }

    $timestamp = strtotime((string)$date);

    return $timestamp
        ? date('d M Y, h:i A', $timestamp)
        : 'Not available';
}

/*
 * Calculate stay duration when dates exist.
 */
$numberOfNights = null;

if (
    !empty($booking['check_in']) &&
    !empty($booking['check_out'])
) {
    try {
        $checkIn = new DateTimeImmutable(
            $booking['check_in']
        );

        $checkOut = new DateTimeImmutable(
            $booking['check_out']
        );

        $numberOfNights = (int)$checkIn
            ->diff($checkOut)
            ->format('%r%a');

        if ($numberOfNights < 0) {
            $numberOfNights = null;
        }
    } catch (Throwable $e) {
        $numberOfNights = null;
    }
}

$status = strtolower(
    trim((string)$booking['booking_status'])
);


$stay = null;
$canCheckout = false;
$canReview = false;

if (stay_ready()) {
    $stay = stay_booking(
        (int)$bookingId,
        (int)$customerId,
        'customer'
    );

    if ($stay) {
        $canCheckout = stay_can_customer_checkout($stay);

        $canReview = stay_can_review($stay)
            && empty($stay['review_id']);
    }
}


$apartment = stay_is_apartment($booking);
$missedCheckin = $status === 'no-show' || ($stay && stay_is_no_show($stay));
$departed = in_array($status, ['confirmed', 'completed'], true) && stay_has_departed($stay ?? $booking);
$journeyStatus = $missedCheckin ? 'expired' : ($departed ? 'completed' : $status);
$journeyDone = [
    in_array($status, ['confirmed', 'completed'], true),
    $departed || !empty($stay['customer_checked_in_at']) || !empty($stay['actual_checkin_at']) || !empty($stay['owner_checked_in_at']),
    $departed,
    !empty($stay['review_id']),
];
$journeyActive = array_search(false, $journeyDone, true);
$journeyStopped = in_array($journeyStatus, ['cancelled','expired'], true);
$journeyTitle = 'Your next step';
$journeyMessage = 'Your booking is awaiting confirmation.';
if ($journeyStopped) { $journeyTitle = ucfirst($journeyStatus); $journeyMessage = $missedCheckin ? 'The check-in window has passed.' : 'This reservation is no longer active.'; }
elseif (!$stay) { $journeyMessage = 'Stay progress is currently unavailable.'; }
elseif ($journeyActive === 1) { $journeyMessage = 'Check in on '.viewDate($booking['check_in']).' from '.stay_time_label(stay_property_time((int)$booking['accommodation_id'], 'checkin')).'.'; }
elseif ($journeyActive === 2) { $journeyTitle = 'Enjoy your stay!'; $journeyMessage = 'Remember to check out on '.viewDate($booking['check_out']).' by '.stay_time_label(stay_property_time((int)$booking['accommodation_id'], 'checkout')).'.'; }
elseif ($journeyActive === 3) { $journeyTitle = 'How was your stay?'; $journeyMessage = 'Share your experience with other guests.'; }
elseif ($journeyActive === false) { $journeyTitle = 'Your stay is complete!'; $journeyMessage = 'Thank you for choosing MyHome.'; }

$journeyMessage = stay_guest_wording($journeyMessage, $booking);
$cover = '';
try {
    $img = $conn->prepare('SELECT image_path FROM accommodation_images WHERE accommodation_id=? ORDER BY is_cover DESC, image_id ASC LIMIT 1');
    $propertyId = (int)$booking['accommodation_id'];
    $img->bind_param('i', $propertyId);
    $img->execute();
    $path = ltrim((string)($img->get_result()->fetch_assoc()['image_path'] ?? ''), '/');
    $img->close();
    if (preg_match('~^uploads/[a-zA-Z0-9_./ -]+$~D', $path) && !in_array('..', explode('/', $path), true) && is_file(__DIR__.'/../'.$path)) $cover = '../'.$path;
} catch (Throwable $e) { /* Photo is optional. */ }
// Prefer the rental period saved for this booking; older bookings use the property period.
$period = $booking['rental_period'] ?: 'Not specified';
try {
    $modeStmt = $conn->prepare('SELECT rental_period FROM booking_rental_modes WHERE booking_id = ? LIMIT 1');
    if ($modeStmt) {
        $modeStmt->bind_param('i', $bookingId);
        $modeStmt->execute();
        $modeRow = $modeStmt->get_result()->fetch_assoc();
        $modeStmt->close();
        if (!empty($modeRow['rental_period'])) {
            $period = $modeRow['rental_period'];
        }
    }
} catch (Throwable $e) {
    // Optional rental-mode table may not exist on older installations.
}
$duration = $numberOfNights === null ? 'Not available' : $numberOfNights . ($numberOfNights === 1 ? ' night' : ' nights');
if ($apartment && $numberOfNights !== null) {
    $months = ((int)$checkOut->format('Y') - (int)$checkIn->format('Y')) * 12 + (int)$checkOut->format('n') - (int)$checkIn->format('n');
    $duration = $months . ($months === 1 ? ' month' : ' months');
}
header('Cache-Control: no-store');
begin_page('Booking Details', 'customer', $customer, true);
?>

<style>
.mh-view-wrapper {
    max-width: 1050px;
    margin: 0 auto;
    padding-bottom: 35px;
}

.mh-booking-heading {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px 20px;
    height: auto;
    margin-bottom: 18px;
    padding: 0;
    border: 0;
    background: transparent;
}

.mh-booking-heading .page-intro {
    margin: 0;
}

.mh-booking-navigation {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-left: auto;
}

.mh-view-subtitle {
    color: #718096;
    font-size: 13px;
}

.mh-back-button {
    display: inline-flex;
    align-items: center;
    padding: 10px 16px;
    min-height: 38px;
    border: 1px solid #d6e0ea;
    border-radius: 999px;
    background: #fff;
    color: #29394f;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
}

.mh-back-button:hover {
    background: #e7eef6;
}

@media (max-width: 600px) {
    .mh-booking-navigation { margin-left: 0; }
}

.mh-view-card {
    background: #fff;
    border: 1px solid #e9e5df;
    border-radius: 16px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 4px 18px rgba(16, 35, 65, .035);
}

.mh-property-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    flex-wrap: wrap;
}

.mh-property-name {
    color: #102341;
    font-family: Georgia, serif;
    font-size: 25px;
    margin: 5px 0 9px;
}

.mh-property-location {
    color: #718096;
    font-size: 13px;
    line-height: 1.7;
}

.mh-property-type {
    display: inline-block;
    color: #9b7747;
    background: #faf3e8;
    border-radius: 7px;
    padding: 6px 10px;
    font-size: 11px;
    font-weight: 700;
}

.mh-view-status {
    display: inline-block;
    padding: 9px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.mh-status-confirmed {
    color: #2463b2;
    background: #eaf2ff;
}

.mh-status-cancelled {
    color: #a33e45;
    background: #fcecee;
}

.mh-status-completed {
    color: #2d8053;
    background: #eaf7ef;
}

.mh-status-pending {
    color: #9a6a21;
    background: #fff5df;
}

.mh-view-section-title {
    font-family: Georgia, serif;
    color: #102341;
    font-size: 19px;
    margin: 0 0 20px;
}

.mh-view-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.mh-view-field {
    padding-bottom: 14px;
    border-bottom: 1px solid #f0f0f0;
}

.mh-view-label {
    display: block;
    color: #8893a2;
    font-size: 11px;
    margin-bottom: 8px;
}

.mh-view-value {
    color: #102341;
    font-size: 14px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.mh-price-panel {
    background: #102341;
    color: #fff;
    border-radius: 13px;
    padding: 23px;
}

.mh-price-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 12px;
    font-size: 13px;
}

.mh-price-total {
    border-top: 1px solid rgba(255,255,255,.25);
    padding-top: 17px;
    margin-top: 15px;
    margin-bottom: 0;
}

.mh-price-total strong {
    font-size: 24px;
}

.mh-payment-record {
    padding: 15px 0;
    border-bottom: 1px solid #edf0f3;
}

.mh-payment-record:last-child {
    border-bottom: none;
}

.mh-payment-record-top {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.mh-payment-record strong {
    color: #102341;
    font-size: 14px;
}

.mh-payment-record small {
    display: block;
    color: #8792a2;
    margin-top: 6px;
    line-height: 1.6;
}

.mh-payment-status {
    font-size: 12px;
    font-weight: 700;
    color: #b58a50;
}

.mh-view-note {
    padding: 16px 20px;
    background: #faf7f2;
    border: 1px solid #eee6d9;
    border-radius: 11px;
    color: #746d65;
    font-size: 12px;
    line-height: 1.8;
}

@media (max-width: 650px) {
    .mh-view-grid {
        grid-template-columns: 1fr;
    }

    .mh-view-card {
        padding: 19px;
    }

}

.mh-view-wrapper{max-width:760px;color:#0a0f1c;font-family:Inter,Arial,sans-serif}
.mh-view-card{border:1px solid #dedfe2;border-radius:20px;box-shadow:none;background:#fff}
.mh-property-main{display:flex;gap:16px;align-items:center;flex:1;min-width:0}
.mh-property-photo{width:120px;height:96px;object-fit:cover;border-radius:12px;flex-shrink:0}
.mh-property-name,.mh-view-section-title,.mh-view-value{color:#0a0f1c}
.mh-property-type{background:#f3f3f3;color:#0a0f1c}
.mh-stay-grid{margin-top:24px}.mh-personal-grid{display:grid;gap:16px}
.mh-standard-time{display:block;color:#697386;margin-top:6px}
.mh-close-booking{display:block;text-align:center;background:#29394f;color:white!important;border-radius:999px;padding:15px;text-decoration:none;font-weight:700}
.mh-status-confirmed{background:#eaf7ef;color:#26734a}.mh-status-expired{background:#f3f3f3;color:#555}
@media(max-width:520px){.mh-property-photo{width:90px;height:80px}.mh-property-name{font-size:20px}.mh-view-card{padding:18px}}
html body.account-body {background:transparent!important;isolation:isolate;} body.account-body::before{content:none!important;} #bh-background{position:fixed;inset:0;z-index:-1;pointer-events:none;} html body.account-body :is(.account-layout,.account-content,.account-page,.account-topbar,.page-intro){background:transparent!important;}/* Minimal Glass — booking history only. */
html {background:#e9eaed!important;}
#bh-background {background:linear-gradient(135deg,#f7f7f8 0%,#e3e5e9 55%,#f2f2f3 100%)!important;}
html body.account-body,html body.account-body :is(.account-layout,.account-content,.account-page,.account-topbar,.page-intro,.topbar-actions) {color:#171717!important;}
html body.account-body .page-intro h1 {color:#171717!important;}
html body.account-body .account-layout .sidebar {background:rgba(255,255,255,.18)!important;border:1px solid #17171720!important;color:#171717!important;}
html body.account-body .account-layout .sidebar :is(a,button,summary,.sidebar-caption,small,span) {color:#171717!important;text-shadow:none!important;}
html body.account-body .account-layout .sidebar .sidebar-logo img {filter:brightness(0);}
html body.account-body .account-layout .sidebar :is(a.active,a:hover,button:hover,[aria-current="page"]) {background:#1717170d!important;}
html body.account-body .account-layout .sidebar :is(hr,.side-group) {border-color:#17171720!important;}
html body.account-body .account-topbar :is(nav,.topbar-nav,.topbar-links,.topbar-tabs,.topbar-pill,.nav-pill,.topbar-actions button,.topbar-actions a) {background:rgba(255,255,255,.55)!important;border-color:#17171720!important;color:#171717!important;}
html body.account-body .account-topbar :is(a,button,strong,small,span) {color:#171717!important;text-shadow:none!important;}
html body.account-body .bh-panel,html body.account-body .bh-panel .bh-muted {color:#333!important;}
html body.account-body .bh-panel .bh-filters {background:rgba(255,255,255,.35)!important;border-color:#17171720!important;}
html body.account-body .bh-panel .bh-filters button {color:#171717!important;}
html body.account-body .bh-panel .bh-filters button:is([aria-pressed=true],:hover) {background:#17171712!important;}
html body.account-body .bh-panel .bh-card,html body.account-body .bh-policy {background:rgba(255,255,255,.48)!important;border:1px solid #17171720!important;backdrop-filter:blur(12px)!important;-webkit-backdrop-filter:blur(12px)!important;color:#171717!important;box-shadow:0 4px 20px #17171705!important;}
html body.account-body .bh-card :is(.bh-property h3,.bh-property p,.bh-card-facts small,.bh-card-facts strong,.bh-booking-id,.bh-stay-actions small),html body.account-body .bh-policy summary {color:#171717!important;text-shadow:none!important;}
html body.account-body .bh-card :is(.bh-card-head,.bh-card-facts,.bh-booking-id) {border-color:#17171720!important;}
html body.account-body .bh-card .bh-btn {background:transparent!important;border-color:#17171755!important;color:#171717!important;}
html body.account-body .bh-card .bh-stay-btn {background:#171717!important;color:#fff!important;}
html body.account-body .bh-card .bh-stay-btn:disabled {background:#17171712!important;color:#666!important;opacity:1;}
html body.account-body .bh-card .bh-btn.delete {color:#9b3030!important;}

/* High contrast sidebar — My Bookings only. */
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



.mh-view-wrapper{max-width:1050px;color:#171717}.mh-view-card{background:rgba(255,255,255,.48);border:1px solid #17171720;border-radius:24px;backdrop-filter:blur(12px);box-shadow:none}.mh-property-name,.mh-view-section-title{font-family:Fraunces,Georgia,serif;color:#171717}.mh-view-label,.mh-view-subtitle,.mh-property-location,.mh-standard-time{color:#555}.mh-view-value{color:#171717}.mh-view-field{border-color:#17171720}.mh-status-confirmed{background:#b6edc9;color:#153e29}.mh-status-pending{background:#ffdc75;color:#493100}.mh-close-booking:hover{background:#40536b}.mh-property-type{background:#1717170d;color:#171717}

.mh-journey-track{display:flex;align-items:flex-start;margin:24px 0;gap:0}.mh-journey-step{flex:1;min-width:0;text-align:center;font:600 13px Inter,Arial,sans-serif;color:#293b52}.mh-journey-line{display:flex;align-items:center;margin-bottom:10px}.mh-journey-link{flex:1;height:2px;background:#cbd5e1}.mh-journey-link.done{background:#86cba0}.mh-journey-link.empty{visibility:hidden}.mh-journey-dot{width:38px;height:38px;flex:0 0 38px;border-radius:50%;display:grid;place-items:center;background:#e5e7eb;color:#8993a0;font-size:19px}.mh-journey-dot.done{background:#dcfce7;color:#15803d}.mh-journey-dot.active{background:#0a0f1c;color:white}.mh-journey-dot.review{background:#facc15;color:#0a0f1c}.mh-journey-note{background:rgba(255,255,255,.55);border:1px solid #cbd5e1;border-radius:14px;padding:16px;color:#293b52;font:14px/1.6 Inter,Arial,sans-serif}.mh-journey-note strong{display:block;margin-bottom:4px}@media(max-width:480px){.mh-journey-step{font-size:11px}.mh-journey-dot{width:30px;height:30px;flex-basis:30px}}

.mh-booking-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:18px;padding-top:18px;border-top:1px solid #17171720}.mh-booking-link{box-sizing:border-box;display:flex;align-items:center;justify-content:center;gap:8px;min-width:0;height:44px;border:1px solid #0a0f1c;border-radius:999px;font:600 14px Inter,Arial,sans-serif;text-decoration:none!important;color:#0a0f1c;background:transparent}.mh-booking-link.primary{background:#0a0f1c;color:#fff}.mh-booking-link.disabled{background:#e5e7eb;border-color:#d1d5db;color:#777;cursor:not-allowed}.mh-booking-link:focus-visible{outline:2px solid #5279a5;outline-offset:3px}.mh-booking-link svg{width:17px;height:17px;flex-shrink:0}@media(max-width:480px){.mh-booking-links{grid-template-columns:1fr}}
</style>

<div id="bh-background" aria-hidden="true"></div><script>document.body.prepend(document.getElementById("bh-background"));</script>
<header class="mh-booking-heading">
    <div class="page-intro">
        <span class="section-kicker"><?= esc(mh_guest_text('GUEST ACCOUNT')) ?></span>
        <h1>Booking Details</h1>
        <p class="muted"><?= esc(mh_guest_text('Welcome back')) ?>, <?= esc($customer['full_name']) ?>.</p>
    </div>
    <div class="mh-booking-navigation">
        <?php if ($canCheckout || $canReview): ?>
            <a class="button" href="../customer/checkout.php?booking_id=<?= (int)$bookingId ?>">
                <?= $canCheckout ? ($apartment ? 'Move Out' : 'Checkout') : 'Write a Review' ?>
            </a>
        <?php endif; ?>
        <a class="mh-back-button" href="../customer/history.php">← Back to My Bookings</a>
    </div>
</header>

<div class="mh-view-wrapper">
    <div class="mh-view-card">
        <h3 class="mh-view-section-title">Accommodation Details</h3>
        <div class="mh-property-header">
            <div class="mh-property-main">
                <?php if ($cover): ?><img class="mh-property-photo" src="<?= esc($cover) ?>" alt="<?= esc($booking['accommodation_name']) ?>"><?php endif; ?>
                <div>
                    <span class="mh-property-type"><?= esc($booking['accommodation_type']) ?></span>
                    <h2 class="mh-property-name"><?= esc($booking['accommodation_name']) ?></h2>
                    <p class="mh-property-location"><?= esc($booking['address']) ?><?php if (!empty($booking['district'])): ?>, <?= esc($booking['district']) ?>, Sabah<?php endif; ?></p>
                </div>
            </div>
            <span class="mh-view-status mh-status-<?= esc($journeyStatus) ?>"><?= esc(ucfirst($journeyStatus)) ?></span>
        </div>
        <div class="mh-view-grid mh-stay-grid">
            <?php foreach ([($apartment?'Move-in Date':'Check-in Date')=>viewDate($booking['check_in']), ($apartment?'Move-out Date':'Check-out Date')=>viewDate($booking['check_out']), 'Stay Duration'=>$duration, 'Number of Guests'=>(int)$booking['number_of_guests'].' guest(s)'] as $label=>$value): ?>
                <div class="mh-view-field"><span class="mh-view-label"><?= esc($label) ?></span><span class="mh-view-value"><?= esc($value) ?></span>
                <?php if (in_array($label, ['Check-in Date', 'Move-in Date', 'Check-out Date', 'Move-out Date'], true)): ?>
                    <small class="mh-standard-time"><?= esc(stay_time_label(stay_property_time((int)$booking['accommodation_id'],
                        in_array($label, ['Check-in Date', 'Move-in Date'], true) ? 'checkin' : 'checkout'))) ?></small>
                <?php endif; ?></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="mh-view-card">
        <h3 class="mh-view-section-title">Your stay journey</h3>
        <?php if (!$journeyStopped && $stay): ?>
        <div class="mh-journey-track">
            <?php foreach (['Booked',$apartment?'Move-in':'Check-in',$apartment?'Move-out':'Check-out','Review'] as $i=>$label):
                $done = $journeyDone[$i];
                $active = $journeyActive === $i;
                $class = $done ? 'done' : ($active ? ($i===3?'review':'active') : '');
            ?>
            <div class="mh-journey-step" aria-label="<?= esc($label.($done?' completed':($active?' next step':' pending'))) ?>">
                <div class="mh-journey-line"><span class="mh-journey-link <?= $i===0?'empty':($done && $journeyDone[$i-1]?'done':'') ?>"></span><span class="mh-journey-dot <?= $class ?>" aria-hidden="true"><?= $done?'✓':(['1','2','3','☆'][$i]) ?></span><span class="mh-journey-link <?= $i===3?'empty':($done && $journeyDone[$i+1]?'done':'') ?>"></span></div>
                <?= esc($label) ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="mh-journey-note"><strong><?= esc($journeyTitle) ?></strong><?= esc($journeyMessage) ?></div>
    </div>
    <div class="mh-view-card">
        <h3 class="mh-view-section-title">Personal Information</h3>
        <div class="mh-personal-grid">
            <?php foreach (['Full Name'=>$booking['full_name'],'Email Address'=>$booking['email'],'Phone Number'=>$booking['phone_number']] as $label=>$value): ?>
                <div class="mh-view-field"><span class="mh-view-label"><?= esc($label) ?></span><span class="mh-view-value"><?= esc($value ?: 'Not provided') ?></span></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="mh-view-card">
        <h3 class="mh-view-section-title">Need anything else?</h3>
        <p class="mh-view-subtitle">Manage your reservation and get assistance with your stay.</p>
        <div class="mh-booking-links">
            <a class="mh-booking-link" href="../customer/messages.php?property=<?= (int)$booking['accommodation_id'] ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l2-4a8.5 8.5 0 1 1 15-4.5Z"/></svg>Contact Owner</a>
            <?php if ($paymentUrl): ?>
            <a class="mh-booking-link primary" href="<?= esc($paymentUrl) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Z M8 8h8 M8 12h8"/></svg>Payment &amp; Receipt</a>
            <?php else: ?>
            <span class="mh-booking-link disabled" aria-disabled="true">Payment &amp; Receipt</span>
            <?php endif; ?>
        </div>
        <?php if (!$paymentUrl): ?><p class="mh-view-subtitle">No payment record is available for this reservation yet.</p><?php endif; ?>
    </div>
    <a class="mh-close-booking" href="../customer/history.php">Close</a>
</div>
<?php end_page(); ?>
