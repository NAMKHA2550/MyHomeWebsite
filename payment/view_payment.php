<?php
/**
 * MyHome - View Payment & Edit Billing Information
 *
 * READ: Display payment and booking details.
 * UPDATE: Edit billing name, email and phone.
 *
 * Rule: Changes are allowed at least 7 calendar
 * days before check-in, including day 7.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/customer_payment_details.php';
require_once __DIR__ . '/../includes/payment_status.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$customer = user('customer');
$customerId = (int)$customer['user_id'];

/* ==========================================
   HELPER FUNCTIONS
========================================== */

function vp_e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function vp_rm($amount)
{
    return 'RM ' . number_format((float)$amount, 2);
}

function vp_date($value, $withTime = false)
{
    if (empty($value)) {
        return 'Not available';
    }

    $timestamp = strtotime((string)$value);

    if ($timestamp === false) {
        return 'Not available';
    }

    return date(
        $withTime ? 'd M Y, h:i A' : 'd M Y',
        $timestamp
    );
}

function vp_length($value)
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

/* ==========================================
   VALIDATE PAYMENT ID
========================================== */

$paymentId = filter_input(
    INPUT_GET,
    'payment_id',
    FILTER_VALIDATE_INT
);

if (!$paymentId || $paymentId < 1) {
    http_response_code(400);
    exit('Invalid payment ID.');
}

/* ==========================================
   BILLING EDIT ELIGIBILITY
========================================== */

function vp_billing_eligibility(array $payment)
{
    $status = strtolower(trim(
        (string)$payment['payment_status']
    ));

    $bookingStatus = strtolower(trim(
        (string)$payment['booking_status']
    ));

    if (!in_array(
        $status,
        ['pending', 'successful', 'paid', 'success'],
        true
    )) {
        return [
            'allowed' => false,
            'reason' => 'Billing information cannot be edited for this payment status.',
            'deadline' => null
        ];
    }

    if (in_array(
        $bookingStatus,
        ['cancelled', 'completed'],
        true
    )) {
        return [
            'allowed' => false,
            'reason' => 'Billing information cannot be edited for a cancelled or completed booking.',
            'deadline' => null
        ];
    }

    if (empty($payment['check_in'])) {
        return [
            'allowed' => false,
            'reason' => 'The booking does not have a valid check-in date.',
            'deadline' => null
        ];
    }

    try {
        $today = new DateTimeImmutable('today');

        $checkIn = new DateTimeImmutable(
            (string)$payment['check_in']
        );

        $deadline = $checkIn->modify('-7 days');

        $allowed = $today <= $deadline;

        return [
            'allowed' => $allowed,
            'reason' => $allowed
                ? ''
                : 'Billing information can only be updated at least 7 days before check-in.',
            'deadline' => $deadline
        ];

    } catch (Throwable $e) {
        return [
            'allowed' => false,
            'reason' => 'Unable to validate the check-in date.',
            'deadline' => null
        ];
    }
}

/* ==========================================
   LOAD INITIAL PAYMENT DETAILS
========================================== */

try {
    $payment = mh_customer_payment_details(
        $conn,
        $paymentId,
        $customerId
    );
    if ($payment && strtolower(trim((string)$payment['payment_status'])) === 'pending') {
        mh_expire_pending_payments($conn, 'booking', (int)$payment['booking_id']);
        $payment = mh_customer_payment_details($conn, $paymentId, $customerId);
    }

} catch (Throwable $e) {
    error_log($e->getMessage());

    http_response_code(500);

    exit(
        'Unable to load payment. ' .
        'Please check that the billing columns ' .
        'have been added to the payments table.'
    );
}

if (!$payment) {
    http_response_code(404);
    exit('Payment not found.');
}

$eligibility = vp_billing_eligibility($payment);

$canEditBilling = $eligibility['allowed'];
$editDeadline = $eligibility['deadline'];

$billingName = $payment['customer_name'] ?? '';

$billingEmail = $payment['customer_email'] ?? '';

$billingPhone = $payment['customer_phone'] ?? '';

$error = '';

$saveSuccess = (
    ($_GET['billing_updated'] ?? '') === '1'
);

/* ==========================================
   HANDLE BILLING UPDATE
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    check_token();

    $newName = trim(
        (string)($_POST['billing_name'] ?? '')
    );

    $newEmail = trim(
        (string)($_POST['billing_email'] ?? '')
    );

    $newPhone = trim(
        (string)($_POST['billing_phone'] ?? '')
    );

    // Preserve entered values if validation fails.
    $billingName = $newName;
    $billingEmail = $newEmail;
    $billingPhone = $newPhone;

    if (!$canEditBilling) {

        $error = $eligibility['reason'];

    } elseif (
        $newName === '' ||
        vp_length($newName) > 100
    ) {

        $error = 'Please enter a valid billing name (maximum 100 characters).';

    } elseif (
        !filter_var($newEmail, FILTER_VALIDATE_EMAIL) ||
        strlen($newEmail) > 150
    ) {

        $error = 'Please enter a valid billing email address.';

    } elseif (
        !preg_match('/^\+?[0-9][0-9\s-]{6,23}$/', $newPhone) ||
        strlen($newPhone) > 25
    ) {

        $error = 'Please enter a valid billing phone number.';

    } else {

        try {
            $conn->begin_transaction();

            /*
             * Lock the payment row and recheck the
             * deadline and status before saving.
             */

            $stmt = $conn->prepare("
                SELECT p.payment_id
                FROM payments p
                INNER JOIN bookings b
                    ON b.booking_id = p.booking_id
                WHERE p.payment_id = ?
                  AND b.customer_id = ?
                FOR UPDATE
            ");

            $stmt->bind_param(
                'ii',
                $paymentId,
                $customerId
            );

            $stmt->execute();

            $locked = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$locked) {
                throw new RuntimeException(
                    'Payment is no longer available.'
                );
            }

            $freshPayment = mh_customer_payment_details(
                $conn,
                $paymentId,
                $customerId
            );

            if (!$freshPayment) {
                throw new RuntimeException(
                    'Payment not found.'
                );
            }

            $freshEligibility = vp_billing_eligibility(
                $freshPayment
            );

            if (!$freshEligibility['allowed']) {
                throw new RuntimeException(
                    $freshEligibility['reason']
                );
            }

            /*
             * Preserve the original details on the
             * first edit, then update current billing.
             */

            $originalName = (!empty($freshPayment['billing_updated_at']) ? ($freshPayment['billing_name'] ?? null) : null)
        ?? $freshPayment['customer_name'];

            $originalEmail = (!empty($freshPayment['billing_updated_at']) ? ($freshPayment['billing_email'] ?? null) : null)
        ?? $freshPayment['customer_email'];

            $originalPhone = (!empty($freshPayment['billing_updated_at']) ? ($freshPayment['billing_phone'] ?? null) : null)
        ?? $freshPayment['customer_phone']
                ?? '';

            $stmt = $conn->prepare("
                UPDATE payments
                SET
                    original_billing_name =
                        COALESCE(original_billing_name, ?),
                    original_billing_email =
                        COALESCE(original_billing_email, ?),
                    original_billing_phone =
                        COALESCE(original_billing_phone, ?),
                    billing_name = ?,
                    billing_email = ?,
                    billing_phone = ?,
                    billing_updated_at = NOW()
                WHERE payment_id = ?
            ");

            $stmt->bind_param(
                'ssssssi',
                $originalName,
                $originalEmail,
                $originalPhone,
                $newName,
                $newEmail,
                $newPhone,
                $paymentId
            );

            $stmt->execute();
            $stmt->close();

            if (mh_booking_contacts_available($conn)) {
                $contactBookingId = (int)$freshPayment['booking_id'];
                $stmt = $conn->prepare('INSERT INTO booking_contact_details (booking_id,full_name,email,phone_number) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE full_name=VALUES(full_name),email=VALUES(email),phone_number=VALUES(phone_number)');
                $stmt->bind_param('isss', $contactBookingId, $newName, $newEmail, $newPhone);
                $stmt->execute();
                $stmt->close();
                $stmt = $conn->prepare('UPDATE payments SET billing_updated_at=NOW() WHERE booking_id=?');
                $stmt->bind_param('i', $contactBookingId);
                $stmt->execute();
                $stmt->close();
            }
            $conn->commit();

            header(
                'Location: view_payment.php?payment_id=' .
                $paymentId .
                '&billing_updated=1',
                true,
                303
            );

            exit;

        } catch (Throwable $e) {

            $conn->rollback();

            error_log($e->getMessage());

            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to save billing information. Please try again.';
        }
    }
}

/* ==========================================
   PAYMENT DISPLAY INFORMATION
========================================== */

$status = strtolower(trim(
    (string)$payment['payment_status']
));
if ($status === 'expired') $status = 'failed';

$isPaid = in_array(
    $status,
    ['successful', 'paid', 'success'],
    true
);

$statusClass = match ($status) {
    'successful', 'paid', 'success' => 'paid',
    'pending' => 'pending',
    'failed' => 'failed',
    'refunded' => 'refunded',
    default => 'neutral'
};

$amount = (float)$payment['payment_amount'];

$bookingId = (int)$payment['booking_id'];

$propertyName = $payment['accommodation_name']
    ?? 'Accommodation';

$propertyType = $payment['accommodation_type']
    ?? 'Not available';

$address = implode(', ', array_filter([
    $payment['accommodation_address'] ?? '',
    $payment['district'] ?? ''
]));

$checkIn = $payment['check_in'] ?? null;
$checkOut = $payment['check_out'] ?? null;

$paymentDate = $payment['payment_date']
    ?? null;

$duration = 'Not available';

if ($checkIn && $checkOut) {
    try {
        $start = new DateTimeImmutable($checkIn);
        $end = new DateTimeImmutable($checkOut);

        if ($end > $start) {
            $duration = $start
                ->diff($end)
                ->days . ' night(s)';
        }

    } catch (Throwable $e) {
        $duration = 'Not available';
    }
}

$receiptUrl = '../customer/receipt.php?id='
    . $paymentId;

$retryUrl = null;
if ($status === 'pending') {
    $stmt = $conn->prepare("SELECT * FROM bookings WHERE booking_id=? AND customer_id=? AND booking_status='Pending'");
    $stmt->bind_param('ii', $bookingId, $customerId);
    $stmt->execute();
    $pendingBooking = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($pendingBooking) {
        $params = [
            'id' => (int)$pendingBooking['accommodation_id'],
            'guests' => (int)$pendingBooking['number_of_guests'],
        ];
        $room = (int)($pendingBooking['room_type_id'] ?? 0);
        foreach (['mh_booking_discounts', 'booking_rental_modes'] as $table) {
            if (!$conn->query("SHOW TABLES LIKE '$table'")->num_rows) continue;
            $stmt = $conn->prepare("SELECT * FROM $table WHERE booking_id=? LIMIT 1");
            $stmt->bind_param('i', $bookingId);
            $stmt->execute();
            $extra = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($table === 'mh_booking_discounts' && !$room) {
                $room = (int)($extra['room_type_id'] ?? 0);
            }
            if ($table === 'booking_rental_modes') {
                $params['rental_mode'] = strtolower($extra['rental_period'] ?? 'nightly');
            }
        }
        if ($room > 0) $params['room'] = $room;
        $retryUrl = '../booking/booking.php?' . http_build_query($params);
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Payment #<?= $paymentId ?> | MyHome</title>

    <style>
        :root {
            --navy: #142747;
            --cream: #faf7f3;
            --orange: #e97152;
            --muted: #75839a;
            --border: #e5e9f0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--cream);
            color: var(--navy);
            font-family: Arial, sans-serif;
            font-size: 14px;
        }

        .container {
            max-width: 1000px;
            margin: auto;
            padding: 35px 20px 70px;
        }

        .mh-payment-details-header {
            margin-bottom: 18px;
            color: #fff;
            text-shadow: 0 1px 3px #1a2e45, 0 1px 8px #1a2e45;
        }

        .mh-payment-details-header .back {
            display: inline-block;
            color: inherit;
            font-weight: 600;
            text-decoration: underline;
            text-underline-offset: 4px;
        }

        .mh-payment-details-header .back:hover {
            color: #e0edf9;
        }

        .mh-payment-details-header h1 {
            color: #fff !important;
            font-family: Fraunces, Georgia, serif;
            font-size: clamp(27px, 4vw, 36px);
            margin: 8px 0 0;
        }

        .card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 17px;
            padding: 27px;
            margin-bottom: 18px;
            box-shadow: 0 5px 20px rgba(20,35,65,.03);
        }

        .card h2 {
            font-family: Georgia, serif;
            font-size: 22px;
            margin: 0 0 22px;
        }

        .summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
        }

        .label {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 7px;
        }

        .value {
            font-size: 14px;
            font-weight: 600;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }

        .status {
            display: inline-block;
            padding: 7px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .status.paid {
            background: #e4f5e9;
            color: #247d4b;
        }

        .status.pending {
            background: #fff0d6;
            color: #a16c17;
        }

        .status.failed {
            background: #fce7e7;
            color: #b34545;
        }

        .status.refunded {
            background: #f0e5fa;
            color: #602b82;
        }

        html body.mh-transaction .card .summary .payment-summary-title {
            margin: 0 0 6px;
            color: #29394f !important;
            font: 800 clamp(24px, 3vw, 36px)/1.15 Fraunces, Georgia, serif !important;
        }

        html body.mh-transaction .card .summary .payment-summary-subtitle {
            margin: 0;
            color: #29394f !important;
            font-size: 15px;
            line-height: 1.4;
        }

        .payment-summary-status {
            margin-inline-start: auto;
        }

        .status.neutral {
            background: #edf1f5;
            color: #617086;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 22px;
        }

        .btn {
            display: inline-block;
            border: 0;
            border-radius: 10px;
            padding: 13px 21px;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
            text-align: center;
        }

        .btn-primary {
            background: var(--orange);
            color: white;
        }

        .btn-primary:hover {
            background: #d65e42;
        }

        .btn-secondary {
            background: #eef1f5;
            color: var(--navy);
        }

        .btn-secondary:hover {
            background: #e3e8ee;
        }

        .notice {
            margin-top: 18px;
            padding: 15px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.7;
        }

        .notice.info {
            background: #fff7e9;
            color: #936c2c;
        }

        .notice.success {
            background: #e8f7ed;
            color: #24794a;
        }

        .notice.error {
            background: #fff0f0;
            color: #b13d43;
        }

        /* EDIT BILLING MODAL */

        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(12,24,45,.6);
            z-index: 1000;
            justify-content: center;
            align-items: center;
            padding: 20px;
            overflow-y: auto;
        }

        .modal.open {
            display: flex;
        }

        .modal-box {
            width: 100%;
            max-width: 500px;
            background: white;
            border-radius: 18px;
            padding: 30px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,.18);
        }

        .modal-box h2 {
            font-family: Georgia, serif;
            font-size: 25px;
            margin: 0 0 10px;
        }

        .modal-subtitle {
            color: var(--muted);
            line-height: 1.7;
            font-size: 13px;
            margin-bottom: 22px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-weight: bold;
            margin-bottom: 9px;
            font-size: 13px;
        }

        .form-control {
            display: block;
            width: 100%;
            padding: 12px;
            border: 1px solid #dce3ed;
            border-radius: 9px;
            outline: none;
            background: white;
            color: var(--navy);
            font: inherit;
        }

        .form-control:focus {
            border-color: var(--orange);
        }

        .modal-actions {
            display: flex;
            gap: 10px;
            margin-top: 22px;
        }

        .modal-actions .btn {
            flex: 1;
        }

        .success-popup {
            text-align: center;
        }

        .success-popup p {
            color: var(--muted);
            line-height: 1.7;
        }

        .popup-icon {
            width: 58px;
            height: 58px;
            background: #e6f6eb;
            color: #25814b;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            margin: 0 auto 20px;
        }

        @media (max-width: 600px) {
            .details {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 20px;
            }

            h1 {
                font-size: 28px;
            }

            .modal-box {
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

<main class="container">

    <header class="mh-payment-details-header">
        <a href="../customer/payments.php" class="back">
            &larr; Back to Payments &amp; Receipts
        </a>

        <h1>Payment Details</h1>
    </header>

    <!-- PAYMENT SUMMARY -->

    <section class="card">

        <div class="summary">

            <div class="payment-summary-refs">
                <h2 class="payment-summary-title">Payment #<?= $paymentId ?></h2>
                <p class="payment-summary-subtitle">Booking reference <strong>#<?= $bookingId ?></strong></p>
            </div>

            <div class="payment-summary-status">
                <span class="status <?= vp_e($statusClass) ?>">
                    <?= vp_e(ucfirst($status)) ?>
                </span>
            </div>

        </div>

    </section>

    <!-- PAYMENT INFORMATION -->

    <section class="card">

        <h2>Payment Information</h2>

        <div class="details">

            <div>
                <div class="label">Payment Method</div>
                <div class="value">
                    <?= vp_e($payment['payment_method']) ?>
                </div>
            </div>

            <div>
                <div class="label">Payment Status</div>
                <div class="value">
                    <?= vp_e($status === 'failed' ? 'Failed' : $payment['payment_status']) ?>
                </div>
            </div>

            <div>
                <div class="label">Payment Date</div>
                <div class="value">
                    <?= vp_date($paymentDate, true) ?>
                </div>
            </div>

            <div>
                <div class="label">Payment Amount</div>
                <div class="value">
                    <?= vp_rm($amount) ?>
                </div>
            </div>

        </div>

    </section>

    <!-- BOOKING INFORMATION -->

    <section class="card">

        <h2>Booking Information</h2>

        <div class="details">

            <div>
                <div class="label">Accommodation Name</div>
                <div class="value">
                    <?= vp_e($propertyName) ?>
                </div>
            </div>

            <div>
                <div class="label">Accommodation Type</div>
                <div class="value">
                    <?= vp_e($propertyType) ?>
                </div>
            </div>

            <div>
                <div class="label">Accommodation Address</div>
                <div class="value">
                    <?= vp_e($address ?: 'Not available') ?>
                </div>
            </div>

            <div>
                <div class="label">Number of Guests</div>
                <div class="value">
                    <?= (int)$payment['number_of_guests'] ?>
                </div>
            </div>

            <div>
                <div class="label">Check-in Date</div>
                <div class="value">
                    <?= vp_date($checkIn) ?>
                </div>
            </div>

            <div>
                <div class="label">Check-out Date</div>
                <div class="value">
                    <?= vp_date($checkOut) ?>
                </div>
            </div>

            <div>
                <div class="label">Stay Duration</div>
                <div class="value">
                    <?= vp_e($duration) ?>
                </div>
            </div>

            <div>
                <div class="label">Booking Status</div>
                <div class="value">
                    <?= vp_e($payment['booking_status']) ?>
                </div>
            </div>

        </div>

    </section>

    <!-- BILLING INFORMATION -->

    <section class="card">

        <h2>Billing Information</h2>

        <p class="subtitle">
            These details appear on your payment receipt.
            Updating them also updates your booking contact information, but will not change your account profile
            or payment transaction.
        </p>

        <div class="details">

            <div>
                <div class="label">Billing Name</div>
                <div class="value">
                    <?= vp_e($billingName) ?>
                </div>
            </div>

            <div>
                <div class="label">Billing Email</div>
                <div class="value">
                    <?= vp_e($billingEmail) ?>
                </div>
            </div>

            <div>
                <div class="label">Billing Phone</div>
                <div class="value">
                    <?= vp_e($billingPhone ?: 'Not provided') ?>
                </div>
            </div>

            <div>
                <div class="label">Last Updated</div>
                <div class="value">
                    <?= vp_date(
                        $payment['billing_updated_at'] ?? null,
                        true
                    ) ?>
                </div>
            </div>

        </div>

        <?php if ($canEditBilling): ?>

            <div class="notice success">
                You can update your billing information until
                <strong>
                    <?= vp_e($editDeadline->format('d M Y')) ?>
                </strong>.
                Changes must be made at least 7 days before check-in.
            </div>

        <?php else: ?>

            <div class="notice info">
                <?= vp_e($eligibility['reason']) ?>

                <?php if ($editDeadline): ?>
                    <br>
                    Last eligible editing date:
                    <strong>
                        <?= vp_e($editDeadline->format('d M Y')) ?>
                    </strong>
                <?php endif; ?>
            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="notice error">
                <?= vp_e($error) ?>
            </div>
        <?php endif; ?>

        <div class="actions">

            <a href="../customer/payments.php"
               class="btn btn-secondary">
                Back to Payments &amp; Receipts
            </a>

            <?php if ($isPaid): ?>
                <a href="<?= vp_e($receiptUrl) ?>"
                   class="btn btn-secondary">
                    View Receipt
                </a>
            <?php elseif ($retryUrl !== null): ?>
                <a href="<?= vp_e($retryUrl) ?>" class="btn btn-primary">
                    Continue Booking
                </a>
            <?php endif; ?>

            <?php if ($canEditBilling): ?>
                <button
                    type="button"
                    class="btn btn-primary"
                    onclick="openBillingModal()">
                    Edit Billing Information
                </button>
            <?php endif; ?>

        </div>

    </section>

</main>

<!-- EDIT BILLING MODAL -->

<?php if ($canEditBilling): ?>

<div class="modal <?= $error !== '' ? 'open' : '' ?>"
     id="billingModal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="billingTitle">

    <div class="modal-box">

        <h2 id="billingTitle">
            Edit Billing Information
        </h2>

        <p class="modal-subtitle">
            Update the billing details displayed on your
            receipt. Your payment amount, method, and
            status will remain unchanged.
        </p>

        <form
            method="POST"
            action="view_payment.php?payment_id=<?= $paymentId ?>"
            id="billingForm">

            <input
                type="hidden"
                name="csrf"
                value="<?= vp_e(token()) ?>">

            <div class="form-group">

                <label for="billing_name">
                    Billing Name *
                </label>

                <input
                    type="text"
                    name="billing_name"
                    id="billing_name"
                    class="form-control"
                    maxlength="100"
                    value="<?= vp_e($billingName) ?>"
                    required>

            </div>

            <div class="form-group">

                <label for="billing_email">
                    Billing Email *
                </label>

                <input
                    type="email"
                    name="billing_email"
                    id="billing_email"
                    class="form-control"
                    maxlength="150"
                    value="<?= vp_e($billingEmail) ?>"
                    required>

            </div>

            <div class="form-group">

                <label for="billing_phone">
                    Billing Phone Number *
                </label>

                <input
                    type="tel"
                    name="billing_phone"
                    id="billing_phone"
                    class="form-control"
                    maxlength="25"
                    value="<?= vp_e($billingPhone) ?>"
                    placeholder="e.g. 0123456789"
                    required>

            </div>

            <div class="notice info">
                Billing information can only be updated
                at least 7 days before check-in.

                <br><br>

                Editing billing information does not
                modify the original payment transaction.
            </div>

            <div class="modal-actions">

                <button
                    type="button"
                    class="btn btn-secondary"
                    onclick="closeBillingModal()">
                    Cancel
                </button>

                <button
                    type="submit"
                    class="btn btn-primary"
                    id="saveBillingButton">
                    Save Changes
                </button>

            </div>

        </form>

    </div>

</div>

<?php endif; ?>

<!-- SUCCESS POPUP -->

<?php if ($saveSuccess): ?>

<div class="modal open"
     id="successModal"
     role="dialog"
     aria-modal="true">

    <div class="modal-box success-popup">

        <div class="popup-icon">
            &#10003;
        </div>

        <h2>
            Billing Information Updated!
        </h2>

        <p>
            Your billing information has been
            successfully saved.
        </p>

        <p>
            The updated information will now appear
            on your payment receipt.
        </p>

        <button
            type="button"
            class="btn btn-primary"
            onclick="closeSuccessModal()">
            OK
        </button>

    </div>

</div>

<?php endif; ?>

<script>
function openBillingModal() {
    const modal = document.getElementById('billingModal');

    if (modal) {
        modal.classList.add('open');
    }
}

function closeBillingModal() {
    const modal = document.getElementById('billingModal');

    if (modal) {
        modal.classList.remove('open');
    }
}

function closeSuccessModal() {
    const modal = document.getElementById('successModal');

    if (modal) {
        modal.classList.remove('open');
    }
}

document.querySelectorAll('.modal').forEach(function(modal) {
    modal.addEventListener('click', function(event) {
        if (event.target === modal) {
            modal.classList.remove('open');
        }
    });
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeBillingModal();
        closeSuccessModal();
    }
});

const billingForm = document.getElementById('billingForm');

if (billingForm) {
    billingForm.addEventListener('submit', function() {
        const button = document.getElementById(
            'saveBillingButton'
        );

        if (button && billingForm.checkValidity()) {
            button.disabled = true;
            button.textContent = 'Saving...';
        }
    });
}
</script>

<script src="../js/currency.js?v=display2"></script>
</body>
</html>
