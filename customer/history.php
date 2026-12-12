<?php
/**
 * MyHome - Customer Booking History
 * View, edit and cancel bookings
 */

require_once '_insights.php';
require_once __DIR__ . '/_booking_search.php';
require_once __DIR__ . '/../includes/status_filters.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

// Customer check-in is confirmed directly from My Bookings (no checkin.php).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_customer_checkin') {
    check_token();
    try {
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $booking = stay_booking($bookingId, (int)$u['user_id'], 'customer');
        if (!$booking || ($booking['booking_status'] ?? '') !== 'Confirmed') {
            throw new RuntimeException('This booking is not available for check-in.');
        }
        $scheduled = stay_schedule($booking, 'checkin');
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
        if (!$scheduled || $now->format('Y-m-d') !== $scheduled->format('Y-m-d') || $now < $scheduled) {
            throw new RuntimeException('Check-in is available only on your scheduled check-in date, after the check-in time.');
        }
        $stmt = $conn->prepare('INSERT INTO booking_checkout_confirmations (booking_id, customer_checked_in_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE customer_checked_in_at = COALESCE(customer_checked_in_at, VALUES(customer_checked_in_at))');
        $nowString = $now->format('Y-m-d H:i:s');
        $stmt->bind_param('is', $bookingId, $nowString);
        $stmt->execute();
        $stmt->close();
        $_SESSION['booking_notice'] = 'Check-in confirmed successfully. Enjoy your stay!';
        $_SESSION['booking_checkin_success'] = true;
        $_SESSION['booking_move_success'] = stay_is_apartment($booking);
        $_SESSION['booking_notice'] = stay_guest_wording($_SESSION['booking_notice'], $booking);
    } catch (Throwable $e) {
        $_SESSION['booking_notice'] = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to confirm check-in. Please check the database setup.';
        if (!$e instanceof RuntimeException) error_log('Customer check-in: ' . $e->getMessage());
    }
    header('Location: history.php', true, 303);
    exit;
}

// Process checkout on this page; never trust amounts supplied by the browser.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_checkout') {
    check_token();
    try {
        if (!stay_ready()) {
            throw new RuntimeException('Checkout is unavailable. Please check the database setup.');
        }
        $moveBooking = stay_booking((int)($_POST['booking_id'] ?? 0), (int)$u['user_id'], 'customer');
        stay_action((int)($_POST['booking_id'] ?? 0), (int)$u['user_id'], 'customer', $_POST);
        $_SESSION['booking_notice'] = 'Your checkout has been confirmed. You can now review your stay.';
        $_SESSION['booking_checkout_id'] = (int)($_POST['booking_id'] ?? 0);
        $_SESSION['booking_checkout_success'] = true;
        $_SESSION['booking_move_success'] = stay_is_apartment($moveBooking ?? []);
        $_SESSION['booking_notice'] = stay_guest_wording($_SESSION['booking_notice'], $moveBooking ?? []);
    } catch (Throwable $e) {
        if ($e instanceof RuntimeException) {
            $_SESSION['booking_notice'] = $e->getMessage();
        } else {
            error_log('Booking history checkout: ' . $e->getMessage());
            $_SESSION['booking_notice'] = 'Unable to confirm checkout. Please try again.';
        }
    }
    header('Location: history.php', true, 303);
    exit;
}


// Submit a review without leaving My Bookings.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    check_token();
    try {
        if (!stay_ready()) throw new RuntimeException('Reviews are unavailable. Please check the database setup.');
        stay_action((int)($_POST['booking_id'] ?? 0), (int)$u['user_id'], 'customer', $_POST);
        $_SESSION['booking_notice'] = 'Thank you! Your review has been submitted successfully.';
        $_SESSION['booking_review_success'] = true;
    } catch (Throwable $e) {
        $_SESSION['booking_notice'] = $e instanceof RuntimeException
            ? $e->getMessage() : 'Unable to submit review. Please try again.';
        if (!$e instanceof RuntimeException) error_log('Booking history review: ' . $e->getMessage());
    }
    header('Location: history.php', true, 303);
    exit;
}


// Payment-stage bookings are shown in Payments & Receipts.
$bookings = array_filter(
    mh_customer_bookings(),
    fn(array $booking): bool => strtolower(trim((string)($booking['booking_status'] ?? ''))) !== 'pending'
);
$payments = mh_customer_payments();
$search = mh_booking_search_query();
$bookingStatuses = [
    'all' => 'All Bookings',
    'confirmed' => 'Confirmed',
    'pending' => 'Pending',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
];
$selectedStatus = mh_selected_status($bookingStatuses);

/* ==========================================
   SESSION NOTIFICATIONS
========================================== */

$notice = $_SESSION['booking_notice'] ?? null;

$cancelSuccess = !empty($_SESSION['booking_cancel_success']) ||
    strcasecmp(trim((string)$notice), 'Your booking has been cancelled successfully.') === 0;
$checkoutSuccess = !empty($_SESSION['booking_checkout_success']);
$checkinSuccess = !empty($_SESSION['booking_checkin_success']);
$checkoutSuccessId = (int)($_SESSION['booking_checkout_id'] ?? 0);
$updateSuccess = !empty($_SESSION['booking_update_success']);
unset($_SESSION['booking_update_success']);
$reviewSuccess = !empty($_SESSION['booking_review_success']);

unset(
    $_SESSION['booking_notice'],
    $_SESSION['booking_cancel_success'],
    $_SESSION['booking_checkout_success'],
    $_SESSION['booking_checkin_success'],
    $_SESSION['booking_checkout_id'],
    $_SESSION['booking_review_success']
);

/* ==========================================
   HELPER FUNCTIONS
========================================== */

function mh_can_edit_property($id)
{
    global $conn;

    try {
        $stmt = $conn->prepare(
            "SELECT allow_booking_changes
             FROM accommodation_rental_terms
             WHERE accommodation_id = ?"
        );

        $stmt->bind_param('i', $id);
        $stmt->execute();

        $result = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        return $result &&
            (int)$result['allow_booking_changes'] === 1;

    } catch (Throwable $e) {
        return false;
    }
}

/* ==========================================
   PAYMENT SUMMARY
========================================== */

$paid = array_values(
    array_filter($payments, 'mh_paid')
);

$spent = array_sum(
    array_map('mh_amt', $paid)
);

/* ==========================================
   PAGE LAYOUT
========================================== */

begin_page('My Bookings', 'customer', $u);
?>

<style>
/* ==========================================
   MAIN LAYOUT
========================================== */

.bh-panel {
    background: #ffffff;
    border: 1px solid #e6e9ef;
    border-radius: 17px;
    padding: 25px;
    margin: 18px 0;
}

.bh-title {
    font-family: Georgia, serif;
    font-size: 24px;
    margin: 0 0 8px;
    color: #102548;
}

.bh-muted {
    color: #7b8ba5;
    font-size: 13px;
    line-height: 1.7;
}

/* ==========================================
   STATISTICS
========================================== */

.bh-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin: 23px 0;
}

.bh-stat {
    background: #eff4fb;
    border: 1px solid #e3eaf5;
    border-radius: 10px;
    padding: 20px;
}

.bh-stat small {
    color: #657c9f;
}

.bh-stat strong {
    display: block;
    font-size: 26px;
    color: #0f2748;
    margin-top: 9px;
}

.bh-paid {
    background: #102849;
    color: #ffffff;
    padding: 20px 23px;
    border-radius: 10px;
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 12px;
}

.bh-paid strong {
    font-size: 21px;
}

/* ==========================================
   BOOKING TABLE
========================================== */

.bh-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.bh-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.bh-table th,
.bh-table td {
    padding: 15px 9px;
    border-bottom: 1px solid #e5eaf2;
    text-align: left;
    vertical-align: top;
}

.bh-table th {
    color: #627b9f;
    font-size: 12px;
    white-space: nowrap;
}

.bh-pill {
    background: #eaf2ff;
    color: #24598f;
    border-radius: 25px;
    padding: 6px 10px;
    display: inline-block;
}

/* ==========================================
   ACTION BUTTONS
========================================== */

.bh-actions {
    min-width: 145px;
}

.bh-btn {
    display: block;
    width: 140px;
    max-width: 100%;
    box-sizing: border-box;
    text-align: center;
    border: 0;
    border-radius: 7px;
    padding: 10px 9px;
    margin: 4px 0;
    font: 600 12px Georgia, serif;
    background: #112747;
    color: #ffffff !important;
    text-decoration: none;
    cursor: pointer;
    transition: 0.2s;
}

.bh-btn:hover:not(:disabled) {
    opacity: 0.9;
}

.bh-btn.alt {
    background: #e9f0fa;
    color: #102748 !important;
}



.bh-btn:disabled {
    background: #f0f1f4;
    color: #9ba5b7 !important;
    cursor: not-allowed;
}

.bh-note {
    font-size: 11px;
    color: #7b8ba5;
    max-width: 155px;
    line-height: 1.5;
    margin-top: 8px;
}

/* ==========================================
   POPUP BACKGROUND
========================================== */

.bh-modal {
    position: fixed;
    inset: 0;
    background: rgba(10, 22, 45, 0.72);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 99999;
    padding: 20px;
    backdrop-filter: blur(3px);
}

.bh-modal.open {
    display: flex;
}

.bh-dialog {
    width: min(420px, 95vw);
    max-height: 90vh;
    overflow-y: auto;
    background: #fffcf8;
    border-radius: 17px;
    padding: 30px;
    text-align: center;
    box-shadow: 0 20px 60px #0c193e55;
    position: relative;
}

.bh-dialog h2 {
    font-family: Georgia, serif;
    color: #102747;
    font-size: 25px;
}

.bh-warning {
    background: #fbf4e9;
    border: 1px solid #f1ddbd;
    padding: 14px;
    text-align: left;
    border-radius: 9px;
    color: #74532b;
    font-size: 12px;
    margin: 22px 0;
    line-height: 1.7;
}

.bh-actions-modal {
    display: flex;
    gap: 10px;
}

.bh-actions-modal button {
    flex: 1;
    border: 1px solid #d6deea;
    border-radius: 7px;
    padding: 13px;
    cursor: pointer;
    background: #ffffff;
    color: #102747;
    font-weight: 700;
}

.bh-actions-modal .confirm {
    background: #112747;
    color: #ffffff;
}


.bh-close {
    position: absolute;
    right: 17px;
    top: 12px;
    background: none;
    border: 0;
    font-size: 25px;
    color: #8190a5;
    cursor: pointer;
}

.bh-icon {
    display: inline-grid;
    place-items: center;
    width: 54px;
    height: 54px;
    border-radius: 50%;
    background: #fff0e9;
    color: #c65735;
    font-size: 30px;
}


.bh-icon.ok {
    background: #e8f7ee;
    color: #29945b;
}

/* CHECK-IN / CHECK-OUT BUTTONS */
.bh-checkout-row { display:flex;justify-content:space-between;gap:12px;margin:9px 0; }
.bh-checkout-row strong { text-align:right; }

.bh-stay-actions {
    margin-top: 12px;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 6px;
}

.bh-stay-btn {
    display: inline-block;
    padding: 8px 14px;
    border: none;
    border-radius: 7px;
    background: #112747;
    color: #ffffff !important;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.bh-stay-btn:disabled {
    background: #e9edf3;
    color: #8c98a8 !important;
    cursor: not-allowed;
}

.bh-review-stars { display:flex; gap:5px; justify-content:center; margin:8px 0 16px; }
.bh-review-stars label { cursor:pointer; font-size:28px; color:#b6bcc6; }
.bh-review-stars input { position:absolute; opacity:0; width:1px; height:1px; }
.bh-review-stars label:has(input:checked), .bh-review-stars label:has(input:checked) ~ label { color:#c58b22; }
.bh-review-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; text-align:left; margin:12px 0; }
.bh-review-grid label { font-size:12px; font-weight:600; color:#102747; }
.bh-review-grid select, .bh-review-comment { width:100%; box-sizing:border-box; border:1px solid #d6deea; border-radius:8px; padding:10px; margin-top:5px; background:white; color:#102747; }
.bh-stay-actions small {
    color: #7b8ba5;
    font-size: 10px;
}

/* ==========================================
   RESPONSIVE
========================================== */

@media (max-width: 850px) {
    .bh-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 480px) {
    .bh-panel {
        padding: 16px;
    }

    .bh-grid {
        grid-template-columns: 1fr 1fr;
    }

    .bh-actions-modal {
        flex-direction: column;
    }

    .bh-dialog {
        padding: 25px 20px;
    }
}

/* Card-based booking history; shared navigation remains unchanged. */
body.account-body, .account-page { background:#f3f3f3; }
.bh-panel {background:transparent;border:0;padding:0;margin:18px 0;color:#171717;}
.bh-panel .bh-muted {color:#666;}
.bh-grid {margin:16px 0;gap:12px;}
.bh-stat {background:#fff;border:1px solid #e4e4e4;border-radius:14px;padding:16px 20px;}
.bh-stat small,.bh-stat strong {color:#171717;}
.bh-paid {background:#fff;color:#171717;border:1px solid #e4e4e4;align-items:center;padding:15px 20px;}
.bh-filters {display:flex;flex-wrap:wrap;gap:8px;margin:16px 0;}
.account-body .bh-panel > .bh-filters { margin-top: 0 !important; }
.bh-filters button {border:1px solid #ddd;background:#fff;color:#222;border-radius:30px;padding:9px 17px;cursor:pointer;font:inherit;}
.bh-filters button[aria-pressed=true] {background:#171717;color:white;border-color:#171717;}
.bh-cards {display:grid;gap:14px;}
.bh-card {background:#fff;border:1px solid #e4e4e4;border-radius:18px;padding:20px;min-width:0;}
.bh-card[hidden],#bh-empty[hidden] {display:none!important;}
.bh-card-head {display:flex;gap:18px;align-items:flex-start;}
.bh-photo {width:145px;height:105px;flex:none;border-radius:12px;background:#eee;overflow:hidden;display:grid;place-items:center;color:#777;font-size:11px;}
.bh-photo img {width:100%;height:100%;object-fit:cover;}
.bh-property {flex:1;min-width:0;overflow-wrap:anywhere;}
.bh-property h3 {font-size:20px;color:#171717;margin:5px 0;}
.bh-property p {margin:4px 0;color:#555;font-size:13px;}
.bh-pill {background:#eee;color:#333;white-space:nowrap;font-size:12px;}
.bh-pill[data-state=pending] {background:#fff2dc;color:#81560e;}
.bh-card-facts {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;border-top:1px solid #eee;border-bottom:1px solid #eee;margin:16px 0;padding:15px 0;}
.bh-card-facts small,.bh-card-facts strong {display:block;color:#171717;}
.bh-card-facts small {color:#666;margin-bottom:5px;}
.bh-card-footer,.bh-actions,.bh-stay-actions {display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0;min-width:0;}
.bh-actions {margin-left:auto;}
.bh-btn,.bh-stay-btn {width:auto;display:inline-block;border-radius:24px;padding:10px 18px;background:#171717;font:600 12px Arial,sans-serif;margin:0;}
.bh-btn.alt {background:#fff;color:#171717!important;border:1px solid #ccc;}
.bh-policy {background:white;border:1px solid #e4e4e4;border-radius:14px;padding:18px 20px;}
.bh-policy summary {cursor:pointer;font:600 15px Arial,sans-serif;color:#171717;margin:0;}
.bh-dialog {background:#fff;}.bh-dialog h2 {color:#171717;}.bh-actions-modal .confirm {background:#171717;}
@media(max-width:650px){.bh-card{padding:14px}.bh-photo{width:85px;height:85px}.bh-card-head{gap:10px;flex-wrap:wrap}.bh-property h3{font-size:16px}.bh-card-facts{grid-template-columns:repeat(2,minmax(0,1fr))}.bh-actions{margin-left:0}.bh-card-footer{align-items:flex-start}.bh-stat{padding:12px}}


/* Page-local glass theme; shared dashboard files are not modified. */
html {background:#364052!important;}
body.account-body {background:transparent!important;color:#fff;isolation:isolate;}
body.account-body::before {content:none!important;}
#bh-background {position:fixed;inset:0;width:100%;height:100%;z-index:-1;pointer-events:none;background:linear-gradient(rgba(15,19,29,.30),rgba(15,19,29,.30)),url('../assets/bookings-coast.jpg?v=2') center center / cover no-repeat;}
body.account-body .account-layout,body.account-body .account-content,body.account-body .account-page,body.account-body .account-topbar,body.account-body .page-intro {background:transparent!important;background-color:transparent!important;}

.account-layout {position:relative;background:transparent!important;}
.account-content,.account-page,.account-topbar,.page-intro {background:transparent!important;color:white!important;}
.account-body .sidebar {background:rgba(19,25,39,.56)!important;backdrop-filter:blur(18px);border:1px solid #ffffff26;box-shadow:none!important;color:white!important;}
.account-body .sidebar a,.account-body .sidebar button,.account-body .sidebar-caption,.account-body .account-topbar {color:white!important;}
.account-body .sidebar a.active {background:#ffffff25!important;}
.account-body .page-intro h1 {color:white!important;font-size:clamp(32px,3.2vw,52px);margin-bottom:8px;}
.account-body .page-intro .section-kicker,.account-body .page-intro p {display:none;}
.account-body .topbar-actions {color:white;}
.bh-panel {color:white;margin:12px 0 20px;}
.bh-panel .bh-muted {color:#fff;font-size:15px;}
.bh-filters {display:inline-flex;max-width:100%;box-sizing:border-box;gap:4px;padding:7px 10px;margin:12px 0 24px;border:1px solid #ffffff80;border-radius:40px;background:#ffffff13;backdrop-filter:blur(12px);}
.bh-filters button {background:transparent;border:0;color:white;padding:12px clamp(12px,2vw,30px);font:600 14px Arial,sans-serif;white-space:nowrap;}
.bh-filters button[aria-pressed=true],.bh-filters button:hover {background:#ffffff35;color:white;}
.bh-cards {gap:18px;}
.bh-card,.bh-policy {background:#ffffff16;border:1px solid #ffffff85;border-radius:24px;backdrop-filter:blur(10px);box-shadow:0 5px 18px #00000012;color:white;}
.bh-card {display:grid;grid-template-columns:minmax(0,1.18fr) minmax(0,1fr);column-gap:22px;row-gap:8px;padding:20px;align-items:center;}
.bh-card-head {grid-row:1 / span 2;align-items:center;position:relative;border-right:1px solid #ffffff60;padding-right:18px;gap:20px;}
.bh-photo {width:clamp(105px,14vw,245px);height:clamp(100px,8.5vw,145px);background:#ffffff20;color:white;border-radius:16px;}
.bh-property h3 {font:600 clamp(16px,1.45vw,23px) Arial,sans-serif;color:white;margin:0 0 9px;}
.bh-property p {color:white;font-size:13px;line-height:1.5;margin:0 0 12px;}
.bh-booking-id {display:inline-block;border:1px solid #ffffff60;border-radius:22px;padding:6px 12px;color:white;}
.bh-pill {align-self:flex-start;background:#eee;color:#333;font-weight:600;}
/* Override the shared booking badge palette on My Bookings. */
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page .bh-card .bh-card-status .bh-pill[data-state=confirmed] {
    background: #dceafe !important;
    color: #194b83 !important;
}
.bh-card-status .bh-pill:is([data-state=cancelled], [data-state=canceled]) {
    background: #fbe1e4;
    color: #8b2638;
}
.bh-pill[data-state=completed] {background:#b6edc9;color:#153e29;}
.bh-pill[data-state=pending] {background:#ffdc75;color:#493100;}
.bh-card-facts {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:0;padding:0;border:0;}
.bh-card-facts small,.bh-card-facts strong {color:white;font-size:14px;}
.bh-card-facts small {opacity:.9;}
.bh-price {grid-column:1/-1;}
.bh-price strong {font-size:21px;}
.bh-card-footer {justify-content:flex-end;gap:8px;}
.bh-actions {margin:0;order:-1;}
.bh-card .bh-btn {background:transparent;border:1px solid #fff;color:white!important;}
.bh-card .bh-stay-btn {background:#191919;color:white!important;border:1px solid transparent;}
.bh-card .bh-stay-btn:disabled {opacity:.55;cursor:not-allowed;}
.bh-card .bh-stay-actions small {color:white!important;}
.bh-policy {padding:18px 24px;}
.bh-policy summary {color:white;display:flex;align-items:center;gap:12px;list-style:none;}
.bh-policy summary::-webkit-details-marker {display:none;}
.bh-policy summary::before {content:'ⓘ';font-size:23px;}
.bh-policy summary::after {content:'⌄';margin-left:auto;font-size:23px;}
.bh-policy[open] summary::after {content:'⌃';}
.bh-dialog {color:#171717;}
@media(max-width:1250px){.bh-card-head{flex-wrap:wrap;gap:12px}.bh-photo{width:120px}.bh-pill{align-self:center}.bh-property{min-width:120px}}
@media(max-width:950px){.bh-card{grid-template-columns:1fr}.bh-card-head{grid-row:auto;border-right:0;padding-right:0}.bh-card-facts{border-top:1px solid #ffffff40;padding-top:12px}.bh-filters{border-radius:24px}.bh-card-footer{justify-content:flex-start}}
@media(max-width:550px){.bh-card{padding:14px}.bh-filters button{padding:9px 12px;font-size:12px}.bh-photo{width:85px;height:85px}.bh-card-facts small,.bh-card-facts strong{font-size:12px}}


/* My Bookings: clearer page-local transparent glass surfaces. */
body.account-body .sidebar {
    background: rgba(10,15,28,.32) !important;
    backdrop-filter: blur(8px) !important;
    -webkit-backdrop-filter: blur(8px) !important;
    border: 1px solid rgba(255,255,255,.25) !important;
}
body.account-body .sidebar a.active {background:rgba(255,255,255,.14)!important;}
body.account-body .account-topbar :is(nav,.topbar-nav,.topbar-links,.topbar-tabs,.topbar-pill,.nav-pill,.topbar-actions button) {
    background:rgba(10,15,28,.16)!important;
    border-color:rgba(255,255,255,.4)!important;
    color:#fff!important;
    backdrop-filter:blur(6px);
}
body.account-body .account-topbar a,body.account-body .account-topbar button {color:#fff!important;}
body.account-body .account-topbar :is(nav,.topbar-nav,.topbar-links,.topbar-tabs,.topbar-pill,.nav-pill) a {background:transparent!important;}
body.account-body .bh-panel .bh-filters {
    background:rgba(10,15,28,.08)!important;
    backdrop-filter:blur(4px)!important;
    -webkit-backdrop-filter:blur(4px)!important;
}
body.account-body .bh-panel .bh-filters button[aria-pressed=true] {background:rgba(255,255,255,.18)!important;}
body.account-body .bh-panel .bh-card,body.account-body .bh-policy {
    background:rgba(10,15,28,.12)!important;
    border:1px solid rgba(255,255,255,.45)!important;
    backdrop-filter:blur(4px)!important;
    -webkit-backdrop-filter:blur(4px)!important;
    box-shadow:none!important;
}
body.account-body .bh-card .bh-property h3,body.account-body .bh-card .bh-property p,
body.account-body .bh-card .bh-card-facts small,body.account-body .bh-card .bh-card-facts strong {
    color:#fff!important;
    text-shadow:0 1px 4px rgba(0,0,0,.65);
}
body.account-body .bh-card .bh-btn {background:rgba(10,15,28,.10)!important;}
body.account-body .bh-card .bh-stay-btn {background:rgba(10,15,28,.40)!important;}
body.account-body .bh-card .bh-stay-btn:disabled {opacity:.55;}


/* Clear sidebar: page-local override of shared workspace theme. */
html body.account-body .account-layout aside.sidebar,
html body.account-body .account-layout .sidebar {
    background: transparent !important;
    background-image: none !important;
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
    box-shadow: none !important;
    border: 1px solid rgba(255,255,255,.45) !important;
    color: #fff !important;
}
html body.account-body .account-layout .sidebar::before,
html body.account-body .account-layout .sidebar::after {
    background: transparent !important;
    box-shadow: none !important;
    backdrop-filter: none !important;
}
html body.account-body .account-layout .sidebar :is(a,button,.sidebar-caption,summary) {
    color: #fff !important;
    text-shadow: 0 1px 4px rgba(0,0,0,.65);
}
html body.account-body .account-layout .sidebar :is(a.active,a:hover,button:hover,[aria-current="page"]) {
    background: rgba(255,255,255,.15) !important;
}

/* Minimal Glass — booking history only. */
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

#reviewHistoryModal .bh-dialog{box-sizing:border-box;padding:24px 30px;max-height:calc(100dvh - 40px);background:white!important;color:#171717!important}
#reviewHistoryModal h2{margin:0 0 10px}#reviewHistoryModal .bh-muted{color:#666!important;margin:0 0 14px}
.bh-rating-row{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:5px 0;color:#171717;font:500 14px Inter,Arial,sans-serif}
.bh-rating-heading{font-weight:700;border-top:1px solid #eee;padding-top:12px;margin:10px 0 3px}
.bh-rating-stars{display:flex;flex-direction:row-reverse;gap:5px}.bh-rating-stars label{position:relative;cursor:pointer;display:flex;padding:2px}.bh-rating-stars input{position:absolute;opacity:0;width:1px;height:1px}.bh-rating-stars svg{width:27px;height:27px;fill:none;stroke:#999;stroke-width:1.4;stroke-linejoin:round}.bh-rating-stars label:has(input:checked) svg,.bh-rating-stars label:has(input:checked)~label svg{fill:#eab308;stroke:#eab308}.bh-rating-stars label:has(input:focus-visible){outline:2px solid #171717;border-radius:4px}
#bhReviewSubmit:disabled{background:#e5e5e5!important;color:#777!important;cursor:not-allowed}
#bhReviewLoading{position:fixed;inset:0;z-index:2147483647;background:#0a0f1c;color:white;display:none;place-content:center;justify-items:center;gap:20px;font:500 16px Inter,Arial,sans-serif}#bhReviewLoading.open{display:grid}#bhReviewLoading path{stroke-dasharray:100;animation:bhReviewDraw 1.4s ease-in-out infinite alternate}@keyframes bhReviewDraw{from{stroke-dashoffset:100}to{stroke-dashoffset:0}}
@media(max-width:480px){#reviewHistoryModal .bh-dialog{padding:20px}.bh-rating-stars{gap:2px}.bh-rating-stars svg{width:23px;height:23px}}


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


#bhEditModal .bh-dialog{background:white!important;text-align:left;box-sizing:border-box;width:min(460px,95vw);color:#171717}
#bhEditModal label{display:block;font:600 14px Inter,Arial,sans-serif;margin:16px 0}
#bhEditModal input:not([type=hidden]){display:block;width:100%;box-sizing:border-box;border:1px solid #d1d1d1;border-radius:12px;padding:13px;margin-top:7px;font:400 15px Inter,Arial,sans-serif;background:white;color:#171717}
#bhEditModal button:disabled{opacity:.45}
#bhEditLoading{position:fixed;inset:0;z-index:2147483647;display:none;place-content:center;justify-items:center;gap:16px;background:rgba(243,243,243,.65);backdrop-filter:blur(8px);color:#0a0f1c;font:600 16px Inter,Arial,sans-serif}#bhEditLoading.open{display:grid}#bhEditLoading path{stroke-dasharray:100;animation:bhReviewDraw 1.4s ease-in-out infinite alternate}

.bh-modal{background:rgba(20,22,28,.20);backdrop-filter:blur(5px)}
.bh-modal .bh-dialog{background:rgba(250,250,251,.96)!important;border:1px solid #17171720;border-radius:24px;box-shadow:0 16px 48px #17171720;color:#171717!important;font-family:Inter,Arial,sans-serif;box-sizing:border-box}
.bh-modal .bh-dialog h2{font-family:Fraunces,Georgia,serif;color:#171717!important}
.bh-modal .bh-muted{color:#555!important}.bh-modal .bh-warning{background:#e9eaed;color:#333;border-color:#d1d1d1;border-radius:14px}
.bh-modal .bh-actions-modal button{border-radius:999px;background:transparent;color:#171717;border:1px solid #17171755;font-family:Inter,Arial,sans-serif}
.bh-modal .bh-actions-modal .confirm{background:#0a0f1c;color:white;border-color:#0a0f1c}
.bh-modal .bh-close{color:#171717}.bh-modal p[style*="#bb7e3a"]{color:#555!important}
#bhReviewLoading,#bhEditLoading{background:rgba(243,243,243,.65);backdrop-filter:blur(8px);color:#0a0f1c}
#bhReviewLoading svg g{stroke:#0a0f1c}
.bh-modal .bh-dialog .bh-btn{border-radius:999px;font-family:Inter,Arial,sans-serif}

:is(#checkinHistoryModal, #checkoutHistoryModal) .bh-icon {
    display: grid;
    margin: 0 auto 12px;
}
:is(#checkinHistoryModal, #checkoutHistoryModal) .bh-icon svg {
    width: 26px;
    height: 26px;
}
#checkinHistoryModal .bh-actions-modal .confirm,
#resultModal .bh-btn.bh-checkin-return {
    min-height: 44px;
}
#checkinHistoryModal .bh-actions-modal .confirm,
#checkoutHistorySubmit,
#bhReviewSubmit:enabled,
#bhEditModal .bh-actions-modal .confirm:enabled,
#cancelModal .bh-actions-modal .bh-keep-booking,
#resultModal .bh-btn:is(.bh-checkin-return, .bh-review-action, .bh-bookings-return) {
    background: #29394f !important;
    border-color: #29394f !important;
    color: #fff !important;
}
#checkinHistoryModal .bh-actions-modal .confirm:hover,
#checkoutHistorySubmit:hover,
#bhReviewSubmit:enabled:hover,
#bhEditModal .bh-actions-modal .confirm:enabled:hover,
#cancelModal .bh-actions-modal .bh-keep-booking:hover,
#resultModal .bh-btn:is(.bh-checkin-return, .bh-review-action, .bh-bookings-return):hover {
    background: #40536b !important;
    border-color: #40536b !important;
}
#cancelModal .bh-actions-modal .confirm {
    background: #fff !important;
    border-color: #29394f !important;
    color: #29394f !important;
}
#cancelModal .bh-actions-modal .confirm:hover {
    background: #edf2f7 !important;
}

.bh-card-status {
    display:flex;
    flex-direction:column;
    align-items:center;
    gap:6px;
    text-align:center;
}
.bh-card-status .bh-pill {align-self:center;}
.bh-status-reason {color:#3d4d60;font-size:12px;line-height:1.4;}
html body.account-body .bh-card :is(.bh-stay-btn,.bh-btn){width:132px;min-height:36px;box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;padding:6px 8px;font:600 12px Inter,Arial,sans-serif;border-radius:999px}
html body.account-body .bh-card .bh-stay-btn:not(:disabled),html body.account-body .bh-card .bh-btn:not(.alt){background:#0a0f1c!important;color:white!important}
html body.account-body .bh-card .bh-stay-btn.review:enabled {
    background: #0a0f1c !important;
    border-color: #0a0f1c !important;
    color: #fff !important;
}
html body.account-body .bh-card .bh-stay-btn.review:enabled:hover {
    background: #171717 !important;
    border-color: #171717 !important;
}
html body.account-body .bh-card .bh-stay-btn:disabled{background:#e1e4e8!important;color:#777!important;opacity:1}

/* Consistent booking cards and single full-width action footer. */
html body.account-body .bh-cards {grid-auto-rows:1fr;}
html body.account-body .bh-card {box-sizing:border-box;grid-template-columns:minmax(0,1.4fr) minmax(102px,.56fr) minmax(0,1.2fr);grid-template-rows:1fr auto;align-items:center;min-height:240px;gap:16px 22px;}
html body.account-body .bh-card-head {grid-row:1;min-width:0;flex-wrap:nowrap;align-items:center;border-right:0;padding-right:0;gap:14px;}
html body.account-body .bh-card .bh-photo {width:clamp(85px,11vw,166px);height:110px;flex:none;}
html body.account-body .bh-card .bh-property {min-width:0;}
html body.account-body .bh-card .bh-property h3 {overflow-wrap:anywhere;}
html body.account-body .bh-card .bh-card-facts {grid-template-columns:repeat(2,minmax(0,1fr));}
html body.account-body .bh-card .bh-card-footer {grid-column:1/-1;grid-row:2;border-top:1px solid #17171730;padding-top:14px;min-height:36px;align-self:end;display:block;}
html body.account-body .bh-card .bh-actions {display:flex;justify-content:flex-end;align-items:center;flex-wrap:wrap;gap:8px;margin:0;}
html body.account-body .bh-card .bh-actions :is(.bh-btn,.bh-stay-btn) {width:140px;max-width:100%;height:36px;min-height:36px;flex:0 0 140px;box-sizing:border-box;margin:0;padding:0 8px;white-space:nowrap;font:600 12px Inter,Arial,sans-serif;border-radius:999px;}
html body.account-body .bh-card .bh-actions .bh-btn.alt {background:transparent!important;border:1px solid #0a0f1c!important;color:#0a0f1c!important;}
@media(max-width:1100px) {
    html body.account-body .bh-card {grid-template-columns:minmax(0,1fr) minmax(110px,.42fr);grid-template-rows:auto auto auto;}
    html body.account-body .bh-card .bh-card-facts {grid-column:1/-1;}
    html body.account-body .bh-card .bh-card-footer {grid-row:3;}
}
@media(max-width:550px) {
    html body.account-body .bh-card {grid-template-columns:minmax(0,1fr);grid-template-rows:auto auto auto auto;}
    html body.account-body .bh-card .bh-card-footer {grid-row:4;}
    html body.account-body .bh-card .bh-photo {width:85px;height:85px;}
    html body.account-body .bh-card .bh-actions :is(.bh-btn,.bh-stay-btn) {flex:0 1 140px;}
    .bh-card-status {flex-direction:row;gap:10px;text-align:left;}
}

/* Viewport-centred booking dialogs, independent of dashboard layout. */
body > .bh-modal {position:fixed!important;inset:0!important;width:100%!important;height:100%!important;box-sizing:border-box!important;margin:0!important;padding:16px!important;transform:none!important;align-items:center!important;justify-content:center!important;overflow:hidden!important;z-index:2147483646!important;background:rgba(20,22,28,.25);backdrop-filter:blur(6px);}
body > .bh-modal:not(.open){display:none!important;}
body > .bh-modal.open{display:flex!important;}
body > .bh-modal > .bh-dialog{position:relative!important;inset:auto!important;transform:none!important;margin:0!important;min-height:0!important;max-height:calc(100dvh - 32px)!important;max-width:100%;overflow-y:auto!important;overscroll-behavior:contain;box-sizing:border-box!important;}
body > #reviewHistoryModal > .bh-dialog{width:min(560px,100%)!important;padding:20px 26px!important;}
#reviewHistoryModal .bh-rating-row{padding:3px 0;}
#reviewHistoryModal .bh-rating-heading{margin:6px 0 2px;padding-top:8px;}
#reviewHistoryModal .bh-rating-stars svg{width:25px;height:25px;}
#reviewHistoryModal .bh-review-comment{resize:vertical;min-height:54px;}
#reviewHistoryModal .bh-actions-modal{display:flex;flex-direction:row;gap:8px;}
#reviewHistoryModal .bh-actions-modal button{flex:1 1 0;min-width:0;height:38px;padding:0 8px;box-sizing:border-box;}
@media(max-width:480px){body > #reviewHistoryModal > .bh-dialog{padding:16px!important;}#reviewHistoryModal .bh-rating-stars svg{width:21px;height:21px;}}

</style>

<!-- ==========================================
     BOOKING HISTORY PANEL
========================================== -->

<div id="bh-background" aria-hidden="true"></div>
<script>document.body.prepend(document.getElementById("bh-background"));</script>
<?php mh_guest_booking_search_bar($search, $selectedStatus, 'Search bookings', 'Booking or stay date', $bookings); ?>
<div class="bh-panel">

    <div class="bh-filters" role="group" aria-label="Filter bookings">
    <?php foreach ($bookingStatuses as $key => $label): ?>
        <button type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === $selectedStatus ? 'true' : 'false' ?>"><?= $label ?></button>
    <?php endforeach; ?>
    </div>
    <div class="bh-cards">
            <?php $visibleBookings = 0; ?>
            <?php foreach ($bookings as $b): ?>

                <?php
                if (!mh_guest_booking_date_matches($search, $b)) continue;
                $id = (int)$b['booking_id'];
                $apartment = stay_is_apartment($b);

                $status = strtolower(
                    trim((string)($b['booking_status'] ?? ''))
                );

                $stay = in_array($status, ['confirmed', 'completed'], true) && stay_ready()
                    ? stay_booking($id, (int)$u['user_id'], 'customer') : null;
                $booking = $stay ?? $b;
                [$displayStatus, $statusLabel, $statusReason] = mh_guest_booking_card_progress($booking, $apartment);
                // Check all attempts so a failed retry does not explain a paid or refunded booking.
                $payment = null;
                $failedPayment = false;
                $refundedPayment = false;
                foreach ($payments as $attempt) {
                    if ((int)$attempt['booking_id'] !== $id) continue;
                    [$paymentLabel] = mh_payment_display((string)($attempt['payment_status'] ?? ''));
                    if ($paymentLabel === 'Completed') {
                        $payment = $attempt;
                        break;
                    }
                    $failedPayment = $failedPayment || $paymentLabel === 'Failed';
                    $refundedPayment = $refundedPayment || $paymentLabel === 'Refunded';
                }
                if ($status === 'expired') {
                    [$displayStatus, $statusLabel] = ['cancelled', 'Cancelled'];
                } elseif ($displayStatus === 'cancelled') {
                    $statusReason = $failedPayment && !$payment && !$refundedPayment
                        ? 'Payment was unsuccessful or the 15-minute payment window ended.'
                        : 'This booking was cancelled.';
                }
                if (!mh_guest_booking_keyword_matches($search, $b, $statusReason)) continue;
                $showCard = $selectedStatus === 'all' || $displayStatus === $selectedStatus;
                if ($showCard) $visibleBookings++;
                $departed = $displayStatus === 'completed';
                $checked = !empty($booking['customer_checked_in_at']) || !empty($booking['actual_checkin_at'])
                    || !empty($booking['owner_checked_in_at']);
                $canEdit = $status === 'confirmed' && !$departed
                    && !empty($b['check_in']) && strtotime($b['check_in']) >= strtotime('today +7 days');
                $canCancel = $canEdit;
                $scheduledIn = stay_schedule($booking, 'checkin');
                $scheduledOut = stay_schedule($booking, 'checkout');

                $propertyName =
                    $b['accommodation_name'] ?? 'this accommodation';

                // Safe JavaScript string literal.
                $propertyJson = json_encode(
                    $propertyName,
                    JSON_HEX_APOS |
                    JSON_HEX_QUOT |
                    JSON_HEX_TAG |
                    JSON_HEX_AMP
                );

                $canOut = $stay && stay_can_customer_checkout($stay);
                ?>

                <?php
                $cover = '';
                try {
                    $propertyId = (int)($b['accommodation_id'] ?? 0);
                    if ($propertyId) {
                        $img = $conn->prepare('SELECT image_path FROM accommodation_images WHERE accommodation_id=? ORDER BY is_cover DESC, image_id ASC LIMIT 1');
                        $img->bind_param('i', $propertyId); $img->execute();
                        $path = ltrim((string)($img->get_result()->fetch_assoc()['image_path'] ?? ''), '/'); $img->close();
                        if (preg_match('~^uploads/[a-zA-Z0-9_./ -]+$~D', $path) && !in_array('..', explode('/', $path), true) && is_file(__DIR__.'/../'.$path)) $cover = '../'.$path;
                    }
                } catch (Throwable $e) { /* Missing image must not block bookings. */ }
                ?>
                <article class="bh-card" data-status="<?= esc($displayStatus) ?>" <?= $showCard ? '' : 'hidden' ?>>
                  <div class="bh-card-head">
                    <div class="bh-photo">
                    <?php if ($cover): ?><img src="<?= esc($cover) ?>" alt="<?= esc($propertyName) ?>" loading="lazy"><?php else: ?><span>No photo available</span><?php endif; ?>
                    </div>
                    <div class="bh-property">
                      <h3><?= esc($propertyName) ?></h3>
                      <p><?= esc($b['address'] ?? $b['district'] ?? '') ?></p>
                      <small class="bh-booking-id">Booking #<?= $id ?></small>
                    </div>
                  </div>
                  <div class="bh-card-status">
                    <?php if ($displayStatus !== 'expired'): ?>
                        <span class="bh-pill" data-state="<?= esc($displayStatus) ?>"><?= esc($statusLabel) ?></span>
                    <?php endif; ?>
                    <?php if ($statusReason !== ''): ?>
                        <small class="bh-status-reason"><?= esc($statusReason) ?></small>
                    <?php endif; ?>
                  </div>
                  <div class="bh-card-facts">
                    <div><small><?= $apartment ? 'Move-in' : 'Check-in' ?></small><strong><?= mh_date($b['check_in'] ?? null) ?></strong><?php if ($scheduledIn): ?><small><?= esc($scheduledIn->format('g:i A')) ?></small><?php endif; ?></div>
                    <div><small><?= $apartment ? 'Move-out' : 'Check-out' ?></small><strong><?= mh_date($b['check_out'] ?? null) ?></strong><?php if ($scheduledOut): ?><small><?= esc($scheduledOut->format('g:i A')) ?></small><?php endif; ?></div>
                    <div><small>Booking value</small><strong>RM <?= number_format((float)$b['total_price'],2) ?></strong></div>
                    <div><small>Total paid</small><strong><?= $payment ? 'RM '.number_format(mh_amt($payment),2) : 'Not paid' ?></strong></div>
                  </div>
                  <div class="bh-card-footer">
<div class="bh-actions">
<?php

$canIn = $stay && !$checked && !$departed && $status === 'confirmed' && $scheduledIn
    && date('Y-m-d') === $scheduledIn->format('Y-m-d') && time() >= $scheduledIn->getTimestamp();
$deposit = (float)($stay['security_deposit'] ?? 0);
$policy = $canOut ? stay_checkout_policy($stay,date('Y-m-d H:i:s')) : ['penalty'=>0,'forfeited'=>false];
?>
<?php if ($stay && stay_review_deleted($id)): ?>
<button class="bh-stay-btn" disabled>No Review</button>
<?php elseif ($stay && !empty($stay['review_id'])): ?>
<button class="bh-stay-btn" disabled>Reviewed ✓</button>
<?php elseif ($stay && stay_can_review($stay)): ?>
<button type="button" class="bh-stay-btn review" data-booking-id="<?= $id ?>" data-property-name="<?= esc($propertyName) ?>" onclick="showReview(this)">Write a Review</button>
<?php elseif ($status === 'confirmed' && !$departed): ?>
<button type="button" class="bh-stay-btn" <?= $canIn ? '' : 'disabled' ?> data-booking-id="<?= $id ?>" data-property-name="<?= esc($propertyName) ?>" data-apartment="<?= $apartment ? 1 : 0 ?>" onclick="showCheckin(this)"><?= $checked ? ($apartment?'Moved In ✓':'Checked In ✓') : ($apartment?'Move In':'Check In') ?></button>
<button type="button" class="bh-stay-btn" <?= $canOut ? '' : 'disabled' ?> data-booking-id="<?= $id ?>" data-property-name="<?= esc($propertyName) ?>" data-deposit="<?= number_format($deposit,2,'.','') ?>" data-penalty="<?= number_format(min($deposit,(float)$policy['penalty']),2,'.','') ?>" data-forfeited="<?= $policy['forfeited'] ? '1' : '0' ?>" data-apartment="<?= $apartment ? 1 : 0 ?>" onclick="showCheckout(this)"> <?= $apartment ? 'Move Out' : 'Check Out' ?></button>
<?php endif; ?>
<!-- ==========================================
     EDIT BOOKING
     Only show when editing is allowed
========================================== -->

<?php if ($canEdit): ?>

    <button type="button" class="bh-btn alt" data-booking-id="<?= $id ?>" onclick="bhEdit(this)">Update Booking</button>

<?php endif; ?>


<!-- ==========================================
     CANCEL BOOKING
     Only show when cancellation is allowed
========================================== -->

<?php if ($canCancel): ?>

    <button
        type="button"
        class="bh-btn alt"
        data-booking-id="<?= $id ?>"
        data-property-name="<?= esc($propertyName) ?>"
        onclick="showCancel(this)"
    >
        Cancel Booking
    </button>

<?php endif; ?>


                        <a class="bh-btn" href="../booking/view_booking.php?booking_id=<?= $id ?>">
                            View Details
                        </a>

                        
                    </div>
                  </div>
                </article>
            <?php endforeach; ?>
            <p id="bh-empty" class="bh-muted" role="status" <?= $visibleBookings ? 'hidden' : '' ?>>
                <?= $search['date_invalid'] ? 'Enter a valid booking or stay date.' : 'No bookings match these filters.' ?>
            </p>
    </div>
</div>

<!-- ==========================================
     BOOKING POLICY
========================================== -->

<details class="bh-panel bh-policy">

    <summary class="bh-title">
        Booking Modification &amp; Cancellation Policy
    </summary>

    <p class="bh-muted">
        Confirmed bookings can be cancelled at least
        7 calendar days before check-in.

        Booking contact information can also be updated at least 7 calendar days before check-in.

        Completed and cancelled bookings cannot be modified.

        Cancelled and expired bookings can be removed from your booking history.

        Cancelling a booking does not automatically issue a refund.
    </p>

</details>

<!-- CUSTOMER CHECK-IN CONFIRMATION POPUP -->
<div class="bh-modal" id="checkinHistoryModal" role="dialog" aria-modal="true" aria-labelledby="checkinHistoryTitle">
  <div class="bh-dialog" style="text-align:left;max-width:460px">
    <button type="button" class="bh-close" onclick="closeCheckin()" aria-label="Close">&times;</button>
    <div class="bh-icon ok" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
        <path d="m5 12 4 4 10-10"/>
      </svg>
    </div>
    <h2 id="checkinHistoryTitle">Confirm Your Check-In</h2>
    <p class="bh-muted">Booking #<strong id="checkinBookingNumber"></strong> · <strong id="checkinPropertyName"></strong></p>
    <div class="bh-warning">Please confirm that you have arrived at the accommodation and are ready to check in. You can only confirm once.</div>
    <form method="post" action="history.php">
      <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
      <input type="hidden" name="action" value="confirm_customer_checkin">
      <input type="hidden" name="booking_id" id="checkinHistoryId">
      <div class="bh-actions-modal">
        <button type="button" onclick="closeCheckin()">Cancel</button>
        <button type="submit" class="confirm">Confirm Check In</button>
      </div>
    </form>
  </div>
</div>

<!-- CHECKOUT CONFIRMATION POPUP -->
<div class="bh-modal" id="checkoutHistoryModal" role="dialog" aria-modal="true" aria-labelledby="checkoutHistoryTitle">
    <div class="bh-dialog" style="text-align:left;max-width:460px">
        <button type="button" class="bh-close" onclick="closeCheckout()" aria-label="Close">&times;</button>
        <div class="bh-icon ok" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="m5 12 4 4 10-10"/>
            </svg>
        </div>
        <h2 id="checkoutHistoryTitle">Confirm Your Checkout</h2>
        <p class="bh-muted">Booking #<strong id="checkoutBookingNumber"></strong> · <strong id="checkoutPropertyName"></strong></p>
        <p class="bh-muted">Please confirm that you have left the accommodation, collected your belongings, and returned any keys.</p>
        <div class="bh-warning" id="checkoutPenaltyWarning" style="display:none;background:#fff0eb;color:#923c27;border-color:#f0c3b3"></div>
        <div style="background:#faf7f3;border-radius:10px;padding:16px;margin:18px 0;color:#102747;font-size:13px">
            <div class="bh-checkout-row"><span>Security deposit</span><strong id="checkoutDeposit"></strong></div>
            <div class="bh-checkout-row"><span>Late checkout deduction</span><strong id="checkoutPenalty"></strong></div>
            <hr style="border:0;border-top:1px solid #e7ded5;margin:12px 0">
            <div class="bh-checkout-row"><strong>Estimated refund</strong><strong id="checkoutRefund"></strong></div>
        </div>
        <p class="bh-muted">Eligible refunds are returned to the original payment account within 14 days after checkout.</p>
        <form method="post" action="history.php" id="checkoutHistoryForm">
            <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
            <input type="hidden" name="action" value="confirm_checkout">
            <input type="hidden" name="booking_id" id="checkoutHistoryId">
            <div class="bh-actions-modal">
                <button type="button" onclick="closeCheckout()">No</button>
                <button type="submit" class="confirm" id="checkoutHistorySubmit">Yes</button>
            </div>
        </form>
    </div>
</div>

<!-- REVIEW POPUP -->
<div class="bh-modal" id="reviewHistoryModal" role="dialog" aria-modal="true" aria-labelledby="reviewHistoryTitle">
  <div class="bh-dialog" style="max-width:560px;width:min(560px,95vw);text-align:left">
    <button type="button" class="bh-close" onclick="closeReview()" aria-label="Close">&times;</button>
    <h2 id="reviewHistoryTitle">How was your stay?</h2>
    <p class="bh-muted">Share your experience at <strong id="reviewPropertyName"></strong>.</p>
    <form method="post" action="history.php" id="bhReviewForm">
      <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
      <input type="hidden" name="action" value="review">
      <input type="hidden" name="booking_id" id="reviewHistoryId">
      <?php foreach (['rating'=>'Overall rating','cleanliness'=>'Cleanliness','facilities'=>'Facilities','location'=>'Location','service'=>'Service','comfort'=>'Comfort'] as $field=>$label): ?>
        <?php if ($field === 'cleanliness'): ?><p class="bh-rating-heading">Rate each category</p><?php endif; ?>
        <div class="bh-rating-row" role="group" aria-label="<?= esc($label) ?>">
          <span><?= esc($label) ?></span><div class="bh-rating-stars">
          <?php for ($star=5;$star>=1;$star--): ?>
            <label title="<?= $star ?> stars"><input type="radio" name="<?= esc($field) ?>" value="<?= $star ?>" aria-label="<?= $star ?> stars" required><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 15.1 8.3 22 9.3 17 14.2 18.2 21.1 12 17.8 5.8 21.1 7 14.2 2 9.3 8.9 8.3Z"/></svg></label>
          <?php endfor; ?></div>
        </div>
      <?php endforeach; ?>
      <label style="font-weight:700;color:#102747">Your review (optional)
        <textarea class="bh-review-comment" name="comment" rows="3" maxlength="2000" placeholder="Tell us about your experience (optional)..."></textarea>
      </label>
      <div class="bh-actions-modal" style="margin-top:16px">
        <button type="button" onclick="closeReview()">Maybe Later</button>
        <button type="submit" class="confirm" id="bhReviewSubmit" disabled>Submit Review</button>
      </div>
    </form>
  </div>
</div>

<!-- ==========================================
     CANCEL BOOKING POPUP
========================================== -->

<div
    class="bh-modal"
    id="cancelModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cancelTitle"
>

    <div class="bh-dialog">

        <button
            class="bh-close"
            type="button"
            onclick="closeCancel()"
            aria-label="Close"
        >
            ×
        </button>

        <div class="bh-icon">!</div>

        <p style="color:#bb7e3a;font-size:10px;letter-spacing:2px;font-weight:bold">
            MYHOME · BOOKING MANAGEMENT
        </p>

        <h2 id="cancelTitle">
            Cancel your booking?
        </h2>

        <p class="bh-muted">
            Are you sure you want to cancel your reservation at
            <strong id="cancelName"></strong>?
        </p>

        <div class="bh-warning">
            <strong>Please note</strong>

            <p>
                Once cancelled, this booking cannot be restored
                automatically.

                Any refund is subject to the applicable
                cancellation policy.
            </p>
        </div>

        <form
            method="post"
            action="../booking/cancel_booking.php"
        >

            <input
                type="hidden"
                name="booking_id"
                id="cancelId"
            >

            <input
                type="hidden"
                name="csrf"
                value="<?= esc(token()) ?>"
            >

            <div class="bh-actions-modal">

                <button
                    type="button"
                    class="bh-keep-booking"
                    onclick="closeCancel()"
                >
                    Keep Booking
                </button>

                <button
                    type="submit"
                    class="confirm"
                >
                    Yes, Cancel Booking
                </button>

            </div>

        </form>

    </div>

</div>

<!-- ==========================================
     SUCCESS / RESULT POPUP
========================================== -->

<?php if ($notice): ?>

<div
    class="bh-modal open"
    id="resultModal"
    role="alertdialog"
    aria-modal="true"
>

    <div class="bh-dialog">

        <div class="bh-icon <?= ($cancelSuccess || $checkoutSuccess || $reviewSuccess || $checkinSuccess || $updateSuccess) ? 'ok' : '' ?>">
            <?= ($cancelSuccess || $checkoutSuccess || $reviewSuccess || $checkinSuccess || $updateSuccess) ? '✓' : '!' ?>
        </div>

        <p style="color:#bb7e3a;font-size:10px;letter-spacing:2px;font-weight:bold">
            MYHOME · BOOKING MANAGEMENT
        </p>

        <h2>
            <?php if ($cancelSuccess): ?>
                Booking Cancelled Successfully!
            <?php elseif ($checkinSuccess): ?>
                <?= !empty($_SESSION['booking_move_success']) ? 'Move-In Successful!' : 'Check-In Successful!' ?>
            <?php elseif ($updateSuccess): ?>
                Booking Updated Successfully!
            <?php elseif ($reviewSuccess): ?>
                Review Submitted Successfully!
            <?php elseif ($checkoutSuccess): ?>
                <?= !empty($_SESSION['booking_move_success']) ? 'Move-Out Successful!' : 'Checkout Successful!' ?>
            <?php else: ?>
                Booking Update
            <?php endif; ?>
        </h2>

        <p class="bh-muted">
            <?= esc($notice) ?>
        </p>

        <?php if ($checkoutSuccess && $checkoutSuccessId > 0): ?>
          <p class="bh-muted">How was your stay? Share your experience with other travellers.</p>
          <button type="button" class="bh-btn bh-review-action" style="width:100%;margin-bottom:8px"
            onclick="openReviewAfterCheckout(<?= $checkoutSuccessId ?>)">Write a Review</button>
        <?php endif; ?>
        <button type="button" class="bh-btn alt<?= $checkinSuccess ? ' bh-checkin-return' : ($reviewSuccess ? ' bh-review-action' : (($updateSuccess || $cancelSuccess) ? ' bh-bookings-return' : '')) ?>" style="width:100%"
            onclick="document.getElementById('resultModal').remove();document.body.style.overflow=''">
            <?= $checkoutSuccess ? 'Maybe Later' : 'Back to My Bookings' ?>
        </button>

    </div>

</div>

<?php endif; ?>

<!-- ==========================================
     JAVASCRIPT
========================================== -->

<script>
const bookingFilters = document.querySelectorAll('.bh-filters button');
const bookingSearchForm = document.querySelector('.guest-booking-search');
bookingFilters.forEach(button => button.addEventListener('click', () => {
    bookingFilters.forEach(tab => tab.setAttribute('aria-pressed', String(tab === button)));
    const status = button.dataset.filter;
    bookingSearchForm.elements.namedItem('status').value = status;
    const clear = bookingSearchForm.querySelector('.owner-search-clear');
    if (clear) clear.href = '?status=' + encodeURIComponent(status);

    let visible = 0;
    document.querySelectorAll('.bh-card').forEach(card => {
        card.hidden = status !== 'all' && card.dataset.status !== status;
        if (!card.hidden) visible++;
    });
    document.getElementById('bh-empty').hidden = visible > 0;
}));

/* ==========================================
   CANCEL BOOKING
========================================== */

function showCancel(button) {
    const id = button.dataset.bookingId;
    const name = button.dataset.propertyName;

    document.getElementById('cancelId').value = id;
    document.getElementById('cancelName').textContent = name;

    document.getElementById('cancelModal').classList.add('open');

    document.body.style.overflow = 'hidden';
}

function closeCancel() {
    document.getElementById('cancelModal').classList.remove('open');

    document.body.style.overflow = '';
}

/* REVIEW POPUP */
function showReview(button) {
    document.getElementById('bhReviewForm').reset();
    bhReviewValidate();
    document.getElementById('reviewHistoryId').value = button.dataset.bookingId;
    document.getElementById('reviewPropertyName').textContent = button.dataset.propertyName;
    document.getElementById('reviewHistoryModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeReview() {
    document.getElementById('reviewHistoryModal').classList.remove('open');
    document.body.style.overflow = '';
}
function openReviewAfterCheckout(id) {
    const button = [...document.querySelectorAll('.bh-stay-btn.review')]
        .find(item => Number(item.dataset.bookingId) === Number(id));
    if (!button) {
        alert('Your checkout was saved. Refresh My Bookings to write your review.');
        return;
    }
    const result = document.getElementById('resultModal');
    if (result) result.remove();
    showReview(button);
}

/* CUSTOMER CHECK-IN POPUP */
function showCheckin(button) {
    const move = button.dataset.apartment === '1';
    const modal = document.getElementById('checkinHistoryModal');
    modal.dataset.apartment = move ? '1' : '0';
    document.getElementById('checkinHistoryTitle').textContent = move ? 'Confirm Your Move-In' : 'Confirm Your Check-In';
    modal.querySelector('.bh-warning').textContent = 'Please confirm that you have arrived at the accommodation and are ready to '+(move?'move in':'check in')+'. You can only confirm once.';
    modal.querySelector('button[type=submit]').textContent = move ? 'Confirm Move In' : 'Confirm Check In';
    document.getElementById('checkinHistoryId').value = button.dataset.bookingId;
    document.getElementById('checkinBookingNumber').textContent = button.dataset.bookingId;
    document.getElementById('checkinPropertyName').textContent = button.dataset.propertyName;
    document.getElementById('checkinHistoryModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeCheckin() {
    document.getElementById('checkinHistoryModal').classList.remove('open');
    document.body.style.overflow = '';
}

/* CHECKOUT POPUP */

function showCheckout(button) {
    const modal = document.getElementById('checkoutHistoryModal');

    if (!modal) {
        alert('Checkout popup not found.');
        return;
    }

    const move = button.dataset.apartment === '1';
    modal.dataset.apartment = move ? '1' : '0';
    document.getElementById('checkoutHistoryTitle').textContent = move ? 'Confirm Your Move-Out' : 'Confirm Your Checkout';
    modal.querySelector('#checkoutPenalty').previousElementSibling.textContent = move ? 'Late move-out deduction' : 'Late checkout deduction';
    modal.querySelector('p.bh-muted:last-of-type').textContent = 'Eligible refunds are returned to the original payment account within 14 days after '+(move?'move-out':'checkout')+'.';
    const deposit = Number(button.dataset.deposit || 0);
    const penalty = Number(button.dataset.penalty || 0);
    const refund = Math.max(0, deposit - penalty);
    const forfeited = button.dataset.forfeited === '1';

    const money = value => 'RM ' + value.toFixed(2);

    document.getElementById('checkoutHistoryId').value =
        button.dataset.bookingId;

    document.getElementById('checkoutBookingNumber').textContent =
        button.dataset.bookingId;

    document.getElementById('checkoutPropertyName').textContent =
        button.dataset.propertyName;

    document.getElementById('checkoutDeposit').textContent =
        money(deposit);

    document.getElementById('checkoutPenalty').textContent =
        '- ' + money(penalty);

    document.getElementById('checkoutRefund').textContent =
        money(refund);

    const warning = document.getElementById('checkoutPenaltyWarning');

    if (forfeited) {
        warning.style.display = 'block';
        warning.textContent =
            'The final checkout deadline of 2:00 PM has passed. Your entire security deposit will be forfeited.';
    } else if (penalty > 0) {
        warning.style.display = 'block';
        warning.textContent =
            'Late checkout penalty applies: ' + money(penalty) +
            '. RM100 is charged per started hour after 12:30 PM.';
    } else {
        warning.style.display = 'none';
        warning.textContent = '';
    }

    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeCheckout() {
    const modal = document.getElementById('checkoutHistoryModal');

    if (modal) {
        modal.classList.remove('open');
    }

    document.body.style.overflow = '';
}
/* ==========================================
   CLOSE POPUPS
========================================== */


document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeCancel();
        closeCheckout();
        closeCheckin();
        closeReview();
    }
});

document.getElementById('cancelModal').addEventListener(
    'click',
    function(event) {
        if (event.target === this) {
            closeCancel();
        }
    }
);

</script>

<div id="bhReviewLoading" role="status" aria-live="polite"><svg width="110" height="110" viewBox="0 0 120 120" aria-hidden="true"><g fill="none" stroke="white" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"><path pathLength="100" d="M16 106 L16 24 L43 51 L77 17 L104 44"/><path pathLength="100" d="M104 24 L104 106"/><circle cx="60" cy="100" r="8" fill="#EC6940" stroke="none"/></g></svg><span>Submitting your review...</span></div>
<script>
const bhReviewForm=document.getElementById('bhReviewForm');
const bhReviewSubmit=document.getElementById('bhReviewSubmit');
function bhReviewValidate(){bhReviewSubmit.disabled=!(bhReviewForm.checkValidity());}
bhReviewForm.addEventListener('input',bhReviewValidate);bhReviewForm.addEventListener('change',bhReviewValidate);
let bhReviewSubmitting=false;
bhReviewForm.addEventListener('submit',function(e){
    e.preventDefault();
    if(bhReviewSubmitting || !bhReviewForm.reportValidity()) return;
    bhReviewSubmitting=true;
    document.getElementById('reviewHistoryModal').classList.remove('open');
    bhReviewSubmit.disabled=true;
    const loader=document.getElementById('bhReviewLoading');
    document.body.appendChild(loader);
    loader.classList.add('open');
    requestAnimationFrame(()=>requestAnimationFrame(()=>setTimeout(()=>HTMLFormElement.prototype.submit.call(bhReviewForm),1500)));
},true);
window.addEventListener('pageshow',()=>{bhReviewSubmitting=false;document.getElementById('bhReviewLoading').classList.remove('open');bhReviewValidate();});
</script>

<div class="bh-modal" id="bhEditModal" role="dialog" aria-modal="true" aria-labelledby="bhEditTitle">
<div class="bh-dialog"><button type="button" class="bh-close" onclick="bhEditClose()" aria-label="Close">×</button><h2 id="bhEditTitle">Edit Booking</h2><p class="bh-muted" id="bhEditProperty"></p><p class="bh-muted">Update your personal information only.</p>
<form id="bhEditForm" method="post" action="../booking/update_booking.php">
<input type="hidden" name="csrf" value="<?= esc(token()) ?>"><input type="hidden" name="booking_id" id="bhEditId">
<label>Full name<input name="full_name" required maxlength="150" autocomplete="name"></label>
<label>Email address<input name="email" type="email" required maxlength="254" autocomplete="email"></label>
<label>Phone number<input name="phone_number" type="tel" required maxlength="32" autocomplete="tel"></label>
<p id="bhEditError" role="alert" style="color:#a43b42"></p><div class="bh-actions-modal"><button type="button" onclick="bhEditClose()">Cancel</button><button type="submit" class="confirm" disabled>Update Information</button></div></form></div></div>
<div id="bhEditLoading" role="status"><svg width="110" height="110" viewBox="0 0 120 120" aria-hidden="true"><g fill="none" stroke="#0a0f1c" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"><path pathLength="100" d="M16 106 L16 24 L43 51 L77 17 L104 44"/><path pathLength="100" d="M104 24 L104 106"/><circle cx="60" cy="100" r="8" fill="#EC6940" stroke="none"/></g></svg>Updating your booking...</div>
<script>
const bhEF=document.getElementById('bhEditForm'),bhEM=document.getElementById('bhEditModal'),bhEL=document.getElementById('bhEditLoading'),bhEB=bhEF.querySelector('[type=submit]');let bhEditSeq=0,bhEditBusy=false;
async function bhEdit(button){const seq=++bhEditSeq;bhEF.reset();bhEB.disabled=true;document.getElementById('bhEditError').textContent='';document.getElementById('bhEditProperty').textContent='Loading booking details...';bhEM.classList.add('open');document.body.style.overflow='hidden';try{const r=await fetch('../booking/update_booking.php?booking_id='+encodeURIComponent(button.dataset.bookingId),{cache:'no-store'});const d=await r.json();if(seq!==bhEditSeq)return;if(!r.ok||!d.ok)throw Error(d.message||'Unable to load booking.');for(const k of ['full_name','email','phone_number'])bhEF.elements[k].value=d[k]||'';bhEF.elements.booking_id.value=button.dataset.bookingId;document.getElementById('bhEditProperty').textContent=d.accommodation_name+' · Booking #'+button.dataset.bookingId;bhEB.disabled=false;bhEF.elements.full_name.focus();}catch(e){if(seq===bhEditSeq)document.getElementById('bhEditError').textContent=e.message;}}
function bhEditClose(){if(bhEditBusy)return;++bhEditSeq;bhEM.classList.remove('open');document.body.style.overflow='';}
bhEF.addEventListener('submit',e=>{e.preventDefault();if(bhEditBusy||bhEB.disabled||!bhEF.reportValidity())return;bhEditBusy=true;bhEB.disabled=true;bhEM.classList.remove('open');document.body.appendChild(bhEL);bhEL.classList.add('open');requestAnimationFrame(()=>requestAnimationFrame(()=>setTimeout(()=>HTMLFormElement.prototype.submit.call(bhEF),1500)));});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&bhEM.classList.contains('open'))bhEditClose();});
window.addEventListener('pageshow',()=>{bhEditBusy=false;bhEL.classList.remove('open');});
</script>

<script>
(()=>{const loader=document.getElementById('bhEditLoading');const label=loader.lastChild;let busy=false;
for(const [id,message] of Object.entries({cancelModal:'Cancelling your booking...',checkinHistoryModal:'Checking you in...',checkoutHistoryModal:'Checking you out...'})){
 const modal=document.getElementById(id),form=modal.querySelector('form');
 form.addEventListener('submit',e=>{e.preventDefault();if(busy||!form.reportValidity())return;busy=true;modal.classList.remove('open');label.textContent=modal.dataset.apartment==='1' ? (id==='checkinHistoryModal'?'Moving you in...':'Processing your move-out...') : message;document.body.appendChild(loader);loader.classList.add('open');requestAnimationFrame(()=>requestAnimationFrame(()=>setTimeout(()=>HTMLFormElement.prototype.submit.call(form),1500)));},true);
}window.addEventListener('pageshow',()=>{busy=false;label.textContent='Updating your booking...';loader.classList.remove('open');});})();
</script>
<script>
// Escape dashboard containing blocks and stacking contexts without changing forms.
document.querySelectorAll('.bh-modal, #bhReviewLoading, #bhEditLoading').forEach(el => document.body.appendChild(el));
if (document.querySelector('.bh-modal.open')) document.body.style.overflow = 'hidden';
</script>
<?php unset($_SESSION['booking_move_success']); end_page(); ?>
