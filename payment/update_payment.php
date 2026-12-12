
<?php
/**
 * MyHome - View Payment
 * Payment Management CRUD: READ
 *
 * Displays payment details for the logged-in customer.
 * Paid payments show a Request Refund button.
 */

require_once __DIR__ . '/../includes/auth.php';

$customer = user('customer');
$customerId = (int)$customer['user_id'];

$paymentId = filter_input(
    INPUT_GET,
    'payment_id',
    FILTER_VALIDATE_INT
);

if (!$paymentId || $paymentId <= 0) {
    http_response_code(400);
    exit('Invalid payment ID.');
}

/* ==========================================
   HELPER FUNCTIONS
========================================== */

function vp_escape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function vp_money($amount)
{
    return 'RM ' . number_format(
        (float)$amount,
        2
    );
}

function vp_date($value)
{
    if (empty($value)) {
        return 'Not available';
    }

    $timestamp = strtotime((string)$value);

    return $timestamp
        ? date('d M Y, h:i A', $timestamp)
        : 'Not available';
}

/* ==========================================
   RETRIEVE PAYMENT
========================================== */

try {

    $sql = "
        SELECT
            p.*,
            b.booking_id,
            b.booking_status,
            b.check_in,
            b.check_out,
            b.number_of_guests,
            b.total_price,
            a.accommodation_name,
            a.accommodation_type,
            a.address,
            a.district

        FROM payments p

        INNER JOIN bookings b
            ON b.booking_id = p.booking_id

        LEFT JOIN accommodations a
            ON a.accommodation_id = b.accommodation_id

        WHERE p.payment_id = ?
          AND b.customer_id = ?

        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        'ii',
        $paymentId,
        $customerId
    );

    $stmt->execute();

    $payment = $stmt->get_result()->fetch_assoc();

    $stmt->close();

} catch (Throwable $e) {

    error_log(
        'View payment error: ' . $e->getMessage()
    );

    http_response_code(500);
    exit('Unable to load payment details.');
}

if (!$payment) {
    http_response_code(404);
    exit('Payment not found.');
}

/* ==========================================
   PAYMENT INFORMATION
========================================== */

$status = strtolower(
    trim((string)($payment['payment_status'] ?? ''))
);

$isPaid = in_array(
    $status,
    ['paid', 'successful', 'success'],
    true
);

$amount = $payment['payment_amount']
    ?? $payment['amount']
    ?? 0;

$method = $payment['payment_method']
    ?? 'Not available';

$bookingId = (int)$payment['booking_id'];

$propertyName = $payment['accommodation_name']
    ?? 'Accommodation';

$propertyAddress = trim(
    ($payment['address'] ?? '') . ', ' .
    ($payment['district'] ?? ''),
    ', '
);

$checkIn = $payment['check_in'] ?? null;
$checkOut = $payment['check_out'] ?? null;

$nights = null;

if ($checkIn && $checkOut) {
    $start = strtotime($checkIn);
    $end = strtotime($checkOut);

    if ($start && $end && $end > $start) {
        $nights = (int)(
            ($end - $start) / 86400
        );
    }
}

$paymentDate = $payment['created_at']
    ?? $payment['payment_date']
    ?? null;

$statusClass = $isPaid
    ? 'paid'
    : (
        $status === 'pending'
        ? 'pending'
        : 'other'
    );

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>View Payment | MyHome</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f8f6f3;
    color: #192947;
}

.page {
    max-width: 900px;
    margin: 45px auto;
    padding: 0 20px;
}

.back-link {
    display: inline-block;
    margin-bottom: 25px;
    color: #65738b;
    text-decoration: none;
    font-size: 14px;
}

.back-link:hover {
    color: #192947;
}

.page-label {
    font-size: 12px;
    color: #e66b4e;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
}

h1 {
    margin: 10px 0 8px;
    font-size: 32px;
}

.subtitle {
    color: #78849a;
    font-size: 14px;
    margin-bottom: 28px;
}

.card {
    background: white;
    border: 1px solid #e6e9ef;
    border-radius: 18px;
    padding: 30px;
    margin-bottom: 20px;
}

.card-title {
    font-size: 19px;
    font-weight: 700;
    margin-bottom: 25px;
}

.payment-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}

.payment-amount {
    font-size: 30px;
    font-weight: 800;
    margin: 10px 0;
}

.status {
    display: inline-block;
    padding: 8px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.status.paid {
    background: #e3f5e9;
    color: #22804a;
}

.status.pending {
    background: #fff2d9;
    color: #a36b10;
}

.status.other {
    background: #fce8e8;
    color: #b34848;
}

.details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
}

.detail-label {
    color: #8b95a5;
    font-size: 13px;
    margin-bottom: 8px;
}

.detail-value {
    font-size: 15px;
    font-weight: 600;
    line-height: 1.5;
}

.divider {
    height: 1px;
    background: #edf0f4;
    margin: 25px 0;
}

.actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 25px;
}

.btn {
    display: inline-block;
    padding: 13px 22px;
    border-radius: 10px;
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    border: none;
    cursor: pointer;
}

.btn-primary {
    background: #e76c50;
    color: white;
}

.btn-primary:hover {
    background: #d65d42;
}

.btn-secondary {
    background: #f0f2f6;
    color: #192947;
}

.btn-secondary:hover {
    background: #e3e7ed;
}

.note {
    background: #fff8ed;
    color: #906a2c;
    padding: 15px;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.6;
    margin-top: 20px;
}

.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 25, 45, 0.55);
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 1000;
}

.modal.open {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 18px;
    padding: 30px;
    width: 100%;
    max-width: 430px;
    text-align: center;
    box-shadow: 0 20px 60px rgba(0,0,0,.15);
}

.modal-content h2 {
    margin-top: 0;
}

.modal-content p {
    color: #78849a;
    line-height: 1.6;
}

@media (max-width: 600px) {
    .details {
        grid-template-columns: 1fr;
    }

    .page {
        margin: 25px auto;
    }

    h1 {
        font-size: 26px;
    }

    .card {
        padding: 22px;
    }
}
</style>
<link rel="stylesheet" href="../css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="../css/module-three-layer.css?v=1">
<link rel="stylesheet" href="../css/module-three-layer.css?v=2">
<link rel="stylesheet" href="../css/transaction-refined.css?v=20261128d">
<style id="mh-action-polish">
/* Midnight Slate action contrast; preserve semantic and icon controls. */
@media screen {
html body.mh-module-theme.property-body .mh-package-row .mh-package-offer {border-radius:22px!important;background:#f5f8fc!important;border:1px solid #d6e2ee!important;min-width:0;box-sizing:border-box;}
html body.mh-module-theme.property-body .mh-package-offer .mh-package-bottom {min-width:0;}
html body.mh-module-theme.property-body .mh-package-offer .mh-room-price-stack {overflow-wrap:anywhere;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.dark-button,.select-room,.search-button,.find-btn,.checkout-btn,.receipt-btn-primary,.mh-confirm-btn,.mh-success-button,.stay-modal-confirm,.bh-stay-btn,.full-button) {background:#29394F!important;color:#fff!important;border-color:#29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a):is(.btn-secondary,.secondary,.summary-contact,.mh-cancel-btn,.stay-modal-cancel,.checkout-cancel,.mh-keep-btn) {background:#fff!important;color:#29394F!important;border:1px solid #29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.select-room,.search-button,.find-btn,.checkout-btn):not(:disabled):not([aria-disabled=true]):hover {background:#40536B!important;color:#fff!important;}
html body :is(button,a,input[type=submit]):is(:disabled,[aria-disabled=true]):not(.heart):not(.detail-heart) {background:#dce2e9!important;color:#435269!important;border-color:#c5ced9!important;opacity:1!important;text-shadow:none!important;}
html body.mh-module-theme.property-body .mh-package-offer .select-room:is(.selected,.active,[aria-pressed=true]) {outline:2px solid #71859D!important;outline-offset:2px;}
html body :is(button,a,input[type=submit]):focus-visible {outline:2px solid #71859D;outline-offset:3px;}
}
</style></head>

<body class="mh-module-theme mh-transaction">

<div class="page">

    <a href="../customer/payments.php"
       class="back-link">
        &larr; Back to Payments & Receipts
    </a>

    <div class="page-label">
        GUEST PAYMENT
    </div>

    <h1>Payment Details</h1>

    <p class="subtitle">
        View your payment and reservation information.
    </p>

    <!-- PAYMENT SUMMARY -->

    <div class="card">

        <div class="payment-header">

            <div>
                <div class="detail-label">
                    Payment #<?= $paymentId ?>
                </div>

                <div class="payment-amount">
                    <?= vp_money($amount) ?>
                </div>

                <span class="status <?= $statusClass ?>">
                    <?= vp_escape(ucfirst($status)) ?>
                </span>
            </div>

            <div>
                <div class="detail-label">
                    Booking Reference
                </div>

                <div class="detail-value">
                    #<?= $bookingId ?>
                </div>
            </div>

        </div>

    </div>

    <!-- PAYMENT INFORMATION -->

    <div class="card">

        <div class="card-title">
            Payment Information
        </div>

        <div class="details">

            <div>
                <div class="detail-label">
                    Payment Method
                </div>

                <div class="detail-value">
                    <?= vp_escape($method) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Payment Status
                </div>

                <div class="detail-value">
                    <?= vp_escape(ucfirst($status)) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Payment Date
                </div>

                <div class="detail-value">
                    <?= vp_date($paymentDate) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Amount Paid / Due
                </div>

                <div class="detail-value">
                    <?= vp_money($amount) ?>
                </div>
            </div>

        </div>

    </div>

    <!-- BOOKING INFORMATION -->

    <div class="card">

        <div class="card-title">
            Booking Information
        </div>

        <div class="details">

            <div>
                <div class="detail-label">
                    Accommodation
                </div>

                <div class="detail-value">
                    <?= vp_escape($propertyName) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Accommodation Type
                </div>

                <div class="detail-value">
                    <?= vp_escape(
                        $payment['accommodation_type'] ?? '-'
                    ) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Address
                </div>

                <div class="detail-value">
                    <?= vp_escape($propertyAddress) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Number of Guests
                </div>

                <div class="detail-value">
                    <?= (int)($payment['number_of_guests'] ?? 0) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Check-in
                </div>

                <div class="detail-value">
                    <?= vp_date($checkIn) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">
                    Check-out
                </div>

                <div class="detail-value">
                    <?= vp_date($checkOut) ?>
                </div>
            </div>

        </div>

        <?php if ($nights !== null): ?>

            <div class="divider"></div>

            <div class="detail-value">
                Total Stay:
                <?= $nights ?>
                <?= $nights === 1 ? 'night' : 'nights' ?>
            </div>

        <?php endif; ?>

    </div>

    <!-- ACTION BUTTONS -->

    <div class="card">

        <div class="card-title">
            Payment Actions
        </div>

        <div class="actions">

            <a
                href="../customer/payments.php"
                class="btn btn-secondary"
            >
                Back to Payment History
            </a>

            <?php if ($isPaid): ?>

                <button
                    type="button"
                    class="btn btn-primary"
                    onclick="openRefundModal()"
                >
                    Request Refund
                </button>

            <?php endif; ?>

        </div>

        <?php if ($isPaid): ?>

            <div class="note">
                Refund requests are subject to the
                accommodation's cancellation and
                refund policy. Submitting a request
                does not guarantee approval.
            </div>

        <?php else: ?>

            <div class="note">
                Refund requests are available only
                for successfully paid payments.
            </div>

        <?php endif; ?>

    </div>

</div>

<!-- REFUND INFORMATION POPUP -->

<div class="modal" id="refundModal">

    <div class="modal-content">

        <h2>Request a Refund</h2>

        <p>
            You are requesting a refund for
            <strong><?= vp_money($amount) ?></strong>
            under Booking #<?= $bookingId ?>.
        </p>

        <p>
            The refund request function will be
            implemented in the next step.
            No refund has been submitted yet.
        </p>

        <button
            type="button"
            class="btn btn-primary"
            onclick="closeRefundModal()"
        >
            OK
        </button>

    </div>

</div>

<script>
function openRefundModal() {
    document
        .getElementById('refundModal')
        .classList.add('open');
}

function closeRefundModal() {
    document
        .getElementById('refundModal')
        .classList.remove('open');
}

document.getElementById('refundModal')
    .addEventListener('click', function(event) {
        if (event.target === this) {
            closeRefundModal();
        }
    });
</script>

<script src="../js/currency.js?v=display2"></script>
</body>
</html>
