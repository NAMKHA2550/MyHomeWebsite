<?php
/**
 * MyHome - Payment Checkout
 *
 * DEMONSTRATION PAYMENT SYSTEM
 *
 * When customer clicks Pay:
 * 1. Booking becomes Confirmed.
 * 2. Payment becomes Successful.
 * 3. A test reference is generated.
 * 4. Customer can view payment details.
 *
 * No real money is transferred.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . '/../includes/accommodation_helpers.php';
require_once __DIR__ . '/../includes/verification.php';

/* ==========================================
   HELPERS
========================================== */

function pay_e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function pay_rm($value)
{
    return 'RM ' . number_format((float)$value, 2);
}

function pay_date($value)
{
    $time = strtotime((string)$value);

    return $time
        ? date('d M Y', $time)
        : (string)$value;
}

function pay_error($message)
{
    http_response_code(400);

    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Payment Error | MyHome</title>
        <style>
            body {
                margin: 0;
                background: #faf7f3;
                font-family: Arial, sans-serif;
                color: #102341;
            }

            .box {
                max-width: 480px;
                margin: 100px auto;
                background: white;
                padding: 35px;
                border-radius: 16px;
                text-align: center;
            }

            a {
                display: inline-block;
                background: #102341;
                color: white;
                padding: 13px 24px;
                border-radius: 9px;
                text-decoration: none;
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
        <div class="box">
            <h2>Unable to Continue Payment</h2>
            <p><?= pay_e($message) ?></p>
            <a href="../index.php">Return to MyHome</a>
        </div>
    </body>
    </html>
    <?php

    exit;
}

/* ==========================================
   CUSTOMER LOGIN
========================================== */

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'customer'
) {
    header('Location: ../login.php');
    exit;
}

$customerId = (int)$_SESSION['user_id'];

/* ==========================================
   CHECKOUT SESSION
========================================== */

$checkout = $_SESSION['myhome_checkout'] ?? null;

$payment = $_SESSION['myhome_payment_checkout'] ?? null;

if (
    !is_array($checkout) ||
    !is_array($payment)
) {
    pay_error(
        'Your checkout session was not found. ' .
        'Please start a new booking.'
    );
}

$bookingToken = (string)(
    $checkout['token'] ?? ''
);

$paymentToken = (string)(
    $payment['booking_token'] ?? ''
);

if (
    $bookingToken === '' ||
    strlen($bookingToken) > 128 ||
    !hash_equals($bookingToken, $paymentToken)
) {
    pay_error('Invalid checkout session.');
}

/* ==========================================
   PAYMENT METHODS
========================================== */

$paymentMethods = [
    'duitnow' => 'DuitNow QR',
    'tng' => "Touch 'n Go eWallet",
    'boost' => 'Boost eWallet',
    'card' => 'Debit / Credit Card',
    'fpx' => 'Online Banking (FPX)'
];

$databaseMethods = [
    'duitnow' => 'Online Banking',
    'tng' => 'E-Wallet',
    'boost' => 'E-Wallet',
    'card' => 'Credit Card',
    'fpx' => 'Online Banking'
];

$method = (string)(
    $payment['payment_method'] ?? ''
);

if (!isset($paymentMethods[$method])) {
    pay_error('Please select a valid payment method.');
}

$methodName = $paymentMethods[$method];


/* ==========================================
   BOOKING DETAILS
========================================== */

$accommodationId = (int)(
    $checkout['accommodation_id'] ?? 0
);

$roomId = (int)(
    $checkout['room_id'] ?? 0
);

$checkIn = (string)(
    $checkout['checkin'] ?? ''
);

$checkOut = (string)(
    $checkout['checkout'] ?? ''
);

$guests = (int)(
    $checkout['guests'] ?? 0
);

$total = (float)(
    $checkout['quoted_total'] ?? 0
);

$startDate = DateTimeImmutable::createFromFormat(
    '!Y-m-d',
    $checkIn
);

$endDate = DateTimeImmutable::createFromFormat(
    '!Y-m-d',
    $checkOut
);

/*
 * Validate booking details first.
 * Do not compare payment amounts before
 * calculating the security deposit.
 */
if (
    $accommodationId <= 0 ||
    $guests <= 0 ||
    !is_finite($total) ||
    $total <= 0 ||
    !$startDate ||
    !$endDate ||
    $startDate->format('Y-m-d') !== $checkIn ||
    $endDate->format('Y-m-d') !== $checkOut ||
    $endDate <= $startDate
) {
    pay_error('Invalid booking details.');
}

/* ==========================================
   ACCOMMODATION
========================================== */

$property = property_row($accommodationId);

if ($property) {
    $property = mh_apply_rate(
        $property,
        $checkout['rental_mode'] ?? 'nightly'
    );
}

if (!$property) {
    pay_error('Accommodation is unavailable.');
}

$accommodationName = (string)(
    $property['accommodation_name'] ?? ''
);

$accommodationType = (string)(
    $property['accommodation_type'] ?? ''
);

/* ==========================================
   HOTEL SECURITY DEPOSIT
========================================== */

$isHotel = strtolower(trim($accommodationType)) === 'hotel';
// Use the server-calculated deposit from payment method selection.
// Never recalculate an agreed deposit from the total stay price.
if (!isset($payment['security_deposit']) && empty($payment['resuming'])) {
    pay_error('Please return to payment selection to verify your security deposit.');
}
$securityDeposit = (float)($payment['security_deposit'] ?? 0);
$totalPayable = round($total + $securityDeposit, 2);
if (!empty($payment['resuming'])) {
    $securityDeposit = (float)$checkout['saved_deposit'];
    $totalPayable = (float)$checkout['saved_amount'];
}

/*
 * Synchronise checkout and payment sessions.
 *
 * The previous Invalid booking details
 * error was caused by comparing the
 * old session amount against the new
 * amount including deposit.
 *
 * Only the deposit is recalculated here.
 * The existing booking price remains
 * unchanged.
 */

$_SESSION['myhome_checkout']['security_deposit']
    = $securityDeposit;

$_SESSION['myhome_checkout']['total_payable']
    = $totalPayable;

$_SESSION['myhome_payment_checkout']['amount']
    = $totalPayable;

$_SESSION['myhome_payment_checkout']['security_deposit']
    = $securityDeposit;

$checkout = $_SESSION['myhome_checkout'];
$payment = $_SESSION['myhome_payment_checkout'];

/* ==========================================
   ROOM DETAILS
========================================== */

$roomName = 'Entire Accommodation';

if (
    $roomId > 0 &&
    function_exists('property_rooms')
) {

    $roomFound = false;

    foreach (
        property_rooms($accommodationId) as $room
    ) {

        if (
            (int)($room['room_type_id'] ?? 0)
            === $roomId
        ) {

            $roomName = (string)(
                $room['room_name'] ?? 'Room'
            );

            $roomFound = true;

            break;
        }
    }

    if (!$roomFound) {
        pay_error('Selected room is unavailable.');
    }
}



/* ==========================================
   STAY DURATION
========================================== */

$stayNights = (int)$startDate
    ->diff($endDate)
    ->days;

if (
    ($property['rental_period'] ?? '') === 'Monthly'
) {
    $months = (
        ((int)$endDate->format('Y') -
         (int)$startDate->format('Y')) * 12
    ) + (
        (int)$endDate->format('n') -
        (int)$startDate->format('n')
    );

    $stayDuration = $months . ($months === 1 ? ' month' : ' months');

} else {
    $stayDuration = $stayNights . ' night(s)';
}

/* ==========================================
   CUSTOMER INFORMATION
========================================== */

$guestDetails = $checkout['guest_details'] ?? [];

if (!is_array($guestDetails)) {
    $guestDetails = [];
}

$customerName = trim(
    (string)($guestDetails['full_name'] ?? 'Guest')
);

$customerEmail = trim(
    (string)($guestDetails['email'] ?? '')
);

/* ==========================================
   RETURN URL
========================================== */

$returnUrl = '../booking/booking.php?' . http_build_query([
    'id' => $accommodationId,
    'room' => $roomId,
    'checkin' => $checkIn,
    'checkout' => $checkOut,
    'guests' => $guests
]);

/* ==========================================
   15-MINUTE CHECKOUT TIMER
========================================== */

if (empty($payment['started_at'])) {

    $_SESSION['myhome_payment_checkout']['started_at']
        = time();
}

if (empty($payment['expires_at'])) {

    $_SESSION['myhome_payment_checkout']['expires_at']
        = (int)$_SESSION[
            'myhome_payment_checkout'
        ]['started_at'] + 900;
}

if (empty($payment['csrf'])) {

    $_SESSION['myhome_payment_checkout']['csrf']
        = bin2hex(random_bytes(32));
}

$payment = $_SESSION['myhome_payment_checkout'];

$expiresAt = (int)$payment['expires_at'];

$csrf = (string)$payment['csrf'];

/* ==========================================
   DATABASE HELPERS
========================================== */

function pay_checkout_record(
    mysqli $conn,
    string $token
) {
    $stmt = $conn->prepare("
        SELECT
            booking_id,
            customer_id,
            test_reference

        FROM checkout_test_records

        WHERE checkout_token = ?

        FOR UPDATE
    ");

    $stmt->bind_param('s', $token);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $row;
}

function pay_booking_status(
    mysqli $conn,
    int $bookingId
) {
    $stmt = $conn->prepare("
        SELECT booking_status
        FROM bookings
        WHERE booking_id = ?
        FOR UPDATE
    ");

    $stmt->bind_param('i', $bookingId);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $row['booking_status'] ?? null;
}

function pay_payment_record(
    mysqli $conn,
    int $bookingId
) {
    $stmt = $conn->prepare("
        SELECT
            payment_id,
            payment_status

        FROM payments

        WHERE booking_id = ?

        ORDER BY payment_id DESC

        LIMIT 1

        FOR UPDATE
    ");

    $stmt->bind_param('i', $bookingId);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $row;
}

/* ==========================================
   CREATE PENDING BOOKING
========================================== */

try {

    $conn->begin_transaction();

    $stmt = $conn->prepare("
        INSERT INTO checkout_test_records
        (
            checkout_token,
            customer_id,
            created_at
        )

        VALUES (?, ?, FROM_UNIXTIME(?))

        ON DUPLICATE KEY UPDATE
            checkout_token = checkout_token
    ");

    $stmt->bind_param(
        'sii',
        $bookingToken,
        $customerId,
        $payment['started_at']
    );

    $stmt->execute();
    $stmt->close();

    $record = pay_checkout_record(
        $conn,
        $bookingToken
    );

    if (
        !$record ||
        (int)$record['customer_id'] !== $customerId
    ) {
        throw new RuntimeException(
            'Checkout does not belong to this guest.'
        );
    }

    $bookingId = (int)(
        $record['booking_id'] ?? 0
    );

/*
 * Synchronise an existing pending payment
 * with the recalculated hotel deposit.
 *
 * Never change an already paid payment.
 */
if ($bookingId > 0 && empty($payment['resuming'])) {

    $stmt = $conn->prepare("
        UPDATE payments p
        INNER JOIN bookings b
            ON b.booking_id = p.booking_id

        SET
            p.payment_amount = ?,
            p.security_deposit = ?,
            p.deposit_refund_amount = 0.00,
            p.late_checkout_penalty = 0.00,
            p.deposit_status = ?

        WHERE p.booking_id = ?
          AND p.payment_status = 'Pending'
          AND b.booking_status = 'Pending'
          AND b.customer_id = ?
    ");

    $depositStatus = $securityDeposit > 0
        ? 'Pending'
        : 'Not Applicable';

    $stmt->bind_param(
        'ddsii',
        $totalPayable,
        $securityDeposit,
        $depositStatus,
        $bookingId,
        $customerId
    );

    $stmt->execute();
    $stmt->close();
}


    if (!empty($payment['resuming']) && ($bookingId === 0 || $bookingId !== (int)($checkout['resume_booking_id'] ?? 0))) {
        throw new RuntimeException('Original booking not found.');
    }
    if ($bookingId > 0 && !empty($payment['resuming'])) {
        $chosen = $databaseMethods[$method];
        $rs = $conn->prepare("UPDATE payments p JOIN bookings b ON b.booking_id=p.booking_id SET p.payment_method=? WHERE b.booking_id=? AND b.customer_id=? AND b.booking_status='Pending' AND p.payment_status='Pending'");
        $rs->bind_param('sii',$chosen,$bookingId,$customerId); $rs->execute(); $rs->close();
    }
    if ($bookingId === 0) {
        if (!mh_lock_verification_account($conn, $customerId) || !mh_identity_approved($conn, $customerId)) {
            $conn->rollback();
            $_SESSION['booking_verification_notice'] = 'Admin approval of your IC is required before making a booking.';
            header('Location: ../customer/profile.php#identity-verification', true, 303);
            exit;
        }

        if (time() >= $expiresAt) {
            throw new RuntimeException(
                'Checkout expired before booking creation.'
            );
        }

        $availability = $conn->prepare("SELECT status FROM accommodations WHERE accommodation_id=? FOR UPDATE");
        $availability->bind_param('i', $accommodationId);
        $availability->execute();
        $currentProperty = $availability->get_result()->fetch_assoc();
        $availability->close();
        if (($currentProperty['status'] ?? '') !== 'Available') {
            throw new RuntimeException('This accommodation is no longer available.');
        }

        $bookingStatus = 'Pending';

        $stmt = $conn->prepare("
            INSERT INTO bookings
            (
                customer_id,
                accommodation_id,
                check_in,
                check_out,
                number_of_guests,
                total_price,
                booking_status
            )

            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            'iissids',
            $customerId,
            $accommodationId,
            $checkIn,
            $checkOut,
            $guests,
            $total,
            $bookingStatus
        );

        $stmt->execute();

        $bookingId = (int)$conn->insert_id;

        $stmt->close();

        // Persist the server-calculated promotion snapshot with the booking.
        $discountTable=$conn->query("SHOW TABLES LIKE 'mh_booking_discounts'");
        if($discountTable && $discountTable->num_rows){
            $promotion=$checkout['promotion']??[];
            $promotionType=(string)($promotion['type']??'none');
            $promotionName=(string)($promotion['name']??'');
            $promotionPercent=(float)($promotion['percent']??0);
            $eligibleSubtotal=(float)($checkout['original_subtotal']??0);
            $discountAmount=(float)($checkout['discount_amount']??0);
            $discountRoom=$roomId>0?$roomId:null;
            $ds=$conn->prepare('INSERT INTO mh_booking_discounts (booking_id,promotion_type,promotion_name,discount_percent,eligible_subtotal,discount_amount,room_type_id) VALUES (?,?,?,?,?,?,?)');
            $ds->bind_param('issdddi',$bookingId,$promotionType,$promotionName,$promotionPercent,$eligibleSubtotal,$discountAmount,$discountRoom);
            $ds->execute();$ds->close();
        }

        /* Save rental mode if available */

        if (mh_rate_schema_ready()) {

            $modeStmt = $conn->prepare("
                INSERT INTO booking_rental_modes
                (
                    booking_id,
                    rental_period,
                    base_rate
                )

                VALUES (?, ?, ?)
            ");

            $rentalPeriod = $property['rental_period'];
            $baseRate = (float)$property['rental_price'];

            $modeStmt->bind_param(
                'isd',
                $bookingId,
                $rentalPeriod,
                $baseRate
            );

            $modeStmt->execute();
            $modeStmt->close();
        }

        /* Create pending payment */

        $databaseMethod = $databaseMethods[$method];

        $paymentStatus = 'Pending';
        $depositStatus = $securityDeposit > 0 ? 'Pending' : 'Not Applicable';

        $stmt = $conn->prepare("
            INSERT INTO payments
            (
                booking_id,
                payment_amount,
                payment_method,
                payment_status,
                security_deposit,
                deposit_refund_amount,
                late_checkout_penalty,
                deposit_status
            )

            VALUES (?, ?, ?, ?, ?, 0.00, 0.00, ?)
        ");

        $stmt->bind_param(
            'idssds',
            $bookingId,
            $totalPayable,
            $databaseMethod,
            $paymentStatus,
            $securityDeposit,
            $depositStatus
        );

        $stmt->execute();
        $stmt->close();

        /* Connect booking to checkout token */

        $stmt = $conn->prepare("
            UPDATE checkout_test_records

            SET booking_id = ?

            WHERE checkout_token = ?
        ");

        $stmt->bind_param(
            'is',
            $bookingId,
            $bookingToken
        );

        $stmt->execute();
        $stmt->close();
    }

    // Save booking-specific contact details while the booking is pending.
    // Never overwrite a confirmed booking's later contact edits.
    if (pay_booking_status($conn, $bookingId) === 'Pending') {
        $contactPhone = trim((string)($guestDetails['phone'] ?? ''));
        if ($customerName === '' || mb_strlen($customerName) > 150 ||
            !filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || strlen($customerEmail) > 254 ||
            $contactPhone === '' || strlen($contactPhone) > 32) {
            throw new RuntimeException('Invalid booking contact details.');
        }
        $contactStmt = $conn->prepare('INSERT INTO booking_contact_details (booking_id, full_name, email, phone_number) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), email=VALUES(email), phone_number=VALUES(phone_number)');
        $contactStmt->bind_param('isss', $bookingId, $customerName, $customerEmail, $contactPhone);
        $contactStmt->execute();
        $contactStmt->close();
    }

    $conn->commit();

} catch (Throwable $error) {

    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }

    error_log(
        'MyHome pending booking: ' .
        $error->getMessage()
    );

    pay_error(
        'Unable to create the pending booking. ' .
        'Please check your database tables.'
    );
}

/* ==========================================
   CONFIRM PAYMENT OR EXPIRE BOOKING
========================================== */

try {

    $conn->begin_transaction();

    $record = pay_checkout_record(
        $conn,
        $bookingToken
    );

    if (
        !$record ||
        (int)$record['customer_id'] !== $customerId ||
        (int)$record['booking_id'] !== $bookingId
    ) {
        throw new RuntimeException(
            'Invalid booking record.'
        );
    }

    $currentStatus = pay_booking_status(
        $conn,
        $bookingId
    );

    $paymentRecord = pay_payment_record(
        $conn,
        $bookingId
    );

    if (!$paymentRecord) {
        throw new RuntimeException(
            'Payment record was not found.'
        );
    }

    $viewPaymentId = (int)(
        $paymentRecord['payment_id']
    );

    $currentPaymentStatus = (string)(
        $paymentRecord['payment_status']
    );

    $reference = (string)(
        $record['test_reference'] ?? ''
    );

    $isConfirmed = (
        $currentStatus === 'Confirmed' &&
        $reference !== '' &&
        $currentPaymentStatus === 'Successful'
    );

    $isExpired = (
        !$isConfirmed &&
        time() >= $expiresAt
    );

    /* ======================================
       PAY NOW BUTTON
    ====================================== */

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!hash_equals(
            $csrf,
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Invalid payment request.'
            );
        }

        if (
            ($_POST['action'] ?? '') !==
            'confirm_payment'
        ) {
            throw new RuntimeException(
                'Unknown payment action.'
            );
        }

        if (
            !$isConfirmed &&
            !$isExpired &&
            $currentStatus === 'Pending' &&
            $currentPaymentStatus === 'Pending'
        ) {

            /*
             * SIMULATED PAYMENT SUCCESS
             *
             * Both updates are performed inside
             * one database transaction.
             */

            /* STEP 1: Confirm booking */

            $stmt = $conn->prepare("
                UPDATE bookings

                SET booking_status = 'Confirmed'

                WHERE booking_id = ?
                  AND booking_status = 'Pending'
            ");

            $stmt->bind_param(
                'i',
                $bookingId
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                throw new RuntimeException(
                    'Unable to confirm booking.'
                );
            }

            $stmt->close();

            /* STEP 2: Mark demo payment successful */

            $stmt = $conn->prepare("
                UPDATE payments

                SET payment_status = 'Successful',
                    deposit_status = CASE
                        WHEN security_deposit > 0 THEN 'Held'
                        ELSE 'Not Applicable'
                    END

                WHERE payment_id = ?
                  AND payment_status = 'Pending'
            ");

            $stmt->bind_param(
                'i',
                $viewPaymentId
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                throw new RuntimeException(
                    'Unable to confirm test payment.'
                );
            }

            $stmt->close();

            /* STEP 3: Generate test reference */

            $reference = 'TEST-' .
                strtoupper(
                    bin2hex(random_bytes(6))
                );

            $stmt = $conn->prepare("
                UPDATE checkout_test_records

                SET test_reference = ?

                WHERE checkout_token = ?
            ");

            $stmt->bind_param(
                'ss',
                $reference,
                $bookingToken
            );

            $stmt->execute();
            $stmt->close();

            $currentStatus = 'Confirmed';
            $currentPaymentStatus = 'Successful';

            $isConfirmed = true;
            $isExpired = false;
        }
    }

    /* ======================================
       EXPIRE UNPAID BOOKING
    ====================================== */

    if (
        !$isConfirmed &&
        $isExpired &&
        $currentStatus === 'Pending'
    ) {

        $stmt = $conn->prepare("
            UPDATE bookings

            SET booking_status = 'Expired'

            WHERE booking_id = ?
              AND booking_status = 'Pending'
        ");

        $stmt->bind_param(
            'i',
            $bookingId
        );

        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE payments

            SET payment_status = 'Failed'

            WHERE payment_id = ?
              AND payment_status = 'Pending'
        ");

        $stmt->bind_param(
            'i',
            $viewPaymentId
        );

        $stmt->execute();
        $stmt->close();

        $currentStatus = 'Expired';
        $currentPaymentStatus = 'Failed';
    }

    $conn->commit();

} catch (Throwable $error) {

    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }

    error_log(
        'MyHome payment update: ' .
        $error->getMessage()
    );

    pay_error(
        'Unable to update the payment. ' .
        'Please check the PHP error log.'
    );
}

/* ==========================================
   REDIRECT AFTER POST
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header(
        'Location: payment_checkout.php?processed=1',
        true,
        303
    );

    exit;
}

/* ==========================================
   PAGE STATUS
========================================== */

$isSuccess = $isConfirmed;

$isExpired = (
    !$isSuccess &&
    (
        time() >= $expiresAt ||
        $currentStatus === 'Expired'
    )
);

$remaining = max(
    0,
    $expiresAt - time()
);

$_SESSION['myhome_payment_checkout']['booking_id']
    = $bookingId;

if ($isSuccess) {

    $_SESSION[
        'myhome_payment_checkout'
    ]['demo_status'] = 'simulated_success';

    $_SESSION[
        'myhome_payment_checkout'
    ]['demo_reference'] = $reference;
}

// Account name for the header, separate from the booking guest.
$checkoutAccountName = 'Guest';
$checkoutAvatar = '';
require_once __DIR__ . '/../includes/avatar.php';
try {
    $accountStmt = $conn->prepare('SELECT full_name, profile_image FROM users WHERE user_id = ? LIMIT 1');
    $accountStmt->bind_param('i', $customerId);
    $accountStmt->execute();
    $accountRow = $accountStmt->get_result()->fetch_assoc();
    $accountStmt->close();
    $checkoutAvatar = avatar_url($accountRow ?: [], '../');
    $checkoutAccountName = trim((string)($accountRow['full_name'] ?? '')) ?: 'Guest';
} catch (Throwable $ignored) {}
$checkoutInitial = function_exists('mb_substr') ? mb_substr($checkoutAccountName, 0, 1) : substr($checkoutAccountName, 0, 1);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>MyHome | Secure Payment</title>
<link rel="stylesheet" href="../css/currency.css">

<style>
:root {
    --navy: #102341;
    --gold: #f1c474;
    --cream: #faf7f3;
    --muted: #65758d;
    --border: #e9e4dd;
    --green: #18804b;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--cream);
    color: var(--navy);
    font-family: Arial, sans-serif;
    font-size: 13px;
}

a {
    color: inherit;
    text-decoration: none;
}

.header {
    height: 68px;
    background: white;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 max(
        20px,
        calc((100% - 1120px) / 2)
    );
}

.logo {
    font-family: Georgia, serif;
    font-size: 30px;
    font-weight: bold;
}

.container {
    max-width: 1070px;
    margin: 35px auto 60px;
    padding: 0 20px;
}

.heading {
    text-align: center;
    margin-bottom: 26px;
}

.eyebrow {
    color: #b67c2d;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 1.5px;
}

h1, h2 {
    font-family: Georgia, serif;
}

h1 {
    font-size: 35px;
    margin: 9px 0;
}

.subtitle {
    color: var(--muted);
    line-height: 1.7;
}

.layout {
    display: grid;
    grid-template-columns: 1.1fr .9fr;
    gap: 20px;
    align-items: start;
}

.card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 24px;
    box-shadow: 0 5px 20px rgba(16,35,65,.035);
}

.card h2 {
    margin: 0 0 18px;
    font-size: 22px;
}

.payment-heading {
    text-align: center;
}

.payment-method {
    font-family: Georgia, serif;
    font-size: 23px;
    font-weight: bold;
    margin: 10px 0;
}

.payment-description {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

.qr-container {
    width: 238px;
    height: 238px;
    border: 1px solid #e4e8ee;
    border-radius: 14px;
    margin: 24px auto 15px;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 15px;
}

.qr-pattern {
    width: 200px;
    height: 200px;
    display: grid;
    grid-template-columns: repeat(21, 1fr);
    grid-template-rows: repeat(21, 1fr);
    gap: 1px;
    position: relative;
}

.qr-cell {
    background: white;
}

.qr-cell.dark {
    background: var(--navy);
}

.qr-center {
    position: absolute;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    background: white;
    border: 2px solid var(--navy);
    border-radius: 6px;
    padding: 9px 13px;
    font-size: 11px;
    font-weight: bold;
    white-space: nowrap;
}

.qr-caption {
    text-align: center;
    color: #a16b25;
    font-size: 11px;
    line-height: 1.7;
}

.timer-box {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 16px;
    padding: 15px;
    margin: 20px 0;
    border-radius: 11px;
    background: #f2f5fa;
}

.timer-value {
    font-size: 22px;
    font-weight: bold;
    background: #ffe8c1;
    padding: 9px 15px;
    border-radius: 9px;
    font-variant-numeric: tabular-nums;
}

.pay-button {
    display: block;
    width: 100%;
    border: 0;
    background: var(--gold);
    color: var(--navy);
    padding: 16px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.pay-button:hover {
    background: #e9b65d;
}

.pay-button:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.dark-button {
    display: block;
    width: 100%;
    background: var(--navy);
    color: white;
    text-align: center;
    padding: 15px;
    margin-top: 15px;
    border-radius: 10px;
    font-weight: bold;
}

.dark-button:hover {
    background: #233b60;
}

.instructions {
    margin-top: 18px;
    background: #f4f6fa;
    padding: 18px;
    border-radius: 11px;
    line-height: 1.8;
}

.instructions ol {
    padding-left: 20px;
}

.checkout-summary {
    min-width: 0;
    --summary-ink: #29394f;
    --summary-muted: #52647a;
    --summary-rule: #d6e0eb;
}

.checkout-summary h2 {
    margin: 0 0 16px;
}

.checkout-summary .checkout-summary-property {
    padding: 14px 16px;
    background: #eaf0f6;
    border-radius: 14px;
    overflow-wrap: anywhere;
}

.checkout-summary-property h3 {
    margin: 0 0 4px;
    font-family: Fraunces, Georgia, serif;
    font-size: 21px;
    line-height: 1.25;
}

.checkout-summary-property p,
.checkout-summary .checkout-summary-details dt {
    color: var(--summary-muted);
    font-size: 12px;
}

.checkout-summary-property p {
    margin: 0;
}

.checkout-summary-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 16px;
    margin: 0;
    padding: 16px 0;
    border-bottom: 1px solid var(--summary-rule);
}

.checkout-summary-details .checkout-summary-wide {
    grid-column: 1 / -1;
}

.checkout-summary-details dd {
    margin: 3px 0 0;
    color: var(--summary-ink);
    font-weight: 600;
    overflow-wrap: anywhere;
}

.checkout-summary-charges {
    margin: 0;
    padding: 14px 0;
}

.checkout-summary-charges > div,
.checkout-summary-total {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 6px 16px;
}

.checkout-summary-charges > div + div {
    margin-top: 8px;
}

.checkout-summary-charges dd {
    margin: 0;
    font-weight: 700;
    white-space: nowrap;
}

.checkout-summary .checkout-summary-total {
    flex-wrap: wrap;
    align-items: center;
    padding: 14px 16px;
    border-radius: 14px;
    background: var(--summary-ink);
    color: #fff;
    font-weight: 700;
}

.checkout-summary .checkout-summary-total strong {
    color: inherit;
    font-size: clamp(22px, 2.4vw, 30px);
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}

.checkout-summary .checkout-summary-deposit {
    margin: 12px 0 0;
    color: var(--summary-muted);
    font-size: 12px;
    line-height: 1.5;
}

.notice {
    background: #f1f4f8;
    color: #52647e;
    padding: 16px;
    margin-top: 18px;
    border-radius: 11px;
    line-height: 1.8;
}

.success-section,
.expired-section {
    text-align: center;
    padding: 25px 10px;
}

.success-icon {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    background: #e8f7ed;
    color: var(--green);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 18px;
    font-size: 37px;
}

.success-title,
.expired-title {
    font-family: Georgia, serif;
    font-size: 27px;
    font-weight: bold;
}

.success-description {
    color: var(--muted);
    line-height: 1.8;
    margin: 14px auto 20px;
}

.reference-box {
    background: #edf8f0;
    color: #1c7445;
    border-radius: 11px;
    padding: 18px;
    line-height: 2;
}

.expired-icon {
    font-size: 45px;
    margin-bottom: 15px;
}

.expired-description {
    color: #a43b42;
    background: #fff0f1;
    padding: 17px;
    border-radius: 11px;
    margin: 20px 0;
    line-height: 1.8;
}

.processing-overlay {
    position: fixed;
    inset: 0;
    background: rgba(16,35,65,.68);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
}

.processing-card {
    width: 90%;
    max-width: 370px;
    background: white;
    padding: 38px;
    border-radius: 17px;
    text-align: center;
}

.spinner {
    width: 45px;
    height: 45px;
    margin: 0 auto 22px;
    border: 4px solid #e5eaf0;
    border-top-color: #d9a34f;
    border-radius: 50%;
    animation: spin .8s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

.hidden {
    display: none !important;
}

@media (max-width: 850px) {
    .layout {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 520px) {
    h1 {
        font-size: 28px;
    }

    .card {
        padding: 17px;
    }

    .header {
        padding: 0 18px;
    }
}

/* MyHome unified booking/payment design — visual changes only */
:root{--cream:#F3F3F3;--navy:#0A0F1C;--text:#0A0F1C;--border:#e3e5e9;--muted:#697386;--primary:#0A0F1C}
html{background:#F3F3F3}
body{background:#F3F3F3!important;color:#0A0F1C!important;font-family:Inter,Arial,sans-serif!important}
body h1,body h2,body h3,body .page-heading h1{font-family:Fraunces,Georgia,serif!important;color:#0A0F1C}
body .container{width:calc(100% - 48px)!important;max-width:1480px!important;margin:0 auto!important;padding:28px 0 64px!important;box-sizing:border-box}
body .booking-layout,body .layout{display:grid!important;grid-template-columns:minmax(0,1.65fr) minmax(310px,.9fr)!important;gap:24px!important;align-items:start!important}
body .card{background:#fff!important;border:1px solid #e9eaed!important;border-radius:24px!important;box-shadow:0 8px 28px rgba(10,15,28,.045)!important;min-width:0}
body input,body select,body textarea,body .form-control{border-radius:13px!important;border-color:#e2e4e8!important;box-sizing:border-box;max-width:100%}
body button,body .btn,body input[type=submit]{border-radius:999px!important}
body .topbar,body .header{background:#F3F3F3!important;border-bottom:1px solid #e7e8eb!important}
body .summary-card,body .summary{min-width:0!important}
body .summary-card img,body .summary img{max-width:100%;object-fit:cover}
body .checkout-area button,body .checkout-area .btn,body .summary button[type=submit]{background:#0A0F1C!important;color:#fff!important}
body .card-logos img{max-width:100%;object-fit:contain}
@media(max-width:850px){body .booking-layout,body .layout{grid-template-columns:minmax(0,1fr)!important}body .container{width:calc(100% - 28px)!important;padding:20px 0 44px!important}}


/* MyHome Step 3: prototype-aligned confirmation and printable receipt */
body.mh-success{background:#f3f3f3!important;color:#0c1426;font-family:'DM Sans',Arial,sans-serif}
.mh-success .header{background:#101a2b!important;color:white!important;padding:20px max(24px,calc((100vw - 1160px)/2))!important}
.mh-success .container{max-width:1120px!important}
.mh-success .heading{background:transparent!important;text-align:left!important;padding:18px 0!important}
.mh-success .heading h1{font-family:Georgia,serif!important;font-size:clamp(32px,4vw,50px)!important;color:#101a2b!important}
.mh-success .layout{display:block!important}
.mh-success .layout>.card:first-child{max-width:none!important;width:100%!important;background:white!important;border-radius:18px!important;box-shadow:0 8px 28px #101a2b0b!important;padding:32px!important}
.mh-success .success-section{max-width:100%!important;text-align:left!important}
.mh-success .success-icon{width:64px!important;height:64px!important;border-radius:50%!important;background:#e7f7ef!important;color:#17834c!important;display:grid!important;place-items:center!important;font-size:35px!important;margin:0 0 16px!important}
.mh-success .success-title{font-family:Georgia,serif!important;font-size:30px!important;color:#101a2b!important}
.mh-success .reference-box{background:#f3f3f3!important;border-radius:14px!important;padding:22px!important;line-height:2!important;margin:24px 0!important}
.mh-success .dark-button{display:inline-block!important;margin:8px 8px 8px 0!important;border-radius:999px!important;padding:14px 22px!important;background:#101a2b!important;color:white!important;text-decoration:none!important}
.mh-success .mh-receipt-btn{border:1px solid #101a2b;background:white;color:#101a2b;border-radius:999px;padding:14px 22px;cursor:pointer;font:inherit;font-weight:700;margin:8px 8px 8px 0}
.mh-success .mh-step3-banner{background:linear-gradient(110deg,#101a2b,#354258);color:white;padding:30px;border-radius:18px;margin:0 0 22px}
.mh-success .mh-step3-progress{font-size:13px;letter-spacing:.02em;opacity:.85;margin-bottom:12px}
.mh-success .mh-step3-banner h2{font:700 32px Georgia,serif;margin:0 0 10px;color:white}
.mh-success .mh-step3-banner p{margin:0;color:#e4e8f0}
.mh-success .layout>.card:nth-child(2){margin-top:18px!important}
.mh-processing{position:fixed;inset:0;z-index:99999;background:#f3f3f3;display:flex;align-items:center;justify-content:center;text-align:center;color:#101a2b}
.mh-processing[hidden]{display:none!important}.mh-processing .spin{width:48px;height:48px;border:4px solid #d9dfe6;border-top-color:#101a2b;border-radius:50%;animation:mhspin .8s linear infinite;margin:0 auto 24px}@keyframes mhspin{to{transform:rotate(360deg)}}

.demo-panel{background:#f3f3f3;border:1px solid #e3e5e9;border-radius:18px;padding:24px;text-align:center;margin:20px 0;color:#0a0f1c}
.demo-label{font-size:10px;letter-spacing:1.2px;font-weight:700;color:#697386}.demo-amount{font-size:32px;font-weight:700;margin:12px 0 20px}.demo-brand{font-size:20px;font-weight:700}.demo-brand.tng{color:#0066b3}.demo-brand.boost{color:#d71939}.demo-brand.duitnow{color:#a90059}.demo-panel p{line-height:1.6;color:#596273}.demo-panel .qr-container{background:white}.demo-card{max-width:320px;margin:15px auto;background:#171717;color:white;border-radius:18px;padding:25px;text-align:left;display:grid;gap:25px}.demo-card strong{font-size:21px;letter-spacing:2px}.demo-panel label{display:block;text-align:left;margin-bottom:8px;font-weight:700}.demo-panel select{width:100%;padding:14px;background:white;border:1px solid #ccc;font:inherit}.pay-button{background:#0a0f1c;color:white}.pay-button:hover{background:#333}

.wallet-demo{max-width:340px;margin:auto;--wallet:#0066b3}.wallet-demo.boost{--wallet:#d71939}.wallet-number,.wallet-pin{background:white;border:1px solid #ddd;border-radius:12px;padding:15px;margin:0 0 18px;text-align:center;font-size:18px}.wallet-pin{letter-spacing:6px;color:var(--wallet);font-weight:bold}.wallet-keys{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}.wallet-keys button{background:white;border:1px solid #ddd;padding:13px;font-size:19px;color:var(--wallet);cursor:pointer}.wallet-keys button:hover{border-color:var(--wallet)}

/* Mountain header: active checkout only. */
body:not(.mh-success) .header.mh-checkout-hero{height:144px;align-items:flex-start;padding:22px clamp(20px,3.5vw,64px);background:linear-gradient(rgba(10,15,28,.34),rgba(10,15,28,.34)),url('../assets/mount-kinabalu.png') center 43%/cover no-repeat!important;background-color:#354258!important;color:white;border:0!important;gap:20px}
.mh-checkout-logo{display:flex;align-items:center;font:700 26px Georgia,serif;color:white}.mh-checkout-logo img{width:auto;height:32px;max-width:180px;object-fit:contain}.mh-checkout-account{display:flex;align-items:center;gap:12px;font-weight:600;color:white}.mh-checkout-avatar{display:grid;place-items:center;width:32px;height:32px;border-radius:50%;background:#f3f3f3;color:#0a0f1c;flex-shrink:0}.mh-checkout-account span:last-child{overflow-wrap:anywhere;max-width:180px}
body:not(.mh-success) .heading{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
@media(max-width:520px){body:not(.mh-success) .header.mh-checkout-hero{height:120px;padding:18px 16px}.mh-checkout-logo img{max-width:120px;height:27px}.mh-checkout-account{gap:7px;font-size:12px}.mh-checkout-account span:last-child{max-width:95px}}

/* Light glass expiry dialog; existing checkout remains visible. */
.mh-expiry{position:fixed;inset:0;z-index:100001;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(10,15,28,.24);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);animation:mhExpiryIn .25s ease-out}
.mh-expiry[hidden]{display:none!important}
.mh-expiry-card{width:min(100%,520px);padding:32px 28px;border:1px solid rgba(255,255,255,.95);border-radius:26px;background:rgba(255,255,255,.72);box-shadow:0 18px 60px rgba(10,15,28,.14);text-align:center;color:#0a0f1c;backdrop-filter:blur(12px)}
.mh-expiry-icon{display:grid;place-items:center;width:68px;height:68px;margin:0 auto 18px;border-radius:50%;background:#f5dfe0;color:#bc4545}
.mh-expiry-card h2{font-size:clamp(26px,4vw,34px);margin:0 0 12px;font-weight:700}
.mh-expiry-card p{font-size:15px;line-height:1.6;color:#596273;margin:0 0 26px}
.mh-expiry-return{display:block;background:#0a0f1c;color:white;border-radius:999px;padding:15px 20px;font-size:15px;font-weight:600;text-decoration:none}
.mh-expiry-return:hover{background:#252b38}.mh-expiry-return:focus-visible{outline:3px solid #697386;outline-offset:4px}
body.mh-expired{overflow:hidden}@keyframes mhExpiryIn{from{opacity:0}to{opacity:1}}@media(prefers-reduced-motion:reduce){.mh-expiry{animation:none}}

/* Active checkout: clear panels, original mountain header retained. */
body:not(.mh-success) .container{max-width:1200px!important}
body:not(.mh-success) .layout{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr)!important;gap:24px!important}
body:not(.mh-success) .layout>.card{background:rgba(255,255,255,.18)!important;border:1px solid #d8dadd!important;box-shadow:none!important;padding:clamp(18px,2.5vw,32px);border-radius:24px!important}
body:not(.mh-success) .demo-panel{background:transparent;border:0;padding:4px 0;margin:12px 0;color:#0a0f1c}
body:not(.mh-success) .demo-amount{font-size:36px;margin:8px 0 18px;letter-spacing:-1px}
.mh-duitnow-art{display:block;width:min(100%,300px);height:auto;margin:0 auto 12px;border-radius:16px}
body:not(.mh-success) .timer-box{background:transparent;border:1px solid #d8dadd;border-radius:16px;margin:16px 0;padding:12px;justify-content:space-between}
body:not(.mh-success) .timer-value{background:#fce5ec;color:#a90049;font-size:20px}
body:not(.mh-success) .notice{background:transparent;border:1px solid #d8dadd;color:#596273;padding:13px;margin-top:14px}
body:not(.mh-success) .notice p{margin:7px 0 0}
body:not(.mh-success) .payment-description{margin:8px 0;color:#596273}
body:not(.mh-success) .pay-button{padding:16px;background:#0a0f1c;color:white}
@media(max-width:850px){body:not(.mh-success) .layout{grid-template-columns:minmax(0,1fr)!important}}

.mh-account-link{display:flex;align-items:center;gap:9px;color:white;text-decoration:none}.mh-account-link:hover,.mh-checkout-account .currency-trigger:hover{opacity:.8}.mh-checkout-avatar img{width:100%;height:100%;object-fit:cover;border-radius:50%}.mh-checkout-account .currency-trigger{color:white;background:transparent;border:0;cursor:pointer;font:inherit;white-space:nowrap}.mh-account-link:focus-visible{outline:2px solid white;outline-offset:4px;border-radius:8px}.currency-dialog{z-index:100002}.mh-expired .currency-dialog{display:none!important}

.wallet-demo #walletNumber,.wallet-demo #walletPin{display:block;box-sizing:border-box;width:100%;height:50px;padding:0 15px;margin:0 0 18px;border:1px solid #dadde3;border-radius:12px;background:#fff;text-align:center;font-family:inherit;font-size:16px;font-weight:400;letter-spacing:normal;}
.wallet-demo #walletNumber::placeholder,.wallet-demo #walletPin::placeholder{font-size:16px;font-weight:400;letter-spacing:normal;}

</style>

<link rel="stylesheet" href="../css/currency.css">
<style>
body .mh-unified-header {
    box-sizing:border-box!important;
    display:grid!important;
    grid-template-columns:minmax(0,1fr) auto minmax(0,1fr)!important;
    align-items:center!important;
    gap:12px!important;
    height:auto!important;
    min-height:0!important;
    padding:10px clamp(12px,2.5vw,32px)!important;
    color:#fff!important;
    font:14px Inter,Arial,sans-serif!important;
    position:relative!important;
    z-index:20;
}
.mh-unified-header a {text-decoration:none!important;color:#fff!important}
.mh-u-logo {display:flex;align-items:center;min-width:0}
.mh-u-logo img {width:164px;max-width:100%;height:42px;object-fit:contain;object-position:left center}
.mh-u-nav {
    display:flex!important;
    align-items:center;
    gap:4px;
    padding:4px;
    border:1px solid #ffffff65;
    border-radius:999px;
    background:#ffffff35;
    box-sizing:border-box;
    white-space:nowrap;
}
.mh-u-nav a {padding:9px 13px;border-radius:999px;font-size:14px;font-weight:500}
.mh-u-nav a.active,.mh-u-nav a:hover {background:#ffffff45}
.mh-u-right {display:flex;justify-content:flex-end;align-items:center;gap:10px;min-width:0;white-space:nowrap}
.mh-u-right .currency-trigger {background:none!important;border:0!important;color:#fff!important;font:inherit!important;cursor:pointer;padding:8px!important}
.mh-u-account {display:flex;align-items:center;min-width:0;gap:8px;border:1px solid #ffffff65;border-radius:999px;background:#ffffff20;padding:6px 12px;box-sizing:border-box;font-weight:500}
.mh-u-avatar {display:grid;place-items:center;width:30px;height:30px;border-radius:50%;background:#fff;color:#0a0f1c;overflow:hidden;font-weight:700;flex-shrink:0}
.mh-u-avatar img {width:100%;height:100%;object-fit:cover}
.mh-u-account:hover {background:#ffffff40}
.mh-u-name {min-width:0;max-width:140px;overflow:hidden;text-overflow:ellipsis}
@media(max-width:850px) {
    body .mh-unified-header {grid-template-columns:minmax(0,1fr) auto!important;gap:8px!important}
    .mh-u-nav {grid-row:2;grid-column:1/-1;justify-self:center;max-width:100%;overflow-x:auto}
    .mh-u-right {grid-row:1;grid-column:2}
    .mh-u-nav a {padding:8px 11px}
}
@media(max-width:480px) {
    .mh-u-logo img {width:120px}
    .mh-u-name {max-width:68px}
    .mh-u-account {padding:5px 8px}
    .mh-u-right {gap:4px}
    .mh-u-nav a {font-size:12px;padding:8px 7px}
}

#mhProcessing,#processingOverlay:not(.hidden){position:fixed!important;inset:0!important;z-index:999999!important;display:flex!important;align-items:center;justify-content:center;background:#0a0f1c!important;color:#fff!important;text-align:center}#mhProcessing[hidden],#processingOverlay.hidden{display:none!important}#processingOverlay .processing-card{background:transparent!important;border:0!important;box-shadow:none!important;color:white!important}#mhProcessing h2,#processingOverlay h2{color:white!important;font-family:Fraunces,Georgia,serif}#mhProcessing p,#processingOverlay p{color:#d1d5db!important}.mh-load-logo{width:100px;height:100px;display:block;margin:0 auto 24px}.mh-load-logo path{stroke-dasharray:100;animation:mhLoadDraw 1.5s ease-in-out infinite}@keyframes mhLoadDraw{0%{stroke-dashoffset:100}65%,100%{stroke-dashoffset:0}}@media(prefers-reduced-motion:reduce){.mh-load-logo path{animation:none}}
</style>
<style>
.demo-panel .mh-card-fields{width:100%;max-width:340px;margin:0 auto;text-align:left}
.demo-panel .mh-card-fields label{display:block;font-size:14px;font-weight:600;margin:0 0 18px;min-width:0;text-align:left}
.demo-panel .mh-card-fields input{display:block!important;width:100%!important;min-width:0;box-sizing:border-box;height:50px!important;border:1px solid #dadde3!important;border-radius:12px!important;background:#fff!important;padding:0 15px!important;margin:7px 0 0!important;font:400 16px Inter,Arial,sans-serif!important;color:#0a0f1c;text-align:center}
.mh-card-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.demo-panel .mh-card-fields .mh-test-note{font-size:12px;margin:0 0 18px;text-align:center}@media(max-width:420px){.mh-card-row{grid-template-columns:1fr}}

.demo-panel .mh-fpx-fields select{display:block;width:100%;height:50px;box-sizing:border-box;border:1px solid #dadde3;border-radius:12px;background:#fff;color:#0a0f1c;padding:0 15px;font:400 16px Inter,Arial,sans-serif;margin-top:8px}
.demo-panel .mh-fpx-fields .mh-fpx-note{font-size:12px;line-height:1.5;margin:0 0 18px;text-align:left}
.demo-panel .mh-fpx-fields .mh-fpx-password{position:relative;margin-top:-10px;margin-bottom:18px}
.demo-panel .mh-fpx-password input{padding-right:48px!important}
.mh-fpx-password button{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:36px;height:36px;border:0;background:transparent;color:#0a0f1c;cursor:pointer;display:grid;place-items:center}
.mh-fpx-password svg{width:21px;height:21px}.mh-eye-slash{display:none}.mh-fpx-password button.visible .mh-eye-slash{display:block}
</style>
<link rel="stylesheet" href="../css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="../css/module-three-layer.css?v=2">
<link rel="stylesheet" href="../css/transaction-refined.css?v=20261128d">
<?php if ($isSuccess): ?>
<style>
html body.mh-module-theme.mh-transaction.mh-success .mh-unified-header {
    align-items: center !important;
    height: auto !important;
    min-height: 0 !important;
    padding: 10px clamp(12px, 2.5vw, 32px) !important;
}

html body.mh-module-theme.mh-transaction.mh-success .container {
    width: min(940px, calc(100% - 24px)) !important;
    max-width: none !important;
    min-height: 0 !important;
    margin: 22px auto 32px !important;
    padding: 0 !important;
    background: transparent !important;
    border: 0 !important;
    backdrop-filter: none !important;
}

.mh-success .layout {
    display: block !important;
    width: 100%;
    max-width: none;
}

html body.mh-module-theme.mh-transaction.mh-success .card.mh-confirm-card {
    padding: clamp(18px, 3vw, 34px) !important;
    background: #f8fbff !important;
    color: #29394f !important;
    font: 14px/1.4 Inter, Arial, sans-serif;
    box-shadow: 0 12px 34px #162d4738 !important;
}

.mh-confirm-heading {
    display: flex;
    align-items: center;
    gap: 14px;
    padding-bottom: 20px;
    border-bottom: 1px solid #cfdae6;
}

.mh-confirm-tick {
    display: grid;
    place-items: center;
    flex: 0 0 48px;
    height: 48px;
    border-radius: 50%;
    background: #e5f4eb;
    color: #26744e;
}

.mh-confirm-tick svg {
    width: 25px;
    height: 25px;
}

.mh-confirm-heading h1 {
    margin: 0;
    font: 700 clamp(25px, 3vw, 36px)/1.15 Fraunces, Georgia, serif;
}

.mh-confirm-ref {
    margin: 5px 0 0;
    font-size: 13px;
}

.mh-confirm-summary {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 24px;
    padding: 22px 0;
}

.mh-confirm-summary > * {
    min-width: 0;
}

.mh-confirm-property {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 60px;
    overflow-wrap: anywhere;
}

.mh-confirm-property img {
    width: 76px;
    height: 60px;
    flex: none;
    border-radius: 10px;
    object-fit: cover;
}

.mh-confirm-summary h2 {
    margin: 0 0 4px;
    font: 700 20px/1.2 Fraunces, Georgia, serif;
}

.mh-confirm-property p {
    margin: 0;
}

.mh-confirm-dates,
.mh-confirm-amounts {
    display: grid;
    margin: 15px 0 0;
}

.mh-confirm-dates {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px;
}

.mh-confirm-dates dt {
    margin-bottom: 3px;
    color: #4a5c70;
    font-size: 12px;
}

.mh-confirm-dates dd,
.mh-confirm-amounts dd {
    margin: 0;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.mh-confirm-payment {
    padding-left: 24px;
    border-left: 1px solid #cfdae6;
}

.mh-confirm-amounts {
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 10px 14px;
}

.mh-confirm-amounts dd {
    text-align: right;
}

.mh-confirm-total {
    padding-top: 9px;
    border-top: 1px solid #cfdae6;
    font-size: 17px;
    font-weight: 700;
}

.mh-confirm-refund {
    margin: 10px 0 0;
    font-size: 12px;
    line-height: 1.55;
}

.mh-confirm-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 9px 18px;
    padding-top: 16px;
    border-top: 1px solid #cfdae6;
}

.mh-confirm-footer :is(a,button) {
    color: #29394f;
    font: 600 14px Inter, Arial, sans-serif;
}

.mh-confirm-footer :is(button,.mh-confirm-bookings) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 44px;
    padding: 8px 17px;
    border: 1px solid #29394f;
    border-radius: 999px;
    background: #fff;
    text-decoration: none;
}

.mh-confirm-footer .mh-confirm-receipt {
    background: #29394f;
    color: #fff;
    cursor: pointer;
}

.mh-confirm-footer .mh-confirm-receipt:hover {
    background: #40536b;
}

.mh-confirm-footer .mh-confirm-bookings:hover {
    background: #e6edf5;
}

.mh-confirm-footer :is(a,button):focus-visible {
    outline: 2px solid #40536b;
    outline-offset: 3px;
}

.mh-confirm-footer small {
    margin-left: auto;
    color: #4a5c70;
}


.mh-receipt-dialog {
    width: min(720px, calc(100% - 28px));
    max-width: none;
    max-height: min(760px, calc(100dvh - 32px));
    margin: auto;
    padding: 0;
    border: 1px solid #d6e0ea;
    border-radius: 22px;
    background: #fff;
    color: #29394f;
    box-shadow: 0 24px 70px #13294355;
    overflow: hidden;
    font: 14px/1.45 Inter, Arial, sans-serif;
}

.mh-receipt-dialog[open] {
    display: flex;
    flex-direction: column;
}

.mh-receipt-dialog::backdrop {
    background: #0a1528aa;
    backdrop-filter: blur(4px);
}

body:has(.mh-receipt-dialog[open]) {
    overflow: hidden;
}

.mh-receipt-heading,
.mh-receipt-content,
.mh-receipt-actions {
    padding-inline: clamp(16px, 3.5vw, 28px);
}

.mh-receipt-heading {
    padding-block: 18px 15px;
    border-bottom: 1px solid #d9e3ed;
}

.mh-receipt-heading h2 {
    margin: 0;
    font: 700 clamp(23px, 4vw, 30px)/1.2 Fraunces, Georgia, serif;
}

.mh-receipt-heading p {
    margin: 4px 0 0;
    color: #4a5c70;
}

.mh-receipt-content {
    min-height: 0;
    overflow: auto;
    overscroll-behavior: contain;
    padding-block: 16px 18px;
}

.mh-receipt-columns {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.mh-receipt-group {
    min-width: 0;
}

.mh-receipt-group h3 {
    margin: 0 0 8px;
    font: 700 17px/1.25 Fraunces, Georgia, serif;
}

.mh-receipt-list {
    margin: 0;
}

.mh-receipt-list > div {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr);
    align-items: start;
    gap: 5px 10px;
    padding: 6px 0;
    border-bottom: 1px solid #e6edf4;
    overflow-wrap: anywhere;
}

.mh-receipt-list dt {
    color: #4a5c70;
}

.mh-receipt-list dd {
    margin: 0;
    text-align: right;
    font-weight: 650;
}

.mh-receipt-list .mh-receipt-total {
    margin-top: 8px;
    padding: 9px 10px;
    border: 0;
    border-radius: 10px;
    background: #e8eff7;
    font-size: 16px;
    font-weight: 700;
}

.mh-receipt-total dt {
    color: inherit;
}

.mh-receipt-note {
    margin: 14px 0 0;
    color: #4a5c70;
    font-size: 12px;
}

.mh-receipt-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 10px;
    padding-block: 12px;
    border-top: 1px solid #d9e3ed;
}

.mh-receipt-actions :is(.mh-receipt-close,.mh-receipt-print) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 90px;
    min-height: 42px;
    padding: 8px 17px;
    border: 1px solid #29394f;
    border-radius: 999px;
    text-decoration: none;
    font: 650 14px Inter, Arial, sans-serif;
}

.mh-receipt-actions .mh-receipt-close {
    background: #fff;
    color: #29394f;
    cursor: pointer;
}

.mh-receipt-actions .mh-receipt-print {
    background: #29394f;
    color: #fff;
}

.mh-receipt-actions .mh-receipt-close:hover { background: #e8eff7; }
.mh-receipt-actions .mh-receipt-print:hover { background: #40536b; }
.mh-receipt-actions :is(a,button):focus-visible {
    outline: 2px solid #536e8b;
    outline-offset: 2px;
}

@media (max-width: 580px) {
    .mh-receipt-columns {
        grid-template-columns: 1fr;
        gap: 16px;
    }
}

@media (max-width: 620px) {
    .mh-confirm-summary {
        grid-template-columns: 1fr;
        gap: 17px;
    }

    .mh-confirm-payment {
        padding: 17px 0 0;
        border-top: 1px solid #cfdae6;
        border-left: 0;
    }

    .mh-confirm-footer small {
        width: 100%;
        margin-left: 0;
    }
}
</style>
<?php endif; ?>
</head>

<body class="mh-module-theme mh-transaction <?= $isSuccess ? 'mh-success' : ($isExpired ? 'mh-expired' : '') ?>">

<?php if ($isSuccess && isset($_GET['processed'])): ?>
<div class="mh-processing" id="mhProcessing"><div><svg class="mh-load-logo" viewBox="0 0 120 120" aria-hidden="true"><g fill="none" stroke="white" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"><path pathLength="100" d="M16 106 L16 24 L43 51 L77 17 L104 44"/><path pathLength="100" d="M104 24 L104 106"/></g><circle cx="60" cy="100" r="8" fill="#EC6940"/></svg><h2>Processing your payment...</h2><p>Please wait while we confirm your booking.</p></div></div>
<script>window.addEventListener('DOMContentLoaded',function(){setTimeout(function(){var e=document.getElementById('mhProcessing');if(e)e.hidden=true;history.replaceState(null,'',location.pathname)},1600)})</script>
<?php endif; ?>
<header class="mh-unified-header" <?= $isExpired ? 'inert' : '' ?>>
<a href="../index.php" class="mh-u-logo"><img src="../assets/myhome-logo-transparent.png" alt="MyHome"></a>
<nav class="mh-u-nav" aria-label="Main navigation"><a href="../index.php">Home</a><a<?= $isSuccess ? '' : ' class="active"' ?> href="../accommodation/stays.php">Stays</a><a href="../customer/history.php">My Bookings</a><a href="../index.php#contact">Contact</a><a href="../index.php#help">Help</a></nav>
<div class="mh-u-right"><button type="button" class="currency-trigger" data-currency-open aria-label="Choose currency">MYR ▾</button><a class="mh-u-account" href="../customer/profile.php" aria-label="Manage account"><span class="mh-u-avatar"><?php if (!empty($checkoutAvatar)): ?><img src="<?= pay_e($checkoutAvatar) ?>" alt="" onerror="this.style.display='none';this.nextElementSibling.hidden=false"><span hidden><?= pay_e(strtoupper(substr((string)$checkoutAccountName, 0, 1))) ?></span><?php else: ?><?= pay_e(strtoupper(substr((string)$checkoutAccountName, 0, 1))) ?><?php endif; ?></span><span class="mh-u-name"><?= pay_e($checkoutAccountName) ?></span></a></div>
</header>


<main class="container" <?= $isExpired ? 'inert' : '' ?>>

    <?php if (!$isSuccess): ?>
    <div class="heading">
        <div class="eyebrow">MYHOME · PAYMENT</div>
        <h1>Complete Your Payment</h1>
        <p class="subtitle">Complete payment within 15 minutes to confirm your booking.</p>
    </div>
    <?php endif; ?>

    <div class="layout">

        <!-- LEFT PAYMENT SECTION -->

        <section class="card<?= $isSuccess ? ' mh-confirm-card' : '' ?>">

            <?php if ($isSuccess): ?>

                <header class="mh-confirm-heading">
                    <span class="mh-confirm-tick" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m5 12 4 4L19 6"/>
                        </svg>
                    </span>
                    <div>
                        <h1>You're all booked!</h1>
                        <p class="mh-confirm-ref">Booking reference <strong>#<?= (int)$bookingId ?></strong></p>
                    </div>
                </header>

                <div class="mh-confirm-summary">
                    <div>
                        <div class="mh-confirm-property">
                            <?php
                            $mhCover = (string)($property['cover_image'] ?? $property['image_path'] ?? '');
                            $mhCover = preg_replace('~^(?:\.\./|/)+~', '', $mhCover);
                            ?>
                            <?php if ($mhCover !== '' && strpos($mhCover, '..') === false && is_file(__DIR__ . '/../' . $mhCover)): ?>
                                <img src="../<?= pay_e($mhCover) ?>" alt="">
                            <?php endif; ?>
                            <div>
                                <h2><?= pay_e($accommodationName) ?></h2>
                                <?php if ($roomName !== ''): ?><p><?= pay_e($roomName) ?></p><?php endif; ?>
                            </div>
                        </div>
                        <dl class="mh-confirm-dates">
                            <div><dt><?= ($property['rental_period'] ?? '') === 'Monthly' ? 'Move-in' : 'Check-in' ?></dt><dd><?= pay_e(pay_date($checkIn)) ?></dd></div>
                            <div><dt><?= ($property['rental_period'] ?? '') === 'Monthly' ? 'Move-out' : 'Check-out' ?></dt><dd><?= pay_e(pay_date($checkOut)) ?></dd></div>
                            <div><dt>Duration</dt><dd><?= pay_e($stayDuration) ?></dd></div>
                            <div><dt>Guests</dt><dd><?= (int)$guests ?> <?= $guests === 1 ? 'guest' : 'guests' ?></dd></div>
                        </dl>
                    </div>
                    <div class="mh-confirm-payment">
                        <h2>Payment summary</h2>
                        <dl class="mh-confirm-amounts">
                            <dt>Accommodation charges</dt><dd><?= pay_rm($total) ?></dd>
                            <?php if ($securityDeposit > 0): ?><dt>Refundable deposit</dt><dd><?= pay_rm($securityDeposit) ?></dd><?php endif; ?>
                            <dt class="mh-confirm-total">Total paid</dt><dd class="mh-confirm-total"><?= pay_rm($totalPayable) ?></dd>
                        </dl>
                        <?php if ($securityDeposit > 0): ?>
                            <p class="mh-confirm-refund">The deposit is returned to your original payment account within 14 days after checkout confirmation, subject to applicable deductions.</p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="mh-confirm-footer">
                    <button type="button" class="mh-confirm-receipt" id="mhViewReceipt" aria-haspopup="dialog" aria-controls="mhReceipt">View Receipt</button>
                    <a class="mh-confirm-bookings" href="../customer/history.php">My Bookings</a>
                    <a href="../index.php">Return to Homepage</a>
                    <small>Demo payment</small>
                </div>

            <?php else: ?>

                <!-- ACTIVE PAYMENT -->

                <div
                    id="activePayment"
                    class=""
                >

                    <div class="payment-heading">

                        <div class="payment-method">
                            <?php if ($method === 'boost' && is_file(__DIR__ . '/../assets/boost.png')): ?><img src="../assets/boost.png" alt="" style="width:76px;height:auto;max-height:44px;object-fit:contain;vertical-align:middle;margin-right:10px"><?php endif; ?>
                            <?php if ($method === 'tng' && is_file(__DIR__ . '/../assets/tng.png')): ?><img src="../assets/tng.png" alt="Touch n Go eWallet" style="display:block;width:76px;height:76px;object-fit:contain;margin:0 auto 12px"><?php endif; ?>
                            <?= pay_e($methodName) ?>
                        </div>

                        <p class="payment-description">
                            Confirm the simulated payment before the timer ends.
                        </p>

                    </div>

                    <div class="demo-panel">
                        <div class="demo-amount summary-price"><?= pay_rm($totalPayable) ?></div>
                        <?php if ($method === 'duitnow'): ?>
                            <img class="mh-duitnow-art" src="data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAICAgICAQICAgIDAgIDAwYEAwMDAwcFBQQGCAcJCAgHCAgJCg0LCQoMCggICw8LDA0ODg8OCQsQERAOEQ0ODg7/2wBDAQIDAwMDAwcEBAcOCQgJDg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg4ODg7/wAARCAMfAtADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD99xnsOlL0oOQaB780AHXrS5OD/jSZ+XFRzSx29vJLPIsUSKWd3YBVA6kk9B70DSbdkSc/jS5xjn6818a/FD9tv4S+Ar650rQ5J/iBrcRKvFpDqLWNh2a4b5T/AMADV8deIf8AgoR8Vr66kXw94a8O+H7X+DzopbuUf8CLqv8A47UOcUfrmUeGfGGcUlWp4f2cHs6jUL/J+98+Wx+x2R6j86Mr2I/Ovw2b9uT9oRpCV1zRkB6AaBDx+dIP24v2hs869o3/AIIIaOaJ9h/xBXi3/n5R/wDA5f8AyB+5W4A4BAH1oyM/eH51+G3/AA3D+0MTxr2j/wDgggo/4bh/aGx/yHtHz/2AIP8ACjmiP/iCnFv/AD8o/wDgUv8A5A/cnI45A/GglcjDD86/DT/huH9obkf2/o+f+wBB/hSD9uL9oYZzr2j/APggg/wo5kH/ABBTi3/n5R/8Dl/8gfuZkdiPzo3D+8Pzr8Nf+G4v2hc/8h7R/wDwQQf4Uo/bh/aF/wCg9o//AIIIaOZB/wAQU4t/5+Uf/Apf/IH7kkg/xAfjQCO7D86/Dc/txftCAD/ie6N/4IIaZ/w3H+0N317R/wDwQQ0+ZB/xBTi3/n5R/wDApf8AyB+5m4f3h+dJlcnkfnX4bf8ADcf7Qv8A0HdH/wDBBDR/w3D+0Nn/AJD2j4/7AEH+FHMg/wCIKcW/8/KP/gcv/kD9ycgj7wH40ZB6sOnrX4cD9uH9oQD/AJDujn/uAQ0h/bh/aF7a7o//AIIIaXNEX/EFeLf+flH/AMDl/wDIH7jggH7w/OlyPUE/Wvw3H7cP7Q3H/E+0f/wQQ0o/bh/aFx/yHtH/APBBDRzIf/EFeLf+flH/AMDl/wDIH7jgjP3h+dBK+oP41+HQ/bg/aExzrujn/uAw00/tw/tC5P8AxPtG/wDBBDRzIP8AiCvFv/Pyj/4FL/5A/cbIzyw/OlyMfeA/Gvw4/wCG4f2hMf8AId0f/wAEENIf24/2hMca9o//AIIIaOZB/wAQU4t/5+Uf/Apf/IH7kEjswz35oyP7wz65r8Nf+G4v2hs/8h7R/b/iQQ0v/DcP7Q23/kO6P/4IIafMg/4gpxb/AM/KP/gcv/kD9ycj+8PzpCR2YfnX4Z/8Nw/tD5/5D+jjP/Uvwf4U8ftw/tDY/wCQ9o//AIIIKOZB/wAQU4t/5+Uf/Apf/IH7k5A/iH1zTsjb94fnX4Zt+3D+0MDka9o//ggg/wAKQ/tx/tDf9B7R/wDwQQf4UuZC/wCIK8W/8/KP/gcv/kD9ywRn7wA+tGRtxkfnX4Zf8Nx/tDf9B7R//BBB/hTh+3H+0Nj/AJD2j/8Aggg/wo5oh/xBXi3/AJ+Uf/A5f/IH7l54+8Pzo+XPUfnX4bf8NxftDf8AQe0f/wAEENH/AA3F+0N/0HdGz/2AIaOZD/4gpxb/AM/KP/gUv/kD9yuMffH50ZGRhh+dfhn/AMNxftD5/wCQ9o31/sCGj/huP9ofH/Ie0ce/9gQU+ZB/xBTi3/n5R/8AApf/ACB+5mQW5YfnRkZ4YfnX4aD9uP8AaG2867o//gghpo/bj/aGH/Me0f8A8EEH+FLmQf8AEFOLf+flH/wKX/yB+5uRnOR+dBK5zkfnX4bJ+3H+0J313Rv/AAQQ0rftxftC5GNd0cf9wCGjmQf8QU4t/wCflH/wOX/yB+5JKn+IfnSAgfxD86/DX/huL9oUnH9vaPn/ALAENP8A+G4f2hcf8h7R8/8AYAhp8yD/AIgpxb/z8o/+BS/+QP3HDDb1HtzRkY+8Pzr8OP8AhuH9oUDnXdHP/cAhpv8Aw3F+0Nk/8T3R/wDwQQ0cyF/xBXi3/n5R/wDA5f8AyB+5WR/eH50mVz94fnX4cD9uH9oX/oPaP/4IIaRv24v2he2vaP8A+CCGlzIf/EFeLf8An5R/8Cl/8gfuQSMEhwD9aAQB94E/Wvw0/wCG4/2hsf8AId0f/wAEENNP7cX7Q+M/2/o//hPwf4Uc0R/8QU4t/wCflH/wOX/yB+5uQOcjPrml3DA5HvzX4ZL+3H+0P317Rz/3AIKk/wCG4v2hcf8AId0f/wAEENHNEX/EFOLV/wAvKP8A4HL/AOQP3IyvqPbmjI/vDn3r8OB+3D+0L313R/8AwQQ0f8Nw/tCf9B3R/wDwQQ0cyF/xBXi3/n5R/wDApf8AyB+4+QBww/OkyM8sPbmvw3b9uH9oXtr2jj/uAQ/4Un/DcX7Q3/Qe0b/wQQ0cyD/iCvFv/Pyj/wCBS/8AkD9yRgA8j25pcjGdwz9a/DX/AIbh/aGz/wAh7R//AAQQ0z/huL9ojd/yHtHH/cAg/wAKOZD/AOIK8W/8/KP/AIFL/wCQP3NyMfeAP1o4zyw/Ovwz/wCG4v2h8869o/8A4IIP8KkH7cP7Qv8A0HdH/wDBBD/hT5kH/EFOLf8An5R/8Cl/8gfuR8o7j86MjuwP41+HP/DcX7QmP+Q5o/8A4IYaT/huL9oQnjXNG/8ABBDS5kL/AIgrxb/z8o/+By/+QP3HyB/EPzoyP7wz9a/DUftxftDZ/wCQ9o//AIIIKcP24f2hcjOu6Pj/ALAEP+FHMh/8QU4t/wCflH/wKX/yB+5GQf4h+dGV/vD86/Dn/huL9oTH/Ic0b/wQw1Gf24/2he2vaN/4IIaOZAvBTi3/AJ+Uf/A5f/IH7lZXjJB/GjK+o/Ovw1H7cX7Q2f8AkPaOf+4BDTh+3D+0N313R/8AwQQ0cyF/xBXi3/n5R/8AApf/ACB+5OR/eH503IHG4Y9jX4cf8NxftC/9B7R//BBDS/8ADcX7QmP+Q7o3/ghho5kP/iCnFv8Az8o/+BS/+QP3HyM9R+dGRjqPzr8Nz+3H+0J/0HdH/wDBBDQf24/2hSONc0f/AMEENHMg/wCIKcW/8/KP/gUv/kD9yMgdCB+NGR/eH51+Gv8Aw3D+0Nj/AJD2jn/uAQUn/DcX7Q2P+Q9o/wD4IIP8KOZD/wCIKcW/8/KP/gcv/kD9yyR/eGfXNBIJ6j86/DP/AIbi/aGzzr2j/wDggg/woP7cf7Q2eNe0f/wQQUcyF/xBTi3/AJ+Uf/Apf/IH7mAjP3h+dGRz8w/Ovwx/4bk/aG769o/t/wASCD/Cj/huP9obP/If0f8A8J+D/CjmiH/EFOLf+flH/wADl/8AIH7nZH94fnSE+jD86/DVf24v2heR/b2jn/uAQf4Uv/DcP7QuM/29o/X/AKAEH+FHMg/4gpxb/wA/KP8A4FL/AOQP3KyP7wH40ZH94fnX4af8Nx/tC5/5D2j4/wCwBB/hT/8AhuP9oT/oO6Of+4DDRzIH4KcWr/l5R/8AA5f/ACB+5GR/eGfXNL8ueo/Ovw0P7cX7QoOf7e0b/wAEENOj/bl/aDWVWbW9GkUfwnQIcH8qOZE/8QV4t/5+Uf8AwOX/AMgfuRnIwD9KOdvWvx98L/8ABQn4mWN7EvivwnoXiCyyA5shJZT47kHc65/4CK+3/hT+138Ivihe2+lLqreEvE0xVU0rWysXmsf4Ypc7JPpkMfShSiz4jOvDni3I6TrV8Pz01vKDU0vNpe8l5tJeZ9SZycZpCMGgEMMjp3oz36gVZ+VCHOSO9LR0pe3NADTjPNLjO2jnccdulIzBImdztAHJJ4FAHMeMfGPh3wD8OtT8VeKtTj0nRLCLzJ55P0VR1ZmOAFHJJr8T/wBoL9qrxn8ZdYvNG0uWfwv8PVcrDpUMu2W9UHh7lh97PXyx8o9zzVv9rf8AaAuvi38cJdA0K8b/AIV9oE7RWCI3yX86kq903qOqp6Lz1Y18lgFhuxmsZS6I/vXw48O8Lk+Fp5pmdPmxU0nFPamntp/P1b+zsrO7cYOBjsKTBJ4Ga9h+E3wQ8dfGnxkdK8HaePssDD+0NUuiUtLIH++2OWPZFyx+nNfqh8NP2GvhH4P023uPFkEvxD10KDJLqOY7NWxzsgU4x/vljUKLZ+i8S8fcO8Ky9li6jnW/59wV5fPVKPzd2tUmfiXvVSRuAweeakV4/wC+v5iv6TNO+GXw50i2WLTPAXh6xjUYAg0aBf8A2WtUeDPCGPl8K6P+Glw//E1fs/M/Gp+OuCUvcwEmvOol/wC2s/mfMkY/jX/voUwSx93X/voV/TJ/wh3hE/8AMr6Qf+4ZD/8AE0n/AAh3hH/oV9Ix/wBgyH/4mjk8yP8AiO2F/wChfL/wYv8A5A/mdEke376/99CkMiYwHU/8CFf0yf8ACG+Ec/8AIq6Pn/sFw/8AxNJ/wh3hH/oVtH/8FkP/AMTRyB/xHbC/9C+X/gxf/IH8zPnRgj51/wC+qcJov76/99Cv6ZP+EO8I8/8AFL6Rx/1DIf8A4mk/4Q7wgP8AmVtH/wDBZD/8TT5B/wDEdsJ/0L5f+DF/8gfzOmaMj76/99UzzELffX86/pm/4Q3wh/0K2j+//Esh/wDiaUeD/CQPHhfSP/BZD/8AE0cgf8R2wv8A0L5f+DF/8gfzNebGOS6/99CniaMj76j/AIEK/pi/4Q3wlnnwvpGf+wZD/wDE0n/CHeEtxA8LaR/4LIf/AImlyB/xHbC/9C+X/gxf/IH80Ilj/vr/AN9CmmaPpvX8xX9MJ8H+Esc+F9I/8FkP/wATR/wh3hIDP/CL6QB/2DIf/iaPZi/4jthf+hfL/wAGL/5A/meE8WOHX/voUefH13r/AN9Cv6Yv+EO8Jf8AQr6R/wCCyH/4mk/4Q/wlx/xS+kZ/7BkP/wATT5Bf8R1wv/Qvl/4MX/yB/NB50RXG9f8AvqmmWPP31/Ov6Yv+EP8ACeePC+kH/uGw/wDxNIfB3hHPPhbRz/3DIf8A4mjkH/xHbC/9C+X/AIMX/wAgfzN+fH/fX86aZo/76/8AfVf0zf8ACG+Ee3hbR/8AwVw//E0h8HeEhz/wi2kH/uGQ/wDxNHIP/iO2E/6F8v8AwYv/AJA/ma86PP31596eJYzj51/Ov6Yx4P8ACQHHhbSB/wBwyH/4mj/hD/CR/wCZX0j/AMFkP/xNHIH/ABHbC/8AQvl/4MX/AMgfzN+bH/fX86d5sf8AfX/voV/TD/wh/hLt4X0j/wAFkP8A8TSjwh4SH/Mr6QP+4ZD/APE0cnmL/iO2F/6F8v8AwYv/AJA/mbMsfd1z/vCozLHn76/nX9M58H+EiefC+kfjpkP/AMTR/wAIb4RI48LaP/4LIf8A4mlyB/xHbC/9C+X/AIMX/wAgfzL+bH/fX/voVIJYsD51/wC+q/pl/wCEN8JYJHhfSP8AwWQ//E0f8If4Sxn/AIRfSP8AwWQ//E0cnmH/ABHbC/8AQvl/4MX/AMgfzO+bHjG9fzpPOjA++v8A31X9MZ8H+EuT/wAIvpH/AILIf/iaT/hDvCJ/5lfSP/BZD/8AE0+QP+I7YX/oXy/8GL/5A/mcM0X99fzpPNj671/Aiv6Zj4P8JAf8ivpH/gsh/wDiaT/hD/CWcDwvpH/gsh/+JpcnmP8A4jthf+hfL/wYv/kD+Zkyx85dfzFM81P76n/gQr+mn/hDvCXfwvpA/wC4ZD/8TQPB/hI5/wCKX0gf9wyH/wCJp8gv+I7YX/oXy/8ABi/+QP5l1njzgOuf96pvMQj76/8AfVf0xf8ACHeEd+P+EX0j/wAFkP8A8TQfB/hMf8yvpH/gsh/+Jo5B/wDEd8L/ANC+X/gxf/IH8zvmRjjev/fQpfNj7yL+df0xf8If4S4/4pfSD/3DIf8A4mj/AIQ/wln/AJFfSP8AwWQ//E0cgf8AEdsL/wBC+X/gxf8AyB/M4Zo/76/99Ck86Pdyy/8AfQr+mT/hD/CWf+RX0j/wWQ//ABNH/CH+EgefC+kD/uGQ/wDxNHIT/wAR2wv/AEL5f+DF/wDIH8zwmjx/rF/76FIZYsH51x/vV/TF/wAIh4T/AOhY0j/wWQ//ABNIfB/hLIB8L6R/4LIf/iaOQF47YX/oXy/8GL/5A/mb82Mn76/99CkMkfXev/fQr+mX/hD/AAln/kV9I/8ABZD/APE0f8Ih4Swf+KX0j/wWQ/8AxNLkK/4jthf+hfL/AMGL/wCQP5m98ec71/76FO82MD76/wDfQr+mEeD/AAlnjwvpH1/syH/4mlPhDwlj/kV9IP8A3DYf/iaOTzD/AIjthf8AoXy/8GL/AOQP5nfOj/vrn60edHnh1/76Ff0xnwd4Sz/yK+kf+CyH/wCJpv8Awh3hHP8AyK2jn/uGQ/8AxNHIL/iO2E/6F8v/AAYv/kD+Z4yx4++v/fQpPNiz99fzr+mP/hDvCX/QraQB/wBgyH/4mj/hD/CeP+RX0j/wWw//ABNPkD/iOuF/6F8v/Bi/+QP5nfNjAHzr/wB9U0zxn+NfzFf0yHwd4SPXwvo5+umQ/wDxNJ/whvhHH/Iq6P8A+CuH/wCJo5A/4jthP+hfL/wYv/kD+ZwSpnl1/OnCSPruX/vqv6Yv+EN8Ij/mV9HH/cMh/wDiaQ+DvCQbH/CL6QR/2DIf/iaOQP8AiO2F/wChfL/wYv8A5A/mfMsf99c/7wpvnx/31/MV/TGPB/hHP/Ir6R/4LIf/AImj/hDvCQPPhfSP/BZD/wDE0uQP+I7YT/oXy/8ABi/+QP5m/Nj3ffX8xS+fGP41/Ov6Y/8AhD/CX/Qr6R/4LIf/AImk/wCEO8Ink+FtH/8ABZD/APE0+Qf/ABHbC/8AQvl/4MX/AMgfzOmWPOd6/nTDLHuzvX86/pm/4Q7wkB/yK+kf+CyH/wCJo/4Q/wAJDAPhfSM/9gyH/wCJpcgf8R3wv/Qvl/4MX/yB/M0JYyeZEx/vCpPNjx99f++hX9MX/CH+Eu3hfSMf9gyH/wCJo/4Q/wAJ9/C+kY/7BkP/AMTT5BPx2wv/AEL5f+DF/wDIH8zhmjH8a/8AfQphmjz99fzr+mX/AIQ7wj/0K2kH/uGQ/wDxNJ/wh3hH/oV9H/8ABZD/APE0uQa8dsJ/0L5f+DF/8gfzMiZM8uv/AH1UgljPR1P/AAKv6Yv+EO8Ikc+F9II/7BcP/wATR/wh3hHP/Ir6OP8AuGQ//E0+QP8AiO2E/wChfL/wYv8A5A/mf8yPGN6/99Uhkj/vrj61/TF/wh3hLI/4pfSB/wBwyH/4mj/hD/CXfwvpGO3/ABLIf/iaOQX/ABHbC/8AQvl/4MX/AMgfzNGaPrvX/voU1po/7y/nX9M3/CHeEc/8ito5/wC4ZD/8TS/8Ib4R3f8AIr6Of+4ZD/8AE0uQf/EdsL/0L5f+DF/8gfzK+bGf41/Ok8+PON6/nX9NX/CG+EScHwtpB/7hkP8A8TSf8IZ4PPP/AAiujH/uFw//ABNPkH/xHbCf9C+X/gxf/IH8zKzx4++v51IJoz/Gv/fVf0xjwZ4Q6jwro4/7hcP/AMTR/wAId4S7eFtIP/cMh/8AiaXI+4f8R3wn/Qvl/wCDF/8AIH8zhkjH8a8f7QpPOjxnev8A30K/pl/4Q7wkef8AhF9I/wDBZD/8TSf8Id4R6f8ACL6QB/2DIf8A4mjkJfjthX/zL5f+DF/8gfzMGaM9XX86kiZHcAMpPsa/pj/4QzwgWwfCujn66XD/APE1gaz8JPhfr1rJDrHw88OX6uu0mXR4d2PZgoI/A0cmm5rT8dcA5JVMBJLymn+HKvzP5wGYLkZqLJZs9T2r9hviv+wP4A8TWdxqPw1vZPAmuAFks5Ga40+ZvQqSXi+qkgf3a/Lrx98L/Gfwu8e3Hhvxto76VqaDdE2d8NymcCSJxw6n1HI6EA8Vm4uK1P2zhrjfh7imNsDUtUWrhLSa+Wqa84t262PrD9m/9sPxD4B1HT/CHxHu5/EHgYlYob+UmS70odAc9ZYh3U8qPun+Gv2K0/UbHVdDs9T0y7ivtPuoVmtrmBw8cqMMqykcEEGv5iWdkbA4Nfoh+w5+0DdaF41t/g74qvjJoGpSE+HZ53/487k8m3yeiSc7R2fj+KrjLWzPxfxO8O8PicLUzrKoKNWF5VIJaSXWSXSS3dviV38W/wCufYk9KQAk0fwjHPFGM1ufxIJ14BzXyj+2R8Tp/hv+xpqsem3Jtte8QyjSLB0fDxrIpM0g91jDDPqwr6wGA2B0r8hf+Ci/iaa7+O/gLwlG5+y6fo0l+6Z4Mk8uwH/vmH9amWiP1Pw5yinnPGGFoVleEW5yXlBcyT8nJJPyZ+ehIdBgAY6Yr1T4MfDLWPi98fdI8EaVmBbgmW+vNm5bO2X/AFkp9SBwB3YgV5VCCW9a/YT9gD4eQaN+z9rXxDubcDU/EN81vbSEcraQHbwfRpN5P+6K54pN2P7u464ifDHDlbHQ/iO0Yf4pbP5K8vO1up9neAvAPhj4bfDHTfCXhPTk07SrRMAAAyTP/FLI38TseST9Ogrs+gyDj1pc8d6TgnP6V1H+Y1evWxVaVatJynJttt3bb3bYfxcCjHP+FGcDpmjnrmg5xD19TTuCM008nPTFO/hBFACE55o4z/Sk7n07UoHGc0AA/OjAzzSd6XPfrQAnOeDmlHXg5oyMjigfd649qAFI6e3ak5Bx60ZBNAII5H40AJg4460dB60A4HrS446Y5oATvxS8igcL+PFJ370ALnnApB9KU4H19aT+ee9ADj90mm87c0vBHvR/Bk9aAAE7RxR1OD60DFIB3xQAvVsDmk74PNKMjnORSHBI4570AKcg9KAQT0/Kj1FAxk0AGTwOmaMdATR1A9jSexoAP4jjnNLj5c96TjHH6UuTkDpQAdO9HHPt0o/iOaCOMjigAGfqKUcHHak/h60p9sUANPUHmlI64/CjOcc8UE9yeM0AGcZz6UnOenNfOHxS/aq+D/wsubjT9T17+3vEMWQdJ0QC5nRvSRs7I/ozZ9q+JfFf/BQ7xhfXEqeDPA2maJbg/u59WuHu5SPUqmxR+ZqXJI/Tsl8PuLM9pqrhsM403tKdoJ+avZteaTP1qyAvPBpM7jx+dfhnfftv/tDXNyzQ+KNPsVJyEt9EgwPb5gTV3SP25v2gLK4D3es6PrEQ6x3eixqD+MZU/rUe0R96/BfixQ5lUot9uaX/AMhb8T9wRwPwpCfmBxmvzA8H/wDBRKJJIrfx/wCAWjQkB73QbrcR6kwy9fwevuj4afGj4b/FvRzeeCPE1vqcyKGuLBz5V3b/AO/C2GH1GR71aknsfmWd8FcTcPQdTHYaSh/MrSj83G6XzserHO3+WKXpx+dKPu5HI9qQHmqPgQ43g0Hr0oJ4zijpznrQAHr7Umfm9QaXGAB6UgGf89KAFPAxmg/nSnAzScEe+OKADHGfypR1PNIPuijkHHXHWgBfUkYpuPSlPHXmjp+A4oAOPzo47HPNH8PWkwQRigBSPmo65I60p6Z/TNN5HT0oAUHnrSHhjxml7ev0pOoB5PrQAoP5elGT255o9eOKAOwNABxnGaD0x0oGMHNL1oAT7zY7UHpz/wDqo75HP0oOeeaADv1o780D7/NIR1IoAU9RjIFIQSM54pc8UpAzjAoAb/Kl7Gk6cA5o6ZwetACj2oIO3rzQf84pM4J4zQAvfGcUZB70d+nJowMY6UAB6cHPvSYII70Y55pfw/CgBQOc15F8afg94a+M/wAHL3w1rcSQ3yq0mk6kqZlsJ8fK6+qnoy9GHvgj1wYHIFJ1b0zS3O7BYzFZfioYrDTcKkHdNbpr+vnsfzNeL/C2t+CfijrnhLxHamz1rSrtre6j7ZHRlPdWBDA9wRWRa3VzY39vd2c72t3BKssEyHDRup3KwPqCAa/SP/goT8Obe08Z+DviXYwCI6ijaXqjqv35I13wuT6lN6/RB6V+bDAA1zSSTsf6i8KZ5DiTIKGYW1mrSXRSTtJel1p5NH9FnwP+IMfxR/Zd8H+NCVN5fWCi/VTwlzGTHMv/AH2pP0Ir1bPOK/PT/gnh4jmvv2e/GfheWTKaRrizwAtkhLiIEj6bo2P41+hh6j1roTurn+cfGGVQyTifF4GmrQhN8vlGXvRXyTQ0HDAV+I37ebs/7fEiM2VTw7ZBR6f6w/zNftyBz161+If7eJx+39cDr/xT1l/J6Utj9Q8GFfjCX/Xqf5xPjpPk+b2r+hD9mqzgsf2D/hXFAgRW8PwyNgYyz5dj+JYmv58RyDjmv6Gv2eOP2HPhVgf8y1a/+gCs4bn6/wCOLayHCLvVf/pDPZOv9KUnH1xS9qQjgVufwyJ0J9KM8YoHB9aXGW6UAHH4GjovFHGMAcUY6460AHNJxjjpR3pe4oAOooxz9KX3z9Kb656UAKcEH0oHB/lR16cikHp1oAM5znpQOmaXqcdM0nbFAC9qATnIOfWk5YUDk46UAHWl/hPpRwc0dBnqKAEwM4pSc8YpfrxSc9O3rQADjjNHO327UZPpmjPOcYoABnJxx60DgcUZwPakGNue9ACg54FL2545pOdvtRQAdye1JjL0vf1oHtzigBAePejuaUcYPY0dD0oAMZ69TRngd8UdOlJ6mgAzgZFKTxkcUc4ozxzxQAh5GO9KMfjQaQlURmYgKBkk9qAMnXdc0fwz4S1DXte1GDSdIsYGmu7u5k2RxIo5JP8ATqTwK/Hj9oX9s7xP8QdRvvDHw4ubrwp4IBMcl5GTHfakOmWYcxRnsgO4j7x7VkftfftF3XxT+Jlz4K8L6gR8O9GuSgaF/l1W5Q4MzY6xqchB0/i7jHxYSTz3x1rCcuiP7p8OPDTDZfh4Zrm9NTryScYSWkF0bT3n11+H/Fs7cTIWPJJJJPUk96Vm+UgGkUEjnj0ppHOOtZXP6f2GYJbkcVKDtWiHZJPtVgT6A0yVlSfy9wDemeam+thpAz5atbRdX1TQfEdnrGialc6Rqtq4e3u7OYxSxN6qw5rFC5GaeGK8U7omVOM4uMldPdPY/XH9m39tS38Uapp/gP4tXENh4glKw6d4hwI4L1+ipOOkch6BhhWP909f0YzuXPr2r+Xj7341+wH7E/7RU/jTw4PhV40vzceKdLtd+j3075e/tU4MbE9ZIxjnqyc9VJO0J9Gfxh4m+G1DAUJ51k8OWC1qU1tFfzxXRfzR2W6sk7foP2IzzRjA96ceo5z7UmTu9q3P5HAdPej2pOp60exNAC0nT60vHfpR3oAD/OkzxxzS+vNFAB1+o6UnOMdxS9SMHil+nrQAgNHagZzg0g46UAL3HpSdRg9O1OPX2puOvNACgnGO1H0oHQZ/ClAJBoAbnL8c0v8AFnvR6UnBPtQAueKXofSk56elGB29aAEHPTk0vXgetJznpS888UAJjJpRwaOdpzSd+nFAC8Zz2o/i9qD6Z96M9qAFzgc9+lJ/KlA60mT0IAoAP5GjHBPSj8OaKADqKTgk0vOD7UgxnpzQAvI6UnTJzxS4Oc0hyTk8GgAzxS4JXNAxRxnrQB8U/t728Mv7B8s8kYaS38QWTRMeqEl1OPwJFfiduJOa/bf9vT/kwS+/7Dth/wChtX4kAVhPc/0E8GW3we7/APP2f5QP01/4JwSP/wAJP8WYtx2fZdPbb2zumFfqnX5W/wDBOED/AISX4st/066f/wChT1+qXGeaun8B/Mfivb/XrF+lP/03APbqK/EH9vH/AJP+uf8AsXrL+T1+3oB4OcD0r8Q/28sf8N+XHr/wj1l/J6ctj6DwX/5LCX/Xqf5xPjxPumv6Gv2eP+TG/hX/ANi1bf8AoFfzxqfl9K/oc/Z3/wCTGvhV/wBi1a/+gVENz9e8cv8AkR4T/r6//SWey9gM80mcZJ5paMevNbH8MhjmkyR3oH1pTjI9aAA9elAHOKKO+fXtQAh/M0vWj1FJnjIoAXvnp60dqXik60AIePzpRwODijtjpSDkdOaADHOaCORS89qKADvgflR+lKPvcU0dKAFx7dKAeOlGeODkUnf2xQAvFHUgHigfrTR60AOzz7Uv8Q44puPfilwefpQAY5Pej2opO+KAF9MjFGPU/SjOD60Z/WgAzz0oyMjnFFGAc8cUAB/Ogk7felPJPbFIOnpQAnOMmlPIHOPajkkAcUY4zQAZoGcE5zSe+KXp70AAz+NfH/7aXxYl+G/7JlxpGk3f2bxJ4plbTbRkbDxQ7c3EoPbCEID6yD0r7A988V+Jn7eviyfX/wBtwaAJi9h4a0mG2RAeBNMPOkP1w0Y/4CKluyP2DwyyOnnvF1GnVV6dK9SS78trL0cnG/dXPilRtTaOgHSpAMnH51ECd1Tqyg5bp3rmP9K+tjsfBPgbxJ8QviDYeFPCGmSatrd42IoU4VFH3ndjwqKOSx6V+sHwh/YT+HfhOyttS+I2PH/iIqGkt5CyadA3osYwZMf3nOD/AHRXc/sgfBC0+F37PFpr+pWq/wDCZ+JIEu9QldPnt4WG6K3HoACGb1Y+wr64ZlTJbgdzW0YJH8JeIPibmWMx9TLcnqunQg3Fzi7Sm1o7SWqjfRW33bs7Lm9N8HeFdC05LTRvDelaXarwIrXToolH4KornfF3wk+GvjjS5LfxV4H0XW1cY3T6egkH0kUBx+Brynx1+158DvA3iGbSbvxRJrmoQOUuItEtTdrCw6q0gITI9ATXcfC349/C74uxzweC/E0V7qUCl59NuY2t7uNf73lvgsvuuRWl0z8YnlfFuBoLNJUq1OO/tLTXz5t16nwn8c/2Eo9K8M33ij4NyXV6IFMtx4ZupPNkKjk/ZpDyxA/5ZtknsSeK/MaRWS4kikRo5EYq6OpDKQcEEHoQe1f1FEfJjrX5C/t4fA+x8L+OLL4s+HLRbXTtduTba5BEmEjvMFlmwOB5qq27/aXP8VYTglqj+mvDDxHxuYYyOS5xPnlP+HN7tr7Mn1uvhb1vo73Vvzwj+9zx610vhbxTq/gr4k6H4t8P3JttZ0q8S6tXB4LKclT6qwypHcE1zGRnHWlGT61if1pVpwrU5U6i5oyTTT2aejT9Uf0s/D7xlpvxB+C3hrxppLD7Dq+nx3SIDnyyw+dD7qwZT9K7HvmvgP8A4J7eLZtX/Zb8Q+ErmQu/h7WiYAx5WG4XzAB7B1k/Ovv3uRjNdqd1c/yo4pyhZDxDisuXw05tR/wvWP8A5K0NwOMUGlHSkxxwaZ8iHOKUdOetA6Y/M0dORQAgBJ9CKXpgD8qOc9aP4/woABwKXvmk7devajP/ANegA7UcY46+lGfel7ZxQA3cfSl78UcZ/nR1J9O1AAO4xRn8M0g/lS+gx9KAD6/nR6DFIfbilB4z2oATPPpS984pMDPSgZBoAXkA5o7HrzSkZPWk/i/xoAOlHc0cE/54o70AH8WB0o/Sj370UAGBzg0g6nvSntzRxkcfWgA5PPWj+DFB+tID7UAGfUdaMfhS9fqKPSgAHBA/WkPTPeg5zx1peO9AB34o4z7Ug60elAHxl+3lgfsCX+en9u2H/obV+JAI29a/bT9vX/kwS9/7D1h/6G1fiQvOBXPPc/0F8F1/xh8v+vs//SYH6bf8E4P+Rm+LPp9k0/8A9Cnr9U+uBX5Wf8E4P+Rm+LP/AF66f/6FPX6p989DWlP4T+YvFf8A5LvF+lP/ANNwDGW4Nfh/+3lx/wAFALk9v+Eesv5PX7gA84r8QP28h/xsAuPT/hHbL+T05bH0Hgv/AMlhL/r1P84nxwD8pzX9D/7O/P7DHwp/7Fq1/wDQBX88QHye9f0O/s7cfsM/Crv/AMU1a/8AoFZw3P2Dxz/5EeE/6+v/ANJZ7LkY5pcc4zQRwM0en6VufwuGM8g0nvR16dTRx360AHHlkYozjOe1L9PSjsMUAJkE+lA4PWl5257Ud8mgA7c9KCeB6UY/Kk5BxQAo6EUoGDTeo56ilPXJNAB9O9Lz/jSDOfajgE5oASnd+KQ9B69qUnnOKAEA4pOcntS96MnOKADoMjvSZ5/lR25pf4cY4oATHcHpS59fxoxz60HHP96gBKQce1Ox+dHfmgBAQFGOaXP5dqTOSO2aOmTQAvIB560mPlGKXrQen8qAF45B9KTj60EgjNHt3NABz1FA6mj+EigjjJ/CgBBnk9qXgAikz84FLk4/WgBrHED/AEr+eX9pXUpdS/b0+K80rFiniOeBc/3Y8Rgfkor+ht/9QxPpxX86Px/z/wANyfFv/sa73/0aaynsf1T4GRj/AG3i5W1VJfjOP+R5KvLYruPh3oUHiP4/eCNAuNvkajr1paybxkFXmVSCPTBNcXGox0r1P4KgH9sH4Vj+L/hK7D/0elYrc/s/Mqk6WArVIvVQk16qLZ/RfBEkMIijUJGg2qoGAoHQV8a/tyfETWvAf7HjWegXclhqXiPUl0trmElXigKNJNtI6FlXbn0Y19lAtg461+e//BRCNpP2dfAoz/zMrE/+Az10Sdo3P8z+AcNRxnGWCpV4qUXO9ns2k5K/zSPyGjbFsIxwo7Vu+FPE+seCfiPpHi3w9evp+s6VcC4tpY2xyvVT6qwypB4IJrnGdI7jYzAHp1r1r4QfBfxd8afi1YeHfDtnKNK85Tq+rbD5FhBn52Zum4jIVepPtk1xq7dkf6YY+tgcLgKlfHNKkk+fm2tbW9977W67H9CPhnW18RfDvQddiTy4tS02C8VMfdEsavj8N1eB/tgaLHrX/BPH4jxzKC1nZx30JP8AC8MyMD+WR+NfRWk2FrpHhjTtKs08uzsbaO3t1P8ACiKFUfkBXzN+2f4qtfDn7Afi+3kkRbzWzFpVrG3V2kkDPj6Ro5/Cu57H+X/DMZVeLsGsInrWhy+S50/wW5+DgUhRzUqnH/16bgq53UZG4Vxn+qVrH6Vf8E59RYfEz4mabn5JNNtZj6ZWVl/9mr9YPx6V+U//AATi0ppvF3xR1wKdkVrZ2gbtlnd8fktfqzwPr0NdNP4T/OHxZdN8c4lR6Knf19nH9LDRg9Ovel46d6Dx1o9K0PxMDyvHGaUjAz+dNxyRSjPNAB1GRwKP4/aj0HSg56elACc9Pypepx2ozz9KMc0AB4FHYZpO+KXkH0oAOc+9H8X86T+XelAyf50AB68dKT0A607BNIcDjpzQAdB04FLxmk7UmD2/GgBwzn69aaeMgjn1o4xk0UAAPTHSlLc9aQe3FL0GOvpQAnTNKMZx3pOc0D7xoAM4I70uO/ekJHQ0vtQAgxijkjJpRnBoH3ePxoAQ+tOAOKQcUnr2oAXgH60vrSEcjFJnNAC8eh5o6nryaOD1/Og+9ABjnr2o7nPNHHU9e9B60AfFv7eoJ/YEvcdtesT/AOPtX4krkDrjvX7c/t5nH7Ad+PXXbH/0Nq/EhD8vNc89z/QfwX/5I6X/AF9n/wCkwP01/wCCcIx4l+LJ7fZdP/8AQp6/VLqefwr8sP8AgnF/yMXxX/69tP8A/Qp6/U/ndzWlP4D+YPFf/ku8X6U//TcBB17Yr8Q/28h/xn3P/wBi9Zf+z1+3i8t04r8Qv28z/wAZ+zDH/Mu2X/s9OWx9B4L/APJYS/69T/OJ8dqBt9q/ob/Z1/5Ma+FRPbw1bf8AoFfzxoflP8q/od/Z34/Yb+Ff/Yt23/oFZ09z9f8AHL/kR4T/AK+v/wBJZ7Lnj1ox26UmeBil49a3P4YDBx7UHqO5oPT1o5B6flQAdzmjPHHWjGOD/wDro6nAoAQH8xS4OfTFLxkdqb1z6j3oAU43560megoFLxuIPagA470cYOTR0bJpP4vegBT2o9+9GOcnpR1OeaAA9+f0pMjFLnI5oI4wKADjHWg9TSEnGaByMGgA6il5x04pOhNO6nr1oATj1+lJ06c0dCBineo4zQAmCAfSkBGcCl/GkHTNACgfNzS5weabn2p2cHkUANwcn0pAeM04k9PSkx8vP4UAAwScc0vJHOc9qM/Nnt6UZJ9hQAc856UdOBzij9aOwxQAmenFL0OR9SKMHHTFIO3r6UANc5hf6V/Ov+0AQf24vi3/ANjXe/8Ao01/RS+TE+eODX86fx+/5Pg+LWP+hrvf/RprKex/VvgUr5zjP+va/wDSkeTBjgdq9Q+CWT+2R8Ksdf8AhK7D/wBKEry1ecc16L8JtTsdB/ah+HmuapdJZaVYeIrO4vLmTO2KJJlZmOOwAJrBH9lZpGU8trxirtwkklvflZ/SKAMVzniPwn4X8YadBZeKPD+neIbWCXzYodRtFnRHwV3AMDg4JGa8gH7U/wAAChI+KOikZ4w0v/xFRt+1R+z+gLN8UNG/OX/4iuq8T/Lelw9xRRqKdLB1oyWzVOaa+aR1U3wH+DbyrI3wt8LMwPX+xIf/AImvR9G0XRtB0SPTdD0mz0awj+5a2NqkES/RUAArw5P2rP2fpuF+KGjZ9D5v/wARXD+Lv22fgP4Y0+R7HxDc+K7wD5LbR7CRtx9C8gRB9c0Xij1HkXG+ZyjQnhsRU7KUall/4FovU+tbqaK1tZbmaRIYI0LySSMFVFAyWJPAAHJNfh5+2D8ebX4wfHK10bwxd/aPA3hsvFZzoTsvrluJbgf7OAEQ+gJ/ip/x1/a/8bfGHRrvw5pVufBfgmY4msLeffcXy9hPKAPl/wBhQF9d1fHRwrECspTT0R/Vnhv4bV+H66zbNbe3s1CCd+S6s22tHJrTS6Sb1bekpOevWmY+bFNBJr074Q/DXVPi5+0B4e8D6UrqLycPf3KrkWtqpzLKfTC8D1Ygd6xW9j+lMVisPg8NPE4iXLCCcpN9Elds/Wr9hDwJL4U/YsTXbyEw3vifUZNQAZcHyF/dQ/gQjMP97PevtXOf/wBVZmiaRYaB4Q0vRNKt1s9M0+1jtrWFBxHGihVH5AVpfxf1rsSsrH+UHEGbTzzO8RmM9PazbS7L7K+SsvkHU9OO9LjI9aOeOMHNBB69B7Uz5sTpknj0peooOcf1o+gzQAvfnikPJweB60DqecUYz0PPpQAZAXA5o7ijuSMcUHOfUY60AHeg8E9/SjrjmjnHOeKADqT/AEpO2RyaXvwBR3z0oAQ/lQOmce1BzuHrS54oAOe/FGQOcUgwD60YP5UAGOQaMdu1HOCaXnaDQAYxxjNHOCcUE8f4UE9x1oAQg0vIAPegH5sdKAP8igA4JzR9aOenek9/50AKcEdaP4RR+PajGPxoAQctxS855pB97pj2oAJOKADpj60Y+fk0Dil789aAA9aPwzRgikOfw9aAFAAPWjPJHY9KPTvQB3AoA+Lf29f+TA73H/Qesf8A0Nq/Epc7M1+2v7euP+GBb3P/AEHrH/0Nq/EtfuDB4rCe5/oP4L/8kdL/AK/T/wDSYH6b/wDBOL/kZPix/wBeun/+hT1+qH1r8rf+CcJ/4qX4s/8AXrp//oU9fqlnoD3q6fwH8weK/wDyXeL9Kf8A6bgA7Dv3r8Qf28x/xn9Oe3/CO2X/ALPX7fAYxX4h/t5c/t+T/wDYvWX/ALPTlsfQeC//ACWEv+vU/wA4nxygwhFf0Pfs9/8AJjvwr9P+Eatf/QBX88ajEZ9a/oc/Z6x/ww/8Kh/1LVr/AOgCs6e5+veOf/Ijwn/X1/8ApLPY/wCGjjqaPUelB5GBx61ufwyHb69TSdB1604dT3pD19qAAZPeg8n29qPpxRz0BxQADkY7980H7w65oxx796M55oATOTnH4U4dM8Umfmo4+p70AByeg/GgZ7D8aQ8fWjBAG3mgB3Q5pvQ9c0d6UcdeaAF780n8X94UnIApRkdqADoP5igc9eB6Unfp9ad6/oKAEJwc9aXrnHFIM455zQD81AAMkZo/WlBG3rjmkPT8eaADHOemaM5NHp+tJ+YoAMH1pc49z/KjPOKQ8E56UAL6c0c5NLwKQY2mgBMeh5pcck9PakGc89aOc0AL3oI5Pp2o/DtwaByaADknrkUHG3FJ296UHGT6UAMc5jbntX86nx+XH7cHxa9P+Ervf/Rpr+ixhiBz3K1/Ot+0EQf25Pi0B/0NV5/6NNZT2P6t8C3bOcZ/17X/AKUjyFQeKnB2pjOKjUYGTxTDlmPpXPc/uB6jxIwPBpxkLdW+vNRY+Xqc0g+8OeKLkta6jwSrgg/jUpfzBhuTUR+YfLSDK9RigWz0Eb5TjNMIz06mpSBIDtOeK9K+GXwc+I/xY8Vx6d4J8Nz39uHC3GpTAxWVsO5eUjb/AMBGW9qSTei3ObFYrC4HDyxGKqKFOO8pNJL5s860vTNT1jxLYaNpFjNqeq3s6w2tpboXkmdjgKoHU1+7P7LP7O1p8EPhU97rCxXXj/WY1fV7hDuW1QcraxnuFPLH+JvYCpf2fv2WvBvwT0xNYlKeI/Hs8O251maPCwA9Y7dD/q17FvvN3IHFfUY+UY6CumMLavc/hPxI8SVxBF5VlTawyfvS2dRrZW3UE9ddW7NpWsH8PX8KXjHWlxkc9aTv6itT+ag7+npSjHTPFNHT1pSBnGaADPIGKDx2x60hpeqjHXvQAn86XHUg0nalxjGRQAnTGRj1pc9MjAoyN2T1o74zQAdR/I0enpRnDfWjvgHNAAeoo9OKTp0PPtQOTgnigBx6ADmkP3fak6HvS+w6UAA6+3rSetABBJzxS/XigBODjtmgZxijJJI6+lHagBfXjBo9sYNJzgE0daADpnjNA9KPcCjoSfWgAP15o6iijvxyKAD8eaX8ee1J0/pS49P07UAJ1bnjNLg9/WkPXOeKX8aAE4JpeMg0deM0Y5OKAAUE8cCgHK/0o6DNAAOASBmgk5pB+VOxx60AfFH7fAP/AAwPc47eILHP/fTV+Jqfcr9t/wBvQZ/YDvsdtesf/Q2r8SVPy9PxrCe5/oR4Lv8A4w5/9fZ/+kwP02/4JwceJfix/wBeun/+hTV+qJ+8DnvX5W/8E4B/xU3xYP8A066f/wChT1+qR496un8B/L/iv/yXeL9Kf/puAoPzDmvxD/bx/wCT/bj/ALF6y/8AZ6/bwDsfzr8Qv28v+T/rjt/xT1l/J6ctj6HwW/5LCX/Xqf5xPj0fdPfiv6G/2euP2HfhV/2LVr/6AK/nhB+X8K/oe/Z6P/GDfwqz/wBC1a/+gCs4bn6945/8iPCf9fX/AOks9j60lHPA7Up7ccZrc/hgTGDnvSgjnH4U3tn9acc560AL+H5UmOev4UDpS/SgBOO/60n6Ud+maXjGM5oADkH0oxz3zR1A70DgnigBDy3HHrSnngdfajvR39/WgA5zxSd+Pxo+tL26ZoAB0HOaTvz81Lnjjj6Ug+70oAD1weKXjI70Zz2pBgsT+lAAcZ60YwRzyaX19aMH0oAP4eeKD1HP0oz6nNB6dMUAJ149KU8dKTr64pe+etACAcUvGfwo78nn0oPLdPwoAT60YxyBxR3OaXjI5oAU5IIpKM8HHTFA+9/KgAOT1o4A5NLgY4496/lf+Lf/AAU1/a9uv2tPG2jeDPF8XhzSotfuLDStE0vQra48tIpmiRQXjaSR225JzyTwB0oA/qcDhm4PSngYI9K/lAj/AOCi37fHhmWLU9Z8TXx0+KQb11nwVClu/wDssfJX9GBr9Ef2S/8AgrRpXxM+JmjfDf496Hp3gjXtSlS203xPpkjJps87YCxzxuSYC54DhimSAdvWgD9rJDlGUd6/O74h/sFw+N/jv4q8aW/xGm0tdb1GS9a0fRhMYXkO5lD+YuRnOOK/RBCvlB+v0GaduygK5/EYqWlLc+ryHiTOeGq86+WVfZymrPSMrq99pJrc/LK4/wCCcU7SYj+LRX2bw9/9vp0P/BOKSJf3nxYdz22eHf8A7dX6khgrfNnPsM1+b/8AwUq8BftNeP8A9lvwnp/7OM+q3Ah1l28T6XoN/wDZL28hMeISrblLIj7iyBudynBxxPs4dj7z/iK3Hf8A0F/+U6X/AMgcq/8AwTglkfK/FlwM9D4d5/8AR1I//BOFzHtHxZbP/YvD/wCPV6X+wT4d/aE+GH/BN/VIP2in1ObxBaajd3ejabq199pv7WwSJSIpJNzfekWQqpYlQw6dB8n/ALIv/BTz4kfH7/go5pPwo8UeAPD+keF9eN2NNl02Sf7ZZGKJ5U8xmYrKCqFWwq8nI9KOSIf8RW47/wCgv/ynT/8AkD2SH/gnDKk4L/FpmHoPDwH/ALWrdtP+CcuiNj+1vijqcqA8iz0eKI4+rO38q+uv2kPiNq/wu/ZE8U+MvDscT63apFFaNcplI3lkWMOV/i27icHgkCvhn9m79tDxZf8Axtt/Cvxh1qDUNF1ZxFZau9tHAbG4JwiyFAFMbfdyRlTg5xmk4wTP0HKs88Vc+yGvmuDxSdOk2nFQp87sk3ypU9bJ9030uz6c8B/sSfAvwbfQ3l5ot34yvo8ESa9dmWLI7+SgVD9CDX1pY6Zp+l6PBp+mWdvp9lAu2G3toVijQegVQAKuMQUBHfvX5R+Gf2ufixf/APBRq38J3t5Zv4QufFjaONIFmgWOEzGFXEmN+8YDZJwTkYxV6RPyvCYPirj14itUxDqfV4c79pJ2trpFWaTdn2Xdn6uKeMYp3XvmkwC3JoLqo9+2R1qj8rAHnr+FHekByCR09DTRIu4jGMe1AEmOaPcil428cj+dM3Bjx+WKAFxR/CeeaXO3qCc+gzRnj696AE5A9KXr359KTv3NGOOetAC98jk0nO7mlGMCjvjPFACAcE0dB70c0cUAAxj29aX26cUnfr+FLjHuaAE7HGSaXBxg9cUg9+po7DPWgBcjbnvSd+uaUA7uRg0dORwaAEGc4oJ4xjml7jrQfx4oATAC807tgD6UnX0ApPofwoAX2647UDJB4o789falJORxQAnGD39aOD2wKMc8Hijoc0AHPf8ACjoeOTRjjg5oB+Xnk0AL26fSg9M9aaM5xS+9AAenTmjPPuaTn1pegHOTQAhyD6UdT6nFHb39KXkDoKADqDxk0A4600g7qcMZ5oA+Lf29T/xgDfHOP+J9Yf8AobV+JCniv21/b3P/ABgHef8AYfsf/Q2r8SUPy5rCe5/oP4L/APJHP/r7P/0mB+nP/BOE/wDFSfFj2tdP/wDQp6/VH8a/K/8A4Jwj/iofiuf+nbT/AP0Kev1RNXT+A/mDxX/5LvF+lP8A9NwAcnrz71+IX7eX/J/1xn/oXbL/ANnr9vBX4hft5Ej9v64/7F2y/wDZ6ctj6DwX/wCSwl/16n+cT44B+Xiv6IP2ev8Akxz4Vd/+KZtf/QBX88C/d/Cv6H/2ec/8MNfCnB/5lq1/9AFZw3P17xy/5EeE/wCvr/8ASWeyevp2oyPwFJyRg/hThx17itz+GRPbpS/hikzjrR3x2oAOnAozQDkUh+nFACjGaTvzQOvWnHntzigAzwfTNJQeTxR2oAOmSeaOlA5yaTmgBT+VGOSf0o/hI6mkBPU0AA6DNB9OnvS85PekoAB065pR7daQdDkUZ4oAPxpe9J34pegyKAA4zQeuKTHBHfNGDxjrQAv8qXPt16UmRyKODz0xQAY7ZzRxj9KUAmkH60AHGRSY54xS5wM9zQMYI6nvQAd+n1oHXrmgdM9qMc0AHUgdq/jk+Ciov/BffwKp7fGQf+nF6/sbH3x65r+OT4MqW/4L+eCFHJ/4XKvT/sIvQB/YTqGlaXrOkTafqtlb6nYTqVlt7uBZYpARghlYEEEeor+Wb/gqZ+zB4Q+AH7X/AIa8S/DjS49A8H+N7Ga6Gk242wWN5BIqzLCP4Y2EkbhRwpLAYGAP6oZpre1sJJp5Bbwxjc8sp2IoHck8AfWv5af+CrX7SXhX44ftj+GfCHgHVYde8M+A7Ke0l1S1YPBdXszqZ/KYffRBHGm4cFg2OOaAPoX43/tL/FHxF/wbD/BLxbpfjHUtD8T3viSLw14j1LTrx4bm9jtIrpQHkXDDeIYGbBGTn1r65/4JA/EPxn47/wCCe3jKPxj4l1DxK+j+NJbXTZdTu2uJIIWtYJDEHcltu9nYAk43HFfCX7Sfwv1X4R/8Gun7PXhvxDatZa7feNItYv7V0KvA93b3syow7MIzGCPWvq7/AIIq3tlN+wx8V9OjuEe+g8cLNNArZdEeyiCMR1AJjcA/7J9KAPkr/grJ8Zvit4d/4Kg6V4X8NfEHXvDmhaT4Vsbuxs9J1SW1jinleVnmIjYbnJVRk54UCvoD/goR8a/ilYf8ETP2Wdc07xpqWj6z41tdPuPE15ptw1tNft/ZazkM6EEKZG3FQQCcZ6V8Sf8ABXDULW6/4LEapFbXUVzJa+E9LguVjcMYX2yOUbHRsOpwezCvoP8A4KGt5v8AwQm/YWY8FtLsf/TLHQBf+DyftS/tF/8ABuZquk/D34haleeJvD/j6dLlrrWnt7y80mK3ErWouidxCvJv2s3IXbngCvyK+Cvgj4o+Pv2p/D3g/wCEE1zD8RL6SVdMktdU+wyhlid5MTbl2/Ir9+enev6Av+CUcqp/wRc+J47p4h1Un3/0GP8Awr8nv+CaTb/+C2fwj3f8/N+R/wCAM9AH6reEvhP+0F8Lf+CGvxH8P/tDeIp9Z8Q3HiW3utKtLrVzqM2n2xliBRpyTnc4ZwoJ2598V8m2XgrWtT+EfifxhpNt9t0vw/Pbx6ssYJeBJ94SUj+4GTaT23DtX7PftpRsn/BO7xoYyQfOtP8A0oSvlv8A4J5aZZavZ/GLTtVtYr+wu7azhubadAySowmDKwPUEHFYTSckmf2HwBnVTh3w4xWZwjzezrptd03RjJeTs3Z9Gel/sV/tGz+OfDkfwt8aXxl8WaVbg6ReTP8APqNqnBQk9ZIxj3ZeeqmvhfwskMf/AAVT0hcjP/CyiBn/AK/WrU/aE+E/iH9mj9qrS9b8IXNzaeHp7v7f4W1OMndbOjZa3Zu7JnHP3kI9688+FGo3niH9vzwBrt6ES7v/ABrbXdwIxhQ73AdsDsMk1neT0l0P0vK8kymlTx+e5RJfVsbQb5VpyzSlzadN9V0lzLax+n37Xn7S+p/CLTrHwd4HaIeNtTtzcTXsqCRdNtySqsFPBkchtueAFJOeK+INA+EX7VHxl8GDx/DPreo29wPOtLrUvELW0l2P70KM4444OFB7VX/bPM9v/wAFCvF/9po727wWTwDGN0H2dBhfxDj65r9ofBV/omrfCbw3qXh2SKbQbjS4HsGhxsMPljYBj0HGO2MVt8TaZ+TV8dT8PeD8uxOWYaE62LXNOpOPNvGMuXRp/asldK0W7Nts/Hv4T/tSfFT4J/GNPBXxPuNT1bw3b3QtdW0/Wiz3umAnBkidvmIGd20kqw6djT/2nfGfxM8E/wDBRCbxHZeMdSGl7LPVfDi21/ItsbQop2CMHaQzLIGBBznmq/7empeGLv8AbgEekGB9QtPD9vDrTQgf68M5VXI6sIjGD3AwK9I/am+HurSf8E8PgR44uoXfWtC0e007V3YEuIZ4VMe7/ddQOf79Rd2aXQ/RcHHJf7QyvOamGhSlmMJU5wsrXaUoyS82uW+8lNXPrf8AaN+MI8Mf8E7pPGPhzU2stR8TWlrBo1zBJtkjNyodmQ9QVjD8jkGvh39iv4z61pX7W1v4N13xFfahoniaCSGOK9vHmVLtVMkTrvJwWCuhx13DPSvnPxT8Stc8ffs6/CH4YhZpv+EZ+0xBcf8AHw8su23A9dsZ2j616X8aPhLcfs7ftGfDbUtIZoDHpen6jHODkG+t9q3OPq67sej0OWtzny3g/LMpyKtw7ire3xjruDaV7U2lB91Zcs16s9t/bu+MOvW/7Qmg+BfDfiDUdKtNI01bvUUsLx4N9xMdybihBJWMKQD/AH6/SH4OxeJ4f2W/AKeM76TUfFB0K2bUbic5keRkDHee7AEAnuQa/HTwpYS/tD/8FQ7fUbi3eXT9a8RtqF1G4/1VjB84RvT93GqfVq/dBABEqqoRQOFA6VpHVtn4z4i0cLkeQ5VkEIJVYQ9pUdlfmlo1ffWXP90R/f0pCeMkUvNHatD+cwGCf60n1peNpOOM0ZAagBPxpcYHr6UdT7Umcj2oAXGD6mjIxRg49qOA2aAAY2nig9uKDnikzxxQApznHf1o6LxS54o5H5dKAEz+FH8NBGMe9BHymgBPpSjGfQ0D7p9KD2H50AHbpzR7ZoJ46UZ796AAdxmjB5P6UZP+NHbmgA7HtSEjrS8cZ70dzQAmO+c0ucUDBXk8d6Q+3X0oAXPI7UnOT/OjqpyaUUAGOAe/ek756+1H8PvS8Y96ADI3Uhxk0vy+9GcYNAHxZ+3tz+wHef8AYfsf/Q2r8R1+6MdK/bn9vUf8YB3v/Yesf/Q2r8SFHyiuee5/oR4L/wDJHv8A6+z/APSYH6cf8E4G/wCKj+LA/wCnXTz/AOPT1+qR5r8qv+CcA/4qj4s/9eun/wDoU9fqqRg1pT+A/mDxY/5LvF+lP/03AB1FfiD+3mP+M/p/+xdsv/Z6/b4dRxivxB/bzH/Gf057f8I7Zf8As9OWx9B4L/8AJYS/69T/ADifHKfdPriv6H/2eh/xg78Ks/8AQtWv/oAr+eBeF5/Cv6IP2ej/AMYO/Cr/ALFm1/8ARYrOG5+u+OX/ACI8J/19f/pLPYxSH8yKXj1pevtW5/DI0YB4PNKSDj1pOnWlJ6cUAJn5vU0pJI60g9h1o9elACjkDH50c5460DJHHrSAg8E4oAUkbuvNITwaXHPHPFB4GKAEA/Cl46j8M0e5pSOooAb1JOcUp4Az07UmBjgZNLzuoACBjPSk6jilzSc7sYyaAAfe5FL/ABZ7GjPGMc+lB75oAT6daTjr2pRRQAZJYU7J7c00/ex3pc4HHHrQAetB5IoxknJ5o6574oAMdqDjjNByeM0Y9PxoAOM896PWjOB+FHy59PegA5PbApenSkP50nGOvNAAfkUsfWv5Pvih/wAE+v2y9H/bL8ba54P+G2o6rCPEd1f6Pr+h6pCiyJJO8sUsbGRXRgGHBAIIr+sLqMHpTPLj24KKW9SKAP5ND+xp/wAFIfFZfRdW8N+OLuwuvlmh1fxkv2Vh/th7gqR9RX31+yB/wSYuPBPxW0f4kftH6hpmtXmmypc6d4N0xjcWomU5R7uYgCQKcHykBUkDLEcH9z1iReiBj7ipRjjigD5S/bK/Ztg/af8A2EfEXwytbyHSvEQli1Dw/ezr+6hvIc7FfAJCOrPGSOQHzzjFfzs+Bv2P/wDgon8GPjPf2Xw28FeMvCOrXTfY7jU/D2rxxWVzHuwC8yyBGQZyC3Tk8V/WmfSmlEzwgz9KAP5UPjP/AMEy/wBrvTPH3hnVY9Kufi/4h8R2S3fiPVLXUUl+w6g8jB4ZZZnDuFTyz52MElgOFGf0b/bj/ZI+M/jv/gkp+zd8O/h/oMfjTxV8PILO21qysLlUeUJp62zPCJCocB16ZBwc461+yu1W+8oJ7HFI+0DaVBHvQB+c3/BOr9nvx/8ABz/gmFq/gb4raP8A8Ixr/iDWL27fTxOkk9rbzQpCvmbSVD4Vm25OARn0r8RvE/7A/wC2l8DP2snv/hn4N8QaxNpWovL4d8XeELhTvTJCSZDBomKnDKwHVhyK/qY8b/Ej4e/Dbw+uqePvG2h+CtNbPlz61qcVokmOy72G4/TNeW+Ef2tf2Y/G3iNdI8M/HHwXquqSOEjthrccUkrHoqCTbuP0zQB8ffBr4UftceK/+CO/jnwl8fb661j4lalrH23QrHWr6OS+itEaNvKmkXKhmdZCiknAIBIzgeofsQ/CP4h/DWP4g6j450CTw4uqvbRWVtcyKZn8rzCzlVJwvzgDJ55r74WVGQCNRtIyMDgivNPGHxp+EPw48SW+kePvib4W8F6tPB58FnrWuQWk0kecbwjsDtyCM9OKjlXNzH3OE4qx+E4Zr5BCMXSrSUm2nzJpxdk72s+Vbrv3LHxX+Fvhz4u/BXVPBviSHENwu+1u1UGSynX7kyZ7g9R3BIPWvyz+GX7KHxp8N/tseETqfhoRaBomvRXdzri3CG0lhhffuTncSwAAXGQTzjBr9Hl/aj/ZulYBPjz4AYnpjxZaf/F161oniXw94l0OLVfDOs6f4g0yQ4jvdNu47iFvo6Ej9aUoRk02ejw/xxnXDmXYjAYfllSrJq0rvlbVnKNmrNre907LQ+Zf2ov2ZbT45eGrDVtEu4dG8faXE0dnczg+TeQk7vIlI5AB5VxnaSeCDX5/6Z8N/wBs34YaHc+EvDGn+L9O013YGLRLtZrUk9WRgxCZ9Rtr9uQoPWmFQSflA9aJQUnc9bIPEXNsky5ZbVpU8TQi7xjVjzcvXTXa+ut7dLH5IfAT9h/xlrHxNsvGnxtQadpMN0Ls6LNcC4vNSkB3Dz2BIRN3LAks3TjOa/Sr4r+Brf4h/s1+L/A2yNW1PS5IbUvwqTqN0LewDqp+lejDgYxgZp2BgcdauytY8DPOM87z/NaWYYiSjKi06cYq0YWaeiu3e6V2227Lokl+MX7P37L3xVH7Y3he88ceB7vw/wCGdCvvt1/c3hQRTtD80aRkE78yBDxxgE19l/tqfBzxN8UvgDo994O0xtX8U+H9QM0VpEwEtxbyLtlVM8FgQjAZ52nFfaCgAngD0pzDIIIyKlQilY97MfEbOsy4jw2dyjGM8OrRir8ttea923712nrtbsfnj+xD8CfGHgS+8U+NvH/h+fw9qtzAmn6Va3e0TLFu3zSFQTtyVjUdzg1+hvrjikAAfAAFLTilFWR8VxFn2M4lzapmOKSUp2VleySVkldv19W2Axn+VB4PHNJj5s4+lL/Djp9Ko+VExhuPypSckj1pB7Up5X3NACYFHf3peNg9aQ8tzQAe1HU+/egnK+lL1GM84oAMcZzQOme+KTHrR1I/nQApJC0HJGPypDxkd6Ud6AA9QM0dD7mkPbI+lHXGfyoAcRzg0nOcdj7UmBt560oGRweKAAffx6UhPA7UpB5pM88c+tAADjBFKev8qT0pSeM/pQAd+e/SjuOe1A9+4pP48/zoABwozQcbT60p7+tBzgEjNACDIPsaBj1o5/GlzjjFAC5/Omg80mec9Kd/CeKAAYzkfgKD933oz/nFHGSfSgD4s/b2H/GAd5g9Nesf/Q2r8S1Hy1+2v7ep/wCMA73H/QesM/8AfbV+JSfc5rCe5/oP4L/8kc/+vs//AEmB+mv/AATg/wCRn+LA/wCnXT//AEKev1TBPPevys/4Jw4/4Sn4s/8AXpp//oU9fqn/ABegq6fwH8w+LH/Jd4v0p/8ApuAD1J61+If7eQ/4z6nP/UvWX/s9ft4OwHWvxE/bxx/w33P/ANi9Zf8As9OWx7/gv/yWEv8Ar1P84nxsOB+Ff0Pfs8DP7DXwq/7Fq1/9AFfzyKPkI7Y6V/Q5+z1n/hhz4VHv/wAIza/+gCs4bn6/45/8iPCf9fX/AOks9j60fwnJzSnoOPxpOpIz1rc/hgMYGc8+9ByKO2aXjigA5PtR16daMAd80n8OQeaAAk9QMetBPrQTxzS8YPrQAe9JyDS4wMZyP50dTwMUAAySQKOCevtSY6dvelH5UAB64FGMd+aOMDFIe3egBe5GOlJ1OKO/b60ZHPr60AL3z+tJ1PvQPu8ml/hHegBOM0dsUc5zil9sYyKADqeKOPx70ZwtHQ0AIAefTtS45z270hHPGcUZ5oAOvGcmlxyKMe+KT2ByDQAvWkPXjNOPHFB9TyKAEHJ5pOpyO1OJHXpSHHAHU0AJ696M8e1LjnpgUbeMYwBQAmOM88Uvf0+lGCQO3NBPOM4HrQAnRqX1zwe1IemetKegB60ABPA9a+Xv2wf2jdN/Zg/Yj8SfEiW3i1LXyy2Hh3T5jhbq/lB8sNjnYgVpH/2UI6kV9Q/WvxD/AOCyMty+nfsy2moZXwdL4qvDqjfwhgsA5P8A1yaX9aAJv2Zv2B7v9oTRLb9o39tbWtY+IPinxYg1DS/C9xfyW8FnayDdE02whl3KQUgjKqi7c5JIH1R8Sf8AgmF+yJ448AzaVovw8/4V1rCxFbPWvDt5Kk1u3ZmjkZklweoYc+o619+aTHbL4Z09LIKtkttGLbb08sKAmPwxWHrfj/wR4Z8feG/C2v8AizSdG8S+IJJI9D0y9vo4rjUWQbnWFGILkD0+lAH4+fsmfFj4ufsn/wDBRhf2If2gNem8XeGdUUN8OvE1xIzbVcM0KKzkt5Uuxk8skmKVdoO0155+0l8KPBXxx/4Op/Anw38f6ZJq3hTUvBcBvraK5eB38u0uZU+dCGGGUHiuq/4KnrFF+39+xfqOgBj44OvlYViTLtGt/amLjviRnx9TXA/tRfGPRvgF/wAHPnhX4p+ItD1bxHpuleCrcTWGhwrLdymW2uIhsVmUHBYE89BQB96n/gll+xedMaH/AIVneAsuPMHiO73j3B39a/Pn4pfDnWf+CYn/AAUV+DnjP4QeMdYvfgv461L7DrnhbUrnzQEjkjWeNgMLIQkwkikIDqykEkdfo/UP+CynwX0+xaaf4OfE2AD5Y2ubOziRmxwCxm4/WvK9P8F/Hn/gpN+2v8J/ix47+HM3wj/Zn8ITpf6RbapNvuNaQyJMxjBAMpmMcamQKsaxjgseoB+7EUhkDEA4BIH4VMenBpFUImFGOcnHalGQtAAev86PpzR1zyaB15GKAE70v50oHWk6/X2oATv0/GlOQetHTHFHHpQAnQ/TpSjrn2pOpJpQQAeQTQAuT3GKT9ff0pD+Jo9qAA/rQOhNHU+nvR7dvWgBRijnPHWkxwT0+lKBwOaAD+H370duDxSZ5OfwpR3oAP1NIO+DS/nRn3oAaaXOBxSdvc04Yx0zQAntjmjvx2pcj60cgZoAO/PFHQdfpR168f0ox0/u0AJxtxmlxxn8KB/kUYwcDmgAGCfejPPtS4zj+VN4x9PSgA68noaPz4peSMdqQ9OT+VAB1PB6UYO76UbfelH50AB4IHWl52im84Pr6Ue5OKAF5NGO+frQSdvHFJyaAPi/9vU/8YB35/6j1h/6G1fiQnQV+2/7eeP+GBb4Y/5j1h/6G1fiUgwnHFYT3P8AQbwX/wCSOl/19n/6TA/TX/gnCP8Aipviwf8Ap10//wBCnr9Us4PrX5Xf8E4j/wAVL8WAf+fXT/8A0Kev1RPUYq6fwn8w+K//ACXeL9Kf/puADr1xX4i/t4j/AIz5mPb/AIR2y/8AZ6/blRznt2r8SP28h/xntL/2Ltl/7UqpbHv+C/8AyWD/AOvU/wA4nxup+Q564r+hr9nn/kxv4VED/mWrX/0AV/PCc7fSv6Hf2dj/AMYM/Cn/ALFq1/8AQBWcNz9g8cv+RHhP+vr/APSWezDlcGg/dNHekB9vqK2P4YF6Efzo49aMDp2oPUc5NABjjGc0cDtkUAHnmkPPAGKAF5B6Ue+cgUmOfWj1oAOxPSjHqeKXPy9PwooAOcj0pDyOKXJwe1A45/SgA96McdKTHI7ZpQSCcUAIOQKOOg6UY+bOaXHPXmgBM4xjpQT0pecDPekxg8jgUABPHtmjPr60Ece3tSnGMGgBO/t3pc8dP/r0Y49fajtigA6ij696OM+9HfGaAExggd6X68+9HBBJGfrSdaAFGc+386B0yMfWgYJ9MUp68fhQA0+/Sl/nR1FKMA8igBP4R+tGTgk0dz6HpRngcUAHXpwKOCp/zmjv0o+gI9qADsMD/wCvRxnk0Z7E0e/egBD9cmviv9vH9mab9pv9gnWvCmiRxt480ecav4WaVwgkuY1ZWtyx+6JY2ZM9A2wngV9qD3pzDPHrQB+PH7F//BRLwdB8MtP+B/7TeqH4W/Ffwkq6O+oeIY2trbUVhHloJnYYguFACuJMK2NwPJAi/wCChCfsb/GL4EJ451P48+GfDPxb8NWjP4S1jw9rSahd3DBjIlq0FszOyM/KuMNGx3A4yD98/Gr9kr9n34/Xqah8Tvhppuva4iBE1mBns79VHRTPCVdgMdGJFeH+C/8AgmN+x74P8Uwax/wrWXxPcRSeZFF4i1me8gU9swkhG/4EDQB+OH7IXxSvf2j/APgsZ8EvEX7UfxABvfDWixQ+DhqNr5Mer3cBb7MjP9zzGkLSGQ/6x41Xqa+4fHBY/wDB438Lgvzf8UYgOR1/0C6r9KviV+y18Cfip4s+H+t+Mvh3pt/qfgy4jl8PzWqG0+zrGwdICItoeEMAwibKgjgDJztXH7PXwnvv2y9L+P8AeeFEn+KmnaadPtdZN5N+7i2sn+q3eWW2u6hiucEigDT+Lvwb8FfHH9nTxL8NPH2lx6h4e1m1MblUAltpBzHPE2PlkRsMp9sHIJFfkj+xv8Y/GP7Hv7b2r/sM/H3VC/hya93fDjxFcttgxMxMUas3SC452jP7uYMn8XH7kEgDivnv4y/sw/BX4++KPCWtfFDwXD4h1bw3c+bpV4l1LbTRjcHMbPEyl49yhtjZGeRjJyAfQC8xAk9af7daYibUCjgCnYwcg0ABHHt3pc8AHmk4wR1pex4oAM8fzo6DOab/AEp3pzx6UAGRn1pOvv8AWl5x0zik559OwoAXGPfikH0pT69aTr2oAXvgdfWkPXPej0PSigBeuPSg/N06UgxjNGDjpgUAGOvrS8YGen8qSjHrzQAvUe1J05H5Uo6jNGBjH+RQAnajvyaXt15o4I6c0AJzxnk9qOxwcD1oJ4oHp+lAB2NKD83v70dDikGehGaAFPHvRyTwKOcc0DgdaADvgcj1oPXrRxmjjt1oAOmKO+elJnBHt3pc8UAA6nv60Hv2FJ3waXv0oATGFHf6UvVuvWk59MUvVuPzoAOP8RSHPrx3oPCEd6X2NABnB68Un6fWl6HHQUZB69KAPi79vPj9gS97/wDE+sf/AENq/Etfuiv2z/b1Gf2A7z/sPWP/AKG1fiWn3a557n+g3gx/yR8v+vs//SYH6af8E4j/AMVR8WB/06af/wChz1+qXt1r8rv+CcQ/4qj4s/8AXrp//oU9fql0PA5rSn8J/MPiv/yXeL9Kf/puADrg/wD6q/Eb9vI4/b2m5/5l2y/9nr9uRjdX4ift4HP7ftwOw8PWX/s9OWx7/gx/yWEv+vU/zifG4GRk8V/Q9+zwAP2G/hTx/wAy1a/+gCv55McV/Q1+zvz+w18Ksn/mWrX/ANAFRDc/X/HL/kR4T/r6/wD0lnsueeRRjg5OOKD+QoyOOOtbH8MiZOKUHLHjn1oxkY70Yyw9qAE4z2FHc8Ypeg9ee1IMnrQAclenFJ/F60ufmOD1pehxigA6A5/Ok78DmlHQH0o6DigBOg4pSewoGNuaQep4oAXsDR6+lHAP8qO2fWgAJ6+vrR0Y9+PWjHHoaD7daADsOc0n15FOJPfmkI+YmgAHB9sUdsY5FIQMfWlOcYFAAfXH403PtzTuKOvJ9aAA4HvSA96Xqf8AGkxnnFAC4wOOlGfek4P1pw4HTNACAHFJ1pc5PJoz+tACA84xS+nrRx0FJ2OKADrnP50o6+9GMAd6Qdc0AOPDc8mk5BGeaM+2aP4aAEwPp70voc0c9+lIccDFAB2z0oHXjrin4+Wm4AzjigAx3JxR36delHBwP60vbmgBvAGM5p2evGKbjGOc0vGOevagBD/kU4AbffFJjjg4oJ465NAAT8gz0pOoyKXjYKMDBJoAOO3OKTv1x7UuPlwOM0nsOo9aADqcGjOBjoKUDPPf3oI5wKAD19KTI44wRQcDOfxpwAOTigBvHGetLzmkycnilJH+FAAenX/69HbHf+VKchcnkUgORjt6UAHP1HpQfrxQDhumKO9ACD2OaAPmPYUv4UHtQAdjzj0oBBwcc+tIRkk4p3YdqAEIGTRg5zmjt6Uh6UAIeT1+lLj/APXS46d/Wgkf/WoAO3PWkP0pcZPFHQYoATr7HvS8Z5ozwQfzoA6k9aADt1HWjA6ZpOnpR2yOtACmkyMdKXAPHtR2wOvegBTy3HIpp7ccUo6AUoyO+aAEGce9A6EZyKB1OKKADrj0o59eKBkrjtRwODQAH73PNBPT09KQZ/AUvXr+FAHxd+3r/wAmD3gA4/t6x/8AQ2r8S1HyCv20/bzH/GA97/2HrH/0Nq/E0DK1hPc/0H8F/wDkj3/19n/6TA/TP/gnF/yM3xXP/Trp/wD6FNX6p9xX5W/8E4h/xUPxYOefs2n/APoU9fqhk5HNXT+E/mDxX/5LvF+lP/03AB2/WvxD/bwH/Gf1x/2Ltl/7PX7efxY7e1fiL+3gR/w31cf9i7Zf+z05bHv+C/8AyWEv+vU/zifG44TJNf0N/s7jH7DPwoz/ANC1a/8AoAr+eNj8lf0Ofs8E/wDDDPwp9f8AhGbX/wBAFRA/X/HL/kR4T/r6/wD0lns2Mg8/nSHBXPel7DPAo5z0rY/hkM85NAxijjPtQRlQcYoAMbaBk0cbge9HJ5HWgA7UpHIwM/jSYH0oHX+XFAB824nsKDnAPrR/CMUDrkDigBOc4IpR69RR1xmk4A4oAXo31pKcOvWkIy3PSgBMZXg4HpSqDjmk6HHalzgUAfH37Qv7cnwI/Zm+KuleDfijqWtWWs6hpg1G2TTtFe7QwmRowSwIwdyNx9K+fh/wV2/Y83YGt+LP/CVf/wCLr81v+C0hJ/4KFfDoDqPAcf8A6WT1+PsFvJKw2Kzt2CjJpAf1Xf8AD3T9j1TzrnisZ/6lST/4umn/AIK7fse9tc8V/h4Uk/8Ai6/lYaxvC3+pk/74b/CmjTr0nAgkP0Rv8KYH9VI/4K7fse5z/bfisf8AcqSf/F0f8Pd/2PR01vxX/wCEq/8A8XX8rH9mX/8Az7S/9+2/wpp0+9B/1En/AH7b/CgD+qn/AIe7/sff9BrxZ/4Sr/8AxdH/AA93/Y9A/wCQ34r/APCVf/4uv5Vv7Pvf+feT/v23+FPXS79jn7LMR7RMf6UAf1Tr/wAFdP2PXb/kN+K//CUk/wDi69J+EP8AwUf/AGa/jf8AtGeHfhd4G1PxFceKdaeRLFL3w+1vCSkbSNucsdvyo3av5CrmCa2KiSN4iRxuUr/OvuX/AIJoZb/gtX8Fc8/6XeH/AMkpqAP7BHcCHcvfpX5yeLf+Cp37KXgj4peI/Buu6x4nj1vQ9Tn06/SDwy7os0MhjcK275huU4Pev0XxmzB9hX8Rf7TtnKn/AAUU+Oe1GVT481UjKkZ/0uSgD+jz/h7n+x4X+bXvFS/XwpJ/8VX1Z+zr+1Z8JP2otB8Tal8Kb3VL610G4hgv31LSmtNryqzIFDE7uEOfTiv5qf2K/wBgrX/2utA8Y62/i4eB9A0O4itEu3083BuZ5FLbVGQMKoBPP8Qr9P8A/gkN4Wk8Ba5+1T4Bnv01G40HxhZ2Tzou0TeWlxHv254B20AftTk44pQcD8KQqB05Hel3DIoAOcc/hQOmR1psjbFyATSLIBHyrf8AfPFAFXU9QttI8Nahqt4zLaWdtJcTlF3EIilmIHc4B4r8yf8Ah7r+x+sh/wCJx4tznH/Iqv8A/F1+hnxAnjT4H+NJGJCroN4eRj/l3ev4SJ3zeYHTI5oA/uX+Cvxk8HfHv9nvRPif4AmvJ/CmqvMlnJf2ht5iYpWifKEnHzKcc8iua/aH/aS+Gf7Mvwn0zxl8UbvUbTRL/U10+3fTNOa7fzmjeQAqCMDajc/Svm7/AIJdyxx/8EU/hWA2T9p1POPX7fNXgP8AwWZBm/4J3eBFjyT/AMJ1Cc4/6dLigD3r4d/8FOv2W/iX8b/Cvw/8Lat4ml8Q+IdSi0/TkuvDbxRNNI21Qz7jtGe9foeGQx7+g61/Fh+xlDNF/wAFVv2fpJUZUXxzp+SVP/PUV/aCksZtup6dBQB8A/Ej/gp1+y98Lfjr4p+HXirVfEsXiPw/qMlhqKWvhtpYllQ4ba+8bh74rjf+Huf7Hq8nW/Fg+vhST/4uv58v23Rt/wCCtH7QeDnHjW8/9CFfL8NvdXSnyYnlAPO1Cf5UAf1Vn/grx+x6G/5DXis+/wDwir//ABdT2X/BWr9kO+1q0srfV/FjT3MyxR58LOBuZgoyd/qRX8qn9l6gPv2syj3ib/Cui8Jafen4n+HVFtKR/aduM+U3/PZPagD+8GNxJGHByDT8ADPaq9uhW3yTxyMU4zpuKdT7UATcdqMU2M7hgqR9RTjwRigBRzz2oz6UnfpSdTyMCgD5p/aP/at+En7Lug+GdQ+Kt5qtpb69cTQaedL0trss8SqzhgCNvDjFeJ/Cz/gpb+zL8YP2gfC3wy8Gap4jm8UeILv7Lp0d54daCJpNjPhnLnaMKecV8T/8Fuw3/CrPgHzj/ican/6Jgr8r/wDgn5gf8Flv2fTu5/4SbGP+3eWgD+yoOPI3noBk1+d3xG/4Kd/st/DD47+K/h54p1TxNF4j8O6nLp+pJa+HGliWaNtrBX3jcMjriv0LPzWPHZOa/i7/AG1rS4b/AIK0/tEeXE5B8d3+DsPP70+1AH9W37Of7Vfwp/aj8MeJdY+FV1ql1Y6FdxWuoNqmmG0ZZJELqFBY7hhTzXqvxV+Jnhb4Ofs/+J/iX4zlubfwxoFp9q1CS0tjPKqb1T5UBG45YcV+P3/BEu2lg/Z3+ORmjZGbxNYYLKRn/RpPX6191/8ABRJyv/BGn49Dp/xIEH/k1DQB4of+Cuf7HzNn+2vFn4eFJP8A4uk/4e7/ALH3/Qa8WH/uVX/+Lr+Uzeyk4NXI7G6lhDpDI4PdUJH8qQH9VI/4K7fse/8AQc8V/wDhKSf/ABdJ/wAPd/2Pc/8AIb8V/wDhKv8A/F1/KsdPvAcGCQfVD/hS/wBnXxHFvIf+2bf4UwP6qP8Ah7v+x7/0G/Ff/hKSf/F0o/4K7fse5/5Dniv/AMJST/4uv5Vjp16OtvJ/37b/AApP7PvSeLeQ/wDbNv8ACgD+qn/h7r+x4P8AmOeKv/CUk/8Ai6X/AIe6fsej5v7b8Vn/ALlST/4uv5WF0y/J/wCPaYj2jb/Cmy2lzDCS8LqoHJZCMfpQB/VP/wAPdf2PTz/bXiz/AMJV/wD4uvvz4UfFDwt8Zv2fvDHxM8Fy3M/hjXrU3NhJeW5glZA7IdyEnacoeM1/CeCQwr+yD/gnYpH/AARq+Ax/6gDn/wAmpqAPtUE84oHB9qOrYxzRgY5zntQAp9egpMZOTS+wo7g4zQAYIGKXsT0pOp+lA4X/ABoAXHGKTv7UYO72oA5yP50AH8XXjFIOmMUvfNJjnI6UAL64FH60mSKB+lACnPT9KTPQZpTyuR1oGcZxxQAvY9/rR1wMUZ5x0NJ/F9aAPi/9vIgfsCX/AL69Y4/77avxLQ8V+2X7euT+wLeZ6/29Y/8AobV+JafcrCe5/oN4L/8AJHy/6+z/APSYH6cf8E4j/wAVJ8WAP+fbT/8A0Kev1P78V+Vv/BOIY8UfFj/r10//ANCnr9UuOM/hVU/gP5i8WP8Aku8X6U//AE3AQcnPSvxE/bw/5P8ALj/sXrL/ANnr9uxxjIr8RP28Mf8ADftz6/8ACPWX/s9VLY9/wX/5LCX/AF6n+cT43b/Vke1f0P8A7PAx+wz8KO//ABTNr/6LFfzwn7v4V/Q9+zyD/wAMN/Cn/sWbX/0WKiB+v+OX/Iiwn/X1/wDpLPZOp5/KjAHGeaO4z1oPTA5NbH8MCDg9cml5x14ox1PWjvx0oADy3rSZHOePpS9s9KQd6AF6jJo7Z5o69+KX6nI70AJkE5oHTFB+914pB1I/KgBcfPSZw+O1L2xRjr1oATr06etHfAo6D1oHJ44FAC5AB9KByaMYX3o6MMnmgD+ZX/gtJgf8FC/hycf8yJH/AOlk9ePf8Eorazv/APgr/wCHbW+s4L23/wCEa1QmK4hWRMiEEHDAjNew/wDBaYg/8FB/hz6jwIn/AKWT15F/wSUGf+Cxvh0+nhnVT/5AFAH9UUfhDwufmPhrSTn/AKhsX/xNSjwl4WRiR4c0oD206L/4muhzhF9yK/mI8Yf8Fdf2o9E+K/ijRbOz8FfZLDVrm1g3+H5GbZHMyLk+fycKM0Af0rN4Z8L448O6Ufrp8X/xNNHhXwsxx/wjmlZ/7B0X/wATX8wf/D4T9q3P/Hv4I/8ACbk/+P08f8Fhv2rB/wAuvgg/9y3J/wDH6AP6eH8JeGTj/inNKx/2Dov/AImpv+EX8MonHh3Sx9NPi/8Aia/mDP8AwWI/asKHFn4I3YOD/wAI7J/8fr+kv4M+LdT8f/sl/DDxrrawrq+veFrDUr5bePZEJp7dJH2Lk4XcxwMnigD8Ff8AgtZp+naf8bPgMthp9tYLJoepFxbW6xbsTxYztAzXx9/wTLRD/wAFpvgyQBnz70/+SM9faP8AwW7UH41fAQjgjRdT/wDR8NfEv/BMtyv/AAWq+DHvcXo/8kZ6AP6/0O2JQf7ornLvwb4U1C6knu/DGkXMzsWeSbTIXZieSSSuSa6ZQDCnsooY7UOOeKAOdSLw34Q8N3dwV03w1o1uPOuJAsdrBGB1Zjwo+pr4O/ZI+FHwZ+FX7Vfxs1/wH8dNI+KPiTx9qTajLpVhe27Np0KyySlQsbsXwZcFyBwBxXxz/wAFhf2gfiJ4Mg8L/BPw9fW1h4N8XeHzfa0Rb5upHiu8KiS5+VCFGRjmvxS+AHx68cfs6/tCW/xL8A/2e3iGGynswup2pngaOZQHyoZSTwMc8GgD+4dSSoJ44rx3xh8fPgp8P/G7+HvG/wAVfC/hLW0RZGsNW1mK3mCtyCVYg4Ir+cZ/+CxH7VjLhbTwSn08PSc/+R6+Avjb8avGfx+/aP1n4nePWtG8QakIxMthbmGCNURUUIhZiBhR3oA/XD/grP8AGTw34s1z4Qa98IfipBrVrFaXdrqE3hbxCWjVt6uok8l8ZwTjPNfjXcfEb4gGII3jvxE4P97W7g/zev3D/wCCcP7HvwD/AGgP+Cad34g+J/g9/EGr/wDCX3kK3C6hLA0aRpEFA2EAfeNeiftWf8ErfgZo/wCx1408X/Byw1Xw14z0OzbUII59UlvLe5iiBaSHy25BZejA8EdDQB/PPL448Z3Fo8U3i7W5kYEMr6rMwYHqCC1cqDtbJ608bUmwwO0dajHLjPc0AdBp/irxPp1hHZ6d4i1Sxs0JKwW2oSxxrk5OFVgBzzX7B/8ABHm5vvF/7bvxLtvFN5L4lsLfwaJI7bVpDdxo5u4huVZNwDYyMgZwa9M/Yj/4Jwfs/fH7/gnD4J+KPjp/E48T6tc3yXP9na0tvBtiupIk2oYmx8qDPPWv04/Zv/Yc+C/7LfxN17xT8ND4gbVdW04WF1/a+rC5j8oSLJ8qiNcHco5oA639qfw34b0v/gnD8cL/AE3QdNsL638EalJBc21hHFLE4t3IZHVQVIPIIOa/jXXxz41DZPi/W8Y76tN/8VX9oP7WgEf/AATJ+PLN/wBCLqef/Adq/iVZ9wwB2xikBJdXVze6hNdXlxLdXMrFpJZpC7uT1JJ5Jr+j7/gi/oujah+xB8UbjUdKsr6YeN1VXubVJGUfY4jgFgcc1/N7HgSjeOPev6Wf+CK6Kf2FfikVxg+OR/6RRUwP18k8KeGmiP8AxTuln/uHxf8AxNMj8K+GYSHPh7S1YHII0+LIP/fNfOn7afxo8V/AL/gnR48+KHgtLF/Eukm0WyGo25mgzLdRxNuQMufldsc9a/A5v+Cwn7V5fiLwVj0/4Rt//j1AH9ThO+M7eBX8uH/BWfxR4l0T/grlqFtpXiLVNLt18JaWfKs9QlhTJWXJ2qwGTiqrf8Fg/wBq8KB5PglSe48OP/8AHq+5Pgb+zf8AD7/go7+zlpP7S/7Qa6inxG1C4n0i4/4Rm9/s+z8iykMcJERVyGwxyd3PoKAPF/8AgjF4j8S+IP2mPjR/bPiDUtXgh8N2ZhS+vpJghNyckB2OOlf0OAsOor8Kv2h/BGh/8EtfhNpHxG/ZnW4/4SHxlqo0XWP+EsmOpwG3iie4Xy0Hl7G3qPmyeOMV8fH/AILB/tX+RnyfBHTr/wAI4+f/AEfQB/U3xjtVS9u7Ow02S7vbqKztYxl5p5AiKPcngV/LMf8AgsF+1lnIPgwe3/CNN/8AHq83+LP/AAUw/ab+MXwT1XwJ4i1jQ9K0HUggujoukfZbg7HDjbLvZl5UZx24oA+2f+Cz3jzwv4p8OfA3SvDniHTtcntL/U5LtLC7SYwkpbqA20nGeevpXjP/AASh/Zm8deJP2zfC/wAetV8JqfhroBultdTu5Qha98nbG0SHl9pc/MOM5qH/AIJq/s0/DL9rPXPirL8a7bUvE0XhgWEmlxx6pJAA1wZxJvK8sD5KYGfWv6SPAHgXwx8M/hRofgfwbpUWi+GdItxb2FnFkiNB7nkn1J5NAHaKFRdprnbnwp4cutSlvLjw9pdzcStukll0+JncnuSVyT9a3pgRCzD0r+dH9oj/AIKk/tJfC39uv4tfDnw5B4Rbw/4d8T3WnacbzQ3km8mJyq72EoDNxycCgD+iCy07TNMhePTNPtdPRyDItrbrEGPqdoGa+Ov+Chw3f8Eafj2f+pfQ/wDk1DXlP/BN39qz4nftV/Cj4m638TI9GjvNB1m1tLD+x9Pa2UpLCzsXBdsnK8HivV/+Cih2f8EZfjx76DGP/JuGgD+OV1QO/PTpX9sf7Nnhrw1L+wJ8FZJPD2lySSeBtKd5G06IsxNpHkk7eT71/Euclyepr+4n9myJY/8Agn/8Exn7vgTSf/SOKgZ6TL4Q8LtgjwzpOe//ABLYf/iakHhTwukQ/wCKb0kY9NOi/wDia/K7/gpD+258Xv2Vvi38M9C+GkGgS2uvaPdXd62saa1y4eOZUXaRIuBgnPWvzUH/AAWG/auz/wAe3gg/Xw5J/wDH6BH9PX/CLeFz18OaUf8AuHRf/E1IPCfhYdPDmlD/ALh0X/xNfzBf8Phv2q882ngf/wAJyT/4/SN/wWG/auzxb+CV+nhyT/4/QB/T8PC3hgDnw7pQ+mnxf/E18n/tueG/DsP/AASh/aBuINA02CePwXdtHLHYRK6HaOQQuQa8B/4JuftffFb9qvTPixL8Tl0VW8OyaeunnR9Oa14nE5ffl23f6tcdO9fT/wC3Ai/8Oj/2gj3Pgq8z/wB8igD+LmQbZz7mv7H/APgnac/8EafgNz/zL7/+lU1fxvuSbhvrX9j3/BO3/lDR8Bu3/FPv/wClU1AH2r/FRxkc8ClHfNHVOfzoATHYUdBzxS4+Uc8UnpigABbI4pcd+tJwO/NHJbHagBcj1xQB1xRgA+1Hv0oAOtJyfTFGPQ8UvANACcjNLgEDtR2o7jjIoAP4qQUZy2aXOR0oAOjZHP1oOSaMnafWjAx15oA+L/29P+TBb4/9R2x/9DavxKT7n4V+2n7en/JgV/8A9h2x/wDQ2r8SENYT3P8AQfwW/wCSPl/19n/6TA/Tn/gnH/yMnxY/69dP/wDQp6/VDvxX5Xf8E4iP+Em+LHH/AC7af/6FPX6okndjpVw+E/mHxY/5LvF+lP8A9NwDHOOtfiH+3h/yf9cZ6f8ACPWX/s9ft4MA1+Iv7eA/4z6nP/UvWX/s9OWx7/gv/wAlhL/r1P8AOJ8bkfJxX9D37PB/4wb+FJ/6lm1/9AFfzxfwn6V/Q7+z1x+w38KR1/4pm1/9AFRA/X/HL/kR4T/r6/8A0lnsZ680Z5P60du9HHXpWx/DAp6dMCm9wOtHoP5049KAG5BOf0o/iORx2o4znGPSjPPvQAp7880EECjIGPT1o5zzz6GgA4PUUfTik/izS9uv5UAHXApOvBpT+QpM9aAHdM9KOue1J0BxzScZB/MUAH8PX/69O9v50mOetKOuc/SgD+ZT/gtKB/w8G+HJzyfAif8ApZPXkX/BJZsf8FjfDY/veGtVH/kCvXf+C0wP/Dwj4ck9P+EET/0snrx3/gkyM/8ABZDwx7eHNUP/AJL0Af1jsctGR0yK/g++IXPx78bE/wDQfvSf/Ah6/vCUfKv1Ffwh/EhQvx/8dAdvEV9/6UPSA4j2pO9FLTAepG0g88V/cL+zSqj/AIJ3/AvZ0HgDSMf+Acdfw7jr+Ff3B/sv7h/wTi+A+48/8K/0f/0jjoA/Eb/gt0W/4Xn8BAen9hal/wClEVfFn/BMraf+C0/wYB6/aL3/ANIZ6+2f+C3W3/hdvwGB+9/YmpY/8CIq+Iv+CZob/h9V8FsD/l5vc/8AgDNQB/X9yIV9No/Cvzt8V/8ABUf9lPwP8UvE3g3XtY8TR63oWpz6dfrD4akkQTQyGNwrBvmG5Tg96/RIn/QQO+BX8Qf7TiH/AIeKfHTDA/8AFe6r/EP+fuSgD60/4KVftPfCv9p79oH4eeIvhZcapcado/h2WxvTqmmm0YStcmQbVJORtPWvhX4YfDPxn8YfjZovw78AaUNa8V6q0i2NmbhIRIUjaRvnchRhUY8ntXCbQEO7BI9819y/8E2JfL/4LSfBDp+81C7j/OxnpAal9/wTK/bD0zw3faxffDKCKxs7d57h/wDhILM7URSzHAk7AGvglonkvlgiQySswVVUZJJOABX953iHS11f4b6zosuVjvrCW3YqMkB0I4/Ov5OfAH/BO39p7xR+1FFp9r8L9S0rwxa62Hk1jV5I7WH7Ms+d4LNljsGcAUAfur/wTI+D3xB+DX/BNmDw98RtDPh3WdQ8QXOqW9o86SOLeaOLy2baSFJ2n5TyO9fodLDFcWEtvNGs0UilXR1yGB6giotPtRZaRa2gOVhhWNfooAH8qx/FPirQvBXgfUvEviTUYtL0WxhaW5uJmwqqBk49T7UwP5sv2sP+CZ3x3b9qT4q/EH4e+F/Dq/DR7m41S0S21eG1MFuEMjjyWxtIAPA61+PkeFlG72xX79ftNf8ABXfQtV0DxR4D+Cfg5dZ02/0+Wxl8RayzRqVlRo38uAAE8Hhifwr8AyQbgY6ZAFIFof14/wDBL9GX/gip8JNvGZdSJ/8AA+evob4//tGfDX9mf4ZaX4y+KV5qFlouoakNPtm07Tmu3MxjaQZVTkDajc187f8ABLueNv8Agir8JgDnbPqanAzyL+bNfOv/AAWklLf8E/vh2i/Lu8cp146Wc9MDrPiH/wAFAP2dv2kPgb4t+A/ww1XXdQ+IXj3SLjQfDtve6BJawS3lzE0cSySsdsaliMseBX5Jx/8ABJ/9shpBjwhoIH94+K7XH86+ff2J2Mf/AAVj/Z8ZmG3/AITix43A9ZMV/abGyG2TCn7v9w0Afyez/wDBJ39sjaD/AMIn4db2TxZbf41+yP8AwTP+APxK/Zo/Z0+IXgr4sadZ6PruoeJU1KzitNRjule3Nsse7chwPmRhj2r9M4yOhHPuK/Bz/grJ+0H8X/hB+1N8OdC+GvjO88I2OpeEXnvfsSqGmcXTqDkgkYHpSHufol+3n8PvEXxq/wCCdXi34UeAEs9T8c69PaHTNPnv47czCC5jmlO5yANqIxr8AT/wSh/bK8vf/wAIVomf7v8AwlVpn/0KvRP+CZvxM+IvxH/4LP8Ahi88b+MtX8UzReHNVYf2heNKqgwY4UnA5I6Cv6iFdJFKlcN3G2mI/ktT/glR+2XJId/gPSYlH8T+KbPH/odfot+zF+1J8Kv2Df2X7f8AZs/aHuNU0L4peH9Xu7rUrPR9OOpW6R3TCeEiaI7SSjAkDkV9Tf8ABQj9sjX/ANkv4ReEF8G6Tp+q+K/E09zHbPqcZkitUhVCXKBgWyXx1xxX8tnxU+Jvir4z/HrxJ8SvGtzBceKNbuBNfPbxCKIkKEAVMnAAUCgD9zP2sfiV4d/4KXfCvw18MP2V4r3xJ4s8L6q2t6tDrluNKiS0aJrcMskpwzeY6jaOcHPavz813/gl3+114a8B634j1XwhosWl6Vp817eMnia2dliiQyOQoPJCqeB1r6X/AOCKUQ/4bM+Lkkgyy+DoQo68G8TNfvz8bpD/AMMc/FoRxnjwZqmPl/6c5KAP4YGUA8HPpX3P8Lf+CdX7T/xi+A/hz4jeCfDOkXnhbW7cz6fNc+IreCR0DshJRjleVPWvhoIWkXHoK/se/wCCeCrF/wAEafgLlDk+HmP3fW6moA+bv+CYX7J3xk/Zjk+MB+LGkafpQ19NNXTTY6tFeb/INx5m7yz8uPNTGevPpX6XfEnx54e+FvwO8UfETxbNNbeGfD9g99qUttAZpViTqVQcsfYV2UbYbIRlB/2DXyr+3RMq/wDBIb9oU4IA8GXXb6CgD5zn/wCCt/7H6wvGNY8WSHGPl8Kyj+bV/Nh+0b430P4nft5/Fv4g+F3nk8O+IfFN3qGnPdQ+VK0MkhZCyZO04PSvGHBa7bB/i9aRkIbgr/30KQz+ij/giQGj/Z7+O2en/CS6f/6TS195/wDBRD5/+CNHx6DcY0BD/wCTUNfCP/BEfn9nf46A4J/4SbT84Of+XWSvu/8A4KKj/jTP8eAOP+JCmf8AwKhpiP44idrtjvxX9wn7NhaX9gD4JnsfAuk5/wDAOKv4eh98/Sv7iv2bgsf/AAT++CajoPAmkY/8AoqAPw0/4LbKv/DSvwMJPTwxff8ApUtfh+cZr9uv+C27E/tP/A7+7/wi17j/AMChX4h0AFFHtSgUAf0F/wDBEGNT4c/aGfv5+jj/AMduq/T/APbkYL/wSO/aCx28F3n/AKCK/L7/AIIgyD/hH/2hx387Rz/47dV+nv7cILf8EkP2hV/6kq8/9BFAH8Xbf69v941/ZB/wTux/w5p+Av8A2L7f+lU1fxvv/wAfDf71f2P/APBO05/4I0fAb0/4R98/+BU1AH2t14o4xjFJnAOetLjB6496AEowA1OyOOKTqM0AIcc8Uc56UH1A/Kjnb1oAUjrScdMUDp1oHHPWgBc4zj8qTjGKPQ5oPXANAC856YPpSd/X3oH9aCce9ABwR2FL/DjAIpByT79aXv60AJ3pc5PqaOT65o5xzmgD4t/b1/5MDvf+w9Y/+htX4jocAGv23/b3/wCTA73/ALD1j/6G1fiKM7awnuf6EeC//JHv/r7P/wBJgfpx/wAE3znxV8WR/wBOmn/+hz1+q3AP41+U/wDwTdB/4Sv4tE/8+mn/APoU9fqx3PGaun8B/MPix/yXeL9Kf/puAgPzDsK/Ef8Abw/5P5n/AOxesv8A2ev245yBX4j/ALeJA/b5m9f+Edsv/Z6ctj3fBj/ksJf9ep/nE+NzjYeecV/Q7+z0c/sO/Cr/ALFm1/8ARYr+eEkFc+1f0O/s8j/jBz4U85/4pm1/9AFRA/YPHJf8IeE/6+v/ANJZ7J+gpSB7E4pMfp70gHGa2P4YFz2ApOOw6U7jd/SkBBz2z0oATJyPSk7/AONLjqOwo429M0AH1/SndvSkx+NH1oAO4zzR+h9qMde+KX05+lACdRgCl6tgnIpv060vSgBPWlB/AD1o4zz0pOue4oAXqc9aXOW4FIMfSlHUdqAP5k/+C0v/ACkJ+HPGP+KEj/8ASyevIf8Agkspb/gsh4ax0HhvVCf+/Fevf8FpT/xsK+HY/wCpDj/9LJ68n/4JKqV/4LEeHG9fDGq/+iBQB/WGfur9RX8HnxIJP7QXjrP/AEMN9/6UPX94THCD14Nfjbr3/BGn4L69431jW5vin42hm1C+mu5I1gsiFaVy5AJj6AtxQB/M1RX9Kw/4Ip/A4D5vin46J9obEf8AtKj/AIcqfA3P/JU/HX/fqw/+NUAfzWoVG7Izxxmv7fv2ZHEv/BOr4Dleh+H+kcf9ucdfmr/w5T+Be04+KPjzJHXZYf8Axqv1s+Hnguy+G/wK8GeAtNup77TvDui22l21xdbfNljgiWNWfaANxC5OABmgD8CP+C3SN/wvH4Btzj+wtSGf+3iKvi7/AIJkuv8Aw+l+DIOAfPvf/SGevtn/AILcOg+MvwFU9Toup4/7/wANfDv/AATNBb/gtX8F8drm9J/8AZqAP7AMExrj+6K8z8Q+FPhFp+narr3irw14Ut44Ue61C7v9ItCVUfM8jsyEnuSTXppO2xXB5wK/ix/as+JvjrxF/wAFC/jWNR8V6rPbxeMdSs4IP7QlEUcKXLxrGqBsBdqgYxQB9Z/8FVPHfwQ8aftEfDFPglqvhnV9OsfDtwupyeGLeJIlme5yquY1ALbVz3wD719df8ETvDGi3Pwz+NHiW70eyudas9esILO+mtUee3U28pZUkI3KDnnBGa+J/wDgnN+yx8F/2qvG/wAS/DfxQvtcs9Y0aytb3SV0a+SDzInd0m3bkbJB8vHpk1/RF+zL+yl8Mv2U/AnibQPhtcazc2uu6hHe3r6zeJPJvjj8tQpVVAGM/iaAPppiCMYxQYxkEcGlAB5NIS2ePyoA4b4g/EfwP8KvhvfeL/iB4msfDHh2zUNcXl7MFVcnAwOpJPHAr+Q39tX9pmT9pH9tLxT4u0G+1mz8DMI7bStLvr5iipECvmiNW2LvOW6Z55r7G/4LP6nf/wDDwLwFphvZxp3/AAgsT/ZvObyixu7jLbc4J4HOO1fjd/EcGgABIPHFSKRkdKj5NAHzgZ70AeqeF/jj8ZfA/ha30Hwd8UvFXhjQ7dmeDT9N1yeC3iLncxWNWCjJJJwOSa/eP/gkprPiL41fDT4x6n8X9cu/iaLPUbGKwTxRL/aK2p2SFjGs24KTkZIGa8M/Yx/4Jm/Bn9oz/gn94O+LXjDxd4v0zXdVub2K4tNJuLZLdRBdSQrtDws3KoCck85r6A+M3hxf+CUf7IH/AAkv7PepXPiS68Y+KILLUrbxsqXUMYS3mcPEIBEQ3ygHJIx2oA9V/wCCnXin4a/Bj/gnbrWkaL4U0fSfG/iuWOx0S70vSoLa4tCsqSSTrIihkIVSAVOctX80kfxR+IqygL488RohP3Rr11j/ANGV73+0h+2Z8WP2qIdHi+JlpoEcWlFjYDSNPeAxbuvJds596+SvLcvlRmlcdj+zz9hS+vdT/wCCRvwFv9SvZ7++n8KxvLc3M7SSyEyPyzMSSfqa/Hn/AILM6/LY/tpfCuzbT7K9iHgx5N1xAGcE3kgIDdcfKOK+cvhH/wAFSP2g/gz+zh4Q+FvhnQvB1zoPhywFlYy3+mzvOyBiw3ssoBOWPQCvm79pz9qT4gftVfE7QfF/xF0/RtP1PSNLOnWyaLbPDG0RlaXLB3Ylsseh6UxH0r/wS51bSX/4K+6DFqX2extdS8MatZlPM8pGLW2doORgkK3ftX0T+zx+x78UfEH/AAUU+JGp+NbvxJefBzw8+pyaZqUmvXIi1WQK5tgGWXc4Uld3YlcV+L/h3Xda8M+MLLXfD2oTaXq9m++3ubdyrocEHkdiCQR6Gv7UP2XPFdn8T/8Agm38KvE6RR2zav4Xh+2JbqAEm2GOUAeu4NSGfxeeJvEGv67rkq67rd/rU1vK8cb397JOUAY8DeTj8K/pN/4JO+AfAOrf8EpIdc8T+E9A1W8fxdqSte6lpNvNIqqIQAZJFJAHOBnvXinx8/4Ja/s0/Bv9nrxp8V/EfxU8fWml6TC91LGkNlMzux+SNR5QyWYgcmvxauPjb8QLH4GH4R+GPFmr6L8L4tYm1GPSY7nymuJZAoLztHjecIuF+6OcDvTEfuN/wVu1jwl4T/ZV+GkXwwvNH0DVJfFUq3p8LyxWsxjFq+FkNvtbbk9DxmvwHk8f+O7m1lgm8Y67NDIhV0fWbhlcEYIIL4I9q+2f2A/2ZPCH7XX7RPjXwZ8Q/EWvabp2k6ANTt5NJuUErS/aEiwxlVxja5PAznFfqhr3/BHH9nXRvAGtalD468eGezsJrhd93ZlSUjZhkeR04pAfzTKxjeussfH3jXStNistL8Xa3ptlGMR29rq88Uad8BVcAfgK5mdUF66KflB4J719wfsTfsteEf2nv2lLfwZ4m1jW9E00WM089zpJiL7kG4Ab1IANA+h8sr8UfiQtucfEDxMD7a/df/HKzb3x/wCONV02ex1Lxhrl/ZzrsmgudYuJI5F9GVnII9jX9IsX/BGX9m0W4STxt4/dscsb6zX/ANoV8fftuf8ABPX9nX9mn9hnXPHvhPxn4o1DxrDe2tvp1hqep2skcnmShXLRpErYCbjkHrigR+KC/wDH0vpmv7FP2K/h74D1P/glJ+z7e6j4K0C9vJvBNnJNcXGi28kkjFTlmZkJJPqTX8dUbATAtzX6i/Cr/gq58dPhF+zp4J+GmgeDfBV7onhnSYtNsp761umnljjGAzlZgN3rgAUDP6kdI8OaD4chli8P6Lp+iwysGlTT7KO3DkDALBFAJ+tfI3/BRBwf+CM/x7z/ANC+g/8AJqGuC/4J5/tf+PP2uPhZ8Rtb8d6BoehXPh7V7aztV0OOZElSWF3Yv5jscgrxjFdz/wAFF1I/4I0fHgjp/YUef/AqGmI/jmkQLK2DxX9wX7NW5/8Agn58Eif+hE0kf+ScVfw/oQVkDH+E4zX9wv7OnH7AvwUCdP8AhBdI/wDSKKkM/Df/AILa+WP2lfgZnr/wjF9+X2pa/Ds9a/sK/az/AGDvAH7XPxD8IeIfGfjDxD4bufD+nTWVtFoyW5SVZJBIWfzUY5BGOK+TR/wRT+BXf4o+PP8Aviw/+M0xH81GDijpX9LB/wCCKvwJH/NUfHo/4DYf/GaiP/BFb4F5OPin47z7xWP/AMaoA8t/4Iif8gb9obHXztH/APQbqv1M/bdUf8Okv2gcDn/hCr3/ANArm/2Rv2K/A/7Ilv44j8H+Kdc8Sr4ma1N0daWAeT9nEgXZ5Sr1805z6Cul/bhkVP8Agkn+0HnkjwVe/wDoGKAP4tJP+PlvrX9jv/BOvP8Aw5o+A4P/AEAH/wDSqav44XOZ2z/er+yD/gnZn/hzR8Bv+wA//pVNQB9q4G0+9L1HbFIT82aCT1/SgBB19vSnDvjik/iOaTBx1wKAF/D8KBj6H2oHv09KQkbScUAA5JzxzQOpI6Uenajp25oAXPA4oz7UZ4HejkdaAE6NxSn3GTS8Z5HOKb0HU59aAFHPA4pRwopgJzmnc4oAMnnPH0o5/wD10EdOaPf8qAPiv9vc/wDGAV52/wCJ/Y/+htX4kLgrX7b/ALe+f+GA7v8A7D9h/wChtX4lIPkrCe5/oR4L/wDJHP8A6+z/APSYH6bf8E3xjxJ8Wcf8+2n/APoU9fqr39K/Kv8A4Jw/8jR8WP8Ar00//wBCmr9U++M9KuHwn8weLH/Jd4v0p/8ApuAgxkYr8Q/28z/xn3OPTw9Zf+z1+3oHzV+IP7ef/J/0/wD2L1l/7PVS2Pe8F/8AksJf9ep/nE+OAeD9K/og/Z6B/wCGHfhSBjP/AAjNp/6LFfzvA4jNf0Q/s8kn9hz4U56nwza/+gCs4H7B45u+R4T/AK+v/wBJZ7J2NJ0PB4pe9Bz2rY/hgUdR6UmAO1JxgYpen40AIcgdc/Sj3pcEf1oAoABgjj9aQdfwpTwaTtzQAoGAe1HI6d6XoaTpzjigBR1449aTIzj3oIzyelHb3oAOp96M8H9aCcDNHegBD2PbFOH36MHGDzRnn3oA/mX/AOC0q/8AGwb4cH/qREz/AOBk9fK3/BO/4v8AgH4I/wDBS/Q/HnxN8QL4Z8KQaHqFtNfNbSzhXlh2ou2JWbk+1fVH/BaTH/Dwr4cc4/4oROv/AF+T1+OhyJMq4z65pAf1+R/8FLv2Kn5b43WwHodC1H/5Hqwv/BS79icD/kt1qf8AuBaj/wDI9fx9h5M48w8/7VKzSA/63P8AwKmB/YE3/BTL9ibH/Jbbbn/qA6j/API9IP8Agph+xN/0W22/8EOo/wDyPX8fu+T/AJ6H/vqjfJ/z1/8AHqAP7Aj/AMFMP2J+MfG624/6gOo//I9Ob/gpj+xP5Z/4vbbH6aDqP/yPX8fe+T/npn/gVKGk3f6z/wAeoA/VX/gqf+0X8H/2hfix8Ib/AOEPjBPF9loukX0OpSpYz2/kySTRsgxMik5Ck8ZryP8A4JlBB/wWl+DJ4BM17/6Qz18CyZZhlgfxr7x/4JnBj/wWr+C2CDi4vcgH/pynpAf19Sf6hP8AdFfw7ftFfL+378bgfvf8J7q3/pZLX9xf/LgvrgV/D3+0hGP+Hg/xww6/8j5q38Q/5/JaAP1Q/wCCLHgLXLz9o/4ofE0SRR+HNN0aLR5FMn7yS4nfzVwvoEiYk+pFfvX8Yvi/4I+BfwA1r4l/EO9udP8ACumNCt3PaWj3EimWVYkwi8nLMK/IX/giUsY/Z5+OBLAn/hJrEE57fZZP/r19df8ABUZlP/BF74pbJFOLnTCee32+KmBxJ/4K8fsg/wBsJaJqvitoWYKbj/hGHCLnvjfu/Sv040y9i1LRbS/tyWtrmFJomIwSjAMDjtwa/ghthv1SHLgZkXv7iv7yPCW5PhV4cA7aTbf+iVoA/m4/4LTWk0f/AAUI+HF2yYhl8BxqjZ6lby4z/MV+cvwG/Zz+K37SXxI1Xwr8J9Cg1zWNO08393Hc6hFaqkO9Y87pCATuYDA5r9KP+C1L7v26vhUhYfL4HPH1vJqb/wAEWHz+3p8TcAFf+EGOR/2+Q0AfOWq/8Euf2yNI8P3+p3nw901bOyt5Lidk8S2jFURSzHG/ngGvz1AKzAMOciv7xvHEY/4Uj4xLAYOh3fH/AGwev4Qrkj+0SPRv60Af1w/8EtVEf/BFP4W+93qhP/gwmr59/wCC0MLP/wAE8vAE3UJ47j5+tnOK9/8A+CWxL/8ABFb4WDHAvNUH/k/NXhv/AAWeYD/gnF4IGQB/wndv1/69bigD+bz4c+Bde+J/xy8KfDzwusD+IPEOpxafp63U3lRGWVtq7nwdo9Tiv6bf2bf+CW/wP8Cfs06Zb/G3wbpPxI+Jc5aXVbx7q4a1gyx2wwhWXIVcAuRkmvwI/YjhWT/grX+z2pdSp8b2Rxn0fNf2i8rbL6FRSA/iR/aq8E6F8OP+Cjnxm8EeGbFNM8PaN4rurXTrONiVghD5RASScAEDk9q774AfsTfHj9pz4Zax4r+FOjaTqOi6ZqP2C7kv9aitHE3lrJgK3JG115rO/bjcyf8ABW79oMnlj40uv5iv2v8A+CK4A/YG+JzMMg+O+P8AwChpgfAHgz/gn54j/Z98e2/xW/bL0CxtPgDoqk69/YusC+uJJJP3dvGIoCJCplZckdB14r9O/hf/AMFHf2DfAPgnw/8ADb4eapr2g+H7eUW+m2Mfhe68uMySdMkk4LN39a9Q/wCCo6g/8EXfim/C4uNMOf8At/hr+TzwkwT4q+HXVxxqluRk/wDTZKAP7cvjt8ItD+PH7JfjP4W67O9pY67ZNCtzGMtBKp3JIB7MBX8cX7SPwK8Ufs4ftT618KvF1xZ3uq2EMNwlzYyl4pYZk3xtyAQdvUdjX9uVuGaDJ6cn9a/lJ/4K2Rhf+CynikFgM+G9JPJ6/wCj0Aey/wDBFRc/t0/FJvTwSv8A6WxV/R74m0+bVfh/r+mwAG4u9NuIIwTgFniZRz9SK/nA/wCCLJEf7dfxSwwI/wCEJHf/AKfYq/pbVw6kHhjxQB/CP8Sfh34s+GHxn17wP400l9E8TaTcmC9s3dXMbDphlJDAjByDX9R3/BNb9mTwR8Kf2IfAnxNXSbpPiP4u0JLzVLq8u/NWJJGYokSj5UBTaT1PPJr+f39vrxAmu/8ABXn42XVqR5MGvNbIR3MaqpP5g1/UH+xDe3Oqf8Em/gBe3b7p28G2oY+uMqP5UhnjP/BRz9rPXf2W/wBk/R5vA8QX4h+Kb9rPRb2a2Sa3slhCvPI6twx2sFUYIycnpX8xyXPxc/aw/bStrKa9Hin4meNtW2xCeZLWGWdlzgdI4lwvQADiv2o/4Ldpj4TfARs/KNZ1Mf8AkGGvyq/4J/Mn/D5P9nz5cH/hKB/6IlpiPYH/AOCT37Zqwh/+EI0Mj0Hiq1z/AOhV8E/ELwH4l+GHxr8T/D3xhaR2PifQNQex1KCKdZkjlQ4YB1yGHuK/u8Co1mBjBC9K/jF/bsjCf8Ff/wBoZVYY/wCEzuT19dpoA/Xj/giOrL+z18de3/FS6eP/ACWlr73/AOCiOG/4IzfHoH/oXkP/AJNQ18Hf8ERyD+zn8c8kE/8ACT2Gf/AWSvu//gokjN/wRr+PW3/oX0P4C6hoA/jgcbZSOor+qv4Ef8FEv2QPC37HPws8M+I/i/Dp2vaT4S06y1C2bQ79/JmitkR03LAVOGUjIJFfyqEZbqMfWnkuoAWTj/eoA/sCb/gph+xOTx8bbXP/AGAdR/8AkelH/BTH9ifA/wCL3Wv/AIItR/8Akev4+98n/PT/AMeo3yf89f8Ax6gD+wI/8FMP2Jif+S223/gh1H/5HpV/4KX/ALE2AT8bbbP/AGAtR/8Akev4/N8n/PU/99Ub5P8Anof++qAP7BW/4KZfsTqpP/C7Lc/TQNR/+R6+cP2qP2/v2TviT/wTt+M3gfwf8V49W8U634XubLTLL+xb6Pz5nA2rueEKM+pIFfzE75P+eh/76oDvnl8j3NACHAuiT03V/ZB/wTuI/wCHNPwF/wCxfb/0qmr+ONlQgNuXJ/2q/sZ/4J2Z/wCHNPwGB76A+P8AwKmoA+18jBxSAnGevrThgCkBI6UABOTg0detBP50UAB+8SBikx2Jo7c0UAAPPJoHJ4pewo+lABnNHUd6B1owQeaAEzQeVHvS9uKM/lQAmOTnoKUcHmgjI+lHGKAD+Xag8n8aTORmnHO0fpQB8Wft6jd+wHfZPTXrD/0Nq/EpMbfev21/b2P/ABgHe4/6D1h/6G1fiSn3RWE9z/QfwX/5I5/9fp/+kwP01/4Jw/8AI0/Ff/rz0/8A9Dnr9VDgnpX5Xf8ABOID/hJ/iuR0+y6eP/Hpq/VE1cPhP5h8WP8Aku8X6U//AE3AQZ3GvxD/AG8uf2/J/X/hHrL/ANnr9vBknpX4h/t4/wDJ/txn/oXrL/2enLY9/wAF/wDksJf9ep/nE+Nv+WR5xX9EH7O//JjPwp/7Fm1/9AFfzwE5Br+h79nYf8YL/CjH/Qs2v/oAqIH6/wCOX/Ijwn/X1/8ApLPZup680HO4dqO+O/Y0c/jWx/DApHtTfbGc0o60ccetACD0pc9eec0DGcDmjA/GgBOp4HNKTz/Ok+n40dP/ANdAB0OaXPPsaOQDxmk5oAD19qOhHr2pw6YPam9RwaAF564o7DPFGSD6g0dep6UAKOnqaTHOO9GcYoJ4FAHn/iv4VfDTxzrtvqnjLwB4c8V6jBD5MNzrGiwXcsceS2xWkUkLkk46ZJrlm/Zy+AjkE/BbwKSf+pUs/wD43XtJwTkUw5XrQB4yP2cPgGnzD4K+BQf+xTs//jdL/wAM8/AZlwfgx4G/8JOz/wDjdT/HP42+CvgH+zhr/wARfHGpQ2dlY27G0tWlVZr+fHyQRA/eZjgcdBk1/O/c/wDBZH9paW/uHtPC/gO2tjIxijfSLl2Rc8An7QMnHegZ/QyP2dPgJn/kjHgb/wAJSz/+N08/s7/AgjA+DPgbH/YqWf8A8br+dgf8Fj/2n/8AoX/AR/7gdz/8k0f8PkP2n/8AoX/AX/gjuf8A5JoEf0TD9nX4Chsj4MeBs/8AYqWf/wAbpf8Ahnr4Eqf+SM+Bv/CUs/8A43X87P8Aw+Q/ae7eHvAX/gkuf/kmj/h8h+0/j/kXvAX/AII7n/5JoA/oi/4Z2+A7y8/BfwMT6/8ACKWf/wAbrd0D4MfCPwp4ts9c8N/DLwpoGtW277Nfad4etreeLIKna6IGXIJHB6E1/OGn/BZD9p7JJ8OeASPT+xbkf+3NfT/7Hf8AwUx+Ofx7/wCCiPgD4U+MNA8I2nh7W3uVup9M0+eK4Ty7aSVdrNMwHKDOQeKQWP3ncYXg/hXkt58Cfgtqeu3mpal8I/Bt7f3czTXN1ceGbWSSaRjlmZimWJJJJPJzXqjlvs6vX84XxU/4K2ftF+DP2n/iN4M0rw14Hl03QvE1/ptnJc6XctI0UFw8SFiLgAthRnAHNMD68/4KF/tDD9jD4b+HPBf7P3hbSfh34s8ZCa9n1TRtEtYYoo4GSPLJsw0n7zAJU4Ga+PP2D/2p/jr+0h/wUW0H4VfHPxwPiV8PNS0q9mvdA1jSLOS0nkhi82JmQQjJV1DD3Ar074J+FP8Ah7Jo2veKfj3qkng3Uvh/PFpukr4JgWCK4jvFaaQzC480lg0K4KkcE5Br7i/Zx/4Js/CD9m39puy+KPhfxd4q8Qa9Z2c9tawarLbiBBMmx2IjjUsduQMnHegD60P7PnwHXLD4NeBtwOQf+EUs+v8A37r8Vvjh/wAFX/i98Mf2xfib8OfDfhTw/caF4b8Q3Wl2Elzane0cMhRc7WA7V/Qf5S7Nuc1+Ynjn/glR+zh8Q/jb4q8c65qnjRda1/VZ9RvRb65CkQlmcuwVTASFyTgZPFAHz7+zh+2J8BP2sdFurf8Aax+HXhKXx5YTyx6ZqOo+Hori0a0JDLErsGeNlJYkHg5znNfqP8FNA/Z+sNNu774I+HfB+kx7fIuZvDemwW7lcg7XKKGIzg88Zr+b/wD4KEfALwX+yF8Xvh/4J+FN7q0en6zocup302q3q3E5m88xgKyogC7UHGOpNfPP7On7ZXxY/Zp+J2seKPCX9n+IZdT037DdWWupLLBtEiyB1COpDArjOehNIZ/Yb8QJSPgf40CjpoN4f/ID1/CDIC9+T3yDX64al/wWL+P+teEtV0i6+H/gZYb2zltpXSC7DKsiFCR++PODX5GPKWnLjg5oA/rk/wCCWmf+HKXwvx1N7qn/AKcJq+4vFPgnwh450KPS/GXhjSvFmnxzCaO01jT4ruJJACA4WQEBsEjPXk1/LL+zz/wU2+Kv7Ov7JXh/4S+GPAXhXXNI0ia5lgvdTa589zPM0zBtkgXALkDjoK9+8N/8Fq/i3b67cS+JfhF4U1Ow+zMIodPu7m2kWXI2szuzgqBnIC55HIpiP310X4IfB/QPEVlrGifCnwho2q2coltLyy8N2sM0DjoyOqAqR6ivTpG+RlAGMYHtX4kWH/BRn9pXWv2FPiN8WB8END0GPSYI7rTryaK8e0WFpFTL7mXzD83GGA6V8XD/AILFftRPM3/Ek8BADqp0K4x/6U0gPkT9t4E/8FdP2gc8f8Vrd5/MV+1f/BFglv2IPiqm4lB43QgZ6f6FFX88nxT+Iuu/Fn9ofxh8SfEkdrDr/iPVJNQv0sYjHAsshyQikkhfQEmv6Ev+CKJb/hiT4sn/AKnaPH/gHHQM/YvxJ4c8PeLPB91oXifRLDxFotxt+0WGpWiXEEu1gy7kcFTggEZHUV5rbfs8fAmCVJYfg14IhdHDoyeFbQFSDkEHy+DnmvOP20Pjb4n/AGff+CeXjX4p+DbPT77xDpMloltDqkLyW7edcpE25UZScK5xgjmvwnb/AILIftOCL/kWfAKnsf7Huv8A5JpiP6hQFCYGAB6V5d4q+Dnwm8ceLn13xf8ADPwt4o1po1ja+1XQbe6nZVGFUu6FsDsM8V/OEP8Agsf+1Bn/AJF/wHj0/sO5/wDkmnf8Pj/2n+o8PeAv/BJc/wDyTQB+iP8AwUM8TTfscfBT4cfEL9nHQPDXwv8AFWpeJWsNTu9J8NWkf261Fu0v2eUbPmTeqtjrlRg18R+A/wDgsx8ZdM8VaefiJ4K0LxPoyH/TF0yE2k8gx1VskA5x2Ir43/ab/bs+L37VHwt0Hwj8Q9L8NWOnaTqZ1C2fRdPmglMhjaPDF5XBXDHgAcgV8UIckg85pDO++JvjmT4j/tHeNPHs9qbNte1ie/8As5fcYhI5YLnvgYFf1Xf8EvNZvtX/AOCM3wzN5cSXTWd1f2cTSOWKRx3T7EGewBwB2r+RIjDj0r+wb/gml4esPDv/AARp+Dy2ckznVLW41O485w2JZrmTcF4GF+UYHNMD4U/4LduT8JPgKuODrOpH/wAgw1+IfwD+KE3wS/a98AfFm30pNdm8Maqt8unSTGJbjCspQuASuQ3XBr9vf+C3mP8AhUvwFx/0GdS/9Ew1/PECR3oEf1GfDf8A4K8/s2+I/hjZ3/j+DWvAHioymK40i302XUYgAfldZkABBz0IBFfoH/wqD4JeP7eLxlqfwo8Jaxe61El9Je6j4ZtpLmfzEDhpGZCxYgjOSTX8PFuzJcxupwQwIHbg5r+3r9mXxhqHjn/gnr8F/GGsJCuq6v4OsLq6W3TZGHMCg7VycDjpmgD0Lwl8O/BHgGyu7bwR4R0Xwha3UiyXUWjaZFaJMyjAZhGoDEDgE1v6zo2i+JfCt7oevaVZ63o95H5d3Y39ss8E65ztdGBVhkA4I7V+X3/BRv8AbX+KP7KPiz4X2Hw60rw9qEXiGxvZ7063ZyzsphkiVAmyVMD52znPavl39kj/AIKd/Hb43f8ABQT4a/C7xd4e8H2ugeIdQktrqfTtOuIrhAsEkgKFp2AOUHUHigD9hx+zZ8ABPv8A+FJeBd2ev/CKWf8A8bq0P2dPgLjj4L+BgP8AsU7P/wCN17MH3Hjmjq2KAPFW/Zz+AZOT8FvApP8A2Kdn/wDG6B+zl8BMf8kX8C4/7FSz/wDjde0PsXBZtvsaQZ8zG049cUAeOL+zn8BV6fBjwMP+5Us//jdIf2dvgMcj/hTHgY/9ypZ//G69oJxTQMseaAPFj+zh8AiPm+CvgXH/AGKdn/8AG6F/Zu+AS/d+CvgUf9ypZ/8AxuvaTkHFeLftFfEbV/hN+w18UviToFva3et+HPDtxqNnDeozQPJGuVDhSCVz6EUAJJ+zx8BNu1vgv4GPbB8J2f8A8br1TQdA0Twz4SsdD8OaVZ6Fo1nH5dpYafbJBBCuSdqIoCqMknAHev5kpP8Agsl+0w0xCeFfASAHH/IIuj/7c1+/H7J3xX8QfG3/AIJ+fDH4o+Kbazs/EHiDS2uL2LT4mjt1cTSR/IrMxAwg6k0AfRh9v/1Uh68nH0pRySe/tSEALx0oAB1IoOcCjPIyKU9Bj9aAG9/pSjOcDFGPm69KAPlAzg0AL0oGOSaCflxRjJ9BQAZ+Ugjmjj6Gk6Zwef50fhigAB5PegdzRnmlI4459aAF7UnGfekOAvoadxn1NACdeAMUcbvelz68UmeCDigD4v8A29P+TA77/sPWP/obV+JKj5fav21/b0OP2Ar7/sPWH/obV+JaEY5rGe5/oP4L/wDJHS/6/T/9Jgfpp/wTi/5GX4r5/wCfTT//AEKav1SOCw7V+V//AATjP/FTfFb1+y2H/oU1fqicHFVD4T+YfFj/AJLvF+lP/wBNwEAwRzmvxB/bz/5P9n54/wCEdsv/AGev2+HUelfiF+3mB/w31Nn/AKF2y/8AZ6ctj3/Bf/ksJf8AXqf5xPjUfd9q/oh/Z4AH7DXwpH/Us2v/AKAK/ne6KfWv6I/2eP8Akxz4U/8AYs2v/oAqIbn7B45/8iPCf9fX/wCks9k+Xr3pABt+alP0zzSdOetbH8Lh1PTIpPXmnAik46E80AHOPftR0HTmk9h0pcHGOg60ABBxwKB0OeKQnj+WKUfX8KAENLjP0pO5OM0D+dAC9+ePpQD8uT/Kk64pcdPSgA6D04oxwDn/AOvQeBzRn0oAO3IxR2570c9O/ag8/wD1qACvlj9sr4+6v+zZ+wZ4m+Kmg6Paa7rFldWtpaWt8zLCXnlCbn28kDJOB1r6mPEntX5rf8FZiP8AhzZ4r7f8VDpY/wDJgUAfzoftF/tTfGb9qr4maVf/ABB1VLiC0Pk6RoOlxtFZWrOcZSLJy7ZALHJPAquv7G/7VLMAvwB8bnPpoUuD+leL+AiD8bfB6kZB12z4/wC26V/d3DHGbaPahA/3DQB/DB8RvhF8S/hNqmn2HxK8Dax4Gvr+Bp7KDWLJoHuI1bazKD1APGa80r9x/wDgtxKv/DQXwKt1UDHhzUGJxzzcoP6Gvw5/hpAJSmkqXbhRxn8KYF+20fVbrQ7jUbbTbu40+FtstzFbu0SHrhmAwDXt/wCy78Yn+AH7c3gL4s/2MuuRaJduZrSSUxq0csbQudwBwVVyw46iv3S/4I7+HdE1z/gm54+g1nRLHVoW8dyjZfWSTAj7JBxhwa+hf+CgPw9+HXhL/gkN8atY0r4feG9M1MaTFFBd2eh28UsLPcxLuV1QFTz1BoA7jTf+CjH7Hus3FjZWvxo08XtzJHFFbtpl5vLsQAn+p65OK/GH4vf8Ev8A9rDxf+1X8TfF2g+HfD8+ja34p1DUbCSTxLDG7QzXLyRkqeVO1hkHoa/Pr9nXw3N4w/br+FHh62gM8l34rslZVGTtE6sxx9Aa/uEcAqV2gDPpQB+Kn7Fmkab/AME5/gz4ysv2r/FeifD3VPGmtRXGgwxXL6h9pitYCkh3QIwUhpl4PY19jW//AAUi/Ywn1TyR8b9NgPXfNpl4qfn5Vfnf/wAFto5gP2f/ACY3cBtWztUkD/j361+Bpgn2GZ4XQDuUIFAH9isv/BRT9jNOP+F96Cxz0S1u/wD4zX2Vp95bX+m2t9bSCa2uIVmgkHR0YBlP4giv4GUcfaVZ/u5GfpX9KvjP/grn8J/hglh4P0b4deIfF1zYaTaxrfRXkNtC7eQnZgWAB4oA+O/+C0+q6fe/t7fDbS7W7We/07wUBfQL1gMl1K6A/Vea/Or9nj9m34mftN/FPVPB3wwtdOudW0/Tjf3X9p6gtrGsIdUJDEHJ3OvApf2hPjh45/aV/aY1b4qeLrJV1C+hS3t4LK3Iigt4srHGMdSB1Pc5Nfot/wAEXYblP+CgfxGZ4XQDwM4bdGQM/a4fWkMk8E/8EevjAngvxXdfEDUtDj1VdNkOh2ulas0wNwEJXedgHXAxnvXwMf2Kf2rg7K3wB8aBgcH/AIlDYz9a/tTVMAlhyaquyhyoTv6UCP5JfB3/AAS7/bA8W+CLPXY/Aun+Horndts9e1yK0ukAYrl4jkrnGRntg19y/sX/APBLnxd4S/anv9d/ac8CeG/Efgy30h/7Ns01kXiNe+YmxmjTbkBQ/XI9q/f2GMKmcYJ7YpBtjnIAP4CmB8s/tdfCrX/iF/wS6+Kvwy+HejJea3faALXRdKhdYVdkkjZY1LEKvC8ZIHFfzXr/AMEzv20GZyPgzcKCf4tasv8A47X9fDucYCnHfK01IwVJ6g0AfwdeOvA3ib4bfGHxD4E8Z6Y2jeJ9EvGtNTs3kVzDKvVdykg9RyDiv2R/4JfftdfAT9nv9lr4ieHPiv41HhbV9R8Upe2cLadcT+bD9lSMsDGjAfMpGCc19U/tH/8ABKWP48/tteN/ivH8XE8K23iG7S4fTY/D/wBoaJhEqN8/mqCSVz071+NH7af7Jn/DKX7UGkeAtN8QXvjHT7/QItTi1CexEL5aR42UqhYDBQ9+9AH7fftCfHX4Sftz/sYeO/2ff2cvHFl4w+KWrQW97ZaXd289grxWt3FLM/mzRhBtQE4zk9q/KRf+CTX7YsqMW8OeGkPo3iqDP6Ctz/gkbaTp/wAFeLIyW8sap4N1Q5eIj+GIenvX9T6jZNwhwf8AZoA/k4/4dP8A7Y+8r/wiGg/X/hKrXH86d/w6h/bGXGPCGgH/ALmu2/xr+s/5TnGD+FRSKojK4ye3y0Afyat/wSh/bHKg/wDCH6Afp4rtf8aZ/wAOoP2xwM/8IhoX0/4Su1/xr+syAAIQV2/VcVNgY5A/KjYD+TGP/glD+2O33vCOgL/veKrb+hr+jv8AZH+Gfif4R/8ABOT4S/Dnxjbw2fijQtE+zajDbXCzRrJ5sjkK68Nww5FfRwjXzCeM1JuwcYAoGfhP/wAFuEP/AAp74CE9f7a1If8AkCGv54cfMfWv6IP+C3LM/wAIfgKiKWP9tak3Az/yxh/xr+eZ4JVt97RuB3JUikIajqsgz0/lX9RP7LX7fv7Jvgr/AIJ6/BzwX4p+LNroniTQfCVnYanZ3GlXhMM0cYV03LEVbBHUEiv5cAAWGTgV9BfBD9mj4w/H/wAf2OjfDvwfqOp2Mk6JdasbZks7ZSeWeUjbwOcCgZ+pP/BUTVIf2l/hb8IfjV8ELa8+IPws0Sy1O01fxBp9jKsFlN50RKSCRVZeFPOMV+df7CniHTPDP/BXP4DavrGoxaXpkXimNJrmdtqJ5kckQye2WdR+Nfrr+15eeGf2EP8AgjJ4W/Zr8KTLrviLxet5FLLdN8wVyr3V1t/uhnVFB/pX87UUsltdRzwSGOZGDI6NhlI6EEc5oA/vsUqkKjPJp2CFzX8g3gj/AIKV/tZeC/A2ieHLf4gJqum6XsWF9TsEnuGiXAEbSHlhgYycn3r+tTwZrcviX4UeF/EMqBG1PSLa8dU5AMsSuQP++qYj8b/+CuP7QXxp+Dviv4M6P8L/AB5rPgTTNYsNQn1KTSJxC1zJHJCqKXxngOeBjrX5jfslftZ+MvDf/BSj4ZeKPjH8ZvEb+A4dRlfW5dV1W5ubcI0Eqqzxgtkb2Xopx17V/Rz+1H+x98NP2rYfBp+IFzqFofDb3BtTp7hGkWbZuVmPIH7sdK/L39rz/gmd8DPg5/wTt+I3xQ8G3etQ+IfD1lFdW6T3PmRSZuIo2DA/7Mh6d6XUD9MoP2/f2Pp7QSr8ffDGAudpklDf98lM12vin9rf4B+Bvhv4e8XeNPHI8J+GtdjEujahqmjXkUV8rLuUxnyucqQw9Qc1/GP4Q0Ia/wDFvw1oEs/2e31HVYLSSbsiySKhP4A1/QV/wV58NNov/BOT4OaVp8BGlaJq9vZRbVyFVLQxr+i0Afc8f/BRL9jKR/8Akvegr/vWt3/8Zr57/az/AG4v2U/HP/BOD40+D/CXxn0XXPE2seFLq002wt7a6D3EzrhUUtEACfciv5Z+UfP9Kf5hf5W6etMBY2X7SSehPWv7HP8AgnaAP+CNHwGx/wBC+/8A6VTV/HC0ZVhgEj6V/Y7/AME7o2j/AOCNXwFDdD4fdufe6mNAH2sMA4xSgHnNA+gpCDnaOlAAemT1pByOaU8j2o9e1ACdv5UvQc0nfr+NL7npQAdunek74x9KXgn0o689KAEwQBmjJIzil/iJOcU3nPXPtQA79aMjk+1BwCOOtJxxmgA4wOKXjbwKByD60UAL36c0nRucc0Dpg8+lHrQB8Xft6/8AJgl93/4n1j/6G1fiZH90V+2P7ev/ACYLef8AYfsf/Q2r8TV+4PpWE9z/AEH8F/8Akjn/ANfZ/wDpMD9Nf+Ccf/IzfFY9vsmn/wDoU1fqj39u1flf/wAE4j/xUvxW/wCvXT//AEKav1QwfSrh8J/MPiv/AMl3i/Sn/wCm4AB0FfiF+3n/AMn+zgDp4dsv/Z6/b0cH8K/EP9vL/k/yf/sXbL/2eqlse/4Mf8lhL/r1P84nxrg7T61/RD+zyM/sN/Cr/sWbX/0AV/PAuNlf0P8A7PI/4wc+FOOD/wAIza/+ixWcD9e8cv8AkR4T/r6//SWey4GfpTecfypR6ZpMkH1NbH8Mh+dLggfyo4z14oyfSgA6Ad6OgyenpR60dV/xoATPHpjrRxt6Ypcc/wBKPfA+lAAeo/UUD2OMUnU9frSgc+vpQAEcD0oycY7+lHVcYNJnj1NADv4eaTjNHUmg8jg9KAEJOQDxSgZPXmjgnNGRjI4oA/nC/wCCx/jHxb4d/bo+HFroPibVtGtJfBAeWCw1OaCN2+1zDcVRgCccZr8ctR8c+Ltb0prHWfFOsarZswJt73VJpoyR0O12IyPpX9cP7UH7A3wo/av+MOh+M/HviHxNpOo6VpA02CLRbiGONoxK0m5vMjY7sufwr88v2iv+CWv7NPwU/ZD8YfE6f4jeOtPt9Bhjmld1tbvcGlSMKIxGhJJcAfMMUgPwCDSRXKyoxjkVgyspwQR0IPavaNN/aH+O2mWH2a0+MHjK1hVdqxr4jusKOgA+evpX4L/B79j34m/tHeEfAt98U/HVk+tXq2sDXGi29vG8rcIhcM+3c2BnHev6PIP2Gv2V20mC1uPgxoF00USxtLLC2+TaMZYhuScZNAz+fj9mn9jj4s/t1fDrX/iF4l+LF2YdFvxplpLrU0l/M5KCRsF3yijI4HU5rz39rz9hDxj+yd4H8NeJNY8VWPifSNY1F7FGtoDE8Uix+YMgk5BAP5V+mH7a37Rfiz/gn/8AGvwD8Of2cfC3hbwp4L1rw/Jql9YTaSZRLc/aHi37twP3UUV84fBzxF8Sf+Cq/wC0XP8ADn44+Jv+Eb8I+FNHm1m2k8J6dHC63DSRwqH8zcGBV29+KNRH43x7QxBGeDX9vPws+HXgC5/Ze+Gsx8EeH5Xk8K6e7s2i25LE2sZJJKZJNfmV/wAOVPgrHPmT4t+NmU8EC2swfz2V87Xf/BXz4kfDLV5/hxpXwo8M6jpvhSQ6HbXdzfXIluI7Q+QsjheAzCMEgcZJpgfqX+2Z+03p/wCxT+zV4b8QeGvAWnatNrestZwafEFs4UYRF2kIjXk8KOlfzb/tL/trfGf9qTxVnxhrH9geFY08u18MaNcSRWCjIOZFLfvmyB8z5xjgCv2xHhO7/wCCr3/BJ3Q/E3ia4t/hb4s0jxXfLpH9l7rmy3xosY85X+dgVc/dIwRXiPwd/wCCNOq+Ff2lPCXiX4j/ABR0PxR4Q0rUUu73SLHSZVkvhGdyxEyEqFZgu7g/LkUAfSH/AASY+Emk+Hv+CaOkeONX8L6ePEmua9d3tpqc9hE119nG2KPbKV3qvyMQAcc+9frECpXIFZWm6NpegeFbTR9C0220nS7WPZbWdnCsUMK+iqoAAr8Q/wBov/grD8Q/gl+2t8S/hTpXwu8O6zY+Gdaewt767vbhJJlVVbcyrwD83b0oA/b3U9F0jV0jTVNNtNSEedgurVJdueuNwOK/PD/gpt4Y8OaZ/wAEYfivc2Og6bZXKPpvlywWEUboTfwg4ZVBHHFfAXhz/gtp4uGtJ/wlXwR0e5siRvbStZmikUd8eYpB+nFfq/448L+F/wBur/gllY2MGr3vhPwz460+zv1uoIkmuLXy5km2bW+UndHtNAH8ZBBGCRUzyyTnLMWPqTk1/Ref+CJfw0eIbfjX4o+raRa/41sJ/wAEUvgorqH+K/jZj3xBaD/2SgDuf+CQvh/RdR/4JV3NzqOkWN7P/wAJnqC+bcWccjYCQ8ZZScV+q+maFomk30k2m6RY6fLIu13trOOJmHoSoBIr8Vfih8Z4f+CUHgrwL8Dfhp4dPxM0jxBHeeIJ9Q8S3hhuIZHlWIxgQqFK/uweeea+XfE3/BaH9oC9vkbw18P/AAToEAHzLcwXN2zfj5qgflQB/SP4snktvhrr9xExVotNuHDKcEERMR/Kv4d5vit8Tl1idYviD4mjXzScL4guh3/66V+k2kf8Fbv2nvF/inTvCmo6P4GTT9auo9OuWh0SYOsc7iJip8/g4Y4PrX6PQ/8ABHn9lZpvNl1TxzKzHJ3a5EOfwhoA+mv2AtU1TVv+CQnwN1LVr+51PULjQ3ee6u7hppZD9pmGWdiWPAHU9q+av+CvfiXXvDH/AATh8M6h4b1vUNBvW8b2sbT6deyW0jKbe4JUsjAkcDjpxX6L/CX4YeGvgv8As7eFfhh4QN2/hvQLQ2ti1/MJZyhdn+dgBk5Y9q/Mn/gs4Cv/AATS8JKDkHx5a5/8BbmgD+e/wl8e/jB4Y+Jvh/xJpnxF8RSanpd/Fd263Wt3M0ReNgwDo0mGU4wVPBGa/qo/Y2/bK8HftG/A3Q7PVPEWlw/FyK1/4nGjW5MZkYdZI1PUHqQM4r+Pa1mNvcLIAGIOcHvXrHwZ+NHiz4HftKeG/id4JFsPEGjTNJbRXsbSW8m5CjK6hgSuGPAIpDP7k0XJDGs3UtD0bU5Um1HSrK+lVdiNc2kcpA64BYHivNP2ffiBqvxT/Yl+FnxF16G2t9a8R+GrXUb2KzQpCssiBmCAkkDPQEmvX87nANMR+df/AAUgtIvB/wDwSH+J3iDwlDH4Y1uCXTxHf6RGLS4RWvYlYCSIKwBBwQDyK/mG8N/Fv4pT/EzQom+I/imTdqMA+bxFdnrKo/56V/ZV8fPgn4Y/aF/Zf8QfCjxffajp2gau0DXM2lSpHcL5MyyrtLKwHzIM5HSvzgb/AII9/s5eH1fXbPxf47e708G6gSXULUozxDzFDYgBK5UZwelID9eLcstohJ3ZGK/mR/4Ku/Ef4g+F/wDgrDf6b4e8b6/oOm/8Ilpji107Wri2iDMJdzBI3AyccnHap7r/AILJ/tK2t/cQL4R8BBYpWQf8Sy55wSP+e9ey/Df9meX/AIKieCrr9pr4qeN5PAHig3reHzpvhrSUe0aGzRSkn752YOTM2eccDGKYGF/wR28eeOPFf7aXxNtPE3jDW/ENrF4PWSKHU9XnukRvtcY3BZHIBwSMiv6JskSbSea/nj+Kvws1b/gk3YaD8Vfgz4uXx9rPjOSXQb+38WaSvkwQxqLgNGIXU7iyAZJxiuJ8A/8ABXr9pTxP8evBPhu/8NeBksNW16zsLkw6VcCQRzTpGxUmfggMcUAf0rgYyT0pAASePwppYlTx/ERSg4FAGNq3h/RdZSL+19JstVSIkxreWqTBCepG4HH4V8d/tz+DvCNn/wAEiPj9eWvhnSLa5h8JTNDNDpkKPG25OVYKCD9K8w/4KN/tffEv9lD4c/DPUvhxp2hX154i1K7t7w63aSTKiQxxsuwI64JLnOc1+L/xa/4KkftDfGH9mvxf8L/FGjeDrfQfEmntZX8un6VNHOsZYE7GMxAPy9waAPzd2f6fwON1f2hfsP2kFt/wSR/Z68mOOLf4IsXfYoXcxjyScdT71/FyrMZSw4Oc1+lfww/4KpftG/Cn9nvwf8NfDmj+DJtC8N6VFp2nyXukTSTtFGMKXYTAFsdwBSA/qf8AEPgjwb4uuLabxP4W0fxHNbqVt31PS4bpogeSFMinAJ9K+Fv+CgXwy+Hmjf8ABIP43arpHgTw7pmpW2iI1vdWuh20MsR+1QjKuqAqcEjg96y/+CcP7WXxN/at+E/xL1z4l2miWt5oGs2tnZDRbJ4FKSws7bwztk5UY6V9qfGj4UaB8cv2YfGPwq8T3d7YaH4isha3Vxp7qtxGokWQFCwIzlB1BpgfwtsMSlR64r64+Fvwo/a8+JfwuOtfCrTPG+ueFrWYWvn2GtzQwI23IVQZVGAPQYFftaf+CLP7PvnM5+IfjzZ1A8+zyP8AyDX6j/CX4WeFfg5+zp4W+GfhGBk0HQ7BLWF5wvnTlRzJIVABdjkk470AfBX/AATC+Fnxo+Gf7OHxItPjSmqWut6h4jhmsbTVdUa8eKFbYAkMWYLlicgHtX6Y6pp+n6roVxpuqWVvqNhOu2a2uoFlikGQcMrAgjIB5Ffnr+3f+2V4j/Y40n4dXXhvwVpniweJ5rtLldRuZIfI8gRldpTrnzD19K/NnXP+C1fxVuvCV3Bofwi8L6VrLqPs97cX1xcxxHIyTF8u7IyPvDrmgD+gCL4WfDWOSOaPwD4bjkRgysug2wKkHIIITrXVappOk63pws9W0y01O23bhDeWqTJn12uCK/mMi/4LLftRK/7zw54BlHp/Y9yP/a9f0X/Anxxq3xO/Yy+F3xC12C2t9a8ReF7LVLyKyQrCks0IdggJJC5PGSaAPw5/4LSeFPD/AIfv/gA+haHp2jeeurib7BYx2/mYNtjdsUZxk4z61+XP7Hljaal/wVF+A9hfWkN9ZT+NrBJre4iWSORTKMqysCCPYiv10/4LeWo/4R/9n2/3kSJc6tFsxwQVt2zn8K/PP/gmn8PIfiF/wV9+FsMt1LaQ6FLLr7tFGG3m0XeqNnoGYqCaXUZ/WDF8NPh41uuPA/h7A/6gVt/8RXYWNjY6ZpEGn6dZw2NlAmyG3t4VjjRfRVUAAewFTxjy1AzmpcAnIpiEHcnil4pCfxpMnPWgBcng4oIO319qToOvNL3oAOx4pOPXij8evajPy8DrQAdzTuGNJ1GM9KCOfTFAB2FHbrj3oHTHc0EHjmgA78fhRwQe1J7nOaXHAFACe4OKX+HrR0PA5pCccUAKMbs9KOMnnNH4YIoA4PvQB8W/t6jP7Ad9j/oPWB/8favxLX7oPtX7a/t6f8mCX3/Yesf/AENq/EpOg4zWE9z/AEH8F/8Akjn/ANfZ/wDpMD9N/wDgnF/yMvxX9fsun/8AoU9fqh34r8r/APgnH/yM3xX/AOvXT/8A0Kav1POd3p71dP4D+YPFf/ku8X6U/wD03AByATya/ET9vL/k/qf/ALF2y/8AZ6/bscNx0r8Q/wBvL/k/u49P+Eesv5PVS2PoPBf/AJLCX/Xqf5xPjfjZkV/RB+zwf+MG/hR2/wCKZtf/AEWK/nfAGzn0r+iD9nkY/Ya+FP8A2LNr/wCgCs4bn6/45v8A4Q8J/wBfX/6Sz2XqfpSDPPSge9ITk+wrY/hgBj0pRnHPFAzjjrQegxwKAEHPOKXjPSjjA9aO+O1AASOlA65o6D3NGQB060AJ3PPNLgml460nbjpQAZIx3pBS8jHrmjODjvQAckj9KOhIPIpeAefwpOtAATg8cilxkdMUDBX2pNx444oA+a/jF+1v8Af2f/iDpvhf4s+PovCetahY/bbSCSxnm8yHeybsxowHzKwweeK/O/8Aba/bM/Z5+PX/AATx8b/CX4PePf8AhNfH/iGWzi0/SrTS7lGnCXUcsmGeMKMJGx5PavkL/gtNx+3x8NWB2n/hBV6Hr/pk1fM3/BMzS9I13/gsB8OdP1+xh1PTjZak5guE3IWFlLtJHtQB83+CYdW+Fv7VvgnUPE1hPo11ofiKyvbuKZCHijjnR2bA6/KCeK/qQk/4KafsV26sf+FxRytuP3NDvT/7SrX/AGh/2X/2evEP7PXxH8WXXwx0m/8AFdl4SvnsruJCJ0dLdyhXaeSp5Ge9fx8SWt0p5VxwODn0pDP3e/bI+Gnif/go78T/AAV8S/2T47Tx94M8M6TLoerX93dDTTHeGY3HlhLjYzARyIdwGOcV0X7Efwa8a/8ABPfVfiv8Wv2pbS08B+Bb/SrLTLXU7a8TUCbhrnIQpBuYA+pGK9k/4I1T29t/wTo8bJdOqSf8J3Pneev+i2+Otem/8FYp4Lj/AII7eK0tZVkk/wCEi0okI2SB9o9qYjt3/wCCnH7Fstu3/F3QrEd9CvP/AI1X4S+IP+Cc/wC1745+JniHxh4f+Fn27w/rupz6lpt22t2cYnt55Glifa0oYbkdTggHnmvz2jtLv7Sco+3nJOa/ui+G11ZRfs5fD+PzI9w8NWGAWH/PtHQB8of8E6Pgr8RfgD/wTqtvAPxQ0VNA8UDxJfXptI7yO4Ail2bG3Rkrk7TxmvvJly+QK+Sf2kP2zfgj+y1b6FH8R9UvpdY1dWex0rR7MXNy0SkhpmBZQqAjGSeT0zXzl4N/4K1fsx+NPit4d8I2Fr4xtdQ1nUoLC1ludDjESyTSCNC5ExIGWGTg0AfqFuG3B4r+Mn9vo/8AG4j9oM46eLpf/Rcdf2ZyJuUkHpX8ZX7ejbv+Cwv7QZbp/wAJhOD+CJQBR/Zt/Y5+Mv7VMfiC6+GFjph03Q5oYdSutR1JIBG8qsyAKfmbIRug4xX9Yf7LXw0134M/sCfDX4ZeLLi2uNe8P6V9mvZbZ90RbezfKe4wRX5U/wDBE6e2tvg98dnklRAdb0sAswH/AC73Ffev/BQf4qav8M/+CTnxS8ReD9VWw8QzRWunW91DJ+8g+03CRO6kHhghbB7HmkB7X8Vf2m/gV8Ebe0l+JPxK0fw891N5MFt53n3DtjP+qjDMB7kYr3G2uYb6xgu7ZvMgmiWSNx/ErDIP5Gv4QtBa+8UfGTw/bajezXVzf6rbwSXFzM0jHfMoJLMcnr3r+7XR1ig8N2FvGAEit0QfQKAKYH85n/BbNHX9rX4MPzsPhC5APuLs5r8TcEjOa/bn/gts2f2qvgquOnhG6P8A5N1+IueMUAdF4P1C30n4seGNUvJPKtLPVra4nfBO1EmVmOB1wAa/rYi/4Ka/sWJZp/xeFGOOcaHeZ/8ARVfyCgZPFSI7iRQGPWgD+674W/FPwP8AGr4K6X8Q/hxrQ8QeEtReVLS+EDw+YYpGjcbXAYYZSOR2r8x/+CzDAf8ABNXwgrdW8e2uPwtbmvZv+CWsywf8EV/hgZHAzqGq9Tj/AJf5q8P/AOCzTi7/AOCdngVLc+Z/xXUGdvP/AC6XFAH8yBI38dPanLzNkDirK6deNwtu7H2U1J/Z17GCWt5Fb0KGkM/pr/Zj/wCChn7Jvw7/AOCfvwb8D+LPiY+neJdD8K2llqdqNFu5PJmRMMm5YyDg9wSK/Q34HftFfCP9orwfreu/CPxR/wAJPpuk3y2d9KbKW3MUrIJAMSKpOVPUcda/h+ZZjIV6MOCu7kV/RT/wRSmFj+zb8bTefuIm8UWRWWQ7Qx+ytkZPpx+dMR+y3xA8f+EPhb8JNa8d+OtYTQPCulRCXUL+WNnWBCwQEhQSeWA4Hevj3xJ/wUT/AGNn8HapBF8b9Mmnls5VjWKyuWJYxkAf6v1NY/8AwUv8RWEf/BGr4xRQX8Ek1xDZQBEmDE7r2EYwDX8jsfmyXKwqSWZgB+JxQAt/Is2uXkiHcjzuyn1BYmv6oP8AgkVpF9pX/BIzTrq9gkgj1LxVqN1bb1xvi/dRhx7ExsPwr540L/gjB8OdV8IaPqE/xk1+2vJ7OGe4RdMgZQ7IGYLnsCSK/XT4H/CbQ/gT+yd4P+Ffh++m1PSvD1obeK7uAokmJdnZm24GSWNAHxB/wVA/Zv8Ai1+0Z+zf8NdI+EXh6LxHqujeIJrq+tpL+K1KxPblA4MjKD82BgHPNfkV8Lf+CZv7YuhftIfD7X9X+GdtaaVpviWwvb2U+IrJikMVwju2BKScKpOBX9U63EJAEjDHvT1ntVHUEfyoAsjjIb1NfP8A8Vv2pPgJ8E/FyeHvib8R9O8K629ot2ljcK7StExIDgKp4JUj8K90+1QOTiQHHoa/lz/4K7C4j/4KurcPMZIZfB1gIxnhQDJn9SaAPr/9uZJv+Chvwy8AxfsjoPiuvgzVrt/EckUi2S2n2iKMQrm4Kby3lucLnAHPUV+aF3/wTU/bQs9JuL24+DVwYYELusWsWTuQP7qiXLH2FfrJ/wAEYrnSYv2K/ikXeGK7HjKNZmYgEqbVSufzav2L1G9trfRbu4DJ5aRFicigD+NOb9hj9rSC4Mb/AAM8Sq3tDGR+e+u+tf8Agml+2jeaVDdx/Be6jWVA6rLrFkjAEZ5BmyD7Gv6wLPVY7wq7R4B9a7uJoY7KNmVdu0cmkB+EH7DfibTf+CeXgjx54U/a7lf4T6x4w1G21Lw7BLEb/wC2QwRvFK+628wLtZ0GGwea/Sz4e/t3fst/Fb4xaF4B8B/E+LXPFuszNDp1iul3UZlZUZyNzxhR8qseT2r8l/8Agto0cnxw+BBgcZ/4R/UAQp7faIv/AK9fBn/BOmR1/wCCzfwHBbrrsqlc8/8AHpPTA/sZQkrg9aXb8/FMjYuARxUb3cKMV3gNnoTQB+Un/BUb9mH4z/tJ+F/hHafCDwvD4kl0O4v5NT83VILXyhKsQTHmsu7O1unTFfiF8Rv+CfX7U/wk+BviL4j+PPANtpHhLQ4Fn1K6XXrSZokaRYwQiSFm+Z1HA71/Yr58AG4t+J6V8T/8FEpobj/gjJ8eViK5GhRHg56XlvQB/HaV/eNjoK/tk/Y9DJ/wS2/Z8Vuv/Cv9L/8ASZa/ie3bJ5M8kk1/bH+yEwl/4Jc/s+yL0Pw/0r/0mWgZ80f8FCv2O/Hf7W9j8JtO8HaxpeiWvh68vpdTuNRds7ZliVNigfMfkavJP2ZP2MtD/YF17xh8ePiF4wTWdOsfDs0GqXkFufL061LK8kqoMu5yijAGcGv1/Xjk9K+VP240En/BJH9oHaMsfBd30/3RQI8zH/BTf9it0B/4XFGM9joV6D/6Kr7B+HfxA8LfFL4O6D4+8D6p/bPhPWrb7Rpt75Lx+dHuK52uAw5UjBA6V/Ca8Fyt2SdwG7qx61/Yz/wT0yf+CNXwE9f+EbI/8mZqAPtDo3TA9KTI5wKXJH1owcnnFACdDntS9qD6D0o+v4UAJ6mlxyB0pMcc9aXAzx6UAJj+dLxQMgEgjNA6nvQAgBPJGKM4PTml5yBnj3pSMAY/OgBBnBPejv60HAoPGMUAHOM57UnHtSdG55+lPPCg0AJ0GetA9qQdP6UucLx1oA+Lf29T/wAYB3vvr1j/AOhtX4lp9zmv21/b1I/4YDvvfXrAf+PtX4kKflAHSsJ7n+g/gv8A8kdL/r7P/wBJgfpv/wAE4Sf+En+LA/6dNP8A/Qpq/VLv3FflV/wTh/5G34rg/wDPnp//AKHNX6q98VcPhP5h8WP+S7xfpT/9NwEHavxC/bz/AOT/AG4/7F6y/wDZ6/b3uD15/KvxD/by/wCT/rgdf+Kdsv8A2eqlse/4L/8AJYS/69T/ADifGw+5X9EP7PP/ACY58KfX/hGbX/0WK/ngH3STX9D/AOzzz+w18KfX/hGrX/0AVnDc/X/HP/kR4T/r6/8A0lnsfPag5xS/Wg84J4rY/hgD0PrQfypO3rQOooAXqMUHHWjHPFHfOaACjtgd6XPOabxnHSgBTjHWjg0pORwM+9J0PvQAgpfejGR6Gj+VAB3o6j6UnQgmlyM8fjQAnJNOyO/agd6THzYoA/mY/wCC04b/AIb/APhqx+6fAq4/8DJ6/JXwnYeJtU8b2On+C7bUbvxNMxWzi0nf9pc4JITZ83TPTtX7P/8ABZXwf4l1r9tL4UXmjeHdS1eCTwa8PmWVhJON63bnblFPOGBxWP8ABP8AZcuP2Qv2NPDX7efijVLjU/FuiWX2218B3tl9mhb7STbIskxJdXAk3Y29RSArf8E9pvGX7P37bM3ib9qK/wBc+HHhfXPDM2n6DL43nnigv7t54MRRrITubaT24B681/RF/wAIR4GuZvMfwdoMgPO5tIgJPvnbX8mH7W/7dPiP9rPU/Ac2r+BNM8GQ+FLiSe0Wy1CW5edpChIdnAwBsHQV9Y23/Bav4t29nDB/wpnwg4jQLuOo3mTgYz96mBV/4LC3Evg/9uP4aWXhS4l8LWM/gjzZrbR5DaRO/wBsnXcVj2gnAAyRngV4P/wTI1HVvFX/AAWE+H+k+ItTuvEOkPp+pPNZancNcwSbbOQjckhKnBwRkdRXhX7W/wC1Z4k/a3+M/hzxr4l8LaX4TutH0b+zIbXSp5ZUkTznl3sZCTnMhHHGBWP+yH8erP8AZq/bt8J/FnUdDk8Radp8dxb3VnDOIpDHPE0TOpIIyobIB64xxSA/sul8DeCVtDs8HaErY4I0iDj/AMdr+JX4ieNPGln8f/HFvbeL9at4IvEF6kUcWqzKqKLhwFADYAAHQV/QH4y/4LK/BGx+GF7deD/BXiHXvEvlYs7G/wBlvAX7F3BJAHsM1/Ntrmry69461nXLmNYZtRvpruSNDlUaRy5Az2BamC1Ohi074i+PYftkGm+IvGfknyftKQXF95ffZuw2OucZ716z8Gvgx8ZLj9qv4ZnTfhp4nNz/AMJRYMjSaHcIibbhGLMzIAqgAkknAAr99/8AgjlYW4/4Jba5cRoqzTePL0s4HJ2wQAZr9Z2McC5YkAd93FADo3IiAfr3r+NL9vmHH/BYb9oTb0/4S2Uk+5jjNf2SPf2RQq1xEh93Ar5muP2LP2adR+O/iT4ma98KNJ8U+NNdv2vtR1DW996GlbGSsbsUUcDgL2oA/jd05PG+j+CpfEGljW9N8NvdLBLqNmZorV5sEiMyLhS+MnGc4rOvfEviPUbNre/1/UtQtGILQ3N9JIhI6ZViRX9J/wDwV48K6B4Z/wCCUPhDS/DOi2Hh/SLTxxbGKy020S3gTdBMCQiAAH3xX8ynTI60AWrdydQh25VvMXBHUciv7x/CKn/hVvhxmOSdJtskn/pktfwb22EuonJ+YOCB+Nf3j+DX3/Cfwx76Rbc/9sVpDP56f+C2bqf2qPgpGoBYeErok9/+PuvxHKkAehr+1D48fse/Ar9o/wAaaHr3xb8L3Wv6npFm1nYSQarNaiOJn3lSI2APzc5NfGnxN/4Jcfstar4y+H3g/wAGeHdX8Kajc6qdQ1i6ttZmn3aXbr+/jYSltpkd4Y1K4ILE9FIpiPwz/Zo/Yl+On7UV8154D0GPTfB8Mxiu/FGtO0GnxsCNyIQC0zjPKxg47kV+uHhH/giZ4Gh8NwN41+NmtX2rFB5y6Po8MECN32mQsxH1xX7V+E/CXhzwL8OtF8I+EdGtPD/hrSbRbXTtOs4QkVvEowFUD8yepJJOSa6HJz0xQB+QNp/wSM8D6RpUOnaX+0R8TtL06Ikx2tlexwxJk5OEXAGScnAr3j4J/sCaV8EPH+o+I9I+NHi3xlPe2BtHtPGMEGqWsal1fekb8K+VA3dcEjvX6DY9ePwoz27YoA8W/wCFUamrhovEujxn28E2VQXPwv1l8BfFGkFvVvBVkf517fn5qFUZz1oA+Zrf9m/Tl1S7v7jUPD1zdXMzTTSSeAdOZmdjknJXNeB/HD/gnh4X+OHjzTfEWsfFbxF4QmsdOWxjs/Cdhbabauodn3NHGAGfLkbj2AHav0Wc4Hp7UijOT+lAH4+f8Od/hPdWxTUfjP8AEHUoyfmjuJ4HQ/UFTmobD/gjR8DrLxHbahH8SPFkktvOkyJJBbFCVYMARt5GRyPSv2Jb72OlOGAmaAPKovB/j+DO34mxKgGFC+F7cYHp96vEviH+y74r+I/i19Yuf2jfG/hh2jVDZ+HYoLO1yoxu8sA/Me5zzivsDqcjkUKeOnNAH5M/FX/gmn4t8eeD47fTf2sfHcep2rPJanWB50JcjGG8l0YDjtmvxe/aY/Zs/as/Zd1Ey+PdY17U/CM83lWXinSNcup9PmYn5VdtwaFz/ckAz2LV/YSTgZxzXLeM/CHh3x78M9a8H+LdHttf8N6vaPa6jp13EHinjYYIIPfuCOQQCMEUAfwwR/EDx2rkf8Jrr4HcDWZx/wCz1g6jrGqarfm41PU7vUp8bfNu7hpXx6ZYk1/R14d/4JF/s8X/AI98W+H9Y8S+NrPUNLuxLbeRqFv5VxZTbmt5F3Qk5G14mBJ+aInowr8cP23f2fPDn7NP7feu/DTwnql9q3h2HTrS9tZdSZGuE86PcUYqAGwc4OBSGfTn7Ff7NVl+0j/wTW+O0Oj3+o6H8UPC2qx3fhu+sNRkt0mL2zN5EyqQHVjEQCeVJ4rrP+CV3xC19f8AgqAfAnxD8a61dNNpl3FpukapqU88L30IJK7GYgMqCQjPpXxz+zb+2h8VP2WPBnjDS/hdb6P53iO4t5ry51WyNyYfJV1URruA58w5Jz0Fd3+w7401jxf/AMF9fhL4z1YwR6vrvi66ur8WsIiiLz285fag4UEnpTEf17GCEgbYUH0QCvmL9tS7u9M/4JbfGa+066nsLy38PSPDPaytHJGQRyrKQQfpX1HH/qF9cVieI/DejeLfBWqeHPEenQ6voWoW7W99Z3Cbo542GGVh6EUAfw+eH/C3xf8AjP4sjg0PTvEnxF1CI7E/eS3jR7jnALk4z9a/qu/YE/Z9t/hD/wAE/PAMPjT4eaf4e+J37651Ga70+E38DM5CqZQCwO3HQ96+dv2p/j/4a/4JtReBPC3wV+Cnhy40Xxat5f3cUl1LbGGWJo0+VlBJBD9OgxxXAfsxf8FVfGnx6/bn+H/wm1j4T6D4f0zxHeSW0moWerTyTQEQvICFYYPKAc+tID9s5jgAJ3Pav4xP2s/G/jW0/wCCmXx4t7XxfrdpaxeO9TSKGHVplSNRcvhVUNgAegr+nX9tj9qWf9kn9lfTfHtn4Vg8YalqGspptrY3V41sgLRu5csoJIGzGB61/Ih8UPHl58UP2ifG/wARL+xi0u88Sa3c6pPaQOXjgaeQyFFJ5IG7AJ5pgVH+Ifjxo9v/AAmuvke+s3B/9nqnc+MvFt9pk9nqHijV76zmXEtvcanNJG4znDKWweR3rmfWvdv2Z/hRpvxy/bo+G3wo1jVbrRNN8Sar9juL6yjV5oF8p33KG4J+QDn1oA8MAZ3J6mv7Zf2P1MX/AAS4/Z8Qnp8P9Lz/AOAy1+clt/wRR+D0bBrj4x+MJoyOVSwtEP57TX65fDTwNp3ww/Z68GfDvSby4v8ATPDei22l2tzd7fOljhjCKz7QBuIHOABQB3LMDg5xVO5srW/sZrW9toryzmQpNBPGHjkU9Qyngj2Nfmz+35+2/wCLv2P9c+GVv4Y8D6R4wj8TxXr3DapdzReQbcwgBfL65805z6CvzxP/AAW0+KY4HwR8Jf8Ag2u6AP6DpPh54BkXYfA/h5iPXRbc4/8AHK6TT9NstJ0yGx0+zgsLKJdsNvbQrHHGOuFVQAB9BX86Q/4LZ/FBV+b4IeE8n01i7H9K/cL9mX4uah8d/wBhr4dfFjVdIttBv/EWmG6nsLSVpIoGErx4Vm5I+TPPrQB7z/EfSgdx3ozkZ6Gj2x0oATgZoxyKUfe/nR3oATvzQAB1NKBgYJ5o9+hoAO5xRxwKMjHT6UhFAC8dqD05oA5B6igjigBP4KX60o68U3oT2oAO59aU+go6jr170YGcHigAzt96Mc0DIPSgcH60AfFn7e3/ACYJef8AYfsf/Q2r8Sl6Cv22/b0Gf2A73/sPWP8A6G1fiWnEdYT3P9B/Bf8A5I5/9fZ/+kwP0y/4Jwj/AIqn4sf9emn/APoU1fqp/FX5W/8ABOEY8VfFgn/n00//ANCnr9U+5q4fCfzD4r/8l3i/Sn/6bgH8VfiB+3mP+M/7n/sXbL/2ev2+HXrzX4ift4/8n+XH/YvWX/s9VLY9/wAF/wDksJf9ep/nE+Nx9zr26V/Q9+zv/wAmM/Cn/sWrX/0AV/PEB8p71/Q9+zwMfsOfCkf9Sza/+ixWcNz9g8c/+RFhP+vr/wDSWeydvSjuf50HH/1qQn5u+K2P4XF6dvwoHA5pvI6cindvpQAc7KDwvrR3HoOtHU96ADsM8GjORjH40fX8KXnGM5oAbg9M8UvXtS57EZpMnNACcj3pRgjk4oyc8jJpBwc0AL39qMgDjr3pT2HakOM/0oAQcN1570vP596ORz0NGTgj3oAie2t5JBJLDHI4HDOgJFfJH7b3wL8X/tE/8E9vEnwu8C3OnWfiG+1CynhfVJ2ht9kM4kYFlViDgccV9Ia9488G+GNQis/EnivRdAuZY/Mjh1LVoLZ3XONwWRwSMgjIqDRfiL4C8Q62umaD4z0HW9RdGdbWw1q2uJWVeSQiOWIHc44oA/mXf/gjr+1etxtXUfAjpn7w8QSj/wBoV9QeGv8AgiQk3ge1k8YfHCSx8SOM3EOj6CJ7WPgcB5JFZj15wK/fkBWUkivPZvi38MLS5lhuPiL4Wt5Y3KOkniO0UqQcEEGTgj0oA/ky/bj/AGPbP9j34q+B/Dtl47m8cL4i0qa+Ms+mC0a38uXy9uA77s8nPFfDPX61+zn/AAWT8V+FfGH7SvwZn8LeJNK8Rpb+F7tLh9K1GK6WFjdAqrGNiFJHODX5G+GfA/jHxjqItPCfhbV/Et0SR5Wl6ZNctwMniNT2FIDmohumCNyPev2/0H/gi74o13wNoutr8c9Hgj1CxhukjPhqclFkjDgE+byRuxX5OL8B/jRHNvk+E3jGMKDuLeGbsY/8h1/Zh4F+IfgTT/gx4Qsbvxp4ftbu30O0imhm1u2R43WBAyspfIIIIINAH5aXHjx/+CSH7DuhfDrUrdPjF4g8VeIb7UtNubZTp9tAojhRllVizcHGCp5z2xX50fH7/gp78cPj38GdW8Avp2meA9Bv5keZ9DmmW6Ko4cJ5pbOCQM4xmv2o/bV/Y/X9t7Sfh9deFPibpGg2fhw3iSXKRi/jnaUxkKDE+ARsOee4r4G0r/giX4lXxTanW/jfpn9i783D2OiSeft/2Q77c/U0wPhD4Mfsu/tjfHTwBpXxA+H1vrGu+FpL/wAqLULvxX5MZeOQBwQ8meCOeK/dZv8AgqR+y/4N1m68E+MtT8Sab4p0GY6ZrKR+HpJoY7qA+VMFdT86h1bDY5HNfavwW+DHgf4Dfs36N8NfAFnJa6Dp+5wZpjJJNK5zJIxPdjzjoK/k6+Pf7OPx8139uT4xapo3wa8a6lpl5421Sa1u7fw3dPFNG93IVdWCYZSCCCOCDQB/Q1+218EvEX7aH/BPXwjo3wi1fSo1vtUs9etLvV5JIIZrYwtg8KSGIkU4I9a/HjVf+COf7UGn+Gry9tNb8E6tcwwtJHZ2+rSrJOQM7FLxBcnoMkCv6Hf2Z7a/tv8Agn18GbXV9JvND1S38H2MN3YahA0NxbSJCqsjo3KkEHg1e+Pnxl8Mfs/fsr+Kfit4tjmuNJ0WOM/ZrYZluJJJFjjjX3LMOvvQB/H78C/2WPi18fv2itd+GfgjTrK18UaHHJLq0esXgtktRFKI3DNg5YNxgV/ad4d0+TSfAei6ZcMrT2mnwwSMpyCyRqpI9siv5sv2VP23fA2gf8FatT1qx+HWj+B/DvxL18wa3q9zeMZbUSlihyzbEUyFS3bmv6SdJ13Rtai36Xq9jqiDq1neRzAenKE0AfI37S37dnwW/Zc+KuieD/iPb+Ip9Y1TTP7Rtv7H0xLiMReY0fzM0i4O5Dxj0qD9lb9pfwH+1R8V/if498A2mq2+kaNaabo8X9sWqwTAnz55MKrsMFipzntX5I/8FpdG1GX9tH4Y6rDp11LYL4J8uS6S3cxK32yYhS4GAcHOCa+gP+CI8D/8KD+PErgqp8QacoyOv+jy5/nQB+5Q5HXmk/SgZHI7Uvbjg0ABwRnp7UdT6ijsaUAben1oAbwOc8V4j8ev2hPhp+zr8Fp/GvxF1pbKA7k03TbfD3mqTAZEMEecsfVjhVHLEV5P+1x+2V8PP2VvhWZNUZPEnxD1GEnw/wCFrecLNP286c8+TAD1cjLdFBPT+b2XVP2hf27f22gjpdeNvGupMRBbxZj07Q7Pd0Gflt7dM8k8seu5jz10qPPrLRGFSpy6R1Z/UT+z9+0p8K/2k/hGniv4d66txJEAuqaNdEJf6XIf4Jos8Z7OMq3Y9q2vjV8efhr+z98F77x18Stfj0bSoyY7S2T57rUJsZEFvF1kc+3AHJIHNfyp6/4Z/aO/YS/bPs7tze+B/F1m5aw1O0Yyadrdru+YK2Nk8L4+ZGGR3CkCtXVNQ/aN/b4/bKgEkN1418WXPy2ljbAw6XoFoW5xk7LeFepZiWY92bArZYZSle/umbrNK1tT+nj9nr9pz4U/tL/Cn/hJvh1rBa6t8LquiX22PUNNc9BNGCflP8LqSp7HORXPS/tS+GB8YR4eTSLl9FN79kOrCZeG3bN/l4+5n3zjnFfzMeJdF/aD/YW/bIsyZbvwP4301jJYalaEyWGsWu7kqSNtxA/RkYZHQhWArvPgj+098VNf/ak+H/h7Vbmw1S01rxrZR3Qmsd0ginvU3xo2fugOVGckDHJxXzGd4TOZ+zeUzikneXN1Wmi0fnfZn1mRYnIabqLN6c5XVo8vR9W9V5W3W90f1oAfICDxS5AI5pFIEfOOpx+dLjr3NesfPCEHPHNKMg88igcD1pOSvpigD44/aZ/aU+G/7L3xX+H/AIw+I76hb6LrthqGlPLpti11KXjME0Q2Ajj5peff3r8xfj/+xR8Sf28/2hv+GmPhR4p8P6Z8N/FOiWX9gp4haeC8eKGLyyzxKjbMur4GTxivQv8AgtHpmp638J/gLY6Rpl1ql62v6iVhs7Z5pCPs8PRUBNfZ37FnxD8CeEv+CV/wN8OeKPGGh+F/EGn+F4ob7TNX1i3s7q2kEj5WSKV1dD3wwB5oA/Hs/wDBGP8AaSR/3fjPwE499QuR/wC0TXuv7LX/AAS3+PvwW/4KEfC74peJ/Eng268PeHNXN5exadqE73Dp5TphFaFQTlh1Ir92PDfjbwh4te6Xwx4o0bxG9uAZxpeqQXRiB6FvLZtucHGfStbUdW03RdIu9S1W/tdM062TfcXV3cJDDEvTLOxCqOepNAF7PlxDJyVFfnt8R/8Agp5+zB8Lfjl4t+Hfiq78UL4k8O6lJp+opZ6A0sQmjOG2PvG4e9fXcvxp+ESxybvih4Q3HoP+Eosv/jtfyYfth+CvF/in/gqB8dvEXhfwvrPiDw7qPjG7uLDU9L0qe6tbuJm4kiljUo6nsykg0Ae6f8FJ/wBrT4TftUeJPhZc/C3+2Wi8PWl9Fftq+m/ZcmZ4mTYNzZ+42enavzM0PXNa8M+LbHXfD2q3eiazZy+ZaX1jcNDNC3TcrqQVPJ6V99fsLfscXvx5/bT/AOEW+KvhTxRovgGy0ee91C5FnNYMZBhYoxLJHj5mPQc4Br9LP2xv+CbnwH+Hf/BNTxp4l+D3gPVG8f6F5F3aXKX1xfXNxGZ0SWMxjhvkcnhcjbmgD8A/GPxS+InxAt7ePxv4513xakBzCmr6pLcrGfVQ7EA8nmvPq1tZ0PWNA1c2OuaVeaReY3eRfWjwSY9drgHH4VlHGRgUAJ3r7W/4J5mNf+Cy3wB6Z/4SJgf/AAFmr56+H3wV+LfxV07U7v4bfDjxD45ttPkSO+l0XS5LpbdnBKq5QHBIBIHtX23+xp8APjZ8K/8Agp78GPHfxL+FniXwJ4K0vX/N1LXdd0qSzsbNPs8qhpZpAEjG5lGWIGSB3oA/rHR8xKT0AFfnX8T/APgqD+zN8Kvjr4t+HPiZPFr+IvDupSWGofYtCWWHzYzhtjmQZHvxX19J8d/gtHCI5Pix4NR8dD4psv8A47X8n/7X3w58e+Kv+Cmvxv8AEvhjwZr/AIi8O6n4uu7nTdT0vRbm6tbuF2BWSKWNCkiEchlJB9aAP1E+NPh/Qv8AgrXfeG7v4BeJf+EQs/hqk8euP4y0ySFpmvyhhEKxF9wAtpNxJGMr1zXz3q3/AARa+OlnoN5PpnxM8E6rqEUZaC0K3UHnN/d3shC/U17v/wAEe45/hh4Y+O8XxGgk8BtfXGlGx/4SRDpn2nYtzv8AL+0bN+3K525xkZ6iv2xsfH/gXV9WgsdP8YaDqF7M2yGC21m3lkdj0Cqrkk+woA/lrf8A4JNftjtfOn/CL+HSqnAk/wCEog2sPUd/0r+jH9kH4ZeKPg5/wTm+FXw18aw29v4o0LSGt9RjtbgTRK5mkfCuOG4ccivpJAq5G0YqQAHnGKADGBzxS9SD+YpMnvzR/Fn9KADPBHf1paTjNHHJ60AJnpxS4zzR1HA470DpkHFACevpSjI/GjHPHSk9epPrQAvr/SlHTJ5NN52k5pfWgBM88cUuOoPFBB7daOo9fegA6H1o5xk96O5o/h5FAC5GD35pDjb70n0pfwoA+LP29gf+GB7vHT+37HP/AH21ficg+QfSv20/b05/YEvsf9B2x/8AQ2r8TIzwOKwnuf6DeC//ACR7/wCvs/8A0mB+mv8AwTjAHif4r/8AXrp//oU9fqdX5Z/8E5B/xUfxYb/p10//ANCnr9Tc889Kun8J/MPiv/yXeL9Kf/puAgzuxjNfiJ+3iP8AjP8An/7F2y/9nr9uwPmxX4i/t5Z/4b9n/wCxdsv/AGeqlsfQeC//ACWEv+vU/wA4nxwo+TrX9D/7Pf8AyY98Ku//ABTNr/6LFfzwDgV/Q9+z0f8AjB34VZ6/8Iza/wDoArOG5+weOf8AyIsH/wBfX/6Sz2LtjpS/jijqf6UY9OTWx/C4Y79qXqT2pvtjNHUE9hQA7GAe/pSY460dcntS9QOaAEIwQf0NBxg88UpPzA9qMD1oAbz25FKOn9DS8YFJk5PH40ABPt160YwfYUowW68UnU0AHSgnmjrn9KOSvoaADBz60D0oHJPb1ozgmgD+aD/gtSoH7eXwvYAEnwKM8Z/5fJq8Y/4JMHd/wWM8NZULjw1qvOMf8sK/o1+MX7JnwF+P3jzTPEnxa+H1r4v1jTrH7FZ3Fxe3MJjh3l9uIpFB+Zicnnmvg79q34IfCn9iH9kLV/2gf2a/A9h4A+KOmaha6dbat5s16q291J5U6GK4kdDuU9SMjtQB+vzOv7sKR94cZr+D74gNt+OvjYBV/wCQ/e4+Uf8APw9fdK/8FU/2y0m/5KFppweN3hey4/8AHK+GYfD3jLx94g1jWNF8Par4lupLh7i/k0vTJbgRvIxYlhGpC5JPFAGp8Lvhb43+L/xi0bwZ4G0K81rVr65SH/RLRpFt1Y8ySFRhVAySTjpX9mv7N3wQ0z9n/wDY08GfC7T54L250mxCX+o21v5P224YlpJSMk8k9z2r4A/4I8eBZPCv7AvjPVda8OXGia/qfjGZZXvrF4J5IYreFUHzgHaCz+2Sa/XVBwCvC0AfHP7Wn7Y3gr9kTwl4R1Hxp4c1rxM3iK5nhsodIkjVkaFUZi5kIAB3jpmv48vFesReIvid4j16GBoI9S1W4u0ifBZBLKzgHHcbsV/UR/wVK+GHgz4g/s++AbvxI18mp6Zqtx/ZptLkRr+8iHmbwVO77iY6Y59a/lfuUW21OeJOQkhUZPoaQz+pT/gj0kcf/BJa4dsKX8caiT+EcFfo58S/iP4W+FXwA8UfEbxhdS2fhfQbI3eoTQQmaRUBC/Kg5YksBiv46PhD+2T+0V8C/hZJ4K+F3xGuPC/hp76S9NlHplpOvnSBQ77pYmbkKvGccV0XxG/bx/al+Kfwa1rwB44+KVxrXhXV4RDqVh/ZNlCLhAwcKzRwq3VQeCOlMR+gur/8FhvGcX7b93H4f0TSpPgU2tJHG17pcn9qfYsgPLgSYDkbmC/Sv6D/AAzr2keMfhtoHirQ53uNG1nT4b+wmYFGeGVA6EqehKsOO1fxu/sV/ArR/wBoz/goR4L+HXiQXq+GbjzbnV3sHKSCGJC5G8D5AxG3d71/Y94T8N6X4M+G2geEtChe30TRtPhsLCJ5TIY4YkCIpY8sQqjk8mgDoArDgZOK/Pj/AIKkDP8AwRb+KXci40w/+T8VfoZkAV5t8VPhb4L+NHwY1T4efEPRv7c8J6k0TXll9okh8wxSLInzxkMMMoPB7UAfwqHfI/C1/Tb/AMEkfgn4v8C/sv6/4z8WaNeaAdeuVbT4b6FopJoQoIkCtztPbivowf8ABMv9i6JF/wCLNWzkH+LXL85/8jV922Flb6doVpp9lALe0toUhgiToiIoVVH0AAoA/Pn/AIKheNJ/B/8AwSP8ayWckMd9qN7aafCZlBOJJPm2j+9tBr5X/wCCJkrSfs0/HASOzEeJrEKGJO0fZWOB+Zr9Qfjj+zb8J/2h9A0XTvivoFx4k03SpHls7NdVuLaFZGABdlidQzYGATnAJx1rif2dPgb8M/gH8Wfiz4O+Fnh0eGvD0q6Tdy2oupZ90zRTKzFpGY9FHGccUAfV3c4zRk496XIJPYCkGM+nrQAvWvHf2hPHes/DD9iH4rfEHw9FbTa74e8LXuo2C3cZeEzRRFk3qCMjPUZ5r2LoOelfNH7Y4J/4JZ/tBBRn/igtS/8ARDVUd0J7H8xXwo+H/wAUv23v26n0e88TrqXjLWjJqGu+INam3C2toyA8gQfeChlVIkwOQBtAJH9QX7Of7Mvwz/Zk+C8PhPwBphN5OFk1vXbtVN9q0wH35WHRRztjHyqOnOSfwW/4JHW23/gqVeSZ6eCb8/8AkSGv6cmOTgc13YqUuZRZzUYq3MeYfF34NfDn45fB+98D/Erw3b+ItCuPmRZPlmtJMYE0Eg+aKRezKfY5HFYfwK/Z6+F37OvwjTwf8M9AGmWjuJL++uG8291GX/npPNgFyOgHCqOABXtg4ySKMk9//rVw80uXlvodFle54l8d/gJ8NP2iPgtdeBfiVoK6pp7Zksr2IhLzTZ8YE9vLjKMO4+6w4YEV/Lx+0t+zh4y/Yz/av0jST4lW/jkI1fwj4hsX8m4ZIpsK7p1imjcDOCVJwQcHA/r1UAdfwr+dz/gs3k/tYfBVQcD/AIRS9/8ASwV14acozt0MasU43P2E/Y3+J/in4yf8E2vhd8Q/GtzBe+J9U0+X+0Lm3gESzvHPJEJCo4DMEBOMDJOAOlfT2M5PQ18O/wDBOGLy/wDgjZ8FhnP+gXRP/gZNX3FnPNc09Js2jrFAB0/zmgHJ9xSdCPypw54rMo8M8awb/wBtn4OyjjbpmugHPrFa1/K1/wAFFdx/4LL/AB1JUMRrEIJ2g5xaQjr+FftH/wAFWfjZ8SPgT4N+CPjL4X+IX8MeI5NZ1Kze9jtopj5L20RZNsisvJUc4zxU/wCzT+yR8B/2nP2KfAXx6+OPgVPH/wAVPGNg1/4i1y71K5he8mEzxhzHDIka/IiDCqBxSA/Ir/gnZJ8TT8dfHdt8Pob9optJg/tZ7CBjtQSnZuK9OScZr9cvjvpnjO2/4IyftOnxe99Iz+GUMK3wY4K3ETEjd9BX3l8E/wBmL4Ifs+XWv3Pwj8CWvg+41mOKPUpIbqeZp1iLFATK7YALt0x1rkf23tPj1D/gkt+0Jbzpui/4Qm8kAzj5kUOp/NRQB/F4GJvgAqj5v7gr+z79htGX/gkV+zsNxCf8ITZnAP8Ask1/F852XbEdc8V+sHwW/wCCsvxY+D/7LHgz4W2Hw38Ka3Z+GtMj06xvrmW5SWSJOFLqrYLY6kYB9KYH9SLAbD8xP40L/quTgDvmvl79jr41eJ/2h/2DfCfxZ8X6Xp2j6zrE92GtNKDi3jSKdokxvZmyQvPPWoP22viJ4u+FX/BMP4tePPAertoPivSdKjl06/SFJGgdriJCwVwVJ2sw5B60AfhX/wAFlrz7R/wUg8KwYH+jeDYEz3O6V35/OvyFwcZwfyr074ofF/4i/Gr4mSeLvid4qvPGHiJoFgF7ehAyxr91AEUKAPYV++X7Pf8AwTR/ZL+KH7Ffwt8Y60fE03irXPC1lqOqJYeKAqpLLEGc+XsOxS2cA0AZf/BEkof2e/j35g5/4SLTSc8f8u8tfe//AAUBhDf8Ebfj+ykZ/wCEa3AZz0uYTX5XftW6zrP/AATF8deEvBv7KerXGg6H4606TU/EA8QRRatLLcW0nkxFGlT5AFkbIHXivjXxf/wUb/aX+Lfwp1b4YeP9c0bWPB/iOAWOqwQeHoLeeSJmBISVACpyoOR6UAfn6/mB2baMHP8AAK/tn/ZGKS/8Ev8A9n9lyoPw/wBKAAYgD/Rkr88f2Yv+CX/7OPiH9j/wl4q+JXh7VfEPinXLMX0wk1ue2S3jkJKRhIyvIXGSepr9cPBfg/Qvh98KfDvgnwzaNY+HNC06HT9Mt2laQxQxKERSzZLYAHJOaAPwu/4Leo/2T9nj5i48zWMAnPa1/wAK/Kv9iP5P+CtP7PhZcEeN7LnHT56/rP8Ajb+zL8F/2iT4d/4W94NTxWuhGY6YJL6e3EPnbfM/1TrnOxeuelfGXxr/AGNf2cf2dP2V/Hnx3+Evw0tPDnxI8DaPNrfhvUW1G7uUtryAbo3MUspRwD/CwINAH6jrtaBPmB+X1p4Ixgc1/J1H/wAFYv2xIpSp8V+HmUHAD+E7U/0r+jH9kD4leKfjB/wTj+FXxJ8bXNvd+KNd0g3OoS2lssETOJ5EG1F4UYUdKAPpPuaXOPQD+dL1bNB9wOtACYyfSlx0POaM+/X9KO+M5xQAZw+OxpOCPTNGOTg0uMY459KAEHQ0vYjNJ1JHSj+VABzj2per5zQOVwenakwOTn8aAFJ6YpeAQO9Jx+FA5Jz2oAOQf880A8c0g6/ypTkcUAHQ5o6n/Cjgjgc0Dp6CgD4t/b1bH7AV8M9dfsB/4+1fibH90V+2P7e3/Jgd7n/oP2H/AKG1fiYhwgxWE9z/AEH8F/8Akjn/ANfZ/wDpMD9Ov+CcZ/4n/wAWP+vbT/8A0Kev1NI6c8V+WH/BOI58QfFgf9O2n/8AoU9fqfxnHWrh8J/MHiv/AMl3i/Sn/wCm4CfxZ6V+Iv7eP/J/U/8A2L1l/wCz1+3a5xzX4ift4/8AJ/k//YvWX/s9OWx9B4L/APJYS/69T/OJ8b5+U881/Q/+zwP+MG/hT/2LVr/6AK/ngAytf0P/ALPP/Jjnwpx/0LNr/wCixUQ3P1/xz/5EeD/6+P8A9JZ7Jxk5xRkjmk7570ZytbH8MB/DnrSeuf0pe3Hakx8wGaAFHGe2aOnI5NGO1B4GBx70AIOvt6UvOev0FHGAcUH7w9aAE43HsKU5z/WjHSjJzj0oAOQfTFHP0oyCeRnilyAKAEPU0enHNHB60fSgAx17Cl+pyKBgH60gGW68UAfB37Vf7fvw3/ZN+Lvh7wX4z8HeJPEd/rGkHUoJtFFt5aRiVotrebIp3ZQngEYr8pv21/8AgpV8K/2kv2DdY+FXhHwL4p0PV73VbO7+16sbXyFSCXewPlys2T24r1L/AIKz/AT4y/Fn9sL4bar8Nfhn4g8babZ+D2t7q70jT2njhlN3I2xmHAOCDj0Nfjn46/Zo+PXw0+H8/ivx98JvE3hLw5DNHDLqOp6Y0UCO5wilj3J4FAHi1layX+sW1pGwWSeZY1LdAWYKP51/bv8As5fBbwt8B/2TPCHgHwzptlYNa6bAdUu7K3EZ1C78pRLcOerMzA9TwMCv4jtMu/sHiOyu8AiC4jlwe+1w39K/s20T9tP9lifwdpck3x78D28z2cTSRPr0YaNigJU/Q5FAHwV/wU4/bK+OH7OPx98AeDPhPq2naJY6x4cfUb25n09bicyC5eIBS3CjCDt1Nan7A/8AwUk1P43+N/B3wL+JHhy81D4mXcN27eKraSJLS5SFGmBkiGGV9q7flBBIB4r89f8AgrT8Vfh78Vv2yPhvqvw38a6R420qx8HG2ubvRrwXEUUpu5n2Mw6NtIOPcV53/wAEqRu/4LSfDvIJxpmqEf8AgFJQB/VB45+Gngr4meH7fT/G/h+18QWdu5eCO6BIjZhgkYIOccV+FGtf8EUPFl/4x1i+0744aFYafcXsstpanw9OxhjZyUQnzOcKQPwr+hfnylGOMVWlnjtbd5JmWOJVLO7EAKBySSegoA/n20z/AIIh660Uh1X9oLT4mz8gtPCrsCPctMK84+Of/BIy8+D37Jvj74op8cbfX08NaRJqDaefDJhNyEIygkE7bevXBr9Ev2w/+CmHgj9nbX/Dvh34e6Xovxh1+/ilmv8A7D4jT7Ppqo+wJI0Qc+YxyQpxgDNfmf8AGX/grX4y+M/7MPjf4Uv8F9J0SLxRpj6a17b63PNJCJCMlUKAMeMAZ70AfnL8Gvj18Tf2f/iDdeJvhX4hPhvW7m2NtcXK26S+ZESG2EOCMZANfvD4V/4LP/CG2+GmgW3if4c+Nb7xLFp0Kapc2y2IjnuBGBK6AzDCs+4gYHBr8cvCf7Cf7WPjfwkmu6B8EvEI0+QZjkv4Vsy49VWVlY/lXzF4m8N674N+IeteFvE2nyaT4h0i9kstRspsb4Jo2KuhxkZBBHFID+j5v+C0/wADFm4+FPjsr6mSxH6edXt37P3/AAU5+Ff7Rf7U/h34TeFvAHivRNZ1hLh4b3U2tPIjEMLTNu8uVm5CYGB1NfybsxY81+jX/BKyxvbj/gsx8Op7WzmuYLXT9Slu5YoiywIbORQ7kfdG5lXJ7kDvTA/rZUbo8sefSpR0/lTCrbiaUHJ560AIW5weleQ+GJW/4a6+LKLyv2LRv/RVxXK/Gj9qz4CfADxRpOh/Ffx9a+FtX1O2NzaWj28ssjxBivmEIpwu4EZPpXLfs8fGP4c/G/47fGPxZ8MvEtv4r8ORxaNa/brdGVRKsM5ZCGAIIyO3egD6yx0zx/Wj+M0HFGfTigBOowc5NfOP7X4H/Drn4/56f8IFqfX/AK4NX0gBznPFfPv7Vmjat4j/AOCcHxw0DQNNudY1u/8ABWoW9jY2cRkmuZWhYKiKOWYngAVUdJIT2PwO/wCCSVyG/wCCpt/Gv/Qk3/8A6Mhr+nBBhMt3r+eT/gl38B/jD8Pf+Cid/wCJPHnwv8TeD9GbwjeQJfavo8ttCZGki2puYAbiAcD2r+hwnLY7CurEu9QxpK0BeO1KegHWkGD2oJOfeuM3BunH5V/PL/wWQCn9qr4LGQYP/CJ3v/pYK/oaUc5PFfhT/wAFZvhB8VPiP+0P8JdR+H/w68ReNbOy8OXcN3PomlS3SQOboMFcoDgkcgHtXVh3aqmY1dYH3v8A8E5JA/8AwRx+C5HT7DdD/wAnJq+3scenvXxz+wJ4Z8Q+Df8Agk58IvDfivQ77w14hs7G4W703UrZoLiBmu5WAdGAIyCDz2NfY+OOfxFYz1m/UuOkUAznFHIJznmlyNvTFJyWrMs/Dr/gtsyL+z38DN3P/FT3/wD6Sx15b+zD/wAFUvhJ8Dv2Dvhx8Ktd+HHizV9W8OaYbS5vNPltPImYyu+5A8gYDDjqO1elf8FugR8A/gX6f8JHqH/pNFX4oeEf2Yv2hPHXgPTvEvhD4M+L/Enh6/jMllqNhokslvcKCV3I4GGGQRkelAz+pv8AZH/bl8B/tc+J/GuleD/B2veF5fDlpb3Ny+sSQMJlmd1ATynbkFDnPrX0R8cPAk/xc/ZD+JHwy0/U4tIu/E/h+50uG/mjMkdu0qFQ7KMEgZ6Cv5EYh+1f+yL4Y1fGl+LvgpbeMoRY3NzcWJtJNQSHLmNJGGRt35O0g89a/Xj/AIJf/t2av428QD4DfGjxPay6strDD4Gu5oNk18y7t9q7gfPJtwwZuSAec0CPGpP+CJPxGJLf8L28NEn/AKgNz/8AFVBbf8ET/iisp8z42eFNgPBXSLsk1/R0CH/3aCdpAHT0oA/Jj/hd/hf/AIJdfsafB34L/EvTdX+JOo3cOo3EWqeGYooYBi53lSs8itx5y+ucGvIfG37d3w7/AG7/AIc6n+yh4C8H+IfBni34hqunabreutbtY2jowuC0qwyNIQVhZflB5IrR/wCCunwS+LXxg8R/BZvhj8Otc8dR6ba6gt/Jo9mZxbs7wlA+OmdpI+lfn9+yB+z58ZvgP/wUZ+FvxY+Mnw61r4a/Dbw9qT3Ot+JPENsLWxsI2gkiVpJGOFBkkRR7sKAPcT/wRQ+Kws9//C6/CQkIzt/su7x+eP6V89/s3/tF6z/wTz/b7+Lfg/xXpD/ErSLV5fD+pQ6dftbfvraf5J4fMBGPvDawHDdsV/Raf2yf2V2gJ/4aA8BcDqfEUI/rX84/7SX7Kn7RPxS/b6+Lfj/4d/CHxL4t8E+IvE91qWh61ptkJLTULWZ98U8Um4BkdSGB7g0DMH9vz9sTwv8AtefEX4ca34Y8G6p4Pj8O6Xc2lxFqd1FMZWllVwVMfYbT19a+R/gz4r8L+B/2p/h/4v8AG2hS+J/Cmja7b32qaVCV33kMb7mjG/5ecDrxXovjH9kH9pf4feDZvEXjH4KeKtF0SLHnXk2nbo489NxUnb+NcX4Q+AXxq8f6hFB4N+FXirxE0udjWWiTOhx1+fG39aBH72W3/BaD4H2NtDbWXwY8Y2tpEm2OKK5slRFHQAB+BX68/DrxtZ/Ej4C+CviBp9nPp2n+I9EttVt7W6KmWFJ4lkVHKkjcA2Dg4r+PY/sLftdmy3D9n3xhjH/QPGT+G6v6ZfgX8ePg38Nv2L/hT8P/AIjfFTwj4L8deHfCOnabr2g6x4ht7e8066ht0SSCWNmyrqQQQaQz7ZIDDjpXyj+3C5X/AIJJ/tBgDJHgm96f7ldE/wC1z+zFCdrfH7wCPp4otz/7NXhP7TXx2+CvxW/4J+/F74e/Dn4qeFPHPjnxD4XurDQ9A0TXYbm+1G5kTCQwwq253Y9FHJpiP5DX+a4bPHNf2K/8E6JGf/gjT8Bwf+gHKv4C7mr+YUfsZftUvcnb+z/46POf+Rflr+qP9hfwh4k8B/8ABKf4M+FPF2iXfhzxJp+iMl9pt9CY57dzcyttdTyDhgfxoA+tjx2pvtyBSjJAzQenfNAB39hS9vSmjNLzyM0AKcc4GaQ8+3tRk9O/tRnK+hoAP50Z5PGaOf8A9VGeTxigBPw/Kgdc9KXOBjBpO3H60ALntS9zzTRyemPrS49TmgBB1BP5UvO4/wBaOSB2o42k4zQAE8cfgKD0pvbj8KdzjPXFAHxZ+3t/yYHe/wDYesP/AENq/EtPu8cV+237euD+wHff9h2xx/321fiSnSsJ7n+hHgv/AMke/wDr9P8A9Jgfpx/wThH/ABUXxY5/5dtP/wDQp6/VDpkZr8rv+CcR/wCKl+LI/wCnXT//AEKev1QI5z1q4fCfzB4r/wDJd4v0p/8ApuAq9RX4ift4/wDJ/c//AGL1l/7PX7djGeetfiH+3lz+35P/ANi9Zf8As9OWx73gx/yWEv8Ar1P84nx0v3SK/od/Z6/5Me+FWP8AoWbX/wBFiv54l+5xX9D37PYx+w/8K/8AsWrX/wBFis4bn6/45f8AIjwn/Xx/+ks9i5xg4xSjnHrTcjt1pT9337VufwyIR8nrSnke1GCCfWjoexoACRn60f7IoI9qOnGKADJ79aMHI9KOQMijnI6UAGRkjvS4yKTAJ9Go6AUAJweKXgj19KTPzGj7oz3oAOc8CjoDn1pRwaO9AADjn8KM4Bx170mMZ4pwwSPSgCARgvllJH0r81P+CsiIv/BHTxU5xGv/AAkWlYzxz9or4E/4LB/Ez4heDP24/h5p3hHx14g8L2M/gpZZ7bSNZntI5H+1zDcyxuATgAZPpXh//BM3xp4s+KP/AAVF0bwj8SvE+q/ELwtN4e1KaXRfE2oS6lZSSJECjtBOzIWU8gkZB6UAflNtG45YfnUrW8igHBA6jIxX9zB+BPwXRvMj+EXgpWPdfCtmP/addInw8+H5gVD4G8O7UUKo/sS3wABgAfJ0AoA/hDLs3yOcnsfSv1V/4JD/AA18R+Jf+Cmp8f6ckaeHfB+j3H9qyu+GLXUTwxIg7knJPoFr6n/4Kn/sofEj4h/tC/DHW/gf8HbjXdLtvDs9tq8nhrTIo1jm+0F0EgXbklWOCe1an/BLD4TfFv8AZ0+JHxj1X41+DL/4Z+ENR0O0aLUdeKQQtNFMfl3bsA7XPWloM/dtZVSMBjjtX4cfHn/grp4Qt9M+KXwv0L4R6w+uRHUNCj1SfWokhSQeZbmbaELYB+YL+tei/wDBQ79vDTPAX7Ouh6d+zj8YtCuPiFea4I9RfR7mC9ns7RYnLMVIZVy+0Z6ivwcb9mr9p/xjcy+LR8GPHOutrMjXz6jH4dnYXbTHzDKCFwdxbdkcc0CN34M/saftE/tB/DK88cfC7wYniLQINSexmu5NUt7cmdVV3GJHBOA68+9fSfgj/glX+1xdfEPSrjXfC2j+FNLt5hc3F7e67DKIxH8+NkRZmLbcAAd6/TT/AIJ0eJvDH7Mf/BPq48EftEa7p3wW8YXviu81G00fxjdJp13PatFCizLHIQShZGGfVTX3hcftY/syXcElrZ/HrwHLcPGyoieJLfLHHA+9TA/Pu1/4LC/A7Q/B66Nf/DfxdDrWlp9kezBtypaL5D85bjlT1FfIV3/wTb+Mv7VfjrWv2itP8SeHvBHhn4jX8viTStO1IzS3lvb3TmSNJQi7QwUjOCRX54eF/hD4x+NP/BRa58AeEdHk1jUNV8VT7/KcCNLfz2Z5Gk+6FCZOc+mK/tL8N6Bpvhr4c6J4Z0i3W10nSrCGysoU6RxRRhEUfQKKAP48v2uv2MvFn7IWqeCbTxR4q0vxS/iSC5kt302J0EPkMgYMH658wYx6V9gf8EXLu0i/4KB/EO3mdBdTeB38hWPzNtuot2PwIr07/gtxuT4k/ANeqDTNVP4+db1xP/BFTw7p9/8Atm/FbxDPbLJf6Z4QiitJm6xefdAPj6iMCgD+lEEkZqJjt70u7ZEQOoFfzfftXf8ABSX9qT4Yf8FEPi18OfBvirStM8M+H9flsdOhk8P28zrGoUjc7qSx56mgDn/+C0b7/wDgoB8M1Eh48CLkA/8AT5PX1J/wRLXP7OHx1bOW/wCEmsOT/wBer1+FHxt+OfxQ/aA+L48bfFbxG3iLXUtVtbdxbpDFbwqSRHGiAKq5Zj9Sa/dT/giKSf2dPjsO3/CSaf8A+kz0AfuEAeP0qC8urfT9Jur+7k8q1t4XmmfGdqqCzH8ADU5+/wA9K5nxuwX4OeLPbRbs/wDkF6a3A88+D/7Q3wj+Pnh3WtT+FHjC38V22k3S22oiOGSGSB2Xcu5JFVsMAcNjBwRng1U8VftDfB3wh+054X+DfiLxnb2HxJ8QiM6Vo/kSO8vmFlj3MqlU3FGxuIziv56f2G/iPqX7LnxQ8FfGnxTdyxfA/wCIt3qPhXxDdIpKWF3Z7JoJGHqPMBB/utL6Vq+B9R8bfEn/AILE/s6/tHeN4pLG2+KHxGmuPD1m+d0Gn2c6W0OM/wAIB2D1MbN3rueHSm1fQ5lVfKn1P6ck3GLG4HHXBrx34mfHb4Y/CDxX4I0X4geJV0HUPF2pf2foERtZZftU+5F25RSFGZEGWwOa/NHRf20fiX8Fl/bT8A/G7xUfEfjn4fbr7wNdXdnDA15BcMILZAsaKHG6a2k6E4Z+wr5k/ag1f41H9lD9gXxx8Tr248f/ABY1LxFc66lpcW8Vq0pkltJbS0xEihcoIwTjOXPpWaoPms/60uU6isfuv8Xfjf8ADT4EfDS08W/FHxEvhrQri/SwiuDbSTb53DMqbY1Y9EY5xjivTrW7gvNOt72GQNbTxrJE/TcrDIP5Gv52v27fjZ+0v8TP2S9G0P4yfsySfBvw1D4pguYNbfVzcia4WKYLBtwPvBmOf9mvsfxz8ZPj/wDF/wD4KFWv7LnwJ8eWXwf0rwv4LtdV8SeJpNNS7up3aCByiKwOFHnwqAuCSXJbAAo9g+VP1H7RXP1nd18sHdnPQ1CCGJXcOfWvw+uv2xf2iPCf7Lv7X/wu8b+J7S5+NfwjitpdI8Z6bYxL9rge+igcvEV8sttkUg7RxIQRlcnhvEH7RH7dvw7+Cf7NXxs1P4v+HvEGlfE94bCx8Lv4eiW3hZ4wI5LlggZmcHzGaNlw3AGOKhUZN2uh+0R+/aoi52MGI64p4mTbjPPpX5G+A/jj+0b8EP8Agqtq/wAGfjx8TrP4u+G7zwBeeKftFno8VkbI29vNcFYQqggf6NKm0kghlbggivhyb9vv4++LPCXiT4x2X7Q9h4M8Q2mqs2gfCGDwTLdWt5aK6/JJdCIruKkjLPuO1jlMgVf1ebdkL2sbH9K2c96dnAry34I/EN/iz+yV8PPiTLpjaLP4j0G31CaxbP8Ao8jp86DPOA2cZ5xivUS2QQa5WrOxtufhz/wW2Cv+z38DGzgf8JNfjJ/69Y6+8v8AgnrCYP8Agjf8AstkHw6XOD/euJTXdfGPQ/hz4i/aR+FemfErRdC17QY9P1m6hh8QWkU8CTKtqA4WQEbgrNz6E18dWf7Z0muf8FHdE/Zn/Zl0TRLrwhpsq2t3JY2UcVpbIvzXDRbcKqJk9ByaQHgn/BbqQn4T/AMLnH9samf/ACDBX5Uf8E/9w/4LJ/s+Mc4/4Slf/RMlfqt/wW4BT4PfAJSdzDWNSy2Op8iCv5/9A8Sa54W8Xafr/hzVbvQtcsZRLZahYXDQz27gEbkdSCp5PIPekB/ewhKQIAh3Ec8U9WLD5lOfpX8QQ/ah/aLD7j8c/HgPb/iq7v8A+OUjftQftFl9/wDwvPx7n1/4Sy7/APjlAH9kfxq+MHg74DfAHWviV43ujbaJpyDMaEebcOfuxxgn5mPpX4Nftdf8FSfAXx9/Yv8AHXwf8LfDTW9JbXYYI4tXvtRiAj8u4jlOYlGSCEx97vX5z+Fn/af/AGsPEyfDvS/EHi34s3duv25dL1HX5LiKDHyediaTaMbsZ681+8vxH/YT8H6F/wAEKtW8K+F/glol/wDHO38F2ztcWmnwz6nLqKvG85S46s3Eg4OMcCmB/MC+QSE4Uiv7gf2b0ij/AGBfgt5hG5fA2lcHr/x5x1/Elruha14a8TXOi69pV3ouq2zlJ7O+t2hljI6hlYAivpDSv21/2rdC8HaVoWkfHPxTp2kadax2llaw3ihIIY1CIi/L0VQAPpSGf1t/tB/Da++L37K/iPwLpNxHZXd6YXikkHy5jkV8H64pPgD8KpPhT+z5onhm8WBr+2iKzPCoAZiSa/I//gl3+234l8ZfFHxn8M/jv8UbzxJ4h1ie0fwedanMkssgEgmgjIXuNjYJ7V+2XxA8eeGPhl8Hde8feNNTGj+FdFtDdaleGJpPJjBA3bVBY8sOAKYjrgqhSCo9q/i//boXy/8Agrz+0GU7eM7rp9RX9AfxQ/4KufsveHPgx4g1DwF4nn8b+M4bVjpGkjR7qGK4n6KskjIAi9yc9q/mK+KvxH1r4uftG+NPiX4hht7bWvEurTajdw2ilYo3kOdqAknA4HJoA4J+cNkZNfVX7DoLf8FbP2e1yM/8JvZEDP8AtV+jn/BHD4bfD/4gWfx4bxz4H0HxibJ9J+xnWtJhvPs+8XO7Z5inbnaucdcCv3c0n4J/B7w9rtjq2h/Crwdo+qWUols7yy8M2kM0DjoyOsYZSPUHNAHpsSARK3crTgPmzTgN0Y+lJnb8poAUnqcUZO4Dv2pMcZH40d89qAFycUmMCgYzk9aOM4oAMjcM0EZP86Tvg96d3x+FAB0GOlGAD796OtHb60AHX60DJ96B+lFAABnrz7UvUdabg0uBxigBBjP1peD0oA75/CkA5oAM9+lL3H0o5DZNJjrQB8Xft6f8mB3v/Yesf/Q2r8Sk+7X7bft6c/sC33P/ADHrH/0Nq/EpPuVhPc/0I8F/+SPf/X2f/pMD9Nf+CcP/ACMvxZPf7Lp//oU9fqjj5gcivyv/AOCcWP8AhJvix/166f8A+hT1+qPQ9aun8B/MHix/yXeL9Kf/AKbgIOG9a/EP9vI/8Z+3A9PD1l/7PX7eDFfiB+3ln/h4Dc+n/CO2P8nqpbHv+C//ACWEv+vU/wA4nx5n5COnFf0Q/s+HP7EPwqPT/imbT/0WK/neHKE+1f0Pfs9Z/wCGHPhVjr/wjNr/AOixWcD9e8c/+RHhP+vj/wDSWeyYGfWjIz60A9jxSHrkVsfwyLRxSfw96UdgRQAY70ds9TSngH+dNyfrQAtHGOtH8X4UHGOOKADnPTpR+lAJ55pe2DQAgJz9aOpxSnGOv/1qTPHFABwPrR3FL17fjSfjQAZ59TTvemc7gOtKCdvNAH8yv/BaTJ/4KFfDrPT/AIQRP/SyevIf+CTp2/8ABZDwqFP/ADLmq5/8B69h/wCC0gx/wUE+HJx/zIaf+lk9eOf8EmBu/wCCyPhk+nhzVD/5L0Af1jxsWhUtySa/l++I/wDwVe/at0T45eNNB0fVPDVppmna9eWlqh8Pq7LHFO6Jli3J2qOa/qCHG1fcV/FprH7N3x3+Jf7WfxS07wN8K/EXia7sfE1/9sW1sGCwk3MmMs2F569aAP6Gv+CbH7VXxB/aa+AnxH1b4qXmn3Gu6N4hhtraWytVtkaGS3DgFAeoZW5966n/AIKb3+vaZ/wR4+I1z4Wu5bW5e6sIbh7YZdoHukSRQR0yDyR2zX8xHjn4ZfHr9nLxDp2leOtE8R/C6+1a3N1awSXbW5uo0bYXHlPg4JxzzzX1v/wT7/ab0j4dftuXF58dfiRfw/Dq50G5t5otanuL+0aclGiJi+cZyDhtvFID4j8BfCX4gfEr4p6X4W8J+FNW1nVL6dYlSCwkfaGYAuxxwBnOTX9wHg3RpPD3wl8LeH5+H0zR7azfa3GYoVQ4/Fa+JYP+Ch37DelMHsPi1odm+3aWtNDuUOPTKw9PavuvQtb0zxN4H0fxDo10t9pGqWMV5Y3KqVE0MqB0cAgEZVgeRnmmB/P1/wAFrvA4g+K/wY+IsN0Xa+0260aa3KcL5MgnVw2e4lYY/wBmvwvt7W7utTht7W3kuJ5HCxxxRl2cnoAByT7Cv7lvid8FPhV8YtJ0yy+KHgTSfHNrp0rS2MWq2/mLA7ABmXngkAVxfhT9kz9mvwV420zxP4S+CvhbQfEGnSebY39rpoEsD4I3KT0OCefegD4d/wCCUv7NqfDz9kJ/ip4u0Gay8deJ7mT7IuoWbQ3FlZodgUBucOV3ZwODX6zgbWx2pYwFQJ0A6UpH7znpQB8TftZ/sO+Av2uvEPg7UPGXi7XfDT+Hbe5hto9HSEiUTsjMX8xTyPLGMetVv2S/2E/AP7Ivjjxfr3g/xhr/AImuPEFhFZzx6usKpEkchcFfLUHJJ719wP8ALznArz74n/Fj4f8Awd+E9x42+JPia18J+F4LiK3l1C7VyiySHai4RSckg9qAPQ8KwNflz8Xv+CVXwS+MX7TXjD4na9438YafrHiPUnvr23sZbYQo7ADCBoyQOO5Ne1P/AMFGP2Mo4wF+PGisTwAlleEn/wAg19pWF3BfaZb3lu4lgniWSKQD7ysMg/kRQB/K3/wUJ/Yf8D/sn6Z4C1HwH4h1rX9P1kTJfLrBjZ43QjaVMaKACCeDX3T/AMESbiBf2dvjnEsimY+I7BimeQPs8gB/Sv2c8VeCfCPjbTo7Lxb4Z0vxNaRnMcOp2SXCKfUBgcV81eNL/wCEX7MHxz+Fmp29lo3w88N+NNRfwreR2dolratcyKZ7WZ9oCjDo8ZZu0w5wKAPr0HJB/WsrxBpR1rwLrWkJKIHvrCa2EpXIQyRsmcd8bs4rWXaY/l5FG4rx1oA/PD4Y/sAeDtH/AOCY91+zR8U9cfxzpE3ieXXV1TTIDp89vMxQoYyxcqwCspPdXIxXY/Ej9jqw8R/tDfsu+LPCPiG28IeGvg4wS10P+zTKbyBTEVRZA6hDiLklTksTX2+pBPTmmSDcNuevatPaTve5HKrWPwN/ar8EeBP2qP8Ag4H+Gfw28Ax3OoappFutt8U72KErbwQ2s3mlGJA3MsZ8stkqTJGo5Br9Kv2lP2VZfj78QvgPrWm+KrfwlZ/DzXxqRs301rj7WgeFhEhDqI8CHGSD16cV9X2nh/RbLxBdapa6RZWup3XFzeQ2iJNOOuHcDc34mt35VXA4q3UenL0EoLW58fftj/s0X/7UX7OGl+AbDxZB4OltPEMWqG9uLBrpXVI5EKBVdcE+Z1z2rzb4vfsXeLNZ/aa0H46fAj4uP8I/ixb6HFpOrXMumC7stUijiWIM6Z+ViqKCCGB2IeCuT+g+3cM4zS4xGRUxqTirIbjFn5jaR/wTxW1/Ys+OnhHWviTJ4m+MXxWeN/Enjm+04sqeXcLOsccO8NtLBiSWySR0CgV2PxB/YfvfG/7Hn7L/AMLk8f2+nT/Ca/s7qbUG0hpF1PyIwhVU8wGLdjOSWxX6EJwTilZtvuaPaTve4csbWPizxV+ypJ4o/wCCs+iftG3vie2l0Gz8HzeHrvwvLpzM12ksNxE7GbfgKRcfd29jzzXzvo37AHxm+HFnr/gX4KftRXfgH4N6tqjXq6XJ4bjudS07ewLJBc5yDhQNwK52jIznP6sKmcnABp2dvFNVZoOSJl6DpsmieCdI0ifUZ9XmsrKK3kvrpVE10yIFMrhAF3MRuOABk9K08biQD1p2QSKa5WOIuWxisSz8Rv8Agsx4r1bwt8MvgnFoeqNp1/fX2qQytE2JDCYYN2O4yRjNep/8ErP2Y/A3gf8AY28M/Hpmn1b4geNLGSWa4nPyWcAnkjWOMepCZZjySa/Jn/gqH+0Pp3xy/wCCh8ujeFtSTVPBXga0Oj2N3A4eK6uS2+6lUjqN+IweQfLyODX74/8ABOxbhf8AgjN8CFkUqTochH+6bqYg/lQB8E/8FvAv/ClPgQf4/wC3dRx9PIi/+tX87Yxj3r+iD/gtyjH4N/AUn/oN6kP/ACBD/hX4E+CPBPif4jfFrQvA3gzSZdd8U6zdC202whdVe4kIJCgsQo4B6kUAcryTQPvAHp3r7pP/AATd/bPFqG/4UdqnToNQs8/+jq4zxj+wt+1Z4B+G+seLvFfwY1rSfD2lW7XGoXzzW7pbxKMs7bZCcAd8UAfo7/wRZ+FdtqPxU+KvxdfU3WfR7aHQoNPEQKv9pHnNKWzwV8kKBj+I1/RHjZFg1/Nt/wAEpv2nvgj8A/hN8XtM+LXj6z8GXerazY3Gnx3dvO/2hEhlVyDGjAYLAc461+yPgr9uf9lb4i/FfQvBfhD4x6VrPifWbpbXTdPjtblXuJW6IC0QAJx3IoA9Q+JP7PHwY+L1vMvxF+G+ieJ5ZFI+03NkouBnuJRhh+dfxn/Hrwlo3gD9sz4p+B/DvnDQtB8V3+n6f9offIIYbh0QMcDJwBziv7lnkCKuOQTiv4hv2pXEv/BR746yBgQ3j3ViDn/p8kpAYXwN+MviD4BftH6J8UPCel6Xq3iHSlk+xpq9u00EbOpQvtVlO4AnBzxmvtD4xf8ABUj46/Gn9mDxd8K/EvhbwjY6N4isRaXt1p9nOk6J5iudhaUgE7AOQeCa/NHr0rsfh94A8WfFH4x6D4C8D6RJr3irWbgwadYRyIjTOEZyAzkKPlVjyR0pgcj5rkEZ612dj8OvHN/4dg1e08Ha5e6ZPH5kV3b6TNJEyk4yGC4I4619dTf8E1v2z1x/xZO/bI426nZn/wBrV+/PwV/aA+BX7OP7Ffwv+D3xl+Jfh7wH8R/CfhWysfEPh+/uN1xZXAhDlGCBgeGByCQc0Afid+xR+14P2HNC8cjxf8LNb16TxjPbNAXlNh5KWqyDK+ZGfMyZucYxtHrX3Pd/8Ft/CLafL/Z/wL1ie8C/ukufEESRk+5WIkD6CvlT/gq3+0J8HPjx45+Dz/CPxnZeMoNFstQTUpbK3ljSBpZISi5dFzkIx4z0r8jFOGpAfvvH/wAFvZlmKv8As+QhM9vFp/8Akev2T/Z3+L3/AAvr9jTwD8Wv7E/4Rs+JNON2dNFz5/2bErx7d+1d33M5wOtfw6c7ua/se/4J0jH/AARm+BHP/MCk/wDSuemB9tdOPSmgDIzS5JNHvjPNACYGaXvyMUdhxR+NAB656UdGpOduKUYwD1NAB3POKTnPFGfbvSkfL1oAD06dKOcYxR24pM9ODmgBegJpecDmm5yOlL/Fx0oATnd04pcfLxSHrxzml/hzjjPSgAxkevrQOvpQDQevrQB8Y/t5HH7AmoZ5zrljj/vtq/EhfuV+2n7en/JgV8f+o9Yf+htX4lLzH1rCe5/oP4L/APJHy/6/T/8ASYH6b/8ABOL/AJGT4r/9eun/APoU1fqjnkA81+WH/BOLH9v/ABYPf7Pp/wD6FPX6nkcnHFVT+A/mHxY/5LvF+lP/ANNwGgfnX4g/t5H/AI2A3I/6l2y/k9ft8OufavxB/byH/Gf9yf8AqXbH+T1Utj3/AAX04wl/16n+cT45H3Dz2r+iL9no5/Ye+FLf9Szaf+ixX876/wCrNf0O/s75/wCGG/hSB/0LNr/6AKiB+weOf/Ijwn/X1/8ApLPZT06Ug4OKU9aVu3fNbH8LiHIHSjqRQDxkUv3vegBvJ4JzS4OP6UcHvwOtHHWgAORzn8BSEfhS9xn0owTzjJoAMfKe/pSZyec0pzQcccUAKfyox3pOjYoGcUAHQe9HUn2oGc0n6GgBw6Z60negg8GlH3hmgD+Zn/gtOMft/fDUjv4EX/0smrw7/glVq+j6D/wVy8P6jrurWWjWP/CN6oguL+6S3i3GEbV3uQMnnHNe5f8ABadw/wC378NIx95fAq5/G8mr8cWLxrs7HsRSA/uql+LXwwWQBviN4WQ+h8R2n/xyu6s7HT4rcyWcEEcczeazQRqBIW53ZHXPXNfwOpEWjLBc8V/eL4HWRfgz4RRuCNEtAfr5CUAfk7/wWa0DR7r9gjwX4imtLY6zp/ihLe0uWRfOWOVCXRT12koCR04r+ZdM7tw7V+8X/BbSfVZvib8A9JjnlOlHStSn+zhz5bTCaFdxHQkLxn3NfhNNaT2yEyKV98UAV8sXJPoa/uX+AOV/YZ+DSvw3/CEaV1/6846/hnVsHB5B4NfuN8C/+CwuoeFfCnhHwN8R/hbYv4d0fSLbTYNS0K8k+0bYY1iV3jkypyq5OD16CgD9f/2ov2xPhF+yloPh64+IlxqF9qutyONN0bR7cTXcsaYEkxDMqqikgZJ5JwM18aP/AMFmv2bEhyng3x27en2C3H/tavmv/goZ8K/i3+1/afBr45fA74f6j438C/8ACNy2nl6c6S3cUjTmQs0WQ23GBkZ5HNfj14++AHxu+GegnVviB8K/FPhHS1YKbzU9GligUk4AMhG0EngZNMD+hPw7/wAFjfgV4j+MPh3w1H8P/F+mWeqahDZvqt6bYRWvmOEDuiuWKgsM45xX7AB1aMMDkHkGv5R/+CY/7K+iftDftWX/AIm8XTXC+FfArW9+9rb8C9uS5aKNn7KGQMR3HFf1aon7rBPWgD8kf+CpH7U3xY/Z30b4SW/wm8YweGtS1ya+bUYjaxTySRRCIIwVwcAMzDI71+Dnxe/bK/aL+OXwybwZ8S/iLceIfDLXcd21gbOGGMyx52N8ig8ZPev0l/4LaqR+0J8D1AyB4Yvug/6e0r8PQhMJJGMUgJbZt95CGbGHXk+mRX9w3hf4r/C+1+F3h2OT4jeFo3XS7dW3+I7QHIiXOQZK/huBwcirG1pIchQPoKYH96vh/wARaD4n0VtR8Pa1Ya/YiQxm4069juYgw6rujJGRkce9fmN/wVq+F3j34ofsJeDLD4feE9U8Y6vp/jGK5ms9Is3uJkiNtMpcqoJwCV596zP+COMEsf8AwSy1iQjaknje9Kj1xFAP6V+sjDzV29D9aAPw4/Y8/ap/a9+GPgjRfh58fv2ePiH418I2Spb6f4qh0aRNQ0+ADAW483CzxIP4yysqjktiv0Ch/b3/AGSWl8q9+OHh/Srofft7uZg6845Khl/ImvpzxoqxfBfxaz5O3Rrs5z6QvX8IVwS2pyGM4+fP60Af28+Hf2jfg34u8IRa/wCEfGI8T6HK7JFqGlaXd3MDspwwDpEQSDwR2NSaj+0D8L9HhjuNV1u+soHfYsknh6/wW9OIK+SP+CUZb/hyx4DyxH/E71fof+n6Sv0jB/dDBJ/GgD5r1r9rr9nrQNIfUNc+I0OiWKY33V/pN7bxJngZd4Qo/E1w8n/BQD9jxXAb9oDwwT/syyn/ANkrxD/grZr39k/8Eg9bsC7q+seIbCzQKeDiQynPthK/lLWVvtAGSDmkB/cDo/7Rfwi13w7Z6to3iefVNLuolltbu10K+kinRhkOjCHDKR0I4rlPE/7YP7NvgzW4dO8ZfFfTPCN9NF5sNvrNvcWckqZI3KskYJGQRkdxWh+yTG4/4JjfAIFyMeA9M4z/ANO61+F3/BahmX9u/wCFxDE48Cnqc/8AL7NTA/Zs/t7/ALHUcm0/tB+FSfa5kP8A7JUP/DfH7IEl+kMXx+8MSyOwVFWaUlieAB8nWv40leVm4Y4710PhYSN8TNAXPDajbj/yKtAH9va/Gv4eeQHGqX+0jP8AyL99/wDGa8v8Sfto/sw+EPFsuieK/jFovhnWIlVpbDVEntp0VhlSUeMEAjkcc17N458feG/hf8FdZ8d+NdXTRvDOkWhnvLqZsBQOAo9WJwAO5Ir+Pb9s34+2f7SH7fHi74p6Vph0fSbyK2s9Pt3fe/k28YjV3OB8zYJI7ZxQB/TB4t/4KQfsb+FvDr6gfjPp2vuvC2miWk93O59AoQAfUkCvx/8A2v8A/gq74s+LngjVPh58DdKvvh14MvkaDUdcvJlGrX8LDDRoEJW2RhwcMzkHGV5Ffjqd7Rbskim9Y+ecdKAJDNkAFa/sl/4J+MF/4I4/AAKOvhgZ+vny1/GvGFZ8N36V/ZV/wT4C/wDDnD4A4/6Fkf8ApRLQM+Mf+Cv3wv8AiT8UPhR8FbX4d+B9a8azWOsX8l8mjafJctbq0MQUuEBwCQQM+lfmt+xN+zH+0D4U/wCCrHwM8TeKPg34u8P+HrDxIs97qN/oc0UFugif5ndlwozgZPqK/q9lRduSdp+uKjjeFYmdnC7Rklm4A7mgQ6P5Y1DDAA7186fFT4k/s4eKvB3jL4T/ABD+J/hG2tr23l0zXdKuvEtvBPECMPGwLhkYeh5Fa837S3wNb4lWvg5fiNpcviC7nFtb28blg8pOAm4DGSeK/kV/a9votS/4KmfH++g/e28vjrUirbeuJ2H9KQG3+1z8Ifhr8Gf2hbbw58MfH2m+P9EurZ7z7VpV+l1FbBpWEcJdSfmCAZrzb9n7x4Phl+2J4A+IJaFW8PaquoRm4z5ZeNWKhsc4JwOK8ccMZD8pH4U7ayxngigD9Vdf/wCCv/7VOo6fd22lw+ENDMhIiubbRGaWIeq75CM/UGvy98Qa7qvijxxrHiTXLtr/AFnVL2W8vrlwAZZpXLuxA4GWYniskIx6Ka/Rz9mf/gmp8aP2kPgTZ/EnSvEPhzwj4RvxJ/Zs+qTySy3TRyGNx5UakoAVPJ60wPjTwH8FPi38TNIuNS+H/wAN/EXjPT7eXyZ7nR9JluY43wDtLKCAcEHFfe/7B37M3x88Jf8ABWn4M+JPFvwg8WeG/Dun6vNPeajqGizQwQKLScAu5GFyWA57kV/Qx+yf+z/D+zX+w14T+FcuoWeq6tYGafU9SsYTCl5PLIXZ8H5jgFVGecKK6T9on4w2/wAAv2LPHfxck0c+Iv8AhHbFLhdOW68k3DPNHEF34O3mQHOD0oA9sQHyiH6hP6V/Jt/wVamsbj/gsD4zksJIXkj06yivPJIyJFt04bH8WD3r69P/AAWs8XX2qx2ekfAnSopJ5lijN14glflm2jIWMetfW/7RH/BOP4SfHrSPFvxqv9T8QeHPihrujLqlwtpeI9gt0LZTt8tk3bflA+9nvQB/LK0hYYPStfw74d13xb4107w34Y0i717Xr+XyrLT7C3aae4fBO1EUEscA8D0rOuLWW01G4tplxLDI0bj0Kkg/qK+xv+Ce8DTf8Fl/gDtBAHiIsfwt5TQBwNt+yL+07dR4i+Anjl8dD/wjlwP5rX9V37CvhPxH4H/4JSfBbwv4s0a88PeILHRHS+06/gMU9u5uJW2uh5BwwOD619YBUESEEEFR/FVlM+X2x2pANwe3NO7ijPHTFJjBpgL3ORSds4pQOcnpRQAowenFJ7UdQfWkyPoaADvg0vOMZxijvSEZ+ooAXJxnOKM45zSD2NL6CgA6g5o4zwMe9Icgj9aUnOP0oAX3PWk7EUdvQ0dOvNACAcdaXvS5/A0mM/jQB8X/ALefP7AV/n/oPWH/AKG1fiWg+TJHav20/bzyP2BL4f8AUesP/Q2r8TE+6M9awnuf6DeC/wDyR8v+v0//AEmB+m3/AATjx/b3xX/69tP/APQp6/U3n1r8sv8AgnH/AMjH8V+f+XbT/wD0Kav1OPJq4fCfzF4sf8l3i/Sn/wCm4CA4c5r8Q/28sH9v64P/AFLtl/7PX7eYy9fiF+3jkft/3H/YvWWPyenLY97wX/5LCX/Xqf5xPjocqR2xX9Dn7O4P/DDHwp/7Fq1/9AFfzxj7p+lf0Pfs8H/jBv4Vf9i1a/8AoAqIH7B45f8AIiwn/X1/+kM9kHpRxkHqaTHTnmlbGa2P4YDOMkc0EY7008CnA0AJz+FLg7s9DRnB9qQcueeKADHPFJz2/Gl5waU4zx070AHv3x0pCOOOaXqaTGPoO9AC5xig52nPX0o7c0nQnigBT16UDuSPpR29TR6elACcZAJp3XgdKb17U4UAfP3xT/Zg+A/xq8c2PiH4p/DLR/G2tWdoLS2u9RWQvHCGLhBtYDG5mP415m3/AAT7/Y5Mob/hQPhgt6BZ8fl5lcp+1Z+378OP2UfjToHgnxj4P8R+IdQ1XRxqcM2jfZ/LSPzXi2t5sindlCeBjBr5c/4fR/ApZf8AkmHjoD1/0Hj/AMj0Afa6fsCfseRBR/wz94UxkZ/cSk/q9fkv42/4K8/GDwB8avGPgXTPhx4RfSvD2t3elWDMlwHMNtM0Me795jO1B0r6Sf8A4LUfA0MNvwu8cyDr/wAuIz/5Gr+dX4ieJIPGPx+8a+LbK2mtbXWtfvdRggnIMkaT3DyqrY4yAwBxxmgD+l39kvxl4W/4KL/B7xP47/aF+E3hXWtV8Ia7/ZehpDby7beCWCOaTq5JLNjP0FR/t6/stfs7eA/+CTnxZ8WeEfhF4d0HxHpljbvYajaWrLPbO13ChZTu/usw/GvzS/YE/b28DfsjfAjxt4S8ZeBPEXiK517XI9TtrjSpLdESMQLFgiVlJOUJyOK/RfT/ANp7wF/wUu+EHxN/Zk8FaN4h+Geq6noC3z67rcFvdQQpDdwMVEcUu5ieB1A/lQB/MUB+9PsaUMBOCOlfvSn/AARD1Plm/aIsyxPOPCD/APyTQ3/BEHU92R+0PaY758IP/wDJFAH2L/wSR8Q614g/4JNQW+s3sl/DpXiy+stOMvJhgCxOIx7BnYj61+jPjLwH4P8AiF8Nr7wl448OWHirw1ebTdabqcAmglKMGXcp44IBHuK/Jq+8XR/8ElP+Cenh/wAFXsTfGnVfEniq8utOuII/7Mhh/dRbxIC7scbeCvXPOK8g0T/gtvafb0XxH8CJhbEfO2m+IQXHHYSJj9aAP2k+Gvwa+Ffwh07Urb4Y+AdF8DQX7q96mj2QgE7LkKXx1xk4r0wD56+DP2Qf29PBX7W3i7xPoOheCtW8Gaho1slwRqd7BMtyrHBCeXzkdTkV95Fsn5efpQB8+/Gv9lr4G/tA69omq/FjwJB4t1DSbZ7awllvbiAwxuwdlHlSKCCwB5zX5hft9fsUfs0/B3/gl3488efD34ZW3hvxZYXdglpfpqV1K8Yku0jcbZJWU5UkcivtP9rb9u7wV+yL498JaD4r8E674sutf02a+gfSZ4I0hWOURlW81gcknPFfm74n/bOvf+CjlxL+yT4c8Cx/DNvGF2s1h4i1HUTdi1WzzdkSxIo3bliK/KeCR2oA/CGKFXmRc5ywH61/Yf4T/YP/AGRJvhn4eup/gH4Vmnm0y3klklt5WZ2aJSxPz9SSTX5c2v8AwRL8cRzRtL8etB3hgdq+Hbgjr/10FfTF/wD8FePgr4B1m58D3nw58aX95oEh0ueeAWQjle3Pksyhps4JQkZ5waQ2evftQ/Gvwh/wTw/Z28E6d8Jvhtpel+H9b1e5LaXYRFIlk2KWk5bqeM89q5v9hj9vTxN+1f8AtK+MPCWpeGbfQdN0nw+uoQvGvzySGdYyDyeMGvye/wCCgv7dXgz9rTwn8P8ARvBnhHXPDcOg3U9xdSay8H74yKqqFETN0wc5r33/AIIn2FvJ+0z8YtYLhZ4fDdvbqns1wCT/AOO0xH9A/jty3wQ8YqR10K85/wC2D1/CBcErfSY65r+8Tx2UPwS8YDPJ0O7/APRD1/Bzcj/TZPrQB+hX7PH/AAUk+M/7OP7MWlfCnwh4e8M6n4fsLu5uYJtStJXn3TymVwSrgY3MccdK/cH/AIJ2ftgfET9rTwf8TNQ8e6LoukHw7d2cNn/ZEToJPOSRm37mPTYMY9a/kuHH1r9Qf+CfH7cngX9kbwb8SNL8YeD9e8TP4ivbS4tpNGe3AhEMbqwcSuvJ3DGM0Af02fFz4UeBvjd8CNc+HPxC0SPW/DWqRbJY24khccrLE/VJFPIYcivwA+KX/BIrxzbf8FAvD/h34YNcSfBLV2WW58QX1wkkuiqoPmpIOGcnHyYHJbB6Zr6ztv8AgtJ8CpdVt4rr4ZeOLO3aQLJOfsLiME8sVE2TjrxX6ZfBD45eAv2gvgzD49+Hl7LfaKbhrdzPGEkjkUAkEAnsQaAOs+HHgm2+G/7P3gvwBp9y97ZeHdEttNhuJRh5VhjCbj7nGa/nm/4LPWN5f/t7fCq3srSe9uW8DnEVvEZHP+my9gCa/pU45rhtX8NeE9U8eW+u6pomm3Wt2tv9nt7y6tY3mSMtu2qzDIGecUgPwO/4JifsR/Dz4nfDn4heNvj18MrjV5bbUILLQrDXYp7aAxtHvkmCAqXOcKCeBzX6o3P7BP7IOmaZPf2nwG8N293bI00MqCfcjoCysD5nUEA19hWlzapttoBGnoqAAfpSa4AfB2pDv9kl/wDRbUwP4wvix+1n+0T8U9D1Xwf49+Leu+I/C5vG36ZcSosDbHOzcqqM4wMZr5cdmeUkncxrR1okeLtV/wCvyX/0M1+g/wCzD/wTg+JX7T/7MUPxT8L+PfDPh3TJNVubBbPVY7ppt0GzcxMaMuDvGOc8GkB2n/BKn4LfC/40/tb/ABD0D4qeDNO8baTZeExdWlpqQcpDKbqJC42sOdrEfjX7b+Mf2Cf2QrD4P+Lbuy+A3hq2vLfRbuWCZEm3RusLlWGZOoIBr85fhn8L9U/4JN+JNQ+M/wAXNTtPibpfi2AeHLPTfCAaOeCTP2rzna5CLsxCVwOcsK9O8R/8FlvgzrPw68QaTb/CXxrHNf6bPbI8lzY7FMkbICcSZwM0Afzn+UFuyo4Ar+xr/gnwHX/gjh8AQT/zLh/9KJa/jieYtcM6jGa/si/4J8DzP+CN/wAASTjHhr/24loGfM//AAVQ/aM+L37P3wv+EV78JfF8vhG71nVr2HUZIrSGczJHFGyD96jYwWPTHWvxUvv+Cjn7ZN7pdzZz/GrURDPG0cnl6ZZISrDBAIhyOD2r94v+Civ7IXxG/ax8J/CzSvAGq6JpJ8P6heT38mtXEkalZo41TZsRiTlDkV+Pvxj/AOCV/wAZvgx+yx41+KniPxz4PvtH8Nad9turSwkumnlXeqbU3RBc5YdTQI+CrD4u/EG08R2urWvii8tdVt5hNBdRlRJG4OQwOOCDX9KP7O37Ef7NHxq/YY+FPxZ+JPwytvE3xA8WeG7fVvEWsT6jdRyX95Mu+WZlSUKGZiScADJr+WKMFbtQeoav7Tf2Ief+CRv7O5Ix/wAUNY/+i6YHnsf/AATc/YwVR/xZDS2P+3qV6f8A2tTj/wAE3f2MSf8Akhukj6aje/8Ax6vufsT6UDr/ACoA+HY/+CcX7GUBBHwK0Zzn+O+vD/7Wr678H+DfDHw++F+ieDfBmiWvh7wxpNsLfTtOs0KxW8Y/hXPPcnJJJJrpSSzYI/Gue8SeLvDPg3w1faz4q16w8P6TZ27T3F1qF2kKIijJY7j6elAH4/f8FUP2qPjj+z18VPhHpvwl8av4Ts9Z0i9n1FEsIJzM8c0aocyo2MBj0r8bPiR+3b+1D8WPgfrfw98efEqTXPCmroiahZtpNpEZVSRZFG9Iww+ZFPB7V9R/8FX/ANoL4V/HP9of4Wf8Kr8UQeL9O0LQrqO+v7RT5HmTTqyopOCSAnPHcV+ThOcUgLljeTWepwXUEnlXMMqywyYztdTkH8CBX9SX7B37fNt+0lqOjfBXX/Bd/B4u0rwiJNU117mOS2vzAqRO5RVBQyFs4xjqK/lkgglub2K3hQvNI4RFHUknAFf1DfsZfs4eDv2DP2Vdf+Onxr8a2Vlq2taRbNqkogYxaXE3zrbocb3clgGAHJHHSgD2H4s/8E7f2K/EOly694k8EWvgCK282e71DRtYfTI23HczzFiVODkjPTJr8wPE/iD/AIJ6/sreK/FPiT4AeKNa8VfHzw7p0k/g3UrmeTUdIhv2UoPmG1JMKz5DArWB/wAFOP2z/hv8f/Dvw08PfBHxpqGraPYPeS+IALOeyR2byhCpDhd4wJD3A/Gvx0J5zkn+lAH6bf8AD2r9sUx4XxD4WwOBjwnAP61/RN+x/wDE/wAVfGT/AIJyfCr4k+NZre48T67pTT6hJaWwgidxPJHlUXheEHAr+KNGKtxX9jn/AATrIP8AwRm+BGOD/YL/APpXNTA+2cALkGkHAP6Uo6YJwKQ8npg+tAC85GaP0NJ0NFAC449R60g4PvQM7TSjr7DqaAEBwR7mlGTnjml47Uh6nFABtwelJnJyfwpe/oMUZ+YjFACng8jp0oP3vUYoP3hSfTnNAARz0pOeKD/Klz3x+dAAP8ik5wR2oHX0pT19R70AfFn7evH7Al7n/oPWH/obV+JqH5RX7Yft8f8AJgd3/wBh+w/9DavxMjOVArCe5/oR4L/8ke/+vs//AEmB+nX/AATj/wCRj+K+f+fbT/8A0Kev1PJJHSvyu/4JxA/8JJ8WD/07af8A+hT1+qPXnirh8J/MHix/yXeL9Kf/AKbgIOT61+IP7eR/4z/uc/8AQvWX8nr9vwMmvxA/bz4/b+uffw7ZfyeqlsfQeC3/ACWEv+vU/wA4nxyCdv4V/RB+zxj/AIYa+FP/AGLVr/6AK/nfH3Tmv6IP2eRj9hr4U9v+Katf/QBWcNz9f8c/+RHhP+vr/wDSWeydBxSdAOaXHy/ypOc/0rY/hcB1xjilPA60mTnBoxx1oAXnZQB7cYo7c9qO/PSgBO5x1oxzxxmlA/Ojvj8qADoPcUdaO+RQc8CgBQRk8+1J796OCTR/EKAD6Ue3egil5AzQAdOP0pOenvQOTjsKM8jHJoA/mb/4LTEr+3/8NT/1Ii4/8DJ6/JTwr4N8WePPFkWg+DPDep+LNeljaSPTtIsZLq4dVGWYRxgsQByTjiv1p/4LTnP7f/w0Hp4EX/0snryD/gkpn/h8d4d5II8M6rgg/wDTCgZ8ij9lz9pAn/kgnxC/8I+8/wDjdfsx+xx/wSt+Hnib9mnw749/aO0LxLF4w1CSSX/hF5L5rCO2g3Yj85FUSh2HJXeMelfvNtwM7mIPvTQvz7j19aBH81P/AAUe/Ylv/DH7RHw5i/Zu+B3iC98Lt4V8vUh4d066v4o547h1UO3zlW8srxnnrXR/8Ep/hR8UvhL+3z4r8RfE/wCHniL4e+HJfB89sNU8R6TLYWpla4hKR+bKFXccHAzk4r+jUspHDEHsM1+O/wDwUr/ab+B3iH/gnJ8TPhR4X+KGia78Qm1aygfQ7ORpZ1aG8R5Qfl2jbsOee1ID9WX8d+CEkwfGGhoe4Or24P8A6HXWiSOWKNo2WSNgGVlOQQehBr+CK1+0PrUHmRK4MgzmMHjNf3deDERfg94TAIAXR7UD/vytMD48/be/Yw/4bC8IeAtLPxBbwJ/wjd3c3G8aV9sFz5youCN6bcbOvPWvzD8Zf8EXdV8O/CXxPr+jfGeTxRq2nabNdWOkQeFSsl9Ii7lhBEzEFsYGFPJFf0RySxquCwyaZFJGcgOMntmgD+I3RtU+K37Kv7V2h6jcaVrXgnxfo11DeyaTqkU1k1zFuDBZEOC0bhcdwRmv6rvhH+278APHn7Nvgvxl4j+LHgjwb4g1fR4LrU9CvvE9vHNp07KDJCwZgflbI5GcV698UP2evgt8YNTgv/iV8NdB8YX8EXlRXmoWKvOqZztEn3se2a/jR+Oeg2Hh39sj4t6BotkllpGm+MdStbG2hXCQwx3Uioij0VQAPpQB+lP/AAV8+KPw7+J37Q/wjvPh3440PxvZ2Phm6iu5tC1OO7SCRroMFZkJAJAzg18//wDBLt/+N1Xwk3cnZqWP/BfNX5+fNG2HXbn1FfoJ/wAEv1H/AA+q+ERHTy9SJ/8ABfPSH0P67HXLBgcc9a/hT+MEsUv7WHxJnt5FmgfxRqDRuhyGBuZMEGv7qhIPJ6dq/g/8eRvJ8a/GDBGOdcvCDjj/AF70xHHgNJJwMnviv1y/4JF/EnwP8M/2tvifP8QPG2i+CNHvvCSLDca5qUdnFNMt0hCq0hAZtpY4Haut/wCCYH7H3wm+O/wk+IPjT4seE7fxXbWGsx6dZwXN3PF5X7oSMVETrkncOueBTv8Agqf+z58FPgR8LvhRbfCbwBpvg6XUtSuzfS2pkeWdUiXaGeRmOASTjPel1GftN42/ap/Zsl+DHi6C3+PPgG4uZNFu0iij8U2rO7GBwFUB+SSQMV/F3OyvdMw6HmmHJQYAp4glIJ8tvypiIvSuv8IeAfGvxB1+TSfAnhHWfGWqxQGeaz0TTZbyZIwQC5SNSQuWAz0yRXJlGVDuBHsa/Xz/AIIx8f8ABRrxs24qB4EuBwcf8vVvQB8AW37Kn7S15ewwQ/AP4gNLI4RN3hO7UEk4HJQAfU1/SL/wS3+EvxD+C37C3iTwp8TvBeqeCvEk/ieW+FvqSqPNieKNUK7WI42HIr9LU2KmPMyfrSBVDs3T0oA8b8QftG/AXwj4zv8Aw54p+M3grw/r1jL5V5p2oeJLaG4t367XRnBU8jgivwN/4KmftEjVf2x/AN18FfjBHqWhR+ENt7N4S8QiSBZzdSna5hbG/btPPOCK+NP+Cg6M/wDwWQ+PzIm4f8JLgkDv5EVfGpDrEVZSvsRQNH6o/wDBNX9o7XtG/wCClNu3xY+Mt1p/gi48O34uW8VeI2Wx84Kpi5mfaHznGOetf0Fap+1N+zdNoV7Bb/HrwDcXElu6RxR+KrVmdihAAG/kkkACv4oAxTOOtdF4S2v8TvD/AJgBH9p2+eP+mq0CPZ9R/Zi/aPuPEeoSx/AT4gPHJdSOrDwjeYILEg58v3r98v8AgnB478EfAX/gnDB8Pvjd4t0n4Q+OYvEt/eS+H/GOoJpV+sEvleVL5M5V9jBWw2MHBxX63wrixQoTn61/K7/wV3kK/wDBX/UyeT/wiGlf+gy0bAfd3/BULX9F/aL/AGWfh54Y+AWsWfxr17TfE73upaZ4HuF1e5tLf7M8Ymkjt9zKm9gu4jGSB3r8Pp/2Yv2jrbT5Jp/gR8QIYI0LSSP4SvAqgDJJPl8AV+kX/BFqQn9vL4nNyp/4QfGV6n/TIf8ACv6PPE8XmfDHxFlj8+l3A69MxNSA/gt8tlchwVIOCCMGv66v2Bfil8NtH/4JD/AzTNY+IHhnStSt/D5juLS81+2hmiYXEvDIzgqcEcEV/JBqPy6zdrnP71v5mqgcqgGEP1UGgZ/dpD8Uvhff3G20+Ivha6YDJEPiG1c4/CSvH/2kLLwh8a/2F/il8KdE8V6VqmueIvDtxbabY6frNu1xcXCr5sSIu47iXjUYx0zX8WEdzJESyN5eRg7Plz+VfQn7KfxY0D4M/wDBRH4VfFLxdHdS+HfD2rtc34sYBLOY2hkjOxSRk/OOM0xHXD9hn9rnzW3fs9+MyVP3v7L/APsq/rR/Zv8ACl34D/YI+D3g2/sZdM1DR/CFha3VpccSQSrAvmIw9Q2QfpXwaP8AgsN+ygtuALLxy7AdF8Px/wDx6v0h+G3j7Qvib8DfCXxD8PGZNA8SaVDqWni7jEcoilXcodQThsHkZNAHfYzkH8aw9f8AEWheFPCN/wCIfE+tWXh7QbGPzbzUNRuVgt7dMgbnkYgKMkDJPetnzFbhGDH2r4z/AOChbbf+CNXx9z1PhsD/AMmYaAPT5P2rP2aowVb4+/D0H/sbbQ/+z1/Jd+158V/EXxM/b5+K95deOrzxn4Yh8VX8WgsdTa5s0tBcMIvIAJQR7QuNvBGK+YJEmaYnyj14G2kWGVDkxt+VIDt/Bnwr+JnxGtr+fwD8PvEnjaGydUvJNC0We9W3ZgSocxqdpIBwD1wa7hP2Y/2jS4A+A3xCPt/wh97/APG6/bT/AIIkRt/won4+sQUY6/pgPb/l3m/xr9ykTaOWP4GmB/JB+x3+yh8SL7/go18NY/iv8CPGUXgZdQMl++q+HLu2tEKoTGZXZAAobB5OOlfvp/wUF+DviP4vf8Et/GPhbwhaXGoapp4i1Gz0yzgMs121vkrEiryTg8AA5xX3W6jy+pIPqaFZFi2lsY9DSA/iCP7Mf7SAYofgP8Q+P+pPvf8A43Sf8Mv/ALR+3P8AwoX4hY/7E+9/+N1/b5t8zlXJ/GlAI+VmI980wP4g1/Ze/aQ+9/woX4hY/wCxPvf/AI3X9YX7BfhzXvCv/BJb4KeH/E+i3vh7XbPQ3S70/UbV7e4t2NzK2143AZTgg4I719d7kzjeenXdQBtOc5BoAdg/407nIzzSDp9aOpyaAAjHB5FIPQGgkgHBpcdeaADnPHFHGenWjtQT8uT1oAMj06Un0pcHPpnpQemaAE749qAMU7IDcUh5OR1oAAM8Ue3Sj1o43epoAO4FHrQeBzzmk9+9ACkc4yKOe/TtQBjPrSYJAzQB8Wft7g/8MBXmP+g/Yf8AobV+JadAMdq/bX9vY4/YDvffX7H/ANDavxLTpzWE9z/QfwY/5I5/9fZ/+kwP06/4Jx8a/wDFf1+zaf8A+hT1+po68gV+WH/BOI/8VF8Vx/07af8A+hT1+qHQ81dP4T+YPFf/AJLvF+lP/wBNwEyc/jX4gft6H/jP+4/7F6y/k9fuAOQAa/ED9vQj/hv6cd/+Edsv/Z6ctj6DwX/5LCX/AF6n+cT41XhDX9En7PH/ACY38Kf+xZtf/RYr+dv+Bu1f0Sfs8f8AJjPwp/7Fi1/9FiogfsHjn/yI8J/19f8A6Sz2THHWk69eKOc49KCe+PpWx/C4cHPPFLjnPajj8+1HbkUAJ3yKM80uPek4BoAUZ3deaOx470gAHel4oAXIxmk6n1pD27UvYUAKT70lHUelAGOtABjnmjnGOoo75o57UAHfmgHk5pQcqaTOTkCgD+Zn/gtNz/wUC+Gv/YiL/wClk9eQf8Elm/43F+HAf+hZ1X/0QK9f/wCC0jY/4KB/DfPT/hA0/wDSyevIP+CS6lv+Cx3h0jp/wjOqn/yBQB/WDExKYY1LtH4VAoPAIwa/Efxb/wAFm/D/AIW+JXiPw2/wL1K6l0rVLixab/hKYlEhhlaMtjyDjO3OPegCv/wVk/ac+NvwW+KPw88E/C/x7d+DtB8R+GbqXWI7G3h86ZhceWCszIZIztyPkYV+VX7AHg3wp8Vf+CtHw78KfEPw/aeMfDepi/e/0/U0MkVwy2c0is4zkkOA3XqKt/tx/tdWv7YHxa8D+J7DwRN4JTw/o8tg0E+prdmcvMZNwIRNuM4xg10//BLWIf8AD6f4XGQEYtNTYf8AgBNQB/RjB+wh+yBG8Uyfs+eDlkUggnTmPP0LVxH/AAUB+KfxZ+B3/BPdfFfwNkl03xDbazaWZkttIS+EFqwYMfKZHAA2qM44r7tAJUemBSuiNHtcBl9D3oA/j+8Qf8FFv24LzUYF1P4zato7op2paaLaWW4E9SFgXd9TXtX7JH7en7RniD/gpD8JNB+KHx31G7+H9/riwa1FqzW0ds8bRuAHfyxtBfb3HOK/Wf8AbS/4J52H7Wnxv8KeMbf4gjwDNpOkPp9xDFoq3X2kGUyK2fMTGMkd+tfAPxT/AOCPn/Csf2c/FvxD0X41z63q3h3S5dTjsLjw4sEdx5K79gcTMVJxwcUAf0URSCeJCCGUqCCDkN718reIf2HP2TfE3i/VNe1z4E+GdR1rUruS7vrt4ZFknmkYu7sQ4yWYkn61+O/wn/4LLeK/Cfwd0jw346+E9v4x1ixj8kapaa39jMsY4QMhibkDAznmv2j+A/7U3ws+O3wa8MeI9G8SaVYeINS0+Oe78Ptqkb3NnKw+aIg4LYPGcc+lID8Cf+Cr3wF+E3wP+Ofwn0/4T+B9P8EWOqeH7ue/gsC+2eVLlVVjvY8hTjivFv8Agl6T/wAPqfhEAeq6kP8Aynz19o/8FtLWaT4s/AnV1Qi3k0XUrYE/3lnhfH5NX5V/sy/G65/Zv/bJ8J/F+38PReKJ9EFyE0ye7Nus3nW7w8yBWIxv3dD0pgf27KgWMA9hXyDffsG/shanr13qV58AvC9xd3EzTTyGKUb3YlmYgPjJJJr8q5P+C3niJkxH+z9pJJ67vFsv/wAj00f8Fu/EqRY/4Z+0hX/7GuUj/wBJ6AKf/BQ/xj4i/Yt+MHw68B/ssapL8EPCWuaHNqer6b4ZAijvLoTmITPuDEsEVV69BX5/eAvEXxd/bX/a28BfCr4s/EzX/FcN/cyR2F1eSrM+nuy5MiKQBjjBHcfhX0d8W/8AhpT/AIKjeMdC+I3w/wDgdBouieFbKTRZLmHXVa2llaTzmG+YIdwDrkAEe9dF8Jf2Zfib+wJqsH7Wfx00W3udN8NXSWeneF9I1FHur25ucxo7TYKRog3E8EngcdaQz7E8C/8ABFr4UaV4osNQ8Z/FPxH4ptLedJJdNtrGCziuQrAmN2+dtrYwcYOCeRX3Sn7Af7G/lFR+z54VyAesEpP/AKMr4Q0//gtR8N7hzHd/B7xBp7eU5V21mCRN4UlQcIDgkAZA4zmvNbj/AILdSecRH+z7Fj1fxe2f0tqBH56/8FIfhr4G+Ev/AAVQ8V+Cvhz4Zs/CPhW20fTZoNNsAwiR5LVHkYBiTksSetfOXwZ+O3xS/Z++IF94s+E3ip/Cev3lg1jcXKWcM++FnVymJUYD5kU5AzxXZ/tYftAt+09+2Xrfxck8NL4Re/sLS1/s1L77UE+zwrFu8zYuc4zjHFfNXJ460Afrj+y7/wAFCP2tfiD/AMFC/g34J8X/ABYm1bwxrfiuzstTs20WxjE8MkmGTckIZcjuCDX9QQy9qjdWIzX8GnhDxPr3gP4l6D4z8NXj6b4h0a+ivtOukA3QzRsGRhng4IHWv2b8Lf8ABbD4i2HhLT7HxL8GdB1/U4YFS41CHXZrY3LAYLmPymCk9cA4pgfsd4w/Yx/Za+IfxR1nxn41+DGg+IPFWrXH2jUtRuRN5lzJgDc21wM4A6DtX88//BVH4P8Awy+DH7cngzw38LPBun+CdDuvBcV5cWmnKypLMbqdDIdzE52oo/CvbPCv7aH7eP7Xf7V2s6B8BL638GWLwfaI9Lijie302JVAy9zJHkljk5I69BXxb+278P8A9oH4e/tK6Jb/ALR/i+Pxp431PQlvLW8i1FrsQ23nSIIslVCgOrnaoxz70gPiwHgip7Wae2v4bi2cxTxurxOOqsCCCPxFQYJPAzT0baeR+dAH9wfhv4xfDjRvg94V/wCEt+Kfhe11dtFtTdy3uv2sbyTGFN7Fd/BLZPSv5Vf+CiPxHg+J/wDwVo+J+u6ZrVv4g0C2kttP0i8tCrQtbwwKBsZeGG8yHd3zXxMZWJycH6qK/dD/AIJ5/sI/Af8AaN/4J9T+O/iPp2qXHiJ/Et5ZJPY6kYFSGJYtoC4Izl25pgcd/wAEVIQP22/itMekfgqPJ9M3sX+Ffv38S/iP4F8MeBvEFh4h8caD4cvpdJuRBb6lq8FvK5MTY2q7Anmvx1+PXw58Of8ABLLwJN8SvgU174i1D4gSf8I5dWXiS53R2EUam5E0TRgMXygXDcYNfh/8W/i94s+NPxy1Px74yuBcaveqqsoYskaqMAKD0FIDza83NqczZ3EsTn1rpfCnw+8deOrqaDwX4N1vxZNDjzY9H0ua6Meem7y1OPxrlhKPOJYcV/Yh/wAE6dJ0jTv+CPHwQl0+wgs5r3Q2nu5IIgjzym4lyzsOWPQc0AfyT+NPhb8SPh3b6dJ488Ba/wCDY78uLJ9a0qW0FwUxuCb1G7G4Zx6iuFVWVGbHav7mvir8DfhX8bvClnoPxU8Faf410qzmM1pFfoSYJCMFkZSGUkYBwe1fHHjv/glf+yL4q8DappuheB5/AesXEJW11bSdSnke0fPDiKRyj+mGGOaAP5LIn2yZzya+mfDP7Zv7UXgn4e6P4R8J/G3xNofhrSbVbXTdPtrtRFbRKMKigqSAPTNfpt8bv+CQHhf4X/sz+N/iLpPxt1a//wCEd0ifUms77w5EBOsSFim5ZhgnGM4r8LWOZM9BTGf0I/8ABML9tHxb4w+JPxO0H9or41i/iGn2lzoE/ivVYYFWQSOsscbNtBJDISP9mv2d1vT/AIcfG/4JanoN8dI+IfgHWYjbXsVvdrc2l0qsCULxtg4ZR0PBFfwpCRgRjH4jNfpj+xr/AMFH/Ef7KfwUl+HFx8PrTxz4Vl1ibUPNfVXtbm28xFBji+RkA3Lu5Hc0hH7+x/8ABPv9jZUyf2fvDBP+0kx/9qVHJ/wT9/Y3LAr+z94YH0Wb/wCOV+cx/wCC3GhvwPgFflf+xsj/APkenp/wW58OggN8A9TA/wBnxXF/8j0wP2I+E3wO+EvwR0LV9O+FHgTS/A1nqkyTahFpsbKLh0BVGbcxzgEgfWvWACJK/CN/+C3PhlfufATVd3+14rhx/wCk9es/AH/grBpHx1/bC8B/Ce2+DV7oE3iXUfsa6jJ4jjnW3/du+4oIQW+4RjI60AfsK+DE30NfzH/tbft9/tZfDD/gpP8AGTwJ4L+K0mjeE9E8Ry2umWI0WxlEEQVSF3vCWPU8kk1/TawJhyP7ua/jF/bzZn/4LA/tB8f8zhOPyVKAP3K/4JZftO/Gf9onQvjK/wAX/GTeLp9Dm00aYzafb23kLMs/mf6mNN2di9c9K+7P2qfGfij4d/8ABOr4x+OvB2pf2R4o0Twxc3ml3ohSUwTIuVfa4Ktj0IIr8lv+CIEf/El/aGdv+e2jjH/Abqv1E/bglX/h0j+0HjHHgq9/9AoA/m1k/wCCnf7bQO0fGhuDyf8AhHNO/wDkev6U/wBjD4ieLviv/wAEzPhJ8QPHmrHW/FesaQ0+pXxgjh85xcSpnZGqqPlVRwB0r+KxgTO2Bn5q/sd/4J2D/jTT8BvT+wZM/wDgVNQB9r9BxRggH1o6DHWlyTjIoAT1zQcAjvSjHPv1ooAP4CPzozxxR254pMc+lADs84z0pO/H40cY6/Wjr7UAH05NB4bFHbjpR1HSgBO4oHSl7UDv3oATHTFLxkUdqT8aAF7HHNL16dqT+IAUdM9qAPi39vUf8YC3vbGvWJ/8favxLTp71+2n7ev/ACYJe/8AYfsf/Q2r8S0+7isJ7n+g/guv+MOf/X2f/pMD9OP+Ccf/ACMnxY/69dP/APQp6/VDtzX5X/8ABOIj/hIfix6/ZtP/APQp6/U/qfWrh8J/MHiv/wAl3i/Sn/6bgCnn0r8P/wBvNP8AjYBcN/1Ltl/7PX7gL1/nX4g/t6nH7fkw/wCpdsv/AGenLY+h8F/+Swl/16n+cT4zx+7PI6V/RH+zv/yYz8KPT/hGbX/0AV/O8ACh+lf0R/s8DH7DPwpH/Us2v/oAqIH6/wCOf/Ijwn/X1/8ApLPZPxpD6dqXgdsUdCcelbH8LhxkHFGSDzQMlQO/rSdT60AGDn0pTjAOOaOfX60fQYoAO/pSE+1GM0Y+b0oADyOlKPel6ZA4OaT8aADvjpRnGeM0YJ9zQOtACdie9LyAPpRyDk0hPOc96ADseMU8dqbxj2pR+QoA/GT/AIKO/sMfGz9qD9qjwX4w+GR8P/2Vpnhgadd/2tqptpPNFxJJwuxsrtcc+tcF+wT/AME8/j9+zr/wUF0v4mfEKTwyfDdvol9aONM1lricSTRhUwhjXjI5Oa/dGRoEkHmOqnH8RxTDd2m3aLiIEf8ATQUAWHwAp64PNfzFfED/AIJMftU+Jvjn4y8Q6fP4L+w6prt5e24k8QOreXLO8ibh5XB2sMiv6Z1vLUMQ1xD/AN/RUq3NoG3efDj/AK6CgD8Zv2Lv+CYGg+A/CfjQ/tTeAvCnj3Wrm/tz4f8AIv5bmO2gWNhLnGwZZivBB6V+j/gP9lD9nP4Y/Eqx8Y+APhD4e8KeKLON0ttTsLdlmiV1KuAST1UkH617211aMP8Aj6hB/wCuoqNby0Dj/SoeP+mooAuZI46UoG4elQG8tD/y8w/9/RTftlqDxcxH6SCgCzhVOcZauK+IvhpvGnwO8V+E1Kr/AGvpU1lmRiqjzEK8kA4HPpXVi6gLc3Ef4SCpRc2zOFWaNmPQBwSaAP5rpf8AgjB8c/tVxJF8RPBMUZdjGGmuiQM8A/uq/J7xXYeKPhb8ePE/hH+2ZLbWvDetXGnTXOm3Loplt5WjZ0bg4JXI6Gv7sZWzHx0r+Hz9pMKP+ChPxy55/wCE91b/ANLJKQz9Hv2Tv2hv2c/H37MniPwx+3p4qfx3faVrKSeDW8R295ez2ls8AWZYpYRuALouVY9q95139j79kH9qb9jbx3qn7E2i2s3xA0vU7W0S71LUL6zt7Ys4kkBWbcDmINjg8+lfz/eaw6V/RN/wRLmik/Z9+OVoZF80+JLF9hPJBtnGcfhQI+KYv+CPn7WZkBa48EJ3+bxE/wD8Zp8v/BHz9rIyZF34GYe3iF+P/INf1P7FSM4GPeo8q6fNz+FMD4S/4J7fs4eO/wBmj9h/UPAfxEbTG8RXPia51HOk3huIvKdIlTLFV5+Q8YrpP28vgL44/aM/4J/aj8Nfh7Pp1v4hn1qzu1Oq3RggMcTEvlgrHPIwMV9mx48vpwKU/MtAH8qmrf8ABIv9qfRPC2pazdX/AILkt7K1kuZli1yQsUjUu2MwjnANflvKm2dgTzmv7yfG8fnfBbxdbqpLPol2oAGScwOK/hTn8N6899Lt0XUMBsZ+xSf/ABNIZz3Q8Gvuf9grR/2b9W/aV8U/8NN2tvd+DIPD7PYR3Md0ym685AD/AKP833d3XiviG6tZ7K6a3u4Jbedcbo5YyjDPIyDzWtperalpMF1LpkzW7zR+VIyd1Jzj8wKAP1++M/7L3ww/al1a7X9gTwDpkVh4Qt1HiGR5biybUppmIjSJrp9nyqjMc4PPWvmM/wDBMH9tRLkRn4PNgnG8eIbDaPx86v2a/wCCRXhefTP+Cbt54hurcx3Gta9NMZnTDTKvyg57gdK/V35Tjj9aYj4G/wCCf/7JFp+y/wDsnQf8JJpcEXxb8QxifxVdRz+d5WGYxWqMDt2op5K8FiTzxXyr/wAFHv2GPjh+05+1j4O8ZfDCLQZdH07wsunXP9qat9lkEwuZZOF2HK7XHP1r9n3IB6HPspqPzokY+Y6of9o4zQB/K5D/AMEhP2uMktH4Lj9n8S/4RUyf/gkJ+1ujMwi8GOP9nxL/APaq/qlWSGab93Ir/Qg0+5IFo49FP8jQB/A1fWE2na1d6fdbRc207wyhTkbkYqcH6iv2z/YC/wCCgPwK/Zq/YIX4dfEKPxK/iNfEV5fEaVpC3EJilEez5zIvPyNkYr8dPFukatL8WPExi0u8fOrXJG21c/8ALZvauVuLee2mMF1FJaygZKSoUYfgeaQz9Mv+Ci/7bXhn9qzxH4H0f4dtrVn4G0OOS4ltNZsY4Ge8fK+Yu1mONhxyfXivzd8P+H9Q8TeOtE8O6UqPqWq38NlaLI21TLLII0yewywyaoxafd3Ib7Lby3TKMsIoy5A98DivWPgVp+oJ+2h8JfNsLkRjxnpe7Nu2APtcee1AH3On/BIH9rYk7z4KjwcEN4kY/wAoq/SD4W/tpfBf9if9nvwh+zJ8Z31xviX4F05bLWzoOlfbLIySEzqYpi6lxslTkqOcjtX7AMqPLIWVjgnopr+QT/gpQSf+Czfxq28f6XZgj/txgpgf0u/s1/tifCP9qmbxdH8LxrYbw4ts2oHWNNFrkTmQR7MO27/VNnpjivdviB440X4cfBfxV8QPEZuB4f8AD2lzajqH2aLzJfJiUu2xcjccDgZFfhj/AMEQF/4mn7QxPT7Po3/oV3X62ftjAv8A8Erf2gUiBZz4F1EBVGSf3J7UCPxn/be/4KkeHvin+z+vw2+AK6xptlrUc9t4svdd0iKMy2roAsMILsQSc5bjgY71+GzffNXJbC9ErH7JORn/AJ5N/hVcqBKUdSjA4IIwaBn1X+zf+xp8Zv2o/D3ifVfhdbaLNaaDdQ21+dV1YWp3yqzKFBU7uEOTX0rJ/wAEiv2vMcad4ROOy+J15/8AHK+6P+CJUYX9n747uvU+JNOA/wDAaU/1r9xjKqcyEKvcnigR/KfF/wAEjf2vhL/yDfCSf73ihf8A4inzf8Ei/wBrzGRp3hGQ/wCx4oTn80r+qh5rVz/ro8/74qwu1UGMEUAfxJftEfsu/Fb9mDxj4c0P4p2WnWl9rllJd2H9m6it0rRxv5bZKgYO7tXpX/BPNkX/AILLfADjn/hI2z/4CzV93/8ABbaRR+0n8C1A5/4Rm+P/AJNL/hXwZ/wT3AX/AILJ/AJ3dVT/AISMnJOAP9GmpAf2Rq5aABem0Cvzl/aV/wCCafwR+O134y8Z6TaSeEfixrLPdHW0u5Xt5rkjhpoiSMHAB2gV+ia3dnHAv+kRAkd5RVkSp5KurBg3Qg5BpjPwi+ANrF/wSf0fxhL+0fqEeuW3xFu7ePw83guJr0g2KyGYzCXy9mRcJtxuzz0xXpXxC/b/APgV+1b8DPFf7OPw0t/E1t8QPiLp0mgaDLrWkpb2SXM/yoZpFkYomepCnHpXmH/BbsMfh78AJD93+0dUHH/XKCvyU/YncL/wVg/Z+O4KB42scknGP3lAj6+f/gjr+1QFEketeA2LHOBrc3/xiv6Bv2S/hX4j+Cf/AAT0+GHwv8XS2c/iLQNKa2vn0+YywFzNJJ8jEAkYcdhXv6T2qwKzXEfA/virSSRywho2BB6EHIoAeRg8HJo/iGOMUg65zml6/SgA4/XmjjdxSHHJpfw60AJ1b2pQeM0D6UnegA4PGMUvHI70elJ3JFADuNtJxj3pMd+1L2FAB15/Sl6GkAwDR/OgBO/IoAGQM4pecdcetHGRxg0AHfPSjPWg/e9RS9hzQB8V/t68fsB3nGf+J9Yf+htX4lr2r9tP29v+TAr3/sPWH/obV+JSYKgdTWE9z/QnwX/5I6X/AF9n/wCkwP02/wCCcBz4m+LI/wCnXT//AEKev1T/AIvavys/4JwKR4n+LJ/6ddP/APQp6/VM/ezjmrh8J/MHix/yXeL9Kf8A6bgJ/F71+IP7en/J/k//AGLtl/7Ur9vxjP0r8Qf29Of2+5v+xdsv/Z6ctj3vBf8A5LB/9ep/nE+NVOFP0r+iP9nn/kxv4U56/wDCM2v/AKAK/ncUZQ1/RJ+zzz+w78KOf+ZZtf8A0WKiB+w+On/Ijwn/AF9f/pLPYufwpemc0HgYPApcZGSelbH8LAMd6aAQfY0vG3I60dDjH1oAMAD+VGcnHYUmcN7UuB+dABjIB7Ucdc80DrnNJxjrQAvbB6UdqO/qaMYbjrQAmRu96XjGO9J05xnmg8c0AAznGaXae4pB97kc4pc/lQAc8+1A45PA60h4HvS4GcHNAH813/BZbX9c039vr4d2+m6ve2FufAqO0dveSRKT9rn5IUgZ4r8eh4r8S7gTr+p9ev8AaEv/AMVX63/8Fo8L/wAFB/hx/wBiGn/pZPXxd+xF8BfCf7Sn7eujfCzxpqGpaZoNzpN7eSz6TIiXG6GLeoBdWABPXigZ8wv4n8RE7jr2pE++oS5/9CoHi7xOBgeIdTA9P7Rm/wDiq/pZi/4Iyfsy9W8W+Pm+mp2o/wDaFWP+HMv7MH/Q0fEAf9xW1/8AkekI/md/4SrxKT/yHtS5/wCohL/8VSf8JR4kzn+3dRz/ANhCX/4qv6XT/wAEZf2ZA3/I1+Psf9hS1/8AkelH/BGX9mTH/I1+Ps+2qWv/AMj0wP5of+Eq8SE/8h7Uv/BhL/8AFU5fFfiQNzr+pj6ahL/8VX9LZ/4Iy/syKRnxX4/+n9qWv/xinH/gjJ+zH1/4Snx+P+4pa/8AyPQB/NQ3i7xSmNviLVQMf9BKb/4qvuX/AIJr+Idf1H/gtB8Gre91q/u4GuL3fHNeyOrYspjyCxBre/4KLfskfDT9k74gfDDSfh1qeu6lbeItNvLi9/ty6imZWhljRdhREwCHOQc1xP8AwTMP/G6v4MY6fab3/wBIZ6QH9fxAFkD7DNfw7/tInd/wUI+OJ/6nzVv/AEslr+4ZyfsoHPQV/Dv+0YMft/fHA/8AU+6t/wClktMDxfGfrX6Xf8EoJ7iH/gsN4Pt47iSOCXRNUMsayEK+LU4yOhx71+aJ4Ne1fAD46+MP2df2lNL+KPgeDT7rxDY209vDHqlu00BWaMxvlQynoeOaAP7hXkYoM8ZNfya/tGftUftV+Ff2+PjP4Y0D4zeNNL0TTfF19b2Nlbag6xwQrM2xFGOAFxj2r9BP2H/+Civx7/aV/wCCgmh/DDxppnhW08MzaXeXl1JpemSxz5hi3KAzSsAC2M8dK/Z+58CeCLzVJb258G6Fc3kzl5ribR4Hkdj1LMUySfU0gPxv/YX/AOCg/wAPPCX7Flzp/wC058ZtSk+IJ8Q3UkL67bXN1O1oVj8vDqh+XIfjtzX6cfBX9qr4EftAeItX0j4T+PrfxXqemWy3N9bR2s0TRRs20N86jIzxxX4Rf8FmNC0Lw/8Atn/C9dF0ez0k3Xg4vP8AY7ZYfMK3cirkKAOB7V8Dfs0ftV/Ej9lb4l694o+G8Ok3V9rGnCxvItZs2nj8sSCQFQrKQ2R1z0pgf2t/IXYHnsc1ntpmmKCBY24/7dk/wr+Zvwn/AMFef2pNa+LfhvSbrT/BK2V/q1vbTLHocobZJKqNg+bwcE81/ThGxkXc4wDQB/Jh/wAFXLVIP+CznjdIIkiQ6HpDBUUKP+PKMdB9K8+/4J9/CS4+Mv8AwUS0PwpJBHcaNBYTX+qxzqDGYImjyDn/AGmXHvX9Cf7Qf/BOH4HftHftNaj8VPG+teLLHxBe2VvazQ6TqEEVvtgj8tCFeJjnAGea+Df2lPgXoH/BM74Iaf8AGn9mzxLrkHj3W9TXw5cT+JHt7+BbSWN532x+UoD7oI8N2GfWgD93tE0rSPD3hix0PRbG30zTLSEQ21raxLHHGoHQKOBWlKCsRYHGK/lt/ZO/bo/ag8df8FVvhDp3i/4nXmuaJr/iCDS9S0ua3iW0eCY4bbGqjaw4IYciv6k1YSxKDzkc0Afyw/t7ftL/AB88Ff8ABWX4veGvB/xh8XeGvDtjqMEdrp2m63NDBADbRMQiKcDJJPHrX59+MPjP8WPHniCHVfGPxH8S+JtRjhEEdxqGszyOqAkhQS3TJP51/UH8a/8Agl98A/jp+0x4q+KfirXvGNj4h1+4Se9i03UYEt1ZY1jGxWhYjhR3ryxP+CNH7MSthvFHj4kf9RW2/wDjFID81v8Agkz4j169/wCCuel2moazf3ls/hPVCYri9kkTIjQg7WYjNf1N7dwBPSvxZ+JH7KXw6/4JzfBDxR+1P8FL/Wtd8e6Dax2FpZeLLmO50947yeOCTekSRvkKxKkMOeua+UdC/wCCxv7R2q+OtD0ubwX4Eihu7+CCVksbrdteRUOP3/BwaYH9IY0LRomLLpdmjHkkWcYz/wCO1+bn7XPwn8DeL/2idLn1jwjpWoTjRYlMsthGXI8yTAzjPFfpjC5k3bh0yB781/Ph/wAFJP2ufir8Iv8AgpdqXgnwouivo1p4e0+WH7dpxllDSo7t8wYcZNAH6Z/sgfDfwR4R8NeLrPRfCelab5rwGSSGwjDOAGwCcZI9q+uNQ0XR7fw/qVxHpllFJHbSMrpaxhgQpOQcV/K34J/4Kl/tJeB1vV0m18IyC62+aLjRnbO3OMYkHrXr3gn/AIKy/tPeMvjb4R8JarZeDE0rXNbtNNvPI0SRZBFPMsTlT5vDbXOD60AfBniT9o/4+xfELXlt/jX43S3GoTBI18T3QVVEjAADf0xXg3iHxFrvirxdea74j1i817Wbohrm+v7hpp5iAFBZ2JJwAByegr+oq5/4JC/spXmpXd1PdeNzNNM8j7dfjAySScfuq/n7/bI+D3hb4E/8FFPiH8L/AAVJeyeGtGlthZnUZxLPiS2jlO5gAD8znt0pAef/AAj+PXxe+Bet6tqPwo8fap4IuNSiSLUDp8i7blUJKB1YEHBY4OOMmv3C/wCCcn7fnxB+Mfxo034DfGBn8X63qRu7my8SXKxh5Io4vMNvIiqFONrYOOc4PSv53yQBgV6x8EPjP4v+AX7S3hz4p+BxZP4j0ZpTbJqMBlgcSRNE4dQwJG1z0I5xQB/b1N4b8OeQQNE07OP+fCL/AOJr+Lz9sO2jtP8AgqZ+0BbwRJBBH461FUSNQqqPPbgAcCvs9/8AgsT+1Y8u4af4HRcdBoMh/nNX5q/Efx5rPxP+Oni34heIVgXXvEeqzalqAtYykQllcuwRSThcngZNMD99P+CIrn/hQnx3B6DxHpx/8lpa++/+Ch1zc2f/AARz+Ol1ZXEtpcpocZSWGQo6/wClwjgjkda+Bv8AgiNH/wAY+fHUkcnxJpw/8lpTX6+/GP4U+HPjf+zP4u+Ffiy4vbbw/wCILMWt5Lp0qx3CKJFkBRmVgDlB1BoA/h8HjLxWN3/FSasDg4xqU3H/AI9X9t37PVzLe/sL/By4uJHlml8E6U7vIxZmJs48kk9TX5zr/wAEZv2YxOd3irx8y9x/alr/AD+z1+q3g7wrp/gf4SeGfB+jPNJpeh6Vb6daPcMGlaKCJY0LEAAsQoyQBzQB/Pb/AMFt0B/aW+Bpzg/8Ivff+lS1+I1rd3Nlex3NpPJbTxnKSROUZT7Eciv22/4Lbhj+0z8DD2Phe9/9Klr8xP2WfhRoPxs/b9+GHwt8U3V7Y6D4j1Y2l5NpzqlwiCGR8oWBAOUHUHvQB5E/ivxIwVn8Qamw99Ql/wDiq/S34Cf8FVfin8D/ANkzQvhcPBWk+Mhowkj07VNUu5vNWJnLhHw3zbSxAOemBX6VH/gjR+zI1sv/ABVnj8tjgnVLX/4xX8+f7SHw00b4Pftz/FP4Z+H7m6vNF8NeIZ9Pspr11ad40I2lyoALc9gKQz1j9qn9tP4n/tbf8IvH4/sNG0fTvD7zvp1no1syLvmCh2dnZmY4QDrivjyCea2vY57aV4J423JJG5VlPqCORUXU17N+zv8ADvR/i1+298L/AIba/dXVlo3iPxDb6feT2TKJ445GwShYEZ9Mg0xHAHxb4rKqD4i1QqOx1KbH/oVf1/8A/BPS6ubv/gjr8Cri7nkup30Fy8szl2b/AEqYck8mvlaP/gjR+zM9sM+LfiAzY6/2paj/ANoV+lXwY+E3h74H/sy+EvhZ4Vub280Hw9Zm2s5tRkV7h1MjSEuyqoJy56AUAeoDkUA4oHb8qBy3t3oAXIJNJ36UcZ6UAcnH86AFyc80nfpS9OKTPHWgA6ZoHSj7wJzSdv8ACgA6LjvSkZPpR3Bpe2O1ACZ/Cj09aMEdaQdKAFJzxRzu9RS5HXtTeenQUAKOuR0o4K5pOvQUc4JPWgD4t/b2OP2A7zPU6/YY/wC+2r8S4+gPSv2z/b25/YDvCf8AoP2OP++2r8S48bRnpisZ7n+hHgvpwc/+vs//AEmB+nP/AATiz/wkvxY/69dP/wDQp6/VA/eHrX5X/wDBOH/kY/ix/wBe2n/+hT1+qPp/Oqh8J/L/AIr/APJd4v0p/wDpuAg5bFfiD+3of+M/Jx6eHbL/ANnr9vRyc9a/EL9vMD/hv2c/9S7Zf+z05bH0Hgv/AMlhL/r1P84nxsuNh5zX9EP7PGf+GGvhQcf8yza/+gCv53wPlP0r+iD9nj/kxz4Uev8AwjNr/wCgCohufsPjn/yIsJ/19f8A6Sz2QnJ49aM8njrSn349KOgPTNbH8LAPu9KQ9fTFLn5OmOab9TjHSgBe3vS9AO9J70oHXNABn8vakGR70DtRzx2oAX+I+tJn5sU7jI45pvrxxQAoyaTuMil/Sl4Bzz9KAEGSaOtB5J7etIMGgBenHX1zQDg57UgGec8+9O4yPrQB/Mr/AMFpjn/goN8OB6eBE/8ASyevIP8AgkqM/wDBY7w2fTw1qp/8gV69/wAFpgP+HhPw6Pc+A0/9LJ68k/4JKY/4fFeHs9T4Y1XH/fgUAf1jDCoPevzk1r/gqd+x1o/ibUdIvPG+s/bbG6ktpxH4XumUPGxRgDt5GQea/Rdmw0Y6gkV/B58QmY/HjxsQSB/b973/AOnh6AP6nk/4KvfsXsvzeOtbH18K3f8A8TUw/wCCrv7Fw/5n3Wf/AAlbz/4iv5K9zD+I/nRub+8fzoA/rRf/AIKvfsX5/wCR71pvp4Vu/wD4mv0A8JeKtJ8b/DHw74u8PzvdaDremw6hp0zxmNpIJkEiMVPKkqw4PIr+C4M3PzHp61/cF+zEgT/gnT8Bx6fD/SP/AEjjoA/Ef/gt2CPjj8BB1A0PUv8A0fFXxT/wTLGf+C1PwY7f6Re/+kM9fbH/AAW8/wCS4/AQdv7D1L/0fDXxR/wTK/5TV/Bn/rve/wDpDPQB/X2wzaDtwK/h2/aP/wCUgXxv9vHmrf8ApZLX9xR/48h34Ffw6ftHf8pBPjh/2Purf+lktAHZ/AT9kP45ftK6Br+qfCXw1aa7ZaLdRW2oPcarBamN5EZ0AEjAtlVPIr6l0b/gkb+1/qlxIt7oXhnw/Gq5El94ljYMfQCIOfzxX3V/wRLjU/Aj458g/wDFRad2/wCnWWv3MbYsRJUAY5pAfip+wF/wTw+L/wCzZ+2jL8TPiPqPh6ewTQrmyt4dJv3nk8yXaMnKLgYBr7Y+Kn/BQP8AZa+Dnxx1n4d+O/Hl1p3izSHWPULS30O6nWFmUOBvRCpOGB4J619mGeFIGwecV/H/AP8ABQ+1vr//AILIfG6e0tri4gOsRqrLA5B228YODjnBBFMD0L/gpv8AtH/Cj9pD9qXwD4g+FGtXGvaNpPhc2N3cXFhLakTG5kk2hZACflYc4xXyR8Av2cPil+0n8UdS8I/CjSrTV9a0/TjqF0l5qEdqiQh1TO5zgnc6jArw+6tri2udlxE8T4ztdSD+Rr9hP+CLayN/wUF+IhTkDwK+c/8AX5DQM8+8J/8ABK79sLRfjB4W1a+8HaGtjZ6xbXFw6eJrZisaTKzHAOTwDxX9U0HFuoYciglQg3KAfajzIyvQjjsKBEzDIz2FfnR/wUk/Z4+Jv7Sf7Hfhbwb8KtLtNV16x8VRX9xFeX6WqLCLeaMtufgnc68dea/RATIcqSaeGTacD65FAH81f7Nf/BNj9qz4Yft/fCHx94r8K6NbeGtA8T2t/qM1v4igmeOGNssQgOWOOwr+lSNRHCu44OK5nxh4o0nwR8MNe8Y67Mtto+kWMl5dyMwUKiKWPJ+lfkn4Y/4KyaD8Sv2ufCXw38G+AXtNK1fVkszq+oXmCqk43hR/WgD9lAxJGOlOKkk96rW0gl06CUMG3oGypyDkZzU4z0BoA+Qv25fg743+O/8AwTg8bfDL4f29rdeKdTnsntYr26FvEyxXUcr5cjA+VTX4Q+Gf+CT37Xmm/EPQNSutE8Mi2tdSgmmK+JoyyokqsxA288A8V/U27qkRLnjHNV0lh3EjGKAHBPLtueG3Hn8a/lS/4K6Wk0X/AAWD1qeUAR3HhTSpITuByojdPw+ZW/Kv6rmnhZcZOBX8sH/BXK2vL3/gr/qC2tvLPnwjpQjEcbNkYl6YHrQB8SfAb9m34t/tJ+Ndb0H4S6BBr2paRZpd36XGoRWqxxs+xTukYAkt2FfbHgj/AIJl/taeBfjJ4R8deJPBWlWvh/w9rNrq2qSR+I7aR47e2mWaVgobLEIjHA5NfQX/AARW0i70/wDaJ+Nz39hPayHw9YhfPgZMj7Qx4yK/e34kAn9nrx7tUL/xTd9jA/6dnoGfC9z/AMFVf2L4iV/4T/V2Ykn5PC93/wDEV+N37dvwY+JHxS+P3if9rTwToP8AbHwJ8Y29nfaHr5vIoneIWscRMkDsJIyHjcYK9vevzBlYibBJJwOhr6Z8Y/tYfFLxh+xB4G+AV/Lp9r4E8MWqwWa2lsyXE4V2cGVyxDYLkcACkIX4B/sd/Hb9pXw9rmr/AAn8NWes6ZpF2lpf3F1q0NqI5WTeq4dgT8vOQMV6T8WP+CdH7T/wZ+AWv/Erxx4Y0e08K6JCk2oz2viCCeSNWdYwQgOW+Z1HFfqR/wAETJ4/+GZ/jaspBYeKbM/QG1bn9K+2P+Cj1xAf+CMHxyAIB/su2UY/6/YKYH8epBHWlUc5pw+acg9zSvGVcjI/OkB+xP8AwTG/bF+B37M/wi+Kmj/FvXr/AEa+1vWrS604WekTXYkjjgdGyYwdpBI61+oK/wDBV/8AYxEuf+E61vnufCt3/wDE1/JoqsT8rD8DSsHzjd+tMD+tL/h65+xfsz/wnusc9v8AhFrvP/oFMT/gq9+xgVI/4TrWgPfwtd//ABNfyXsWHG4/nTQ7ep/OgD9Pv+CnP7Tvwl/aX+N3wu1j4S6zd61p2iaHdWt+95pstoUkknDqAHAzwOorw/8A4J7sW/4LKfAADqPEv/ttNXxgSSeTmvs3/gnqcf8ABZb4Af8AYy/+201AH9kix4hUn0r+L79uZi3/AAV3/aG3f9DteD/x4V/aMP8Aj3X2X+lfxdftzIzf8Fev2hgo5/4Ta8OP+BCgDmvgN+yl8bP2lF8SSfCHwzB4hi0FoBqbT6nBaiEzb/L/ANaw3Z8tumcYr9Df2Y/+Cbv7V/w2/wCCgPwf8feLfBWmWHhnQvE1rfancReIrWV4oY2yzBFbLH2Fe5f8EQYSPD37Q7MOPP0df/Hbo1+9mEUj5RQA1VxEoHUDml6nnINLgjOOaQD3oADwTmlx8nTmkxx1z60vBzQAc4549KB+VHqD0o9qAAHPQcUdqMYAwaQjoDmgB3BH+FNHXPY0p7Y6UYwMj9aADt1xj0o6nBOKQd+c0ucE0AJwSMUvTP1pM5PpSn7p5/CgAyMkdqTPOe/pQOc9qX6daAE4JHbPpS5Azmkxgeopev8A9agD4q/b2z/wwJd/9h+x/wDQ2r8TU4QV+2f7e/8AyYJd9v8Aif2H/obV+JSZ2+9YT3P9CPBf/kjn/wBfZ/8ApMD9OP8AgnAc+JPiyP8Ap10//wBCnr9Uc84/Ovyv/wCCcC48SfFk/wDTtp//AKFPX6okDOauHwn8weK//Jd4v0p/+m4AOvTvX4hft5f8n+XH/Yu2X/s9ft4OnqK/EL9vM/8AGf1x6f8ACPWX/s9OWx7/AIL/APJYS/69T/OJ8bg/Kc1/RD+zzx+w58Kcf9Cza/8AoAr+d4fcNf0Q/s9f8mOfCn0/4Rm1/wDRYqIH7B45/wDIiwf/AF9f/pLPZDjig43e/WjrxSHGePxrY/hcXhhSdTz1o6n3peOnSgAxzRxQMc46ZooAD0o5yfpSc0Y4PNAB2H04pcEjFIOu2lzgUALjPTpSdM+tB+9QPbkUAIc0deAOlHfk0EHtQAv6+tHO7Gc0cEDmgdR9aAP5lf8AgtL/AMpCPhyf+pET/wBLJ68f/wCCTB/43H+Gf+xc1X/0nr1//gtLn/h4V8O/T/hBI8f+Bk9eQ/8ABJcZ/wCCyHhr28N6p/6IoA/rEGTsPoRX8IPxEUJ8efG6+niG9A/8CHr+8HGAnpkV/CB8SWB/aB8dAdP+Eivsf+BD0gOIooopgKK/uD/Zibd/wTl+A5Pf4f6P/wCkUdfw+Dr+Ff3A/su5b/gnD8Bie/w/0j/0jjoA/Ev/AILdj/i9/wABM/8AQD1L/wBKIa+KP+CZJ/43V/Bn/rve/wDpDPX2x/wW9x/wuz4Bjv8A2Jqf/o+GviX/AIJlf8pq/gx/18Xv/pDPQB/X63FkO3Ar+Hf9o/A/4KDfHD/sfdW/9LJa/uJYj7EB7Cv4df2jef8AgoJ8b8/9D7q3/pZLSA/b/wD4Ikjd8DfjkO3/AAkOnf8ApNLX2X/wU+1PUNK/4I5fEm80u+udOvI7zTAlxaTtFIub2POGUgjNfGf/AARMbb8DfjoFHP8AwkGm4/8AAaavv/8A4KEeCbjx1/wSH+MGi2UF3dajFYW97aW9lbmaWeWC5jkEYQZJzgjjmjoPqfyJ2/xA8cy3luj+NdfOZFBzrNwf4h/t1/cb4a0nSp/hx4fludPtrqU6Xb7nmt1dj+6XqSM1/GH8EPgB4y+Jf7X/AIB8Caj4X8Radpmq6/b2mp3kOjTBrOAuPMkJZNq7VB5PFf00H/gpF+xz4aP/AAj83xKlEum/6G4/syVsGL5CCQP9mmI/KX/gs9aWFn+2/wDCuGysbeyVvBTM/wBngWPeftcoydoGePWk/wCCLcgT/goF8SRjg+BG7f8AT5DX6K/Ej9mz9nX/AIKTnw18cNK+JHiWLRtNtZtDtG0eGGKNzHMXcss0bNndJj0xivV/2VP2APhr+yf8aNf8beDPGPiLxHe6ro/9my2+si38uNPNWXcpjjU5ygHPHNAH2X42Zl+DPiyaN2ikXRboqynBUiB8EHsa/hzn+JvxIivZEHj/AMTbcnj+37n/AOLr+4bx6SnwU8Y7f+gFefh+4ev4P5mJvjn1oA7I/E34ko4P/Cf+JQf+w9c//F1+zf8AwRp8W+KvE/7VPxfi1/xRq+uW8HhS3aOLUdSmuFRjdAZUOxAOO4rM/Y1/4JnfCH9o/wD4J++D/iz4q8b+LdF13Vrq9intdKe1FuogunhUqJImblUBOSeSa9g+KXwv0b/gk38MD8Yfgpf3vxC1rxdfReHr+w8ZuhtoYQr3Akj+zLE28NGBySMMeOlADv8Agr/+0uNG8Baf+zdokt3BqWrQxalr8vlbY2tQ5MUavn5tzIdwx0HvX88UErxXYkhkaOQHKsjEEH2Ir7S8TfE7Xv27v+Co3w5uPiXDaeFX8Salp/h+YeHkbba25k2boxMz/P8AOTycZ7V+vNt/wRV+CO4NJ8W/G8n+7BZr/wC0zRuM+7/2FZbu4/4JFfs/T3k8tzcP4QgaSWZy7tlm6k8mvrYECvNfg/8ADfR/g5+zR4K+F2h6jdappXhrSo9Ptbu+2+fKiZwz7QFzz2Ar0nad2T0oEfAH/BTnUNR0r/gjf8Ub3S765068WfTgs9pO0Uig30QOGUgjI4r+Tv8A4WN4/RdqeOPEKDvjW7gf+z1/a7+0B8EvDf7RP7LfiL4UeKtU1HR9E1doGnu9LaMXCGGZZl271ZeSgByOlfmo/wDwRZ/Z/wBxx8TvHoJ6fPZf/GKAP5z1+I/j8Lz458QnP/UbuP8A4uv6g/8AglRaxeJP+CSvhvW/EkaeINXfxFqii+1NRczhVmAC+ZJlsDnAzXkg/wCCLPwEWXn4o+PMf9uX/wAZr55+Kv7TvjH/AIJk/EuP9lr4PaNpHjnwZptlHrUep+Lkla/M18WkkQm3eNNgKjHy555JoA/oPg06wgvGktLK3tXYbXeGBUZgOxIFc/8AEbA/Z98cgn/mXb7/ANJ3r80f+CfX7d/xJ/az+NHj3w1428J+HPD1roeiw31tNoizh5HebyyG8yRhjHPFfqPrekR694O1bRbiV4re/sZrWV48blWRChIzxkBjigD+CWX57k46YFRtndg9q/pgH/BFz4BbyG+J/jw4HHzWXT/vzX4aftdfBfQPgD+3548+FPhfVL/WdE0N7Zbe71PZ9ok823jlO7YAvBcgYHQUAeCaT4i17RYpY9H1q/0pJCDILK9khDkdCdhGfxqa+8V+KtQsZrTUPEuq3tpLgSQXGoyyI/ORlWYg8jvWdpelajrGppaabY3OoXDEARWtu8rkk4ACqCea/Zz41/8ABL3wD8Kf+CX3iX45R/ErxNfeJNK8MW2qf2TdafbxQebKYg0TYG8BTIR68UAfitF/x8J9a/sS/Yy+GPw31r/glL+z/f6n8P8Aw1qN/ceCrKW4ubrQraSWVinLM7ISSfU1/HguBOc/wniv1D+E/wDwVf8Ajf8ACH9m7wV8MdE8B+DNS0bwzpMWm2dzfQ3fnyxxjCl9s4XP0ApAf0zx/CP4VRNhfhp4TUH/AKly1/8AjdfHX/BQH4Z/DzR/+CQvxy1XSvAfhzTdTg0JHgu7XQ7eKWJvtUIyrqgKnBIyDX5SP/wWi/aCKZX4beAAf+uF6f8A2vXReC/2+fij+298T9F/ZU+IfhXwz4X8G/Ei5Gj6rq2gRXAv7SPBn3w+bK6bt0Kj5lIwTTA/E9yTMc+tNII61/S4v/BFf4EnDN8VPHTZ7hbIf+0q/n0+NngzTvhz+1r8SPAGj3dxf6X4d8SXul2lzdhfOljgmaNWfaANxC5OBigDy2vs7/gnqM/8FlvgD/2Mv/ttNXxljB5r7M/4J7tt/wCCynwAPb/hJsfnbTUAf2TEZjUA4JUZr8Ev+Ck37OvjHVf20vD3iH4b+DYtWbxVEouFtLRNzXQIRnlOO/UsfSv3uib/AEXOOQvGa/no/bR/4KJfGf4W/wDBSHxj8OtC8NeE59I8JX8cWnT3lnO806PEkh8wiUAnLEcAcUAfqn+xT+zHF+zL+yrJo+oXFvqHjjXblb/xDeW0QVA+3EcCkdUjBbBPdmPevshRuHNfIH7EPx38Z/tH/sJaN8VPG+i6VoWp3upXVrHbaOsog8uGQxhv3jMckg969W/aL+I+r/CH9iD4n/E7QLG11LV/Dfh+fULS1vt3kSvGMhX2kNt+hBoA9pzjAPHpSH73Wv5nJf8AgtD+0FyE+GvgFSP+mV6f/a4r93v2VPi3rvx1/YF+G3xV8R2Flpet+INNa4u7XTlcW8brNJHhA7M2MIDyT1oA+hQPzoGeQKPr1o457UAKfuUcjNHbnpR7+/FAB1bPHvSE8entS54I70UAA6e1Hp3pD/XIpcd6ADGTigZxzR6844oySenFABwSOMUcY70d+aDnmgAxx0+lGe44oH1owckfnQAYNHIbgg0D73ByKTv0x70AfFn7e3P7Al4Ov/E/sf8A0Nq/ExAdor9tv29SP+GBL3316w/9DavxLU/KPSsJ7n+g/gv/AMkc/wDr7P8A9Jgfpv8A8E4sf8JF8WP+vbT/AP0Kev1OOM+gr8sP+CcP/Iw/Fkf9O2n/APoU9fqgeD0zVw+E/mDxX/5LvF+lP/03AF+9gdK/EL9vLn9v6455/wCEdsv/AGev29HBFfiB+3kf+M/7j/sXrL/2enLY+g8F/wDksJf9ep/nE+OCDtPbiv6IP2dzn9hn4Un/AKlq1/8AQBX87+flOfSv6IP2eF2/sNfCkDp/wjNr/wCgCogfr/jn/wAiPCf9fX/6Sz2XPtS9s9ab0HTNKM/Stj+GA6N0oPJz0oPA9xSZFABjA9qMckdBQKByfWgBevbGKByM9KO1JzuxnigBccZ6mijouOvvR+NAAPvH0oIO6k9OeaUHPNABxjGaP1oI7d/WjnjHSgAPsM++KUDpmjnGAaQdR3560AfzJ/8ABaUn/h4Z8Ox2/wCEDjx/4GT15P8A8ElV/wCNxPh0/wDUs6r/AOiBXr3/AAWkjz/wUG+HLf8AUiJ/6WT145/wSZkKf8FjfDY5IPhvVRgDP/LDP9KAP6yWIESknABBr+SHxh/wTb/bM1f4t+KdTs/gvczWl3rF1PBINf04B0eZmU4NxnkEHmv61xIHADI2Mf3DTv3f9x/+/ZoA/kG/4dk/tq/9ETuv/Cg03/5Ipp/4Jlftqj/miV1/4UGm/wDyRX9fvmIBjDf98Gm71Y8hsf7hoA/kGT/gmV+2ryT8E7nGOM+INN/+SK/qm+A/h3WvB/7Enwj8K+IrE6Zr+j+DtNsNRtDIrmCeK1RJE3KSpwykZBI9DXqm+NV4Vv8Avg0gcN1VwPTYaAP52f8AgtyrN8cfgIcZH9h6l/6Phr4n/wCCZuB/wWr+C4/6eb3/ANIZ6+3f+C3Eyj40/AQBTk6JqfUY/wCW8NfEP/BMxS3/AAWs+C5Ha5vSf/AGegD+v05Fr+A5r+Hr9pEp/wAPAPjdtPP/AAnmrZ/8DJa/uHfmyGDyAK/hz/aIjYft+/G0MV48eav1Yf8AP7LQB+nX/BLL9qf4F/s8/Cz4sWHxc8cp4RvNX1exn0+N9NurnzkjhlVzmGNguCyjnFfs78Mf23v2aPjX8ZdP+H/w2+JSeJPFl7DLLbWMej3sG9YkLud8sSqMKCeTX8Y7ISB8y5Howr9IP+CUiZ/4LJ+Bs440fVejA/8ALo1AH9YrKItOd41HmBCcj6V/CB4wldvi94oLHltXuifqZmr+8aQBLZwem0/yNfwa+Nj/AMXe8U44H9s3X/o5qAP6hv8AgkIFb/gkbZgkEL4v1MD846+1/wBoD4/eAv2bv2f7v4jfEK7ubfRo7lbS2jtLVppbm5dWMcShehbY3zHAGOTXw9/wR+V2/wCCScfJA/4THUsflDVf/gsWgH/BJqyI4I8ead/6JuaAPzA1D/gpb+0R8W/2oH0g+JoPC/w+8Q6hJpltoNtaKEgguMwxq8oHmM3zrls9c9q6TTf+CNn7RF3ZrPqHi/wdYTYyYxeSyYI7ZCV+Xnwty/7SPw9j4IPiew6n/p5jr+7VEVYnbGOT/OgD8rPgP8bfgl+wT+yz4a/Zq+PfxQ07RviToBuby9gstMvbqFobu4kngdZI4SOUcZGcg8V8Zf8ABTr9rz9n79oH9jPwh4X+FHxATxXr1l4sS9uLVdKu7cpCLeVC26aJVPzMowDnmvl3/grW5b/gsv4sHZfDukj/AMlgf61+aAJHSgD2b9nXxZoXgX9uv4R+MfE97/Z3h3RvFtje6ldeU0nkwRzqzvtUFmwoJwATX9SCf8FNv2LBbYHxkjX2Ph3Uc/8Aoiv5CO/SkoA/bf48/wDBVb4hWv7XWvRfArxlZ3Xwyt5FGnTXmhH/AEkbFLHEgDgbtw5A6V+yH7LH7Wnw7/aa+Bh1vw3qTt4h0mOCDxJZvYSwrbXLx7vkLDDKxD4wT05r+Lvcdm0V/Ql/wRdsw37O3xvulyz/APCTWCMMdALaQj+ZpAfsz8Tvi38P/g38GdQ+IPxE8Qx+HPCdlLFFcXz2sswRpXCINkasxyxA4FfK1t/wUr/YyvdTgtoPjNbvPLIqRr/wj+ojLMQAMm39SK8n/wCCrWoG0/4I8eIYOVF34l0u3GeAf3rP/JK/mC8BW32n42+ErdgpSXW7SNgTwQbhB/WgD+8WMrLbiTsRkV+Bn/BQ39hn9ov9oD/go/qnj/4aeEbLV/C02gWFpFdz65bWxMkSMHGx2DcEjnFfvhCCLNQOBuIx+NSLGuCQMH3pgfz4/sX+APEn/BOv4q+NvHf7WC2vw38H+KNLh0nR9Riuhqa3F2kvnmPZah3X92rNuZQvGM5Nfowv/BTX9isAD/hdVuM+vh7Uh/7Qr5d/4LVKo/YY+FvHP/CbN/6RS1/NGzZf6UAf2F6n/wAFIP2MNNvRBN8b9Pndk3K1ppF/OhB9GSAj9a/Gb9pX9lz46/tc/tteNf2gPgH4Gk8efCfxVLBJoGvLqNtZJeJDbxwORFcOki4kidfmUdMjg5r4f/ZS+CMf7Rn7bXhL4U32uzaBYais0lxfQQiSSKOJC7BVPGTjAz0zmv3B+M/7afgT/gn74E8Mfsv/AAt8HXnjvVfDOkeVJf6rqSwLbGTMiFwqHe5L7iMAdKQHgn7FWit/wTx+I3j3Xf2voY/hSnjHSoLXwsJCupyXr28pefatn5pQKJIuX253cZwcfGv7Sfxe8f8A7Z//AAVN1zwb8JPEmoa74S8SapDpvhHSZbySxtrmOOFcF45CqruZHf5x1r5w+Ov7TXxn/aL17R774t+LX8S/2SZhpUP2WCFLRZSpdV8tFznYnLZ6V6P/AME//wB7/wAFlP2fAQP+RoU/lDIaYz1o/wDBKf8AbHMQb/hB9GAxn/karT/4qvhD4g+A/EXwy+M/ifwB4utY7HxNoGoyWGp28U6yrHNGcMA68MPcV/d0IEFpv77cgV/F9+3CC3/BXT9ojBGP+E4veCw/v0CPlOvtD/gnrGX/AOCynwAI/wChkLflbzV8Z+WcHkfgc19o/wDBPF9v/BZf4Bg/9DCw/O2mpDP7IS+2JeK/ll/aB/4J4ftc+NP24vi54u8N/COfUvD+seL9RvtNul13T0E8Ety7xuFacMMqQcEA89K/qZUb1z2oZ1UEbTn/AHTTEfyA/wDDsz9tUsf+LJ3WP+xh03/5IruPg/8AAH4qfsZft7/BL4v/ALR3hgfDf4f2HiUNc6ncalbXhAEMinbDbSSSvyw+6pxnmv6Jf2vvjZ4g/Z5/4J+eN/iv4V03T9T17SWtUtbfVkc27ma4SI7grKTgMSMEciv5P/2gf2pfjF+054z0vVviprtpfJpiOmnWNhZx21taK7bm2IvJJwPmYk8DmgD+mtf+CmP7Fa25X/hddspx38Pal/8AI9fnJ+0H/wAE+fiZ+1x+1xr37Q3wl8W+GX+HXjeG11LRrnU5ZoJZYTbook8vy9yhtucMAa/CN9xY/MuP98V/ax+xuYx/wSs/Z7G0n/igNM5CE/8ALBaQEf7HvwU1b9nv9gHwT8KfEF5a32t6V9oe+uLJy0Mkks7yEoSAcYYDkdqz/wBuVvL/AOCRn7QWOSPBd5/6CK+py8a8gN/3wa+VP23SJf8Agkt+0ICG/wCRJveqnH3BTA/i6fIuG9d1f2Of8E6Rj/gjL8Cf+wFJ/wClc1fx1bQ90wPHNf2Lf8E7G/400fAfH/QAk/8ASqakB9sHkZzRnkn9KAOMdDRjHf60wAjn0o7cUDqe5HekzhRQA4Dg5pO1JkEGl5oAOwx+NB/Sj+E460e1ACdB7elA6etL9enejt6CgAHHajsPak989KXpnjNAAOpoBJz2o/iApD3wKAAccfjSk8UnTJPPrRwaAPiz9vfn9ga79P7fsf8A0Nq/E5M7fw4r9sv29uf2A7w9Ma/Yf+htX4lofk61hPc/0I8F/wDkjn/19n/6TA/Tj/gnFx4k+LP/AF7af/6FPX6oYGfTFfld/wAE4TnxH8We/wDoun/+hT1+qPf0q6fwH8v+K/8AyXeL9Kf/AKbgIOHOa/ED9vP/AJP9uP8AsXrL/wBnr9wBX4h/t4jH7fc5/wCpesv/AGenLY+g8F/+Swl/16n+cT4zA/d9a/ok/Z5/5Mb+FJ/6lm1/9Fiv53iMJ68V/RB+zz/yY38Kcf8AQs2vH/ABUQP1/wAc/wDkR4T/AK+v/wBJZ7JkcnrR3zmjnmk471sfwwLjjNJxk8Uvr+dBJyKAA47UnGfSgZ49TS4JPvQAd+BR2560nbjr3zS9Ac0AGckAdKQ9TzxR14/OlHfFACbRjrTuKMDdxzSY9TQAnGDS560Y54ozxzQAY4pcDOKTndnpRznGOaAP5lv+C0rn/h4P8OlHbwIn/pZPX5HeHPFHiTwf4qi1zwpr2oeG9ZjRkjvtLvJLadVYYYB0IYAjgjPNf1e/tgf8E8fD/wC1v8fdA8eat8StS8Gz6Xoa6WtpZ6TFcpIoleXeWd1IP7zGMdq+Tk/4Ij+CBkt8eNeP+74btx/7VoA/D9P2jPj2pOfjV45X0x4svf8A45Tj+0f8fsnHxs8d4/7G29/+O1+3zf8ABEfwQTkfHjXunfw3b/8Ax2o/+HI3gvOf+F865j/sWbf/AOO0gPxAP7Rnx8JyfjT45J9/Fl7/APHKUftG/H0dPjV45H08WXv/AMcr9wh/wRG8EY5+PGvH6eG7b/47SH/giN4Ix/yXjXvx8NW//wAdpgfh8f2jfj8evxq8dH/ubL3/AOOVNH+0f8fVUj/hdnjtf93xbe//AB2v27/4cjeCcf8AJeNd/wDCat//AI7SD/giN4Jz/wAl413P/YtW/wD8doA/Afxb4/8AHPj/AFCzufG/jDWvF9xaI0drJrWqTXjQqxywQyM20EgEgV9lf8Ez2Cf8Fpvgsvc3N6D/AOAM9fpiv/BEjwOpy3x41/Pt4btv/jte0fs7f8EsfC37Pv7Zfg74u6d8XdX8SXPh+WZ49NutEhgSYyQvEcushIwHz07UAfrAgyik9MDivOr34MfCTUdVur6/+GXhS9vLmVpbiefw5aPJK7HLMzGPJJJJJPJr0tVAiUdgKTvQB5H/AMKH+C+7J+EvgzHr/wAIvZ//ABut3QPhR8MvC3iWLWvDXw+8N6Bq8SMkd7p2hW1vOisMMA6IGAI4PPNd+ME56UHHNAEc7L9mfPoRiv4PfHgUfHbxiigBBrt4FA7f6Q9f3h7FcEGvxZ1r/gjB8Nda8davrM3xl8UQvfXs100SaTanYZJC5AJPIG7FID5P/wCCPHxp8YaN+2frPwUa+uL3wNr2i3OoxWEkpaKxu4NrGaNei71JVsdcKe1fqd/wUW/Z/wDip+0p+xj4e+H/AMLLOwvdWh8Uw6hex6hfi1QQxwyrkMQcnc44rI/ZW/4Jv+Af2Xv2lG+Jeh+Ptd8V6uNNmsY4NRtIIokSXG5vk5zwK/SFkG7cBg0+gH5Lf8E9v2CdW+Anhnxxf/HbwZ4Q1zxVfajay6HOI4tTkso4kbJWR4/3ZLkH5fQHPFfrMctGRxjGakyCcUHAjI9qAP5Nv+CtOP8Ah8z4vHf/AIR7Sf8A0lWvzQ71/Vj+0/8A8EyfC/7Tv7X+r/FzVvinq/ha5v7G1tX0600eGdEFvEIwwd3B5xnGK+ez/wAESfATH5Pjr4hx7+Hbb/45QB/OlRX9Fn/DkfwL/wBF21/P/YuW3/xylH/BEfwHn5vjr4gP08O23/xygD+dMHDA112gePPGnhKyurfwr4t1nw3b3Lh7mLS9UmtllYDALCNgGIBIya/f8/8ABEfwF2+OniH8fD1t/wDHKF/4Ik+AA3zfHPxF+Hh+2/8Ai6APzZ/YQbUvjf8A8FRPhr4B+KWraj498G3bXk99o+u6jNeWtx5VpLIm+ORipw4UjjqK/p38Pfs0fs/+HjBLpXwV8F2FxA6vDLH4ctt6MpyCCUyCCAc18U/s0/8ABL7wn+zh+2F4e+Lml/FXV/E9xpMFzHFp13pEMCSGaFosl0cngMTjHNfqeRwMUACDbx2zThyc5ppJJ6UcYNAH4t/8FrJHH7E/woU9D41l/Szkr+a3Hy7q/s5/bE/ZK0j9rv4M+GPCGseML3wbFo2rtqMdzZWMdy0pMLRFCrsABhs59q/O+P8A4IleBGRh/wAL18QEj08OWwH/AKMoA/nw8PeINf8ADPim31rw1rN7oOsW+fJvdOu3t5o88Ha6EMPwNf1u/sUeBfB3xC/4JY/BTxf8QvCej+NvFepaBvvtY13S4b68uSLiUAyTSqzucADJJ4Ar4z/4cl+A0H/JdvEIY+nh22/+OV+uHwK+E9l8EP2SPAnwpsNXm16z8NaaLKLULiFYpJwHZ9zIpIB+bGAe1AH4nf8ABZf4feBfBnw4+B1z4S8H6J4YnutV1JLmTSdKhtGmURQlQ5jUbgCTjPTJr83f+CfxCf8ABZH9nvA5Picf+iJR/Wv6U/2yP2MdD/a/8P8AgbTNb8bah4MTw1dXM8L2FjHcm4MyIpDByMY2Dp6182/Av/gk/wCCvgh+1v4C+K9h8W9c1698Maj9ti0+50e3ijuG8tkCllckD5s8DtQB+s6Bnt1x2Fefal8H/hVq+t3mrav8N/C+qapdyGS6u7vw/ayzTOerO7RlmPuTmvRgNqBAeAOacM7Tk0Afzff8FlfAvg7wX8QPgYPCXhPR/C6XWl6kbkaTpsVqJissO0sI1G4gE4z618Nf8E703/8ABZn4B+3iFj+VtNX9Gf7Zf7Deh/tg654FvtY8fah4Kbw1b3MMa2WmxXQuBOyMSd7Ltx5fb1rwb4A/8Eo/CfwH/a98EfFmx+LuseIbrw5fNdRafPocEMc5MTx4Z1ckD588DtQB+sw+S2IJ5xxX8g37YHx8+Nmk/wDBTr456Lo/xc8Y6Zo1l4yvYLOxtPEt3FBbxrIQERFkAVR2AGK/r7kj3RgDtX48/Fz/AIJFeEvix+0947+Jd58Z9Z0e58S61PqcllDoEEi27StuKBzICwHTJFAHnH/BIvxJ4k+Mnw3/AGgtI+LWv3/xN0i3vNHEFl4qu31SGIst0W2pOXAyVXOB/CPSv14T4EfBaFCF+E3g1B6L4Xs//jdfOv7GX7FGh/sfad4/g0fx1f8AjU+KJrSSZr7T47b7P9nEoAUIzZ3eac59K+4jnn60AeRN8Afgi8ZZ/hD4LLHufC9n/wDG6/le/a5+Mnxb8Bf8FLvjb4O8GfEzxT4S8KaR4rubTStG0bX7m0s7KBSAkUUMbhI0A6KoAFf1/fw896/H742/8EkvC3xl/as8e/FK6+Mur6FdeJtYl1GWwi8PwzJbtJj5FcygsBjqQKAP57/+Gi/j275b40+OTnufFl7/APHKpat8cvjLrfh690fXPit4v1fSLyIw3VleeJLqaGdD1R0aQqyn0IxX7mr/AMERfBe35vjzrhb1Hhm3/wDjtOb/AIIk+CtmP+F866T/ANi1b4/9G0gP52WbdLkV/Y1/wToBP/BGj4EZ/wCgFJ/6VzV8Ex/8ESPBROT8eNcJHTHhq3/+O1+uHwC+ENl8Bv2QvA/wm0/WZvEFp4c082seoXECxST5keTcUUkLy5GMnpTA9iP8ulIO/HNB4JOeaU9qAGjOeelL2+tHfOPpR2oAT/OaXBxyRR260cDA70AJk9qB70vUdcUg9KAFxnrijocZzR1X1o6dOKAAYHtQfpijvk8ntSZ/WgBRxk0mT/hS9hkUc4x2oADyenBoHXOKUdc96D7UAfFf7e3/ACYHe/8AYesf/Q2r8SV+6OK/bf8Ab15/YDvf+w9Y/wDobV+JKdBWM9z/AEI8Fv8Akj3/ANfZ/wDpMD9OP+CcP/Iw/Fn1+zaf/wChT1+qJByOcV+Vv/BOE/8AFT/Fgf8ATrp//oU9fqkRx71UPhP5g8WP+S7xfpT/APTcBADuOK/ET9vP/k/mYf8AUvWX/s9ft4P9Ya/EL9vL/k/qf/sXrL/2enLY9/wX/wCSwl/16n+cT42J+UjrxX9EP7PP/Jjvwp/7Fm1/9Fiv53h/qznpX9EP7PH/ACY38Kf+xZtf/QBWcNz9f8c/+RHhP+vr/wDSWeyd/wCVAAxzwe9GcgDPejqcda3P4YEo6d+aXAzx1pO4xzQAYwcml6/lScE9fxp3fPNACHpx+tJ/D05oP50v6igBBkHFLx1z9KB+Yoz2oAOccdqOCDQAcZ696Pc9KAAZDUY646UmTwKU0AGemaTkGg9cnr6UvU8dKAFPQGk4xS9vam9VoAM80dj9aXt6nvS9+PyoAbyCKB3xRye1LzgkjFACZJPQYpaOvajqKABcng0Y54pFzgUoPJoAPm/Ck5P0pRznnFLwBzxQAgzjmjOR/wDWoLeopoPzUAL1GB1peCPpS9qbk8gCgAwfpS57fzoBOMGjnPWgAwBj1NFJnBNKOQecGgBATjHY07GEo6KfWo8kuMUAPPTOe3akHqBinEY9s0h6cf8A6qAFBwME80EEnPUUwnHPGKVSMd+KAEwadjil6c96TI69CaAE9OKX2/nQM9OtKfu47etACfx9eaUcHIPWm+/WlHQZoADjcDjJpeQc0g+904peOmeKAExz9aTbg9OaXt1peMc0AJ0ABpMkNzwaXnbnFHvigAHU0HGcdCaQnPGPxpe+fwoABkdOTQfumlI6UgHPPXFACA9MUvcZo/h6D2oAIx70ABxwR+NKDyDR1pDw1AAxJ4FIOvtS4+bgZIoHPWgAPJ+lFGRnikJO7pQAoJNLkYB9KaCNpNKM5I/X0oAUnr7elJ3pOg6dKP1NADj96kzwKByRnn3pP4vagBemaMfnRxySeaP4Rz9aADgAZ60HGKOOc0h56DigBRnHFHUdOPage340n0P0oAXJAz3o5xjtSdvSlGQo9KAE980vfijPOMCg9M55oA+Lv29P+TBb3v8A8T6x/wDQ2r8Sl+7X7Z/t6nH7Ad73J16x/wDQ2r8SkJwM1hPc/wBCfBb/AJI5/wDX2f8A6TA/Tb/gnCf+Kq+LI7fZNP8A/Qp6/VPPzc9a/K3/AIJwj/ipviwf+nXT/wD0Kev1SP3gcVcPhP5f8WP+S7xfpT/9NwAHAH1r8Q/28Rn9vu49P+Eesv8A2ev27HJ6V+Iv7eP/ACf1P/2L1l/7PTlse/4L/wDJYS/69T/OJ8b4+Uiv6Hf2eT/xg18KT/1LVr/6AK/ni/h/Cv6H/wBnn/kx34Vdv+KZtf8A0WKiB+v+Of8AyI8J/wBfX/6Sz2MdetIOOaU/eHYUfw8VsfwwJ3HceopeAeuKMc7elJigA/i9aXHJ5xR356UDrwaADtwKO2Qc+1BPHXFJxt96AF578UdSe9GeSCOTSHOTjmgBxxj3oI456etJznPagrk+ntQAYwvWjuPWlzxn9KPc0AIRyPWjn6UHoeaMgH196ADsfWgYBOPypeSfSk/jx3oAOMGk6YzSkcYzzmjB47GgA9cDNGe3THSkJFL1bpxQAhzjil/lSfxcj6UA9SKAD2/lS84GB/8AXoAPQ/nSdz/KgBQMg1+ef7e/7Yvin9k/wv8ADtvCXhHTfE+p+Jby5SR9WuJEht44EQnCx4LMxkHfAAPXNfoX3r8NP+C0isfDXwCdf+fzVB/45BW9GKlUSZnUbUG0egfsk/8ABTjWfjV+1/onws+JfgvQvCkevxvDo2p6VeTY+1qpdYZFlJz5gDBSCPmwOc1+xecoGA4r+Gjw/r2p+GfG2keI9Hu3sNZ0u9ivbC5Q4aGaJw6MPoyg1/ZP+zp8aNI+Pv7HHgf4n6OVX+17Ef2hbKcm0vIzsuIT6bZFbHqpU963xFKMGpRVkZUpuWjPcDKAORn0r8Ofj1/wVn1/wT+1n4y8FfDDwF4f8TeFtBvX09dX1S8n8y9miO2Z0ERCiPeCq9SQue+K++P27P2gIv2e/wBgXxPrNjeJb+NdfRtF8LpuG8XMyEPOB6RR75PqFHev5JGQLNuLFieSzHJP1qsPSUk5SWgqtRx0R/W3+xB+03rv7U37Jmo+PPEfhmy8Mavp/iCfS5oNNmeSCUIkciuu/wCZeJMEEnkZ719mhs8DvX5L/wDBIq/stO/4JjeOb+8nS2srXxtezXMznCxotrbszH2ABNdzb/8ABV/9k2f4hpoo1HxSlu96LZdWfw/iyAL7fOLeZvEf8WdudvOO1c86b9o1FbGsZLlTZ+mOOB6+9IeAKihnjuraKe3dZYJEDxyIchlIyCPYivkn9of9tn4H/syeP9E8MfES91i78QanYm+jstD04XTwQbyiyS5dQoZlcKMknaaxjGUnZI0bSV2fUuvasNC8D6xrDQ/aBY2M10Yg23eI42fbntnbjNfz6w/8Fjviz/b1vcS/CLwmdIadWkhjvrrzvKLZKhicbtvfGM9q/X7wL+0N8NP2lf2JvHXjb4Yahd3enW2n39jeW1/aG3ubSZbZ22SISRyrKwIJBB69RX8etm+22gSToVX+Vd2HpwldTRzVZyVnFn90Om3ial4fsL9UMa3NtHMqE5Kh1DAH86yPF+uDwt8L/EXiQwNeLpemXF6YFbaZfKiaTbntnbjPvU/hsr/wrvQACB/xLYP/AEWtc58UCkn7NvxAjbnPhu/B/wDAWSuDqdPQ/BfS/wDgsX8Yr3xVZ+b8JvCK6VLdpuhW8u/N8pmHyh92N204ztxnt2r+huynFzpFpdhdgmhWTaTnbuUHH61/DPYSi31TSsD5RLF/Na/uQ0Rlk8FaU2eDZRHP/ABXbiKcIWsc9KUpXuamc9Bk0uBt5PHpXyz8eP2xPgH+zjex6f8AEfxosfiOSLzYvD+lQNeagyEfKzRJ/qwexkKg18rad/wV0/ZlvtYEFzofjrT7Itj7ZJosLqB6lUmLY/AmuaNOpJXSNnOK3Z+p4Ocj0FIc44615D8I/jv8J/jn4Dl8Q/C7xnY+K7KBgt3HAxjubRj0WaFwJIye25QD2zUvxm+NHgn4D/s+a18S/iDeXFp4Z05o0k+yWxnnmklcJHHGgxlmY45IHXJFRZ3sVdWuesZGeeDS7T1618PfBH/goJ+zx8d/i1L4M8KX+t6NrSaZPqJfxDpi2duYYF3SnzRIygquWO7AwDzxXmXjj/gqz+y54R8aXOjafN4m8bRW8pjl1LQtJU2bEHBMbyyIZB7qMHsTV+yqXtYnnh3P0vxkdelMz6Cvm/4QftXfBH42/AjW/iF4K8aW0egaJHv8QLq4+xT6ONpbNyjn5FwCQ4JU4OCcV8t+Iv8AgrB+yzofimXTdKfxX4wt4pCj6lpOiKtq+O6GaRGce4XntSVOcnZIHKK3Z+m+OOaTk8EfSvAfgX+038Hv2jPB1/qvwv8AEw1OewKjUtKu4Db31ju+6ZYm52nBw6kqcYznivePORcszYUDJJPAqGmnZlJpq6Jjx2pCTkc5r8/vi3/wUs/Ze+Fniq+8PjxHqHj7W7SQx3MPhOxF1DC44KtcMyxEg8HazYNY/wAL/wDgqH+y38R/F1noN5rOsfDzUbmQRwyeKdNEFozE4Cm4jd0TPq+0e9aeyqWvYnnje1z9G+ep/Km/w8cHPSmwzQ3NnHcQSLPBIgeN42DK6kZDAjggjkEU7v71kWKSR0o7mkOCAO1KOevrxQAe4H40HqeefSj+HjrQc5znPtQAAjaPWjHHrSZ+Y9qU89KAD+Lr+VGRxxxRjt39aDz16UAH4j2ozj/PSjPHHP8ASjjt+tACHHYZFLkcjGB3pO39aXse/vQAuOPamknp0pSTgcUZxwaAE6ADqKXgnIoyMHjFJggeooAOM5peQMj8aQjnjmgHk559KAF6DFHUcHmgYBx6daXvxjFACelJzuPrS9sdKO44oAQjsetHOKXr3zRg/hQAmByc9KXt9elKQOc96Qdc5+lAHxb+3qAf2A77216w/wDQ2r8SU6Cv23/bz/5MDvh669Y/+htX4lJ29Kwnuf6D+C7/AOMPl/19n/6TA/Tf/gnD/wAjF8V+P+XbT/8A0Kev1Q5yK/K//gnF/wAjF8WB/wBOunn/AMenr9UD1FXD4T+YfFj/AJLvF+lP/wBNwAD5ielfiJ+3icft9z9v+Kesv/Z6/bsc1+If7ePP7f1x/wBi7Zf+z05bHv8Agv8A8lhL/r1P84nxucYPpiv6H/2eSD+w18KD2/4Rm1/9Fiv54c5B9MV/Q7+zvgfsM/Cn/sWbX/0AVnDc/YPHP/kRYT/r6/8A0hnsvXkdqPwo4II5FBxjg1ufwuAyW54o5x6UdWzRxnn86AD+H+VLzj2pOSeOlHSgBOmQfzo7cjJo/nSjpQADGOepoB/yKQfnRglv60AKOvv6elB68HmkJ/8A10vQigAxyOaQfe5pRnvxSc9aAF79OaQDjkZPYUvfBpDjpnNACnqPWjPOcc0Z454oxxQAd+Op64pT94UmOTR3oACQR0o7DByKTHel7Y6UAHXPce9GPwNHYYHFHBNAABwfUUcZ65NKMleaTgYOKAAjjjmvwu/4LR3Aj8P/AABiIzm71Q/+OQV+6PTv9a/C3/gtJCr6P8AZM8Ldar/6BBXTQv7VWMavwM/JbwP8E9S+In7D3xj+KGjLLLffD7UNOmv4FORJp9yJUlkx6xusTH/ZL+lfpH/wSI+PUXhX4y+KP2f9fvxHp/iYHVvDayPwL+JMTwr2HmRKHHvCe5rqf+CQGjaP4o+Gn7S/hrWrRNQ0bU4NPsr+1cZWaGWK5R0P1UkV+Xvxc+Hnjb9lf/goN4j8MWmpXWj6/wCEdaFz4e1eE7ZHgP7y1uEPfdGy57Z3Cu+VqkpU2cyvFKZ9Jf8ABTP9oN/jR+3/AH3hbQbs3XgzwB5mj2Aibclxebh9smGOv7xRED6Re9fO37QXwQv/AID3nwx8Oa/vTxRrXga117WYWP8Ax7TXMsxEIHbZGkan/a3V65/wT6+CLfHr/gpR4eTV7Rr/AMJeFm/4SHxFJMpdJvLcGCFz3MkxXOeoV69p/wCCusbyf8FPNAH8C+BLIDH/AF3uDTi1Capx7CacouTPvD/gj/axXn/BNHxtbXEaz28vjq8jmjcZV1NrbgqR6EEivxZ/ay+BEvwD/b3+IHw98t00Nb03+gOwx5lhcEyQ4/3QTGfeM1+3H/BHqIRf8E3PF2Op8eXRP/gNbVwv/BYD4LHXf2e/CXx00S13an4WuhpeuOi5Z7G5f905x2jmwOeglNYQkoYhqRtKLlSTR9h/sE/GWD4q/wDBLDwFrOoX6yaz4cs20HXpZH5SWzUKsjk/3oPKkJ/2jX82n7VXxol+PX/BQf4kfEGGR7nSr3VDZaDGvP8AoUH7m3Cj/aVd/HUufWus/Z2/aj1z4KfsrftFfDm2ac/8J54eS20iVGP+hXhbyJZf9nNtLLz/AHo467b/AIJ6fs+x/HD/AIKNeGX1KzNz4M8Ghdf1sFMxyGJx9mgP+/NtOO6xvWsYeycqnQylLnUYH7z/ALMvwLj/AGff+CRll4Mu4Fi8SXPh281bxI38Rvrm3Z5EP/XNdkX/AGz96/ktmCm0iK/3F6fSv7efiAx/4UT4yX+IaFe8/wDbvJX8Qun/ADW9uH7qvX6Cow0nLmv1KrK1rdD7Q0v/AIKL/tf29rDaRfGuaO3hjEcSf2TYYVVGAP8AU+gqnrP/AAUM/a51XSb7Sb740zXOn3tu9vcw/wBlWIEkbqVZeIs8gkcV/TpoPwE+CLeDdGuG+Efg0yyWELO58L2ZLExjJJMdcx8U/gN8F4f2cPH15a/CfwdBdw+HL6SCZPDFmrxuttIVYER5BBAINZe2pWtymnJPfmP49dOi87XNPTPAuIwP++hX9hv7RHxlX9nz/gnP4t+JkcaXGpaVocMekwy8rLeTBIbcEdwHcMR3Cmv47dPka31LS8cnzoiT68iv6gP+Cl+kalrP/BFPWpbKN2jsr/Rby82doVmQMT7Auprauk5xT7mVJ2jJn87nhzw746/aO/a80fQU1R9c+IPjjXhFLqWpSk+ZNKSzzSN1CqoZsDoq4HYV+vHxC/4JA6X4f/Zl1XVPh/8AFDWNd+Imn6c1zHZanYQx2eoyIhZoU2DfEWwQhJbnAPXI/PL9gbxHpPhb/gr38EbvV7hLWzn1eaxWaRgqrLcWk0EWSemZHQfjX9Zur6tp+jeEb/XNVuEtNMsLWS6u5pDtWKKNC7sxPQAKTzRiKs6c1y6BShGUXc/jQ/Z/+NXjH9n/APav8N/Erw1dz2klhdLHrNhuITULIsBPbSr3yucZ+6wBGCK/oW/4Kb6xYa3/AMEUNV1zT5FuNN1HVNEurSVSCHjkuFdGyOOVINfzL+Jr2HVfFGvahp4JgvL6eaAY5Ku7Mox9CK/om/bi0rUNE/4Nt/B+iavE1tqdjp/hW2uonPMcsawq6n3DAinUX7yD63CD9yS6H4I/BrwT42+KP7THhj4ZeArtrLXvFc50vzTKyRLA4LTGUryYgiszDuFxX31+1z/wTivP2b/2PV+KmlfEiTxrDY3dvba7aXOlC12CdhGssJDtlQ5AIbnDA54Irxb/AIJ2sg/4LJ/BdVxn7Rf/APpvuK/cz/gpnG83/BHL4k7jhVutNP8A5OxVVSpONZRT3FCMXTcmj+Zf4SeE/HvxH+MOk/CPwFqM9reeOby30q5tluGjtrlBKJQbgL96OMqZSCDjYa/Rn9p3/gmjd/s7fsZXnxV0b4myeNDo7wDXrG50gWoCSyLF5sDK7EhXdcq3O05zxivnH9gIqv8AwWD+BQH/AEHJR/5Jz1++v/BR4yf8ObvjPgf8uNrj/wADYKmpOVOtFRHGKnTbZ+Cn/BPHxzrXgz/gr98KF0ud1svEN5LoepwhiFngnibhh32ukbj0K1+sv/BVj9oLxD8Mv2ZvDPwq8HanLpGteO/PbVr22lKTRabCFDxIw5XzXdVJHO1XHevxq/YfG3/grP8As/FuD/wmEH/oL19yf8Fk9P1KH9qb4Lau8Tf2TdeELm0hlzlTNHd73X2O2WM//qolGLxEb9gi2qTsfKv7DX7I2n/tQfEzxPN4w8VSeEfh54ajhF9LZyRLdXk8pJSCIycINqMzPg4+UAc5Ho/7c/7FfhD9mXQfCnjH4beL7nxN4N1m7bT7q01KeKa6srkIZFO+MANG6qw5AIK9wePLf2Rf2QdY/arXxrZeHfidpXgfVPD4t5JbC/tJppLqKbcBMvluvyqy7TnPLD1r7Jb/AII4/E9z5c3x58OPGDnDaJeMB+clW6ip1NZfIShzw0R9H/8ABJH47694+/Zv8XfCTxNfy6ldeB7iGTRZ55C0i6fcbsQkk5IikRgvorqOwr9fiAD6f1r81f2F/wBhzVP2XPH/AI18Yal8StN8dDX9LhsbWPR7J4oUVJTIzszO245AAxwOa/Slc7QCK82s4uo3HY64XUUmLznpkUnFKRnvgUnHFYGgdutL2455oPv1oGMZJ6UAGD6YJoGO3WijHXH6UAB9uaMkDkZpB93P60dDxQAYJJ4xmndhx3pMjigkZxQAdfb1pOM9c+lL06HNL36de9ACdF45zSdevTtS+lIOv8qADGBg07jdwfpTT19aX8cH0oAT17e9L04AwaMZGOlHc5oAXIxzg036flS0Ec0AGMj0OKXGT17U3oPejP8A+ugAIwowaOduDS8k4HPvRmgBM8kdqD146UuPXIowc5z9KAPi39vXP/DAt3/2H7H/ANDavxMU/KPpX7Z/t6n/AIwFvMf9B+x/9DavxMX/AFfpxWE9z/QfwX/5I9/9fZ/+kwP03/4JxD/ioviwf+nbT/8A0Kev1P4z6mvyw/4JxH/ioviuP+nbT/8A0Kev1O4zVU/gP5g8V/8Aku8X6U//AE3AUDJHvX4i/t4j/jPqf/sXrL/2ev25GfM5HNfiL+3hn/hv24H/AFLtl/7PVS2PoPBf/ksJf9ep/nE+N9v7uv6Hv2eR/wAYPfCoHgf8I1a5/wC+BX88o5r+h39nsf8AGEHwrz/0LVr/AOgCogfr/jl/yI8J/wBfX/6Sz2E8e4o4JAA/GlyM47U0/oK2P4YF9waTGOvegdff1pRjb70AHbGeaMkA96TjjinDBxxQAh/SgEZ4FJx07ZpeC2O1ABigHnHIo6fXNISc5zQAuOKO/v8AzpMenOKXAyKAA5xSc498Uucj2Io/lQA3tzTuM5pMcZ6UuP8A61AB1IFKevr7UnYCkHb9aAAHOaUflQfvGg5PWgA6L7UnUZ7UpAJ9KOmBjmgBc8UnQ0c+3WjgHGKADHQdBR24oPUYPFJ9B9aAF74/WvxF/wCCyuh67qfhH4E3GlaJqGqW0N9qUc8tnZyTLGzJCVVtgOCQrEZ64Nft12GBio2ijkXDruweMitIT5JcxEo8ysfiN/wRs8LeINF0H466jq2hahpdndXWmwwS3tnJCssiJMzKu8DJAZc46ZFfV37bH7B+l/tX+IfCvibRfFsPgPxppFu9lPey6cbmK/tS29UkCsrBkYttOTw7D0r9DQqxptQcZpQACOKp1Ze051oJQXLyvU+N/wBjL9kPQv2SPgVrOhRa2PFvivXb8Xet62LX7OJQi7YYUQsxVEBY8nJLsTX5Ff8ABWvwz4ovf+CjfhjUrDw1ql/pk/gi2jivLXT5ZomdLifeu5VIyNy5HuK/o+PK5NRNBG2CyBvqKdOq4T53qEoKUeU/LD/gkfoXiDRv+CcXiY61pF7pAvPHF3NaLe2rwtNGIIELqGAJG5WGfUGv0U+KXw90X4qfs5eNfhx4gRTpXiPR59PnZlz5fmIQsg90baw91Fd8irGgUDCg8Cvjf9vD46SfAX/gnH428T6bcm28V6rGNE8PMpwyXVyCvmj/AK5oHk/4CKTbqVLrdjSUY2P5MfEmj3PhzxxrWgXMsU13pd/PZTywSB43eKRo2ZWHBBK5BHFf05/8Ev8A4Ht8Jv8AgnVpvivWbE2/i7x/MutXnmJtkitMbbOI+3l5lx6zGvwC/ZJ+Cl1+0H+3t4D+HBhkutFlvRf+JJgT+60+Ah5yzdi/EY9WkFf2M2dna2Gk2tlZW6WlpbxLFBDGu1IkUYVFA6AAAAe1duKnoonNQj1Of8dW8tz8GfFlvawvcXMujXaRRRqWZ2MDgKB3JJAxX8VFl4D8cX2sWWm2fgrX5b+SVII7dNGuN7SEhQgGzru4r+39huGwdKiS3ijIKoFbOeAK5aVb2Sate5tOnztamfoMUkPgjRradDHPHYQpIrDlWEYBB981zPxRtru8/Zw8e2OnW73d/P4cvoreGJcvJI1tIqqB3JJAAruwPnJproJCOORXPfW5sfxDaT4A8bXXiPR7EeDNea+a7hgEH9jz7vM3qu3Gzrniv7O/FPgbQviB+zbqvw98W2Ru9D1rQjpuo2/RtjxbWx6Mp5B7EA13ot4lIYKAc5zgU7b+8z6101azqtO1rGMKfJc/kd/aN/Yl+Nn7OHxPvZbjQtS8U+A47ky6P4w0a1eWJow2UMwjBa3lHGQ2BkZUkVz/AIt/a7/ad+JHwXk+FfiP4p+Idf8ADc0It7mwSBRPeRjjy5pI4xLKvAyGJzjnNf2BuiMhDLkEYPuK5+28K+HbHWGv7TQtPtLwnJuIbGNJD/wILmtViVb3o3ZDo66Ox/OV+wt/wT4+Inj345+HfiT8ZPC934O+Fuj3cd9Bp2rwGG816WNt0cYhbDJBuALs4G4DaoOSR+pP/BUHQdY1z/gkT4utdD0q61W4g1nTLmWKyt2ldIkuRvfaoJ2jIyccV+hpQYzjnvSHDIVI+UjBrndWUpqT6GiglFpH8pn/AATj8I+K2/4LCfCm9k8M6tHa2Iv57ueXTZY44I/sMyb2ZlAA3Oq/VhX7h/8ABSiw1PUf+CPfxNttJ0661S7WTT5Wgs4GlcIl5EzttUE4AGSewr7rS3hjfdGoUkdQMU540eMo43AjkHpTlV5qilbYFBKLifya/wDBP7wx4qm/4K+/BS6/4RnVltbXVZ57qZ9NlVIYxaTAuzFcKASBk+or9/f+CgOlarrH/BIb4yWGl6bc6tff2ZDItvaQNLIypdQuxCqCThQScdga+yobaGD/AFcaoSP4QBUsiiSPaeQetEqvNUU7bBGCUXE/kW/Yk8K+Lbj/AIK2/AZ4PDGsGG28URXNw7aZMqQxIjs8jMVAVQOpNf0Xftg/ss6V+1L+yc3hJ7yLRvGOlXB1Dwvq0yFkt7naVMcuOfKkU7WxyPlYZK4P1tDawQMGjjVGxjKqBVnjI96c60pT5loEYKMeVn8bmu+Gv2lP2QP2iBey6b4m+Ffi+wZ44NXsomNtcx/xbJlBiniYYODkdMgGuu8T/tb/ALYHx00AeELj4leK/EVvdr5L6V4csjA11kY2OLWMM+fQnBr+uW+02y1Kxe1vrSG7tm+9DPEHQ/UEEGqmleHtD0UudJ0iy0vd977HaRw7vrtAzW31lPWUbsz9lbZn55f8EyPhh8ePhV+xVq+i/Gi3m0XT7vVvtfhbQb+bfeadbsn70SDJESu+HWPOR8xIG7FfpMSOw5pNijkDB9qDkjOOB0rilLmlc6ErKwZ9OKUnOO1HUUc8k96kYck8+tGKQctS8Yx3oAB0oxxijAx7UuMCgBM4TFGOTxzQcZ6UdG68HrQAnfrg0p5zxik4zSnrwaAAjrxQeBRjmg/dyeaADP40c5pCOeOvel6/WgAzx0o9ccGgZzzQOfpQAAZPoaOM8UZx/Sk7/wAqAF7Z9KM847UHGDkGgDHFAB+lJwelL0GaBz7AdqAD9DR+goOOvOaQcg0AKcnvSd+v4Uq/d9KOAc9jQB8Wft6j/jAi7xx/xP7H/wBCavxQQHaPpX7aft4IW/YJvvbXbE/+PtX4mgYGKwnuf6DeC7/4w9/9fZ/+kwP0y/4Jyf8AIx/FjHGLXT//AEKev1PHX1r8sP8AgnJ/yMfxXH/Trp//AKFPX6nng96un8J/MXiv/wAl3i/Sn/6bgNXk8npX4k/t4f8AJ/M/t4dsv/alftuMD3r8SP27/wDk/mb/ALF6y/8AZ6ctj3vBf/ksJf8AXqf5xPj2NfmFfvx+y1rkGu/sEfDaeBgTa6WLKYZyVkhYxkH/AL5B/GvwHRsJjNfpb+wD8V4bTVfEHwk1a6Ef2uQ6noXmNgNIFAniHuQFcD2as4fEf0L4vZRXzThR1qSvLDyU2v7tnGX3XTfkmfqYORgdaMnH86APX0peO/4Vuf55idKTnHFAzSnOaAE/nS5znmjJ5FIR2oAOc5xR79hRnng80vOelAB3FLkY703HPpxS9ePSgAI9+1Bznnp6UZGMkUo6UANp3OwE8009aXjPXmgA69e1HcGg8n0IoHP4UAJzz6UuOPVaQe1LxmgAH3uOgpKXjHoKQcjJ4oAOh5pf4qMGj070AHGc4o6GjvgDNHBB9aAA4NHfr1FJ/GKXkmgApPpwKBwBzS55z196AEAz+VL3FLg+lIc7gMUAJ3z/ADpeh60dj3FGe/agAHXmvPviZ8K/h78YPhpJ4Q+JXhPT/GHh550n+xahEWVZE+66kEFWGTyCOpr0DjA54pQecdaabTugPG/hR+z98G/glbX0fwt+Hei+DJLwBbuewtcTzqCCFaViXKggHbnGe1eynlfWk7nikB5HtQ23uAuMe1Ht296U5ycmmke2RSAXvgcUY4pO9HGODzQAuDyO/wBaO3FA+7mg5HuKAAcE+lHU88CkHIB70Z5IoAU859KMc5/OjqTjmj0zQAnpntR3peM+lCnkmgAHHHTNJ2Ipf4sCjBzxQAdVOeKOaTqT+lO42jnmgBOA2B+tH8XtSYGaU/d96AAA46d6O9Ic4z+dA6CgBe1A69e9Az2pAPlNAC8/hQT83vQc54x0pcA9TQAmeMCjGCMUEe/FGecUABIwKTgjjp3pcZHT9aP547UAGeTQOmc0n4YzS9uetAAc0Y680Dr7Uv8ACeMmgBMHHIpR9456YpvO30o7DqKAA9D60dc49KX2FKOnvQAmOB39aQUvHUUufxxQAmOM+9HGSKOo60A5zjp60AA/OjOR7jvRtzx3oHIOe1ACZ7Zpcd8ZoBAagjnj8qAAE9O4o7UuSeevrTeM5I6elAHw7+39rFvY/sXWGmO4+06n4it0iTPJEaSSMfwwPzr8Y+nNfcX7dHxTt/G37Sdp4L0m5E+keE43huGjbKSXsmDL7HYqqmfXeK+IDjZjvWE3qf6UeF+VVsp4OoQrK06rdRrspfD/AOSpP5n6Xf8ABOP/AJGX4r/9eun/APoU9fqec5r8sP8AgnHn/hJPiv8A9e2n/wDoU9fqdjnPvVw+E/j/AMV/+S6xfpT/APTcAGd3p+FfiP8At4f8n9Tc9fD1l/7PX7cDr/SvxG/bx/5P6m/7F6y/9npy2Pf8GP8AksJf9ep/nE+OFJz0re0DWtT8OeMdM1/Rb2TTdX0+5W4s7qI/NFIpyCP8OhHFc+pGOtP8zFc5/oBUhGpTcJK6ejT2a7H7x/s8/tK+GPjP4St9Ou7iHR/H9tCPt+ku4X7QQOZrfP3kPUr1XoeME/TW4EjuM1/MTaahfafq1tf6ddzWN9byCSC4t5SkkTDoysMEH3FfcHw3/by+JnhPT7fT/Gmm2vxBsY12rdTSG2vse8igq/8AwJMnua2jLTU/jHi3wbxaryxWQNSg9fZSdmvKMno15Saa7s/ZjqeOlByM8fhX5+WP/BRD4Wy2YbUvCPiixm7pGlvMPzEg/lWiP+ChXwbb/mAeLB/24wf/AB2ruj8Tl4d8axdngJ/Kz/Jn3l0wBS9DnNfB4/4KD/Bz/oA+K/8AwBg/+O0g/wCCg3wd3f8AIA8V/wDgFB/8douif+Ie8a/9AFT7l/mfd/60o+7Xwf8A8PBvg8OmgeKj/wBuUH/x2nL/AMFBfg4f+YD4rH/bjB/8doug/wCIe8a/9AFT7l/mfd2OfegZDHnmvhA/8FB/g6DgaB4rP/blB/8AHaB/wUG+Dhz/AMSDxWP+3GD/AOO0XQf8Q941/wCgCp9y/wAz7vHFKQcV8H/8PBvg5/0AfFf/AIAwf/HaT/h4R8Hcf8gDxX/4Awf/AB2i6D/iHvGv/QBU+5f5n3hg5PrR34r4PH/BQf4OH/mAeKx/24wf/HaX/h4P8HP+gD4r/wDAGD/47RdB/wAQ941/6AKn3L/M+7zjH/1qAPmwc18If8PB/g5j/kA+K/8AwBg/+O0n/Dwj4N9P7A8Wf+AMH/x2i6D/AIh7xr/0AVPuX+Z94A5yKTv1xXwj/wAPB/g3/wBAHxX/AOAMH/x2j/h4N8HCc/2D4rz/ANeMH/x2ndB/xD3jX/oAqfcv8z7vOR7ilPvxXwf/AMPB/g5/0AfFf/gDB/8AHaX/AIeDfBvOf7C8V/8AgDB/8dpcyD/iHvGv/QBU+5f5n3cOe/FGPl4r4Q/4eDfBzP8AyAfFf/gDB/8AHaD/AMFB/g4BxoPisn/ryg/+O07oP+Ie8a/9AFT7l/mfd/OOmKO5zXwh/wAPB/g5jnQfFf8A4Awf/HaP+Hg/wczj+wfFf/gDB/8AHaV0H/EPeNf+gCp9y/zPu/GF4NKD+NfB/wDw8H+DY5/sHxXn/rxg/wDjtR/8PCvg7uI/4R/xYR/14wf/AB2i6BeHvGr/AOYCp9y/zPvI/eyOtL3r4PH/AAUI+DZH/IB8Vj62MH/x2g/8FB/g720DxWf+3GD/AOO0XQf8Q941/wCgCp9y/wAz7x53Umec4z618Hj/AIKEfB0n/kAeKx/24wf/AB2nD/goN8HMf8gLxWP+3GD/AOO0XQf8Q940/wCgCp9y/wAz7vPHI/Kkxx1r4SH/AAUF+DfX+wvFY/7cYP8A47Sf8PBvg5njQfFf/gDB/wDHaLoX/EPuNP8AoAqfcv8AM+7R696U5Ge1fCB/4KD/AAcH/MC8V/8AgDB/8dph/wCChPwbx/yAfFZ/7cYP/jtF0V/xD3jX/oAqfcv8z7x6jJ6Uvc9q+D1/4KEfBw4/4kPisf8AbjB/8dpx/wCCg3wbx/yAvFf/AIAwf/HaLoX/ABD3jX/oAqfcv8z7u/Gk6kV8JD/goP8ABw/8wLxX/wCAMH/x2l/4eC/Bz/oBeKv/AABg/wDjtF0H/EPeNf8AoAqfcv8AM+7OQc9qU8CvhD/h4N8HMY/sHxX/AOAMH/x2lH/BQX4OZJ/sHxX/AOAMH/x2i6F/xD7jT/oAqfcv8z7u5YY4+lGPl9a+ET/wUG+DZ/5gXiv/AMAYP/jtKP8AgoJ8HP8AoBeKv/AGD/47RdB/xD7jT/oAqfcv8z7tHXnp60Z4r4Rb/goL8HAD/wASLxX/AOAMH/x2o/8Ah4R8HM86B4r9v9Bg/wDjtF0P/iHvGn/QBU+5f5n3jyR607sB3r4RH/BQT4NleNC8V/8AgDD/APHaU/8ABQT4N/8AQD8VH/txh/8AjtF0L/iH3Gn/AEAVPuX+Z92YJPI6UYJNfCQ/4KC/BzH/ACAfFY/7cYP/AI7Sf8PBfg4GP/Eh8V/+AMH/AMdouh/8Q941/wCgCp9y/wAz7uAHXNJ35PHrXwl/w8F+Dmf+QD4r/wDAGD/47Sj/AIKC/B09NB8V/wDgDB/8dp3Qf8Q941/6AKn3L/M+7QfmFHfJ4r4UP/BQP4Ogf8gLxV/4Awf/AB2mf8PBfg6eug+Kh/25Qf8Ax2i6D/iHvGn/AEAVPuX+Z92/xClI49a+ET/wUG+DvOdB8Vf+AUH/AMdo/wCHg3wd/wCgD4qx/wBeUH/x2i6D/iHvGn/QBU+5f5n3d2PFLzk5/Kvg/wD4eD/BzP8AyAfFf/gDB/8AHaUf8FBvg5jjQfFf/gDB/wDHaXMg/wCIe8a/9AFT7l/mfd3OOmPajqOOPavhP/h4J8HNuf7C8V/+AMH/AMdqI/8ABQn4Og/8i/4r/wDAKD/47RdB/wAQ941/6AKn3L/M+8vrzSZ/+tXwf/w8G+DpGRoHio/9uUH/AMdpv/Dwj4Og/wDIv+K//AKD/wCO0XQf8Q941/6AKn3L/M+8uMc0etfBw/4KEfBw8f2B4rA/68YP/jtP/wCHg3wdzxoPir/wCg/+O0XQf8Q941/6AKn3L/M+7v4qO3FfCR/4KC/BwDP9heK//AGD/wCO0wf8FCPg5k/8SDxX/wCAMH/x2ndB/wAQ941/6AKn3L/M+8O3XmjsATivhD/h4N8HP+gD4r/8AYP/AI7TT/wUH+Du7jQPFf1+wwf/AB2ldB/xD3jX/oAqfcv8z7x6HpxQRk+h9K+EP+Hg3wcxn+wfFf8A4BQf/HaT/h4P8Hc/8gDxX/4Awf8Ax2i6D/iHvGn/AEAVPuX+Z94dMClOMYr4O/4eEfBzGP7A8Wf+AMH/AMdoH/BQj4OdP7B8Vj/txg/+O0XQf8Q941/6AKn3L/M+8MYAo53Zr4SH/BQX4On/AJgXir/wCg/+O01v+Cg/wdU/8gDxWf8Atyg/+O0XQf8AEPeNf+gCp9y/zPu/1x37Uewr4OH/AAUJ+DxIz4f8Vj/tyg/+O0v/AA8G+DucjQPFZP8A15Qf/Had0P8A4h7xr/0AVPuX+Z94Y5wOaMEr6V8ID/goP8Hcc6D4rB/68oP/AI7R/wAPB/g5/wBAHxWP+3GD/wCO0roX/EPeNf8AoAqfcv8AM+7xn8aB6dK+Ev8Ah4L8HT00HxV/4BQf/Haaf+Cg/wAHh/zAPFZ/7coP/jtF0H/EPeNf+gCp9y/zPvDuT1FJn1HWvg8f8FB/g9/0L/isf9uUH/x2sLV/+CiXw7t7d/7F8EeI9TnwdouZILdCe2TuY4+go5kaQ8OuNqkuVYGfzsl97aR+hudp+vevh79qX9qzS/hp4cv/AAT4DvotR+ItxGYp54mDx6MpGC7noZsH5U7HlugB+J/id+238WvHtldaXoLQfD7Q5gVePSnZruRT2a4bBH/AAtfHks0ksskkjtJI7FmZjksTyST3NQ59j964O8HqtDEwxuftNR1VJO93/fe1l/Krp9Xa6aTXE9xeTXFxM89xK5eWWRizOxOSxJ5JJJJNNBJWoh3qUDisD+wEkrJH6Zf8E4/+Rj+K/wD17af/AOhT1+pxPP41+WP/AATl48R/Fj/r10//ANCnr9TcndXRD4T/ADd8Vv8AkusX6U//AE3AUeoPPpX4ift5f8n8zf8AYu2X/s9ft0D+FfiL+3l/yf1N/wBi7Zf+z1Utj6DwX/5LB/8AXqf5xPjLOMYpwJJyKTHvSgcZrmP9BmL3pc5GO1FFBNriYzQBgc07p2pD2x0pjD6HJpwbjHemYwaUfnQUPz83XFKDj60zpmkzz70EkhPXn8cUgP603PP9KM88DP0pjFLdc8U3dxjtQeeM0nXtxSEOUk98VJj5aYBjHrV2wsr/AFPVI7HTbG51K8kz5dvaQNLI2OuFUEmlqRJpJtuyRRZsA5/CowTu5/QVdvbC+sdWlstQsriwvIjiS3uYWikT6qwBFVmXbHkUDi4tJp3uMLECpl+6DWjb6Drc/hd9bTRb99GUkNqC2Uht1PTHmbdvXjrWWdyyYxxT8iVKE7qLvYSQlTjNAJIOTzWxpmh6xr179l0bSrzV7vbu8iytnnkx67UBOPesu5trqy1CW1ureW0uom2ywzRlHQ+hU8g/WlcFUhKTgmrrp1+4bg9zzQM7yc4qEs24AAkk4AHetvU9E1jRhCur6Re6RJMm+Jb20eAyL6qHAyPcU9gcoxai3q9jJd+wNIuSpNR87qlb5UI70yvQQklhT8YStTR9C13XEupNH0TUNWjtl3XDWVlJMIh6sUU4/GsxgWlZOVIOCCORS1JUoSk4pq638iEMd2B0qb+D2rVm8P6xbeHLfWJ9JvYNJuDiC+ktHWCU+iyEbWPXoaw2dhnPHtSvcIzhU+F3t2JC2DnoKN+fc1aGl6qujR6pJpd4mkytsjvXtHEDt0wJCNpPB4B7U+DTL28v47awtZr27k/1cFvE0kj/AEVQSfwo2Dnp2burL8CtkhKRGGPeul1HwJ490uwF3qvgnXtOssbvPuNInRAPUsVwB9a5kowiDryD39aW2jM6dWjWhzUpKS8mn+QxiSetGdrc/nitZ9D1uLw3DrFxol/BpMpAivpLKRbeQnptkK7T+BrKcHvVepcZxmvdd7C5+Xioyxz1rU0jRdb127nh0PRb/WZIU3yrY2ck5jX1bYDgfWs9gVmkjkUo6khlZcFSOoI7GjYSnFycU1ddOqGox3VIX5FRZBPFGG3jqcntTNdyQ57ijcMda1NQ0TWdK8gatpN7pTzx+ZCt5aPCZF/vLuAyPcViOSn3uOam9zOMo1FzRd15Dwx34NSZIHJ4qxfaXq2ly241TSb3TDOm+D7ZaSQ+avqu8DcORyKpMTQWnGaUou6JCWbkdKRepya1bbRNbufC8+s2+iahcaRCcS30VlI1vGe+6QLtH51miNsghSxJAUAZJJ6U7mSnCbai720+YhYgcUCQZHFbx8GeN2cAeDNfOen/ABJbj/4irI8A+Odm7/hC9f8A/BLcf/EUbGH1rCLepH70c4MY96jO7ee1WtS0rWtFuIk1jSL7SHkBMa31nJAXA6ld4Gce1W5tH1i10W11K80e/s9PuMfZ7u4s5EhlyMja7AK2RzwaHdam6qU7JqS12139DL3AdTipIyCOTUcqsEzit/SPB/jLXrPz9A8J6xrcBz+9sNNlmTjr8yqR+tIKlSlShz1JKK7t2MJ3+bHSjO5eBk1evdF1fSr/AOy6zpV7pF3gnyL61eBzjrw4BNZznyjzxRfoaKUJRTg7oOepNBbjg81f1LS9W0qC2fVNIvtLW5TdbteWckIlX1XcBuHI6etZecKSfu9/amiYtVFzRd0O3EuKsAYGRWjfaDrOk2lrcapo19pkN0u+2e7s3iWYYzlCwAYYI6Vm5J4ApBGUakeaDuvIY0hBIPQVGV3d624PDXiC80C41Wz0LUbzTLc/v7y3sZJIYvXc4UqPxNYmTtGKaEpwldQadt/L1HDI780p+7kmrGn6fqWrazFYaXYXWp30hPl29pbtLI2OuFUEmm39nd6fqEtlfWs1ldxNtmguIikkZ9GUgEH60aiU4ufJfXe3W3oVd3oaeDz1qAA59TVgL8nHWnsa3FLDbg1Hyefy4prHDYPX612ml+APHGtaV9t0jwbrmqWYXd59rpU0kZHqGC4IpGVWrRw8earJRXdtL8zj9/alzhcmpLu0vLLV5LK/sp7C8Q/PBcwtFIv1VgCPyqN0kIWNELuxCoqrksScAADqc9qRpzQaTT0YwMWbrTmYLXTQeBfHDxlv+EK8QYH/AFBbj/4isjUdE1/SyratoWpaTG52q97YSwBj6AuoFIwjXw9SfLGab8mjODUmSW4P1pXjMfXg0g+lPc6RwY+tOznvio+lOHvQAvenZNJRgUCGkn8aTcc04/pTRQUSAk96KaPTpQTxRcBc+9MPXNL/AJxRznpRcQA9BQepB60oHGelIR83SgBAOeeKkU5HH51H3pw6UhdT9Nv+Ccp/4qL4rg9fs2n/APoU9fqZ3xX5Yf8ABOP/AJGX4r/9eun/APoU9fqf/Ec8ntXRD4T/ADd8V/8Aku8X6U//AE3ATo3TmvxF/bwB/wCG+5/Q+HrL/wBnr9uh15r8Sf28Rj9vSYkcHw9ZY/8AH6ctj3/Bj/ksH/16n+cT4wxxSHrTifzpP4jXOf6CgOnrTs8UgHHanYwOKQCdPp6UvU03HvRzmgB3b1o6UCgjjFMYd+lJ3oNFAhehooyMYNJxnrQAqrz7Zp+OeKaOKXPPcUwHEfLxyK+//wDgnfbxy/tLeOZ3iUyw+HEEchUFk3TrnB7ZxzivgRACK/Qj/gnkBH+0D4/Ycg+Ho/8A0oFVHRn5Z4jPl4Jx1v5V/wClRPW/2+PhVBe/D7SfizptoDqGlOtjrLIvMls7fu5G/wBxztz6Se1fmr8NfBF78TPjd4d8D6TuFzqt4sLyAZ8mL70kh9lQMfwr9vJPF2h/Er4x/F/4C+JbeOQW+mwOkXQ3FncwAOR/tJIev+0tfN37J/wDuPgl4s+KHj34hKlo+kTT6bpt3Lwv2OL95NdDPZwEAPoGFW4Ju5+F8KcZ1eHuDMRgsZ/vNGMJUFvzxrJOnbvyuV2ui06H1r4w8L6N4W/Yk8UeFdLsootB07wjc2tvbFAU2JbsASOhJxuJ9Tmv54A3m2qugydo/lX77W/jeb4l/wDBO3xP40aEW8eraDqsttCBgpCBMsQPvsVSfcmvxI+D3gm5+I3x38JeBrcENqt7HFO4BPlwgbpXP0RWP5U5Waue54RyqZZgs2qY+VpUal6jbvZxUudv7nc/Vr9iTwPYfD79jl/Hmv8Al6dfeJZPtst1PhPKs1OyBS3UAnc//AxXg3/BQX4cLpvjvwx8TtOsgLfVY/7M1WRI8f6RGC0TsR1LJuXP/TIV9OftaaX4yX9kXSfh/wDC7wjqerre3MNvPFpNuXFpZ24BVTjplljA9lNadz4W8Q/G7/gmIPDXjXQ7rRfHD6OF+z6jCY5Uv7X/AFUmD2coOfSQ0NXVj8yyvO6+Fz6lxnXqrlxFedOdPmXNGk0lFtXvaNn0t7ke5+SXwDtLe6/bR+E8dzCksTeK7ENHIgZW/fLwQetfoR/wUUWP/hnj4fzGNWnHiNkWQqCwU20hIB6gEqCR7Cvz2+Bj3Cft3/Ce1eJoJo/GFmksbDBRhMAQfcHIr9Ff+ChkAf8AZm8Bu2Ds8Tc/jay1C0i7n7LxTJ/8RNyV30cZfjzH5EIvc1PHEZLlFCl2Y4VR1J7AVGWGCBX0p+yR8NX+JP7Zehi8g87QPD//ABNtR3LlW8th5MZ/3pNvHorVCV2fvGbZhQyjK62Prv3aUXJ+dlt6t6LzZ+sfwL8FaN8Ef2WPBPhe/mg07XNVlR71n+Vrm/nUyGPPcqq7B7JX5d/tjfDH/hA/2ydQ1PT7T7PoHiiH+0rcRptjjlJ2zoMcA7hvx/t19l/tdW/xg1n4wfDK2+HXg/W9csfDl2utz3VjbEwtdBwIk3Z52qrZH+3XXftieBZfiF+wuviy102W21/w6iavHbSxkTJEyAXMRXqCFO7HrHWsrONkfxlwhmlfJuIcHnWJxCl/abnGrHmTcG5+42r3V3Zq+0bo0fg/4j8FftJ/sCS+C9Ztbe2uLTTU0rWdPt1C/ZJETENxEv8ACDtV1I6MGXtX5m+EP2afF2v/ALedz8HNYiltItLuTNrOoRphfsCkETof+mqlQnu3+ya5f4DfGDVPg/8AtGaT4ogeSXQp2Frrtmh4uLVj8xA/vIfnX3GO5r90/FviXwd4E+FviH4rX1pGYoNGSWe8hhxcXUK5aGLOM4LS8A8AuaFZrXc+jzivnXhrm2IwuWRdSjj7uit+Ss2k7d7c2i+17l3oz5F/bG8feE/h7+ydZfBfQNPsxeanZxRwWCxgrptjCRiQDs5KBVPX7zdq9E+EfgvwX+zh+wo3j+/0g3+uR+HxrGu3tvAsl3OWjEnkxk/dRdwUAEDqx71+PXxA8fa18RPjJr3jTxDN5mp6ncFzGGykEY4jhX/ZRQFH0z3r9EP2ef2yfBB+Eej+APi08mk3mn2q2MGqyW5ntL2BRsUSgAlGC4U5BUgZyORQpXka5/wXnWU8G4bCYSM6/wC89piYwb5qjaV7btpWtonradtHbW8Gf8FCfCOv/ESPTPFHge88NaBcv5f9prqC3YgBH3pYwgJX125wOxr5L/az8TfB3Xf2iYL34ULa3EL2Odcu9Oi8u0uLgscFFwBu2/eZRgkjvmv0Hn/Z+/ZT+MVld6h4Ts9GivJQZGvfCWoiGWMsOGaJSUH0ZMV+aX7RH7POqfA/4pWtlJqX9teG9WjeXSdQZNkjBCA8UijgOu5eRwQQRjkVMnJb7HpcDT4IlxEnlsa2ExKg06M2+Wel29XJtpa2bW11HRn6jfHVLJP+CS/iZUtYltYvCFq0EQQbYyBFtKjoCO2K/DVZI3dmfhRnPFfun8eoEX/gkt4ti4AXwfaj9Iq/KT9mD4YH4n/tmeGdIu4PtGhafKdT1YEZVoYSGCH/AH32L+JonrZI6fCzH4fLOFcyx2IfuUqs5P0UIv73t6n6zfsy/D3TvhB+yJ4UstQMWna5rrx3upvIQryXNwAY4c9yqbUA9QfWvzu/br+HCeDf2sovFOn2og0jxZa/amMagIt3HhJl47keW/uXNfYv7ZD/ABc1Cf4e6J8LvCet6x/Z19/bN1e6bbFokmiOLeMkdx87Ee61vftOeAb34wf8E9RrkukTad4r0i1i16CyuIds8LrHm5gI7HYX49UWtGtLdj804XzXEZXxHhOIsXXjJZhOpCpFSTcE5JQbV7pXs1faKPxHVCT6CvUvgxb2837XHwwjuYkngk8UWKtHIoZWHnrwQeorzYgBVK8gjINejfBhyf2xPhWCcD/hLLD/ANHrWC1P7VzS/wDZeIa09yf/AKSz9yPjt8HdD+NXwRvPDt+0dprMGZ9F1Jky1pOBx77G+6y+nPUCvw58OeG9X8Oftn+F/CniXSjZ6rp/i2ztr60nTIyLlAevDKRgg9CCDX7S/tCfF2f4L6d4A8Rvb/a9AvPEYsdbhVcyfZmhcl0/2kIDY74I71yXxj+CWifFTxD8O/i94F+zXXiDT9RsLp7mBgE1bTxMj9ehdFyyk9sr6Y1kuq3P4n4C4mxnDeWKhmP+54pTVOfSFRXTT7KWl+iupfzHl/8AwUKtYD+zj4IuJI0aaPxIypIVG5VMD5APYHAyPYV+VfhTw3e+M/iVofhPSUMmp6vfR2dsAM4Z2A3fRRlj7A1+q3/BQxt37N3gmNf4vEh5/wC2D14R+wJ8LpNW+OmufEvU7YNp/h6D7JppdeGu5l+Zh2+SLI+sgpNc0j9P4IzqHD/hZLMZvWm6nKu8nK0V85NX8rs/T3wv4X8J+D/htoPwvtBamxh0UwQ6c4H+lQRhY5nK99xkBY+r1+JPi3Tn/Z3/AOCgUto2lx6tbeGtejv9Ot7sfu7u1J8yHJ5/gYDPZl9q+9/Gep/F1v8AgrL4b8U6Z4D8Qz+AdFVdFe6ismaCa2mH+kTA9xvYHPpEK4f/AIKGfDbzdD8I/FWwt8zWsn9kasyL/wAs3JeBz9H3r/wMVT1+R8PwLP8AsbPaOExtZVYZpSbnaSdqjcmoys7qTi7PZ3n5HeeAf25NI8efHbwt4Ktvh/f6bLrN+lqLuTVkdYS2fmKhMnp0zXuP7Qfx9j+A/hbw1qlz4an8SJq15JbiOC9EBiKIHzkqc5zivx6/Zsj3/t3/AAqL/wDQfi/k1fff/BQ5gPg18Oyev9s3GP8AvwtLm925vnnBPDeC4+y7KqNG1CtGTlHmk7tc9tb3Wy2Z8pftJftO23x28O+FdGg8GDQINO1A3Dz3N2txNIWATYpCjauCSRzkgelfoL+13BaRf8E2vEiPBGIrdrD7MmwYixPGo2j+HAJHHavxAhKy6taI3QzoP/HhX7j/ALZtvv8A+Cbvi5Yxgg2J/wDJiOiLbTufTcXZRgchzrhzAYGPJSjXk0rt6udFvVts+K/2OfgBoPxS8Rap428YWS6l4T0W4WC3sJP9Xe3RAciT1RFKkr3LDPAIP1b8Yv2wPBPwb8bTeA/DnhWTxLf6YFjvEsp47O0s2wD5QwpywHUAYHT1xd/YRt4Yf2BtOeMr50mt3jXG3ru8wAbv+Ahfwr8jfiRd3Vz+0J46a+eR7w+Ib0zGT7xP2h+tD92Ohlh8so8d8eZhSzZynQwb5YU+Zpb2vo09bNu1m21rZWP2X8CeN/hP+198A9WsdW8Pbp7UiLUdLvwpurFmBKTQzLzzg7XXHIII9fyz8T/DRvhZ+33pXgDViL+C18SWRtZ5EGLq2kmRo3I6cqcMOmQwr3z/AIJ9TXLftO+MIYWcWv8AwjJM6j7uftEewn35bH41f/bAgtB/wVP+ELxsv2iSDTvtWDzxftsz+GalrmSZWR0pcLccY3h/CTk8LOlKpGLbfJLlUtH967tON7tXP0A+OXwc0T42fA3UfCWqbbW+jJn0bUdmWsblQQrj/ZP3WXupPcCvwqh8H694P/af03wX4p0w2Wsad4htre8t5BuVv3ycjsyMCCD0IIr9t/2jPjHdfBDwT4L8WR2ov9In8Uw2OsWqqC8lq8MpcoezqVVh67cd64b41/BfQ/jdpHgb4s/D+a2vPENjNaXcFzEwC6rYiRXMZP8AfQZK5/2lPXi53a0Pz/w+4mx3DGAjSzD/AHHFc6hPpCotGn2UtL9NpLaRg/t528B/Yl013iQyQ+JbYRMVGUzHKCFPbI9K/HPTNNv9a8X6XoukwmfUr+7jtbWIDO+SRgqj8zX7Cft/ysv7E+mBcgHxVa5/79zV8ofsJ/DWPxf+0tP41v7cS6Z4Ut/NhZlyDeSgrF+Krvb/AL5qWryP0zw9zinkHhpWzKrqqcqjS7y91RXzk0vmfqd4A8PeHfh58JfCHw3tpLeJ4NNMMVu2Ab1kUGeTb/FksWP+9X4g/tFfDkfDL9rrxb4ZgtvI0l7j7dpWBhTbTZdAPZTuT/gFfoF8a7/4xRf8FIvAXifwt4B8Qap4N8KLFby3FpZlobhZz/pZXn5vkYL9Uqv+314ATVvgloHxN0+3LXmhziz1Ahefskx+Rj/uSYHt5hpzTa9D4bgTF1eH+IsLVxNdVFmcG52km41XJuPNZ6Nppa2d5tdDxr/gnnBbn9oPx/cmJDcw+HYljcj5kDXA3YPbOBn6V5d+3XsT/goRqAjjVPM0CxeQqoG5irjJ9TgDn2Fekf8ABO6R5f2gfiOqg8+HIP8A0prhP267YL+31dzE8Hw7Y/ykFJaU9T9Lwjf/ABGXEa/8uF/6TTPjbaMA96dGwMgB4pu4EkU0oQQfesj+kWuh+kf7GP7OGheKtPf4s+N9Nj1fTortoNA025QNBI8Zw9xIp4fa3yqp4yCTniva/iJ+3P4J8FfES78NeGfC1z4qttMnNtdXsN6lrb7kO1lhG1twBGM4A4445r1b9nWQW3/BLvwRcaYqpcr4YmlXyxyZsykn67v1r8KDNLeXUhk5cuS5PqTz+ta3cYo/kvKMow/iBxXmdfOm508LP2dOnzNJK8lfRp/Zu7NXbbd9D9wWs/g7+2L+zHJqi2AivlLQC6eFRqOi3QUEDePvDkHGSrqfy/Mj4JeEtQ8L/wDBVDwX4L8RW8cl/o3ixra6UpuR2jRyHAPY4Vh+FfWP/BO1buJ/ipB8x0/bYPjHy+afOB/HaBXM+LVtbb/g4I8Om2ADSatZtOAP4zYHP9KNGlI5sqdfh/Ns84aoVJSw0MPOpBN35G4J2Xb47PvZPe59p/tD/tAW/wAA/CXhvUp/Dc3iT+1rqWBY4r4QGPy0VsklWzndiuR+BX7QnhD9pi28UeGtT8HnTbuztxJcaZqbJeQXVu52lgdoHB4KkdwQa674+fBHwp8bdD8MWPizxPc+G4NKupZ7draWFDMzoFKnzBg4AB4rH8CfCX4T/sofC/xb42bU7+SA2ytqmr34E0iQqfljRI1GAWYdBycZPFaa3PxTCf6oS4ThSp06jzWUrQceffn922vK/d00V726n5OftMfDvTfhh+2L4n8LaKjRaGRFeafEzbjFFMm7ZnqQrblGecAV4KBgcda9S+NPxIk+Ln7Tvijx2LaSysb2ZYtPtpTl4reNQkYb/aIG4gd2NeXkHpWErX0P9C8ihjqWS4Wnj3esqcOfq+blV7vq77vqxpx1pO/NOxkdKb2z1qT6AXqaf+NNx39aWkAYzSAZ74pc+1LjP+NMQ3+L0ox0p2MkUpBxSGNx36+lAHFLil7etADaD+ZpaaRz6UwGnNOXH/6qMfhSgHbSFbU/TT/gnJgeJPiuP+nbT/8A0Kev1NPX8a/LL/gnGp/t74ryY+X7PYDPvumr9TB3roh8J/m54r/8l3i/Sn/6bgBOWr8h/wDgof4als/2gPBHilIsWupaI9m8nbzYJS2PrtlH5V+u+cDPr1r5R/bJ+GM/xG/Y31SfTbc3Gu+HZRq9kiLl5URSJ4x9YyTjuUFVJNo83w4zenkvGGGrVXaE24SfZTVk35KVm/JH4Un73amjrT/v/MOf60oHPSuY/wBN9hB0wTUg6A9qTHNLkgfyoEIfpzSEc8Up/rSYyKQAKQ04Djnmk/DimAg5oxkUpGMUoJ496AE28Zo5Bp38PvQelADeop1IOgxSnrjvTAepO3NfoT/wTvfP7Q3xAQnJ/wCEdjIH/bwK/PQHFdF4d8VeJPB/iFdX8Ka7feHdVWNo/tWn3DRSFT1UkdQfQ1SdmfIcUZPUz/IcRltOShKqrJvVJpp629D7g+OPxIn+E3/BZifxvaFpIbSKxi1KBDzNbPbqsqY9dp3D3UV337XP7UvgvxP+ztF4H+GniWLX7nXJV/tW4tVdVt7VcMY2LAfM7bQV9A2etfmbqWq6nrfiK81bWtQuNV1O6lMlzd3cpkllY9SzHkmqHBYnrVKVj5KhwBlLq5bisW3KtgoRgmrKM3BLlck037srtarfW60P2u+Bc4b/AII0WhlYADwnqeWJ4/5b14Z+wD8MreW/8U/FW8jDyQINH0sdSjFVknf2ODGo9i1fndZ+NvGdj8PLrwjZeLNVtPCtwxafSYr11tpCTlspnHJ6joau+HPiP438H6bqNn4X8Wap4etb5dt5FYXjxLOMY+YA9cHGetLmV0fNVuAMzWXZrhsNioxljqvPflfuw5nJxeu7vbTS3rp+g3xN/b08ReGfj54o8M+FfCWi63oWlX72kF/dXUwecx/K7YQ4xvDAY7CvWf2bP2stQ+NXxj1Lwb4j8P6d4fvV003emtYzyP55RgJEO/uFYMMejV+NkjeZKXGdxOSSeTWxoGvav4W8U2muaBqdzo+sWzFra8s5jHLEcYOGHsce9PnZ1Y/wr4YrZLLCYaioV+RJVLyvzJL3mr21a102bsfeXxC+G9r8Pv8Agtt4BubKNYNJ8Q+J7HWLZeAEeWfEygdh5qsR7MK+3P2lfgjqHx4+FGg+GtN8QweHJbDVftrz3Fo04ceU8e3CsMH5859q/ELxF418UeKvFf8Ab/iDxBf6vrvybb+5uWaZdn3drZyuO2MYrqYfjf8AGNCGPxQ8THHHOrSf40JrW552YcB8RYmeW4zD42EcTg6fJzOLabWzs730dndavXrp9dat/wAE9fE+jeDtW1aL4k6Zf3NnZyXEdq+lSQrKUUttLmQhc4xkjAr6G/Yq8GaV4A/Yo1D4kat5dtJ4gMuo3FySP3VlbhhGCf8AgMj/APAhX5a6p8X/AIq63o91p2q/EbxFfafcxmOe2m1WQpKh6qwzyD6VjQfEHxvY/DCbwXa+LNVt/CUxJl0dL1xbPk5I2ZxgnkjofSldJ3R3Znwjxhn2STy3NMwhPnqQbcafL7kb80dErty5Wrr7O+p9w6l/wUP8ZrqVz9g+H+htaea32Zp7243mPJ2lscZxjOO9fVn7Nfx+f9ovwJ4x0/xRo1jpeqafIsU9haO7xT2kyEBvn56h1Pbp61+HhYs+a6rwl4x8T+BvErax4R1+/wDDmptEYnubC4MTsh6qcdRwODQpNbjzzws4dxeVTo5bRjQr6OM7ydmmnrdvdXXludN8WfAr/C34/eMfBUx3ppd+6Wrk8vA3zxN9SjLmv13/AGjblW/4JL+J5UcEN4ZsSrA8HLwdDX4na1qt/rmt3ep6pezajqNzIZLm5uJDJJK56szHkmtO98d+ONT+HNn4Q1Hxbq174VtSpt9Jmvna2j2/dwhOMDsOg7URdr3PezzhHHZ7UyuvVrpTwk4ym7P32uRytrpdx69/LXkWErRNt5bBxx3r9dNF/ZD+BfxL/ZT8Lan8NtXfTtaayikfX4p2umnl2fvI7mIthTuJ+VdpXGOnX8lk2gDHWum8OeMfFfg3UnvfCniXU/Dl02C8mnXrw78f3gpw34g0XWzPb4nyXOM2o0XleNlhqtJ30V4z6WmuqXS91q7p9P1X+CX7HGu/DX9oXSfHGr+Pba7j0wu0dppFrJG10WUrtlZj9znJUA5IFeD/ALfnxL0TxJ8SPC3gTQL+PUpvD3nz6pNA4aOKeUKqw5HBZVUlh23Ada+UdT+Pfxp1zR5dP1b4oeI7uykGJIv7SZAw9DswSPavLFlYSEk7iTkk9TmmmoqyR8bk/BWdPiKGe5/i41qtKLjBQjypJpq7dlf4paW3e+lj9yfjx5sv/BJjxUGYfN4QtcHPByIa8p/YQ8B2nhH9mfX/AImaoY4rnXrh1inZh+5s7YkEk9syCRj7KK/LrVviP4+1f4eWfhHUvGOr3vhe1Ci30qa+drdAv3Rtz0HYHpUGneP/ABzpXw7v/CWl+LtW07wzfbvtel2966W8u4YbKg9x1x175pqSujwKfhrmdLhXEZLDFxXt66qSai/g0931vFPtpbzPunVv+Ch3jD/hLtSh0bwHod1pMd3ItlNcXlwJJIQxCMwHAJGCcetfXX7M37Q0nx68M+KbLXtHstF1vTJIy1naTPIk1rIpG/5+fvKyntyvrX4YxDYOOnfiui8P+MPFPg/Xf7T8J+Ib/wAOakYzE1zp9y0Tsh5KkjqOBwfSjndz1878KuG8ZlcsPl1FUa2nLO8nZprdX6rR6dbnX/HDwUPhz+1h438GQ4FjZaiz2ODnFvKBLCD7hHAPuKq/BhGb9sD4WAf9DZYHP/bwtefahqGo6t4hvNV1a/n1PU7qQy3N1dSmSWVz1ZmPJNS21w9tcxzwyNFNGwaN0YqysOQQRyCPWobSeh+uxwmJeTrCV581R0+WUrby5bOVr9Xra5+vP/BQaZYP2YfBwdgGPibgHv8A6PLXhH7Fv7RUuheLrb4QeML7/indQmI8O3czcWdwx/49yT0SQ/d9HOP4uPh/xb8QPGnjp7H/AIS/xVqniQWalbUahdtKIQeu0HpnHXrXKxs0LB0Yq6kFWBwQRyCD2obd7o/Lss8PcNS4LfD2YyVRtykppfDJu8ZRvrdfK6utmfrb/wAFD90X7Ofgd1H3fETHHf8A493r1nwQmn/s1/8ABL2HWr6CKXUrPR/7TvYmkwLq/uACkeR/tMicdlr8aPEHj/xn4xtbGHxb4q1TxJHZJss01G8eYQrgD5QT6Ac9ai1f4g+Odb8Faf4X1fxbqup+HLEg2mm3N67wQ44GFJ7ds5x2xV812fO0/DTGT4cwWR1sTF0qVV1Klk/fTd0lrpo2te9+mv2i3/BQ/wCI4l2/8K+8Ocf9Pdz/AI19r+Etb0/9q3/gnbqqalawWN/rNpPY3lrC5ZLG9jbMbAtzgEROCexr8LApLhs812nh/wCI3jrwfouo6d4U8W6r4dsb8YvYLC8aJJuMZIHfHGRg4pcx62e+GOUV6FOWRwjhcRTnGan7zXu9LXfk15pLZnd/AIT6d/wUB+GVnOgiuLbxPHBMoPAdSysPzBFfc/8AwUYm2/CX4ZxqcZ1i5OPpAtfldFczQXkd1BNJBdxyCSOaNyro4OQwYcgg85re8TeNPGXje8tJ/GPinU/E0tqhS2bUrtpjEp6hc9M4GamNkmj6vM+Fa2YcXYHPFVSjh4yTjZ3bala2v97r+Jz9lGDqlqxOAJ0P/jwr9yv2xH3/APBOfxWVIAZrHBz1/wBIjr8Mc4XArr9X+I3jzX/BVj4b1zxjq+r6BZbfsmn3d88kMW0YXCk9hwM5xQtLkcT8KV+IM3y3HU6qgsJUc2mm+ZNwdl5+517+Vn9s/sTfHbR/BHiHVPhl4tvo9M0bWroXOkX07hYobogI8TsfuiQBcE8Blx/FXunxq/Yi074g/FrUvHfgrxTD4avdVlE+oWd7atNbSSn78sbIQy7upXBGckEZr8g1ZjJk8jvXpek/GT4r+GtETTvDvxG8Q6PYoMLb2+qSeWo9ApJA/DFNPSzPBzjgjNI59LO+H8WsPWqq1RSjzQltr1s9FfR66prU/YD4S/Cb4f8A7J/wX8ReI/EniiCS/vFV9X1u6QQpsQHZBAmSSMliF5ZmP0A/MPxx8RpvjB/wUL0jxxsa2sp/EVhDptu5w0NrFOixg+55Y+7GvEPE3jXxl4zvUufF/irVfEs8ZzGdSvnmCHGMqCcD8BWFFcPGyurFWXBUg4IPr7Um9rbHVw9wRicsxeIzTMsT9YxleLi52tGMWlpFfJdrJJJLW/7A/wDBQQKv7Jvhnzen/CXRED1/0a4r59/Yz/aNHhHxjB8J/Ft6I/C+qXH/ABI7uZ8LYXTn/VEnpHIenYP/ALxr4n8UfEHxv41stOtPFnizVfEVpYDFnDqF40qQ8Y+UHvgYz1rlVC8H06Y7Vblrc58q8PcPR4MfD+YzVS7lJSivhbfuyV+q/HVbPX9n/wBvcR/8MT6d5o4Hie1OMf8ATOatH4K6Lp/7OH/BMyfxdq0ca30mmP4g1Mbx+9llQGCHI/2fKQY7k1+QniD4ieOfFujabp/inxbqviGx08Ysre/vGlSHjHAJ644yecU3UPiT441T4a2vg2/8WareeE7bb9n0mW9drdNpyuFJ6DsDwO1Spe9c+Zo+GmYrhnD5FUxUXTjWdSrZP3o9Irz9dLtfy6/aLf8ABRLx6ybh8O/D4bvm+uTX2V8IfHdh+1T+xVr0fiLTLbTp777Vo+s2Nq5ZIGIyjoW5+66OCe4PpX4WbMnjgGuz8LfEHxv4Givk8G+K9U8NLeqFu10+7aITAZA3AcEjJ561XO0ezn3hbkmKwSWTU44bERlGUZ3k9ns7t+qaW6R9/fsJeHp/Cn7W3xd8OX5U6lpmnLZ3G05y0V4UYj2yM/jXs/x//ZD1L42ftBSeNLPx1b+H4W0yCzNpLpTzkGPd824OvXd0x2r8hdF8V+KPDnix9d0DxBqGiawysr3tldvHMwb7wLA5OepzXbJ8cfjGhLD4o+Jsnr/xNpf8alNWsyM04J4mnxPLPcrx0KVSUIwd4X2jFPRqSs3G66rbzPafjp+yDrvwQ+EMPjSbxrZeJbH7fHazwLYtayJ5mdrLl23cjBHBA5r5JLALnqa6rxJ8QvHXjKyt7bxZ4w1fxHbW8hkgh1C/eZI2IxuCk4BxxmuLyS+M1MrPY/WMjw2dYbAKnm9eNetd+9GKirdFZW272X6v9R/2G/jrocfgNvg34p1CHTdQgupJ/D81y4SO6jkO57fceN4cswB+8GwOle4eD/2Q/DngT9sKfx9pEum6r4UvfPd9B1nT/NexkkO4NbP93huBuXIUkZ6GvxQjGxw/8QOR7V7FpXx9+MOg6HHp2lfEzxDaWUYxHENRZwoxjAL5IH41SlpZn4/n3h/mdTMcVi8hxaoLFpqrCSvFt7yTV2m229rpt2dnY/azWB8LP2cvhN4z8aJYQ+GtIu7w3+oJaoSbi4ZQiRRqOhYjCqMAFieOa/JX4M+Nr74jf8FZPCHjbWEWG+1jxW1yYlOREDG4SMf7qhV/CvoDwL+1z4B8Wfsba78P/j19v1XWfsMtmJYrNp21aMqTG5ccRzK2BubAyA2etfnDaS3Olaxb32m3U1ld20oltp4pCssTKcqwYdGHHIqpNJKx5HA3CGPwtHNcPmcZrFVE6Sqyu4yg4tJwb1aWjld7KK0aaP1O/wCCi9yIPAHwtTHztqd7gY7eTHXqH7J/xNsfjh+yNeeB/GRTVNa0e0/svVrefk3tm6FYpSO+VyjH+8ue4r8hPFPjfxd441C2vPGPibUfE11bxmOCTUbppTEpOSFz0yfSoPDni7xN4N18ar4T16+8O6mIzGbmwuGicqeqkjqOBweOKlStK9j25+G0qvBNHI51l9Yoyc4VEnZScnL1s07PzSdtEdt8bPhfefBz9ojXvA9y5uLSBxPpdyxG64tJMmJj6NgFT7qa8kzk1sa/4h13xT4pudc8S6vd67rFxjzry+mMsr4GACT2A6CscdP6Vm7XP3HL6WLo4GlDGTU6qilKSVlKSWrS83r/AJCkY6U3v70tMPWkeiPzgUdR6Ugxik70AKB07Uo96Tt60vemA8cNSkc8VH/KlzxQAuBnGeaUkgU0nB96O9IBKbn8Kd700+1ADhUgXJ9qhHrV6ytLu/1e10+wt3ur66mSG2gjGWlkchVUD1JIFAm0ldvQ/Wj/AIJ4+G5rH4B+NfE00W2PVNaS3gYjBZIIuce26Qj8DX6GcY5/CvMPg14Ah+GP7NHhLwVHtM9hYr9skH/LS4f55m/77Zh9AK9PH3j6V1RVlY/yr4wzaGecTYvH0/gnN8v+GPuxfzSTDuaayhwyMMqRggjg0ozt9+1O6jpVHxB+I37Xf7PVx8J/ivP4u8OWLH4ea5cl4jEp26bcsSWgb0RjlkPTGV7c/GgOTkV/TR4i8OaJ4t8Fal4d8R6ZBq+iX8Jhu7S5Tckin19COoI5BAIr8dv2gP2MvFvw6v73xL8O7e68YeByTI9tEpkv9NXqQyjmVB2dRnH3h3OMo9Uf3b4c+JeEzHC08qzeooYiKSjOTsqiW129p9Nfi78zsfEY70mcCm872BGGU4YEYIPoacKxP6eDqfakGe3Sn45Pf6U7aMCgY0dCAaTBzzT9vekxQMbjjrSdDipP1ph6YxTuAc59Kb1PvR6ml524oCwA/hSc59aXHFGAOO9AhMEU4dKQD60fzH60XAQ8nIpw+7700ZBqT370ANzTSpPOakxzSAck0XBaCLxweaGOWx2pccZxTcevWkFuo0A1MPugHpTcHPpTwD9adxsM8e30qNv1qUqcUxlznNFxIhHytRng9qcQTSbe3UUXHYYM7hzU2flFN2+tLjmi4twxjntSZyR6UuDTgvv0oKSAdOKO/NOC88UpGTwaLhYjbO4d6F5PoKcV96aQRRcQFuB6U0A7qX3pQKQWEGOg5pCf/r0/BPHSl28dMUXENHXmnH7tO2frS7CfWgViLnbSjpkin44puPQ0XGLuwMZwabkZNG05ox607hsH40MfTpS4IpMEtTuFrjeoPrQB82TyKdg80hpXAUtwOaaTkcHNH4dKXAC0rgNJPT0pnAPHWlJ7UmO1A7CAnIp65xnpSBCDnvTtvNAWFLGkx370u3mlA+XrRcNgzgYpM8UhBxxTP5UBYdjoaQfe4pwBo2/maLgNzngfjSgYPFLikx83pQIczEj2qMnrT9pxRs9KYJJAgwc96kLZzTOcEUvYdqLh5ikH8KUDjGetA/D86XHU4Ofai4DNvNJ360/6UYpANOM0gx1zT9uWyetBUg+tADBjNOxxSBcfT1qTHHpQA3H50Y7d6dSHg5IoAbxR6UCjFACY54p2MjOaSl6daAEOKbjLH09KeRx1qzZ2V1qGqwWNjbS3t7O4SC3giLySMeiqoBJPsKZLkkrtlPoTniv0s/Yg/Z4ubvXrP4z+MbAxafACfC9pOvMz9DdlT/CoyE9SS3YZP2ef2Ib281Cx8YfGe0NlYRsstp4XLfvJz1BuiPur/wBMhyf4iOh/VC3ggtLKG2tYUgt4kCRxxoFVFAwFAHAAAwAK2jG2rP5E8S/EvCvC1MmyapzuelSotkusYvq3s5LRLRXb0k4Bx6dqM88fnSn16GjocVqfxgJjAwTR3OKOOM0ZHrigBfrxSYG3np2oyMUmfegDwX4jfsy/Br4oXU194i8IQW+tS8vqulObO6J9WZOHP++rV8s6z/wTn8JyzyP4f+I+saehPyR32nxXO323KUJr9IMilzz1qbJn6BlfHHFmT0lSwmMmoLaLtJL0U1JL5H5bH/gnJd5yPi2gH/YtH/5Ip3/DuW6xx8Wl/wDCaP8A8kV+o2fyoz70csT6f/iK/Hn/AEF/+U6X/wAgflx/w7luv+itJ/4TJ/8Akik/4dyXWT/xdpf/AAmT/wDJFfqTu96M5JyaOWI/+Iscef8AQWv/AAXS/wDkD8tj/wAE47vOf+Ftr/4TR/8Akioz/wAE47sn/krif+Eyf/kiv1NBG7rn60buMA0csR/8RY48/wCgtf8Agul/8gflj/w7hvNv/JXE/wDCZP8A8kU5f+CcV3/0VtD/ANyyf/kiv1M3DHWjPJ560cqD/iLHHn/QWv8AwXS/+QPy2P8AwTjusf8AJWlz/wBi0f8A5IqI/wDBOK8z/wAlbT/wmT/8kV+pwPpRn3zRyoX/ABFfjz/oL/8AKdL/AOQPyzH/AATivAR/xdtD/wByyf8A5Ipf+Hcd2Sf+Ltp/4TJ/+SK/UsHHegknHajliH/EV+PP+gv/AMp0v/kD8sf+HcN71HxcT/wmT/8AJFPH/BOO8/6K2mf+xZP/AMkV+pYPvzRnjrxRyoP+Ir8ef9Bf/lOl/wDIH5a/8O5LsHn4tp/4TJ/+SKU/8E5LrP8AyVtf/CZP/wAkV+pORjrzSZ55OaOWIf8AEWOPP+gtf+C6X/yB+Wx/4JyXR4HxbTH/AGLJ/wDkikH/AATiuu3xaT/wmT/8kV+pmec0eozRyxD/AIixx5/0Fr/wXS/+QPy0/wCHcd3n/krSf+Eyf/kilH/BOW7HX4tr/wCEyf8A5Ir9Sc0bvWjliH/EWOPP+gv/AMp0v/kD8uD/AME57vaMfFpfx8NH/wCSKZ/w7lu8c/FtP/CZP/yRX6lZ7UZyM0csQ/4ixx5/0F/+U6X/AMgflr/w7iud3PxaU/8Acsn/AOSKQ/8ABOK6zgfFtB/3LJ/+SK/UvPHU0BvfmjliH/EWOPP+gtf+C6X/AMgflp/w7ivOv/C20/8ACZP/AMkUf8O47s9fi2n/AITJ/wDkiv1LzkUZwOtHLEP+Ir8ef9Bf/lOl/wDIH5Z/8O47v/orin/uWT/8kUf8O47zP/JXEP8A3LJ/+SK/UvPvRnnOaOWJX/EWOPP+gv8A8p0v/kD8tf8Ah3Jeg/8AJW0/8Jk//JFL/wAO5bwdfi2mP+xZP/yRX6lZz3xRnJAzRyxD/iLPHn/QX/5Tpf8AyB+Wx/4Jx3eOPi2o/wC5aP8A8kU3/h3HeYA/4W2mf+xZP/yRX6lA4xzShsHNHLEn/iLHHn/QX/5Tpf8AyB+WZ/4Jw3nf4uJ/4TJ/+SKX/h3Hdgf8lbXH/Ysn/wCSK/UvNGRxRyx7D/4ixx5/0Fr/AMF0v/kD8tR/wTjuiP8AkrSZ/wCxZP8A8kU7/h3Jd/8ARWl/8Jk//JFfqQTz7Uu7rzzRyxD/AIixx5/0Fr/wXS/+QPy2/wCHct52+LS/+E0f/kij/h3NeZx/wtpP/CaP/wAkV+pGfegHtRyxD/iLHHn/AEFr/wAF0v8A5A/Lb/h3Ldnp8W0/8Jk//JFN/wCHcd4eT8W0/wDCZP8A8kV+pmcN1oDHd70csRf8RX48/wCgv/ynS/8AkD8tP+Hcl3/0VtP/AAmT/wDJFIP+Ccd2f+atpj/sWT/8kV+pZPOc0Z5zmjliC8WOPF/zFr/wXS/+QPy1/wCHcd32+Laf+Eyf/kigf8E47wc/8LbT8PDJ/wDkiv1KyM5ozyaOWI/+Iscef9Ba/wDBdL/5A/LX/h3HdEcfFtf/AAmj/wDJFMP/AATivP8Aorif+Eyf/kiv1NBODg0A8GjliH/EWOPP+gtf+C6X/wAgfll/w7hvOP8Ai7if+Eyf/kik/wCHcV3/ANFcT/wmT/8AJFfqdu565ozweeKOWIv+Iscef9Bf/lOl/wDIH5YH/gnBeZ/5K4n/AITJ/wDkinr/AME47oDn4tof+5ZP/wAkV+peeetLk4xnrRyxH/xFjjz/AKC1/wCC6X/yB+Wh/wCCcV32+LaD/uWT/wDJFH/DuO7A/wCStpj/ALFk/wDyRX6l7velB5o5Yi/4ixx5/wBBf/lOl/8AIH5Z/wDDuK76/wDC21/8Jk//ACRS/wDDuO7xz8Wl/wDCZP8A8kV+pWaM59qOWIf8RX48/wCgv/ynS/8AkD8sz/wTjuyOPi2gH/Ysn/5Ipv8Aw7gu8/8AJXE/8Jk//JFfqbn0oz8uAeaOWI/+Iscef9Bf/lOl/wDIH5Z/8O4LwD/kraf+Eyf/AJIoP/BOK8P/ADVtP/CZP/yRX6nMeQM9qTI9aOWIf8RY48/6C/8AynS/+QPyy/4dw3mP+Stpz/1LJ/8Akil/4dwXf/RW1P8A3LJ/+SK/UzcKN3GM0csRf8RY48/6C1/4Lpf/ACB+W3/DuO7xj/hbSH/uWT/8kU0/8E47z/oraD/uWT/8kV+pY9qM8UuWIf8AEWOPP+gtf+C6X/yB+Wf/AA7hu88fFtP/AAmT/wDJFL/w7ivAP+Stp/4TJ/8Akiv1Kz05pQRn1p8sR/8AEWOPP+gtf+C6X/yB+Wn/AA7jvMYPxbT/AMJk/wDyRQf+Ccd5n/krif8AhMn/AOSK/UvPHXijdn+dHLEX/EV+PP8AoLX/AILpf/IH5Z/8O4rzOP8Ahbaf+Eyf/kinD/gnHeY/5K2n/hMn/wCSK/UoH3o3DnmjliP/AIixx5/0Fr/wXS/+QPy3H/BOW7H/ADVpff8A4pk//JFL/wAO5Lo/81aQf9yyf/kiv1HJGKTPvijliL/iLHHn/QWv/BdL/wCQPy2P/BOS7/6K2mP+xZP/AMkUD/gnJeZ4+LSf+E0f/kiv1KyM80u4Yo5Yh/xFjjz/AKC1/wCC6X/yB+Wv/DuS7P8AzVtP/CaP/wAkUw/8E5L3/orUf/hNH/5Ir9TM4OKM85zRyxH/AMRY48/6C1/4Lpf/ACB+WX/DuO8P/NWo/wDwmT/8kUv/AA7jven/AAttP/CZP/yRX6mZozx1o5Y9g/4ixx5/0Fr/AMF0v/kD8sh/wTivB/zVxP8AwmT/APJFSL/wTju8jPxaXHfHho//ACRX6k7uPrSE570csRPxX47f/MX/AOU6X/yB+dOgf8E7PBVtcpJ4l8f63rCKcvBZWsVmrf8AAj5hFfXfw3+Bnwt+FFuG8FeErTT79l2y6jNme8k9czPlgD6Lge1euZHc8UmfehJI+RzbjPijPKbpY7FzlB7xTUYv1jFJP5oUD8KUZB/xpueTS7uOtUfCjgeMkDFJjLelISM9aMjPNAH/2Q==" alt="MyHome DuitNow QR demonstration artwork — not a real payment code">
                            <p class="qr-caption">Demo payment — no money transferred.</p>
                        <?php else: ?>
                            <p class="qr-caption">Demo payment. No money will be transferred.</p>
                        <?php endif; ?>
                    </div>

                    <!-- COUNTDOWN -->

                    <div class="timer-box">

                        <strong>
                            Time Remaining
                        </strong>

                        <span
                            class="timer-value"
                            id="timerValue"
                            data-expires="<?= $expiresAt ?>"
                            data-persist-expiry="<?= $isExpired ? '0' : '1' ?>"
                        >

                            <?= sprintf(
                                '%02d:%02d',
                                intdiv($remaining, 60),
                                $remaining % 60
                            ) ?>

                        </span>

                    </div>

                    <!-- PAY NOW FORM -->

                    <form
                        method="POST"
                        id="paymentForm"
                    >

                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= pay_e($csrf) ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="confirm_payment"
                        >

                        <button
                            type="submit"
                            class="pay-button"
                            id="confirmButton"
                        >
                            Confirm demo payment
                        </button>

                    </form>

                </div>

            <?php endif; ?>

        </section>

        <?php if (!$isSuccess): ?>
        <aside class="card checkout-summary" aria-labelledby="checkoutSummaryTitle">
            <h2 id="checkoutSummaryTitle">Payment Summary</h2>
            <div class="checkout-summary-property">
                <h3><?= pay_e($accommodationName) ?></h3>
                <p><?= pay_e($accommodationType) ?> · <?= pay_e($roomName) ?></p>
            </div>

            <dl class="checkout-summary-details">
                <?php $monthlyStay = ($property['rental_period'] ?? '') === 'Monthly'; ?>
                <div><dt><?= $monthlyStay ? 'Move-in' : 'Check-in' ?></dt><dd><?= pay_e(pay_date($checkIn)) ?></dd></div>
                <div><dt><?= $monthlyStay ? 'Move-out' : 'Check-out' ?></dt><dd><?= pay_e(pay_date($checkOut)) ?></dd></div>
                <div><dt>Duration</dt><dd><?= pay_e($stayDuration) ?></dd></div>
                <div><dt>Guests</dt><dd><?= $guests ?> <?= $guests === 1 ? 'guest' : 'guests' ?></dd></div>
                <div><dt>Guest</dt><dd><?= pay_e($customerName) ?></dd></div>
                <div><dt>Payment method</dt><dd><?= pay_e($methodName) ?></dd></div>
                <?php if ($customerEmail !== ''): ?>
                    <div class="checkout-summary-wide"><dt>Email</dt><dd><?= pay_e($customerEmail) ?></dd></div>
                <?php endif; ?>
            </dl>

            <dl class="checkout-summary-charges">
                <div>
                    <dt><?= $isHotel ? 'Hotel booking price' : 'Accommodation price' ?></dt>
                    <dd class="summary-price"><?= pay_rm($total) ?></dd>
                </div>
                <?php if ($securityDeposit > 0): ?>
                    <div>
                        <dt>Refundable security deposit</dt>
                        <dd class="summary-price"><?= pay_rm($securityDeposit) ?></dd>
                    </div>
                <?php endif; ?>
            </dl>

            <div class="checkout-summary-total">
                <span>Total Payment</span>
                <strong><?= pay_rm($totalPayable) ?></strong>
            </div>
            <?php if ($securityDeposit > 0): ?>
                <p class="checkout-summary-deposit">The deposit is included in your total and refundable within 14 days after checkout confirmation, subject to applicable deductions.</p>
            <?php endif; ?>
        </aside>
        <?php endif; ?>

    </div>

</main>

<?php if ($isSuccess): ?>
<dialog class="mh-receipt-dialog" id="mhReceipt" aria-labelledby="mhReceiptTitle">
    <div class="mh-receipt-heading">
        <h2 id="mhReceiptTitle">MyHome Receipt</h2>
        <p>Demonstration payment receipt</p>
    </div>
    <div class="mh-receipt-content" tabindex="0" aria-label="Receipt details">
        <div class="mh-receipt-columns">
            <section class="mh-receipt-group" aria-labelledby="mhReceiptStay">
                <h3 id="mhReceiptStay">Booking details</h3>
                <dl class="mh-receipt-list">
                    <div><dt>Booking reference</dt><dd>#<?= (int)$bookingId ?></dd></div>
                    <div><dt>Accommodation</dt><dd><?= pay_e($accommodationName) ?></dd></div>
                    <div><dt>Guest</dt><dd><?= pay_e($customerName) ?></dd></div>
                    <div><dt><?= ($property['rental_period'] ?? '') === 'Monthly' ? 'Move-in' : 'Check-in' ?></dt><dd><?= pay_e(pay_date($checkIn)) ?></dd></div>
                    <div><dt><?= ($property['rental_period'] ?? '') === 'Monthly' ? 'Move-out' : 'Check-out' ?></dt><dd><?= pay_e(pay_date($checkOut)) ?></dd></div>
                </dl>
            </section>
            <section class="mh-receipt-group" aria-labelledby="mhReceiptPayment">
                <h3 id="mhReceiptPayment">Payment details</h3>
                <dl class="mh-receipt-list">
                    <div><dt>Payment ID</dt><dd>#<?= (int)$viewPaymentId ?></dd></div>
                    <div><dt>Payment reference</dt><dd><?= pay_e($reference) ?></dd></div>
                    <div><dt>Payment method</dt><dd><?= pay_e($methodName) ?></dd></div>
                    <div><dt>Payment status</dt><dd>Successful (Demo)</dd></div>
                    <div><dt>Accommodation price</dt><dd><?= pay_rm($total) ?></dd></div>
                    <?php if (!empty($checkout['discount_amount'])): ?>
                        <div><dt><?= pay_e($checkout['promotion']['name'] ?? 'Promotion') ?> savings</dt><dd>−<?= pay_rm($checkout['discount_amount']) ?></dd></div>
                    <?php endif; ?>
                    <div><dt>Security deposit</dt><dd><?= pay_rm($securityDeposit) ?></dd></div>
                    <div class="mh-receipt-total"><dt>Total paid</dt><dd><?= pay_rm($totalPayable) ?></dd></div>
                </dl>
            </section>
        </div>
        <p class="mh-receipt-note">Demo receipt only. No actual funds have been transferred.</p>
    </div>
    <form class="mh-receipt-actions" method="dialog">
        <button type="submit" class="mh-receipt-close" autofocus>Close</button>
        <a class="mh-receipt-print" href="../customer/receipt.php?id=<?= (int)$viewPaymentId ?>&amp;print=1" target="_blank" rel="noopener">Print</a>
    </form>
</dialog>
<script>
(() => {
    const receipt = document.getElementById('mhReceipt');
    document.getElementById('mhViewReceipt').addEventListener('click', () => {
        receipt.showModal();
        receipt.querySelector('.mh-receipt-content').scrollTop = 0;
    });
    receipt.addEventListener('click', event => {
        if (event.target === receipt) receipt.close();
    });
})();
</script>
<?php endif; ?>


<?php if (!$isSuccess): ?>
<div id="expiredPayment" class="mh-expiry" role="dialog" aria-modal="true" aria-labelledby="mhExpiryTitle" aria-describedby="mhExpiryMessage" <?= $isExpired ? '' : 'hidden' ?>>
  <div class="mh-expiry-card">
    <div class="mh-expiry-icon" aria-hidden="true"><svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 6v6h5"/></svg></div>
    <h2 id="mhExpiryTitle">Payment Failed</h2>
    <p id="mhExpiryMessage">Your 15-minute payment window has ended.</p>
    <a class="mh-expiry-return" href="<?= pay_e($returnUrl) ?>">Return to Booking &rarr;</a>
  </div>
</div>
<?php endif; ?>


<!-- PROCESSING OVERLAY -->

<div
    class="processing-overlay hidden"
    id="processingOverlay"
>

    <div class="processing-card">

        <svg class="mh-load-logo" viewBox="0 0 120 120" aria-hidden="true"><g fill="none" stroke="white" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"><path pathLength="100" d="M16 106 L16 24 L43 51 L77 17 L104 44"/><path pathLength="100" d="M104 24 L104 106"/></g><circle cx="60" cy="100" r="8" fill="#EC6940"/></svg>

        <h2>Processing your payment...</h2>

        <p class="payment-description">
            Please wait while we confirm your booking.
        </p>

    </div>

</div>

<script>
document.addEventListener(
    'DOMContentLoaded',
    function () {

        /* ==================================
           QR PREVIEW
        ================================== */

        const qr = document.getElementById(
            'qrPattern'
        );

        if (qr) {

            const center = qr.querySelector(
                '.qr-center'
            );

            for (let y = 0; y < 21; y++) {

                for (let x = 0; x < 21; x++) {

                    const cell = document.createElement(
                        'span'
                    );

                    cell.className = 'qr-cell';

                    const dark = (
                        (x * 13 + y * 7 + x * y * 3) % 11
                    ) < 5;

                    if (dark) {
                        cell.classList.add('dark');
                    }

                    qr.insertBefore(
                        cell,
                        center
                    );
                }
            }
        }

        /* ==================================
           COUNTDOWN TIMER
        ================================== */

        const timer = document.getElementById(
            'timerValue'
        );

        if (!timer) {
            return;
        }

        const expiresAt = Number(
            timer.dataset.expires
        ) * 1000;

        const activePayment = document.getElementById(
            'activePayment'
        );

        const expiredPayment = document.getElementById(
            'expiredPayment'
        );

        const confirmButton = document.getElementById(
            'confirmButton'
        );

        function showExpired() {
            timer.textContent = '00:00';
            document.body.classList.add('mh-expired');
            document.querySelectorAll('dialog.currency-dialog[open]').forEach(d => d.close());
            document.querySelectorAll('header, main').forEach(el => el.inert = true);
            if (confirmButton) confirmButton.disabled = true;
            if (expiredPayment) {
                expiredPayment.hidden = false;
                expiredPayment.querySelector('a').focus({preventScroll:true});
            }
        }

        function updateTimer() {

            const seconds = Math.max(
                0,
                Math.ceil(
                    (expiresAt - Date.now()) / 1000
                )
            );

            if (seconds <= 0 || timer.dataset.persistExpiry === '0') {
                showExpired();
                if (timer.dataset.persistExpiry === '1') { timer.dataset.persistExpiry = '0'; window.location.reload(); }
                return false;
            }

            const minutes = Math.floor(
                seconds / 60
            );

            const remainingSeconds = seconds % 60;

            timer.textContent =
                String(minutes).padStart(2, '0') +
                ':' +
                String(remainingSeconds).padStart(2, '0');

            return true;
        }

        document.addEventListener('keydown', function(event) {
            if (expiredPayment && !expiredPayment.hidden && event.key === 'Tab') { event.preventDefault(); expiredPayment.querySelector('a').focus(); }
        });
        updateTimer();

        const timerInterval = setInterval(
            function () {

                if (!updateTimer()) {
                    clearInterval(timerInterval);
                }

            },
            1000
        );

        /* ==================================
           PAYMENT SUBMISSION
        ================================== */

        const form = document.getElementById(
            'paymentForm'
        );

        const overlay = document.getElementById(
            'processingOverlay'
        );

        if (form) {

            form.addEventListener(
                'submit',
                function (event) {

                    if (Date.now() >= expiresAt || !expiredPayment.hidden) {

                        event.preventDefault();
                        showExpired();
                        return;
                    }

                    if (confirmButton) {
                        confirmButton.disabled = true;
                    }

                    if (overlay) {
                        overlay.classList.remove('hidden');
                        clearInterval(timerInterval);
                    }
                }
            );
        }
    }
);
</script>

<script src="../js/currency.js?v=display2"></script>
</body>
</html>
