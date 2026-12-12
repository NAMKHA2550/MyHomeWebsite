<?php
/**
 * MyHome - Create Payment
 * File: payment/create_payment.php
 *
 * Payment method selection page.
 * No 15-minute countdown on this page.
 *
 * The payment countdown begins only after
 * the customer proceeds to payment checkout.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/accommodation_helpers.php';
require_once __DIR__ . '/../includes/site_url.php';

date_default_timezone_set('Asia/Kuching');

/* ==========================================
   HELPER FUNCTIONS
========================================== */

function payment_e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function payment_rm($amount)
{
    return 'RM ' . number_format((float)$amount, 2);
}

function payment_date($date)
{
    $timestamp = strtotime((string)$date);

    return $timestamp
        ? date('d M Y', $timestamp)
        : (string)$date;
}

function payment_stop($message, $status = 400)
{
    http_response_code($status);

    $message = payment_e($message);

    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Payment | MyHome</title>
        <style>
            body {
                margin: 0;
                background: #faf7f3;
                color: #102341;
                font-family: Arial, sans-serif;
            }
            .error {
                max-width: 500px;
                margin: 100px auto;
                padding: 35px;
                background: white;
                border: 1px solid #e9e3dc;
                border-radius: 18px;
                text-align: center;
            }
            h2 {
                font-family: Georgia, serif;
            }
            p {
                color: #60728c;
                line-height: 1.7;
            }
            a {
                display: inline-block;
                margin-top: 20px;
                padding: 13px 25px;
                background: #142747;
                color: white;
                text-decoration: none;
                border-radius: 8px;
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
        <div class="error">
            <h2>Unable to Continue to Payment</h2>
            <p>' . $message . '</p>
            <a href="../auth/login.php">Sign in</a> &nbsp; <a href="../accommodation/stays.php">Return to Stays</a>
        </div>
    </body>
    </html>';

    exit;
}

/* ==========================================
   CHECKOUT SESSION VALIDATION
========================================== */

$checkout = $_SESSION['myhome_checkout'] ?? null;
if (isset($_GET['resume'])) {
    $rid = (int)$_GET['resume'];
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if (!$uid || ($_SESSION['role'] ?? '') !== 'customer') payment_stop('Please sign in.',403);
    $rs = $conn->prepare("SELECT b.*, r.checkout_token, UNIX_TIMESTAMP(r.created_at) AS started, p.payment_amount, p.security_deposit AS saved_deposit, c.full_name, c.email, c.phone_number FROM bookings b JOIN checkout_test_records r ON r.booking_id=b.booking_id AND r.customer_id=b.customer_id JOIN payments p ON p.booking_id=b.booking_id LEFT JOIN booking_contact_details c ON c.booking_id=b.booking_id WHERE b.booking_id=? AND b.customer_id=? AND b.booking_status='Pending' AND b.customer_deleted_at IS NULL AND p.payment_status='Pending' AND p.customer_deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM payments x WHERE x.booking_id=b.booking_id AND x.payment_status IN ('Successful','Paid')) ORDER BY p.payment_id DESC LIMIT 1");
    $rs->bind_param('ii',$rid,$uid); $rs->execute(); $row=$rs->get_result()->fetch_assoc(); $rs->close();
    if (!$row) payment_stop('This booking is no longer eligible for payment.',403);
    $expiry=(int)$row['started']+900;
    if (time()>=$expiry) {
        $rs=$conn->prepare("UPDATE bookings b JOIN payments p ON p.booking_id=b.booking_id SET b.booking_status='Expired', p.payment_status='Failed' WHERE b.booking_id=? AND b.customer_id=? AND b.booking_status='Pending' AND p.payment_status='Pending'");
        $rs->bind_param('ii',$rid,$uid); $rs->execute(); $rs->close();
        payment_stop('Your 15-minute payment window has expired. Please make a new booking.',403);
    }
    $room=0; $period='nightly'; $promotion=[]; $discount=0;
    foreach (['mh_booking_discounts','booking_rental_modes'] as $table) {
        $exists=$conn->query("SHOW TABLES LIKE '$table'");
        if (!$exists || !$exists->num_rows) continue;
        $rs=$conn->prepare("SELECT * FROM $table WHERE booking_id=? LIMIT 1"); $rs->bind_param('i',$rid); $rs->execute(); $extra=$rs->get_result()->fetch_assoc(); $rs->close();
        if ($table==='mh_booking_discounts') { $room=(int)($extra['room_type_id']??0); $discount=(float)($extra['discount_amount']??0); $promotion=['name'=>$extra['promotion_name']??'', 'type'=>$extra['promotion_type']??'none','percent'=>$extra['discount_percent']??0]; }
        else $period=strtolower($extra['rental_period']??'nightly');
    }
    $rt=$row['checkout_token'];
    $old=$checkout['token']??'';
    if ($old===$rt) { $room=(int)($checkout['room_id']??$room); $period=$checkout['rental_mode']??$period; }
    $guest=$old===$rt?($checkout['guest_details']??[]):[];
    $guest=array_merge($guest,['full_name'=>$row['full_name'],'email'=>$row['email'],'phone'=>$row['phone_number'],'customer_id'=>$uid]);
    $_SESSION['myhome_checkout']=['token'=>$rt,'accommodation_id'=>(int)$row['accommodation_id'],'room_id'=>$room,'rental_mode'=>$period,'checkin'=>$row['check_in'],'checkout'=>$row['check_out'],'guests'=>(int)$row['number_of_guests'],'quoted_total'=>(float)$row['total_price'],'guest_details'=>$guest,'promotion'=>$promotion,'discount_amount'=>$discount,'resume_booking_id'=>$rid,'saved_deposit'=>(float)$row['saved_deposit'],'saved_amount'=>(float)$row['payment_amount']];
    $_SESSION['myhome_checkout_open']=$rt;
    $_SESSION['myhome_payment_checkout']=['booking_token'=>$rt,'started_at'=>(int)$row['started'],'expires_at'=>$expiry,'csrf'=>bin2hex(random_bytes(32)),'resuming'=>true];
    header('Location: create_payment.php',true,303); exit;
}


if (!is_array($checkout)) {
    payment_stop(
        'Please complete your booking and calculate '
        . 'the total price before proceeding to payment.'
    );
}

$requiredFields = [
    'accommodation_id',
    'room_id',
    'checkin',
    'checkout',
    'guests',
    'quoted_total',
    'token'
];

foreach ($requiredFields as $field) {
    if (!array_key_exists($field, $checkout)) {
        payment_stop(
            'Incomplete booking information. '
            . 'Please calculate your booking again.'
        );
    }
}

/* ==========================================
   RETURN TO BOOKING
========================================== */

$bookingParams = [
    'id'       => (int)$checkout['accommodation_id'],
    'rental_mode' => $checkout['rental_mode']??'nightly',
    'room'     => (int)$checkout['room_id'],
    'checkin'  => (string)$checkout['checkin'],
    'checkout' => (string)$checkout['checkout'],
    'guests'   => (int)$checkout['guests']
];

$returnToBooking = '../booking/booking.php?' .
    http_build_query($bookingParams);

/* ==========================================
   CHECKOUT TOKEN VALIDATION
========================================== */

$token = (string)$checkout['token'];
$priorSession = $_SESSION['myhome_payment_checkout'] ?? [];
$samePayment = $token !== '' && ($priorSession['booking_token'] ?? '') === $token;
$resuming = $samePayment && !empty($checkout['resume_booking_id']) && !empty($priorSession['resuming']);
$lockedPayment = $samePayment && !empty($priorSession['started_at']) && !empty($priorSession['expires_at']);
if ($lockedPayment && time() >= (int)$priorSession['expires_at']) {
    payment_stop('Your 15-minute payment window has expired. Please make a new booking.', 403);
}

if ($token === '') {
    payment_stop('Invalid booking session.', 403);
}

/*
 * The booking page sends checkout_token by POST.
 * After verification, redirect to GET to prevent
 * accidental form resubmission.
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['checkout_token'])) {

    $submittedToken = $_POST['checkout_token'];

    if (
        !is_string($submittedToken) ||
        !hash_equals($token, $submittedToken)
    ) {
        payment_stop('Invalid checkout request.', 403);
    }

    $_SESSION['myhome_checkout_open'] = $token;

    header('Location: create_payment.php', true, 303);
    exit;
}

if (
    !isset($_SESSION['myhome_checkout_open']) ||
    !hash_equals(
        $token,
        (string)$_SESSION['myhome_checkout_open']
    )
) {
    payment_stop(
        'Please use Proceed to Payment '
        . 'from your booking page.',
        403
    );
}

/* ==========================================
   LOAD ACCOMMODATION
========================================== */

$accommodationId = (int)$checkout['accommodation_id'];

$accommodation = property_row($accommodationId);
if($accommodation)$accommodation=mh_apply_rate($accommodation,$checkout['rental_mode']??'nightly');

if (!$accommodation) {
    payment_stop(
        'This accommodation is no longer available.'
    );
}

$rentalTerms = mh_booking_terms(rental_terms($accommodationId),$accommodation);

$isMonthly = (
    ($accommodation['rental_period'] ?? '') === 'Monthly'
);

$hasRooms = has_room_types(
    $accommodation['accommodation_type']
);

$accommodationName =
    (string)$accommodation['accommodation_name'];

$accommodationType =
    (string)$accommodation['accommodation_type'];

/* ==========================================
   LOAD ROOM
========================================== */

$roomId = (int)$checkout['room_id'];

$selectedRoom = null;

if ($hasRooms) {

    foreach (property_rooms($accommodationId) as $room) {

        if (
            (int)$room['room_type_id'] === $roomId &&
            (int)$room['room_count'] > 0
        ) {
            $selectedRoom = $room;
            break;
        }
    }

    if (!$selectedRoom) {
        payment_stop(
            'The selected room is no longer available.'
        );
    }
}

$roomName = $selectedRoom
    ? (string)$selectedRoom['room_name']
    : 'Entire Accommodation';

/* ==========================================
   BOOKING DETAILS
========================================== */

$checkIn = (string)$checkout['checkin'];
$checkOut = (string)$checkout['checkout'];

$guests = (int)$checkout['guests'];

$start = mh_date_object($checkIn);
$end = mh_date_object($checkOut);

if (
    !$start ||
    !$end ||
    $checkIn < date('Y-m-d') ||
    $end <= $start
) {
    payment_stop('Invalid booking dates.');
}

$maxGuests = max(
    1,
    (int)($accommodation['max_guests'] ?? 1)
);

if ($selectedRoom) {
    $maxGuests = min(
        $maxGuests,
        max(1, (int)$selectedRoom['max_guests'])
    );
}

if ($guests < 1 || $guests > $maxGuests) {
    payment_stop('Invalid number of guests.');
}

/* ==========================================
   RECALCULATE PRICE
========================================== */

try {

    $rate = $selectedRoom
        ? $selectedRoom['price']
        : $accommodation['rental_price'];

    // Use the original server-side room rate without payment-package adjustments.

    $subtotal = 0;
    $surcharge = 0;
    $total = 0;

    $weekendCount = 0;
    $holidayCount = 0;

    $weekendAmount = 0;
    $holidayAmount = 0;

    if ($resuming || $lockedPayment) {
        $total=(float)$checkout['quoted_total']; $mhDiscountAmount=(float)($checkout['discount_amount']??0); $mhPromotion=$checkout['promotion']??[]; $subtotal=$total;
        $durationCount=$isMonthly?max(1,((int)$end->format('Y')-(int)$start->format('Y'))*12+(int)$end->format('n')-(int)$start->format('n')):(int)$start->diff($end)->days;
        $durationText=$durationCount.($isMonthly?' month(s)':' night(s)');
    } elseif ($isMonthly) {

        $quote = mh_monthly_quote(
            $accommodation,
            $rate,
            $checkIn,
            $checkOut,
            $roomId,
            (int)($_SESSION['user_id']??0)
        );

        $durationCount = (int)$quote['months'];

        // Monthly bookings use the same fixed limits as the booking form.
        $rentalTerms['minimum_units'] = 1;
        $rentalTerms['maximum_units'] = 24;

        rental_check_duration(
            $rentalTerms,
            $durationCount
        );

        $subtotal = (float)$quote['total'];
        $mhDiscountAmount=(float)($quote['discount_amount']??0);
        $mhPromotion=$quote['promotion']??[];
        $total = (float)$quote['total'];

        $durationText = $durationCount . ' month(s)';

    } else {

        $quote = mh_nightly_quote(
            $accommodation,
            $rate,
            $checkIn,
            $checkOut,
            $roomId,
            (int)($_SESSION['user_id']??0)
        );

        $durationCount = (int)$quote['nights'];

        rental_check_duration(
            $rentalTerms,
            $durationCount
        );

        $subtotal = (float)$quote['base_total'];
        $mhDiscountAmount=(float)($quote['discount_amount']??0);
        $mhPromotion=$quote['promotion']??[];
        $total = (float)$quote['total'];

        foreach ($quote['rows'] as $day) {

            $extra = (float)$day['surcharge'];

            $surcharge += $extra;

            if (abs($extra - 30) < 0.01) {
                $holidayCount++;
                $holidayAmount += $extra;

            } elseif (abs($extra - 20) < 0.01) {
                $weekendCount++;
                $weekendAmount += $extra;
            }
        }

        $durationText = $durationCount . ' night(s)';
    }

    if (
        $durationCount < 1 ||
        $total <= 0 ||
        abs($total - (float)$checkout['quoted_total']) > 0.02
    ) {
        throw new RuntimeException(
            'Your booking price has changed. '
            . 'Please calculate the price again.'
        );
    }

} catch (Throwable $exception) {
    payment_stop($exception->getMessage());
}

/* ==========================================
   REFUNDABLE HOTEL SECURITY DEPOSIT
========================================== */

$isHotel = strtolower(trim($accommodationType)) === 'hotel';
$securityDeposit = 0.00;

if ($isMonthly) {
    $securityDeposit = 1000.00;
} elseif ($isHotel) {
    if ((float)$rate < 250) {
        $securityDeposit = 200.00;
    } elseif ((float)$rate < 350) {
        $securityDeposit = 300.00;
    } elseif ((float)$rate < 450) {
        $securityDeposit = 400.00;
    } else {
        $securityDeposit = 500.00;
    }
}

$totalPayable = $total + $securityDeposit;
if ($resuming) { $securityDeposit=(float)$checkout['saved_deposit']; $totalPayable=(float)$checkout['saved_amount']; } elseif ($lockedPayment && isset($priorSession['security_deposit'], $priorSession['amount'])) { $securityDeposit=(float)$priorSession['security_deposit']; $totalPayable=(float)$priorSession['amount']; }

/* ==========================================
   CUSTOMER INFORMATION
========================================== */

/* Account information comes from the authenticated customer, not the browser. */
$customerId = (int)($_SESSION['user_id'] ?? 0);
if ($customerId < 1 || ($_SESSION['role'] ?? '') !== 'customer') {
    payment_stop('Please sign in as a guest to continue.', 403);
}
$accountStmt = $conn->prepare('SELECT full_name, email, phone_number, profile_image FROM users WHERE user_id = ? LIMIT 1');
$accountStmt->bind_param('i', $customerId);
$accountStmt->execute();
$accountRow = $accountStmt->get_result()->fetch_assoc();
$accountStmt->close();
if (!$accountRow) {
    payment_stop('Guest account not found.', 403);
}
$accountDisplayName = trim((string)$accountRow['full_name']);
$guestDetails = $checkout['guest_details'] ?? [];
if (!is_array($guestDetails) || (int)($guestDetails['customer_id'] ?? 0) !== $customerId) $guestDetails = [];
$customerName = trim((string)($guestDetails['full_name'] ?? ''));
$customerEmail = trim((string)($guestDetails['email'] ?? ''));
$customerPhone = trim((string)($guestDetails['phone'] ?? ''));
$country = trim((string)($guestDetails['country'] ?? ''));
$hasCustomerDetails = $customerName !== '' && filter_var($customerEmail, FILTER_VALIDATE_EMAIL) && $customerPhone !== '' && ($country !== '' || $resuming);
$identityType = (string)($guestDetails['id_type'] ?? 'NRIC');
$identityNumber = trim((string)($guestDetails['id_number'] ?? '')); // Server-side only.
$nationality = (string)($guestDetails['nationality'] ?? 'Malaysian');
$identityReady = (int)($guestDetails['customer_id'] ?? 0) === $customerId && ($guestDetails['agree_terms'] ?? false) === true && in_array($identityType, ['NRIC','Passport','Other'], true) && mb_strlen($identityNumber) >= 4 && mb_strlen($identityNumber) <= 30 && in_array($nationality, ['Malaysian','Singaporean','Indonesian','Bruneian','Filipino','Chinese','Indian','Other'], true);
$identityReady = $identityReady || $resuming;
$maskedIdentity = str_repeat('•', 8) . mb_substr($identityNumber, -min(4, max(0, mb_strlen($identityNumber)-2)));


/* ==========================================
   PAYMENT METHOD LOGOS
========================================== */

$methods = [
    [
        'id' => 'duitnow',
        'name' => 'DuitNow QR',
        'description' =>
            'Scan and pay using a supported banking or eWallet app.',
        'icon' => 'duitnow.png'
    ],
    [
        'id' => 'tng',
        'name' => "Touch 'n Go eWallet",
        'description' =>
            "Pay using Touch 'n Go eWallet.",
        'icon' => 'tng.png'
    ],
    [
        'id' => 'boost',
        'name' => 'Boost eWallet',
        'description' =>
            'Pay using Boost eWallet.',
        'icon' => 'boost.png'
    ],
    [
        'id' => 'card',
        'name' => 'Debit / Credit Card',
        'description' =>
            'Pay using Visa or Mastercard.',
        'icon' => 'visa.png',
        'icon2' => 'mastercard.png'
    ],
    [
        'id' => 'fpx',
        'name' => 'Online Banking (FPX)',
        'description' =>
            'Pay through a supported Malaysian bank.',
        'icon' => 'fpx.png'
    ]
];

$acceptedFacts=stay_facts($accommodationId);$acceptedLabels=explode(', ',(string)$acceptedFacts['payment_methods']);
$knownPaymentNames=['Visa','Mastercard','DuitNow QR','Touch n Go eWallet','Online Banking'];
if(array_intersect($acceptedLabels,$knownPaymentNames)){
 $allowedIds=[];if(array_intersect($acceptedLabels,['Visa','Mastercard']))$allowedIds[]='card';if(in_array('DuitNow QR',$acceptedLabels,true))$allowedIds[]='duitnow';if(in_array('Touch n Go eWallet',$acceptedLabels,true))$allowedIds[]='tng';if(in_array('Online Banking',$acceptedLabels,true))$allowedIds[]='fpx';
 $methods=array_values(array_filter($methods,fn($m)=>in_array($m['id'],$allowedIds,true)));
}

/* ==========================================
   ACCOMMODATION PHOTO
========================================== */

$propertyImage = '';

if (function_exists('property_images')) {

    $images = property_images($accommodationId);

    if (!empty($images)) {

        $firstImage = reset($images);

        $rawImagePath = '';

        if (is_array($firstImage)) {
            $rawImagePath = (string)(
                $firstImage['image_path'] ??
                $firstImage['image_url'] ??
                ''
            );
        } elseif (is_string($firstImage)) {
            $rawImagePath = $firstImage;
        }

        $rawImagePath = str_replace(
            '\\',
            '/',
            trim($rawImagePath)
        );

        if (
            preg_match(
                '~^https?://~i',
                $rawImagePath
            )
        ) {

            $propertyImage = $rawImagePath;

        } elseif ($rawImagePath !== '') {

            $rawImagePath = ltrim($rawImagePath, '/');

            if (
                stripos(
                    $rawImagePath,
                    'MyHomeWebsite/'
                ) === 0
            ) {
                $rawImagePath = substr(
                    $rawImagePath,
                    strlen('MyHomeWebsite/')
                );
            }

            if (
                strpos($rawImagePath, 'payment/') === 0
            ) {
                $rawImagePath = substr(
                    $rawImagePath,
                    strlen('payment/')
                );
            }

            $propertyImage = myhome_url($rawImagePath);
        }
    }
}

/* ==========================================
   PAYMENT CHECKOUT SESSION
========================================== */

/*
 * A fresh booking token represents a new
 * payment attempt.
 *
 * No countdown starts here.
 * The next page will create the 15-minute
 * payment window after validation.
 */

if (
    isset($_SESSION['myhome_payment_checkout']) &&
    is_array($_SESSION['myhome_payment_checkout']) &&
    (
        $_SESSION['myhome_payment_checkout']['booking_token']
        ?? ''
    ) !== $token
) {
    unset($_SESSION['myhome_payment_checkout']);
}

/* ==========================================
   PROCEED TO PAYMENT
========================================== */

$paymentError = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['payment_method'])
) {

    $submittedToken = $_POST['payment_token'] ?? '';
    $selectedMethod = $_POST['payment_method'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($token, $submittedToken)
    ) {
        payment_stop('Invalid payment request.', 403);
    }

    $allowedMethods = array_column($methods, 'id');

    if (
        !is_string($selectedMethod) ||
        !in_array($selectedMethod, $allowedMethods, true)
    ) {
        $paymentError = 'Please select a valid payment method.';

    } elseif (!$hasCustomerDetails) {
        $paymentError = 'Please complete your name, email and phone number in Personal Information (Step 2).';
    } else {
        $validNationalities = ['Malaysian', 'Singaporean', 'Indonesian', 'Bruneian', 'Filipino', 'Chinese', 'Indian', 'Other'];
        if (!$resuming && (!in_array($identityType, ['NRIC', 'Passport', 'Other'], true) ||
            mb_strlen($identityNumber) < 4 || mb_strlen($identityNumber) > 30 ||
            !in_array($nationality, $validNationalities, true))) {
            $paymentError = 'Please enter a valid IC/Passport number and region.';
        } elseif (!$resuming && (($guestDetails['agree_terms'] ?? false) !== true || (int)($guestDetails['customer_id'] ?? 0) !== $customerId)) {
            $paymentError = 'Please accept the booking terms and privacy policy.';
        } else {
        // Identity is held in the checkout session only; never placed in a URL.
        $_SESSION['myhome_checkout']['guest_details'] = [
            'full_name' => $customerName,
            'email' => $customerEmail,
            'phone' => $customerPhone,
            'id_type' => $identityType,
            'id_number' => $identityNumber,
            'nationality' => $nationality,
            'country' => $country,
            'agree_terms' => true,
            'customer_id' => $customerId
        ];

        /*
         * Store the chosen method.
         * The timer starts on payment_checkout.php,
         * not on this page.
         */

        $priorPayment = $_SESSION['myhome_payment_checkout'] ?? [];
        $_SESSION['myhome_payment_checkout'] = [
            'booking_token' => $token,
            'payment_method' => $selectedMethod,
            'amount' => $totalPayable,
            'accommodation_total' => $total,
            'security_deposit' => $securityDeposit,
            'accommodation_id' => $accommodationId,
            'created_at' => time()
        ];

        if (($priorPayment['booking_token'] ?? '') === $token && !empty($priorPayment['expires_at'])) {
            foreach (['started_at','expires_at','csrf','resuming'] as $key) if (isset($priorPayment[$key])) $_SESSION['myhome_payment_checkout'][$key]=$priorPayment[$key];
        }
        header(
            'Location: payment_checkout.php',
            true,
            303
        );
        exit;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<?php require_once __DIR__ . '/../includes/loading_head.php'; ?>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>Complete Payment | MyHome</title>

<style>

:root {
    --navy: #102341;
    --gold: #f1c474;
    --cream: #faf7f3;
    --white: #ffffff;
    --muted: #65748c;
    --border: #e9e3dc;
    --soft: #f4f6fa;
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

button,
input {
    font: inherit;
}

/* HEADER */

.header {
    height: 64px;
    background: white;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 5%;
}

.logo {
    font-family: Georgia, serif;
    font-size: 30px;
    font-weight: bold;
}

.back {
    font-size: 12px;
    font-weight: bold;
}

/* PAGE */

.container {
    max-width: 1190px;
    margin: auto;
    padding: 28px 20px 50px;
}

.eyebrow {
    color: #ad762a;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 1px;
}

h1 {
    font-family: Georgia, serif;
    font-size: 37px;
    margin: 8px 0;
}

.subtitle {
    color: #536782;
    margin-bottom: 25px;
}

/* TWO COLUMNS */

.layout {
    display: grid;
    grid-template-columns: 1.05fr .95fr;
    gap: 18px;
    align-items: start;
}

.left {
    display: grid;
    gap: 15px;
}

/* CARDS */

.card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 20px;
    box-shadow: 0 5px 20px rgba(20,35,65,.035);
}

.card h2 {
    font-family: Georgia, serif;
    font-size: 22px;
    margin: 0 0 15px;
}

.small {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.6;
}

/* STAY DETAILS */

.hotel-row {
    display: flex;
    align-items: center;
    gap: 15px;
    background: #f5f7fa;
    border-radius: 12px;
    padding: 10px;
    margin-bottom: 13px;
}

.hotel-image {
    width: 130px;
    height: 75px;
    object-fit: cover;
    border-radius: 9px;
    flex-shrink: 0;
}

.hotel-placeholder {
    width: 130px;
    height: 75px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: var(--navy);
    color: var(--gold);
    font-family: Georgia, serif;
    font-size: 25px;
    flex-shrink: 0;
}

.hotel-name {
    font-family: Georgia, serif;
    font-size: 20px;
    font-weight: bold;
}

.hotel-type {
    color: #526783;
    margin-top: 5px;
}

.stay-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 9px;
}

.stay-box {
    background: #f5f7fa;
    border-radius: 10px;
    padding: 12px 10px;
}

.stay-label {
    display: block;
    color: #5d6d85;
    font-size: 11px;
    margin-bottom: 7px;
}

.stay-value {
    font-weight: bold;
    font-size: 12px;
    overflow-wrap: anywhere;
}

.stay-time {
    display: block;
    margin-top: 4px;
    font-size: 12px;
    line-height: 1.4;
}

/* CONTACT INFORMATION */

.contact-row {
    display: grid;
    grid-template-columns: 160px 1fr;
    gap: 12px;
    padding: 12px 14px;
    margin-top: 7px;
    background: #f5f7fa;
    border-radius: 10px;
}

.contact-label {
    font-weight: bold;
}

.contact-value {
    overflow-wrap: anywhere;
}

/* PAYMENT METHODS */

.method-list {
    display: grid;
    gap: 8px;
    margin-top: 15px;
}

.method {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 12px 14px;
    border: 1px solid #dfe4ec;
    border-radius: 11px;
    cursor: pointer;
    transition: .15s;
}

.method:hover {
    border-color: #d6aa5a;
}

.method:has(input:checked) {
    background: #fff7e9;
    border-color: #e3b35e;
}

.method input {
    accent-color: var(--navy);
    width: 17px;
    height: 17px;
    flex-shrink: 0;
}

.method-icon {
    width: 58px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: white;
    border-radius: 8px;
    flex-shrink: 0;
    overflow: hidden;
}

.payment-logo {
    width: 100%;
    height: 100%;
    object-fit: contain;
    padding: 3px;
}

.card-logos {
    display: flex;
    align-items: center;
    gap: 3px;
    width: 100%;
}

.card-logos .payment-logo {
    width: 50%;
    height: 35px;
    padding: 1px;
}

.method-title {
    font-weight: bold;
    font-size: 13px;
}

.method-description {
    color: var(--muted);
    font-size: 11px;
    margin-top: 4px;
}

/* SUMMARY */

.summary {
    padding: 0;
    overflow: hidden;
}

.summary-header {
    display: flex;
    gap: 15px;
    align-items: center;
    background: var(--navy);
    color: white;
    padding: 17px 20px;
}

.summary-header img,
.summary-image-placeholder {
    width: 115px;
    height: 72px;
    border-radius: 10px;
    object-fit: cover;
    flex-shrink: 0;
}

.summary-image-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #314461;
    color: var(--gold);
    font-family: Georgia, serif;
    font-size: 23px;
}

.summary-hotel-name {
    font-family: Georgia, serif;
    font-size: 20px;
    font-weight: bold;
}

.summary-hotel-type {
    font-size: 12px;
    margin-top: 7px;
}

.summary-body {
    padding: 20px;
}

.summary-body h2 {
    font-family: Georgia, serif;
    font-size: 22px;
    margin: 0 0 18px;
}

.price-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 12px 0;
    border-bottom: 1px solid #e5e8ed;
}

.price-row strong {
    white-space: nowrap;
}

.price-description {
    font-size: 11px;
    color: var(--muted);
    margin-top: 5px;
}

.extra-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-top: 10px;
    padding-left: 13px;
    color: #526783;
    font-size: 11px;
}

.total-box {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 17px;
    padding: 18px;
    border-radius: 11px;
    background: #ffedce;
    font-size: 16px;
    font-weight: bold;
}

.total-box strong {
    font-size: 25px;
}

/* PAYMENT BUTTON */

.pay-btn {
    width: 100%;
    padding: 16px;
    margin-top: 18px;
    background: var(--gold);
    border: none;
    border-radius: 10px;
    color: var(--navy);
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

.pay-btn:hover:not(:disabled) {
    background: #eab65e;
}

.pay-btn:disabled {
    opacity: .7;
    cursor: not-allowed;
}

/* NOTICES */

.notice {
    margin-top: 18px;
    padding: 15px;
    background: #f3f5f8;
    border-radius: 11px;
    font-size: 12px;
    line-height: 1.8;
}

.notice ul {
    margin: 7px 0 0;
    padding-left: 19px;
}

.gateway-note {
    margin-top: 13px;
    color: #8b6227;
    font-size: 11px;
    text-align: center;
    line-height: 1.6;
}

.payment-error {
    padding: 14px;
    margin-bottom: 15px;
    background: #fff0f1;
    border: 1px solid #f0b1b7;
    border-radius: 10px;
    color: #a52535;
    font-size: 12px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media (max-width: 900px) {
    .layout {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .stay-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .contact-row {
        grid-template-columns: 1fr;
        gap: 5px;
    }

    h1 {
        font-size: 30px;
    }

    .total-box strong {
        font-size: 20px;
    }
}


</style>
<style id="myhome-glass-payment">
html{min-height:100%;background:#302321}body{min-height:100vh;color:#fff;background:linear-gradient(rgba(20,12,15,.24),rgba(20,12,15,.24)),url('../assets/mount-kinabalu.png') center/cover fixed no-repeat;font-family:Arial,sans-serif;font-size:14px}
.mh-step2-hero{border-bottom:1px solid #ffffff35}.mh-step2-nav{height:74px;display:grid;grid-template-columns:1fr auto 1fr;align-items:center;padding:0 5.5%;gap:20px}.mh-step2-logo img{width:auto;height:29px;max-width:145px;object-fit:contain}.mh-step2-links{display:flex;gap:5px;align-items:center;border:1px solid #ffffff60;border-radius:35px;background:#ffffff20;backdrop-filter:blur(12px);padding:7px}.mh-step2-links a,.mh-step2-links span{padding:9px 16px;border-radius:25px}.mh-step2-links .active{background:#ffffff35;font-weight:700}.mh-step2-account{justify-self:end;display:flex;align-items:center;gap:15px}.mh-step2-user{border:1px solid #ffffff60;border-radius:25px;padding:10px 16px}
.container{max-width:1600px;width:92%;padding:30px 0 55px;display:grid;grid-template-columns:112px minmax(0,1fr);gap:20px;align-items:start}.mh-page-heading{grid-column:2}.mh-page-heading h1{font-size:clamp(30px,3vw,48px);margin:18px 0 0;color:white}.mh-step2-back{margin:0;text-decoration:underline}.layout{grid-column:2;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:18px;align-items:start}.mh-progress{grid-column:1;grid-row:2;position:sticky;top:24px;margin-top:16px;border:1px solid #ffffff55;border-radius:34px;padding:22px 8px;display:flex;flex-direction:column;align-items:center;gap:10px;text-align:center;background:rgba(255,255,255,.09);backdrop-filter:blur(20px)}.mh-progress .step{display:flex;flex-direction:column;align-items:center;gap:8px;font-size:12px;line-height:1.35}.mh-progress .num{display:grid;place-items:center;width:36px;height:36px;border-radius:50%;border:1px solid #ffffff80;font-size:17px;font-weight:bold}.mh-progress .done .num,.mh-progress .current .num{background:#fff;color:#251d1b}.mh-progress .connector{height:20px;width:1px;background:#ffffff55}.mh-progress .future{opacity:.8}
.left,.summary{background:rgba(255,255,255,.09);border:1px solid #ffffff60;border-radius:28px;backdrop-filter:blur(22px);box-shadow:0 8px 30px #00000012;min-width:0}.left{display:block;padding:8px 24px}.left>.card{background:transparent;border:0;box-shadow:none;padding:18px 0}.card h2{font-family:Arial,sans-serif;font-size:24px;margin-bottom:10px}.mh-section-desc,.small,.hotel-type,.stay-label,.method-description,.price-description,.extra-row,.gateway-note{color:#fff;line-height:1.5}.mh-section-desc{margin:0 0 15px}.hotel-row,.stay-box,.contact-row,.method,.notice,.total-box{background:rgba(255,255,255,.075);border:1px solid #ffffff55;border-radius:14px}.hotel-name,.summary-hotel-name{font-family:Arial,sans-serif;font-size:21px}.hotel-image{width:110px;height:70px}.contact-row{padding:10px 14px}.summary-header{background:transparent;border-bottom:1px solid #ffffff45;padding:20px}.summary-body{padding:20px}.summary-body h2{font-family:Georgia,serif;font-style:italic;font-size:28px}.price-row{border-color:#ffffff40;padding:11px 0}.total-box{padding:17px}.method:hover,.method:has(input:checked){background:#ffffff25;border-color:#fff}.method input{accent-color:#fff}.pay-btn{background:#fff4e9;color:#171313;border-radius:14px}.pay-btn:hover:not(:disabled){background:#fff}.notice{line-height:1.6}.gateway-note{background:transparent}.mh-identity-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:16px}.mh-identity-grid label{display:flex;flex-direction:column;gap:8px;font-weight:600}.mh-identity-grid input,.mh-identity-grid select{width:100%;padding:12px;border:1px solid #ffffff60;border-radius:12px;background:#ffffff15;color:white;font:inherit}.mh-identity-grid input::placeholder{color:#ffffffc0}.mh-identity-grid option{background:#49352f;color:white}.mh-consent{display:flex;align-items:flex-start;gap:10px;margin-top:18px;line-height:1.6}.payment-error{grid-column:2}.container:has(>.payment-error) .mh-progress{grid-row:3}.price-row strong[style]{color:#ffb4b4!important}
@media(max-width:1000px){.container{grid-template-columns:90px minmax(0,1fr)}.layout{grid-template-columns:1fr}.summary{grid-column:1}.mh-step2-links a,.mh-step2-links span{padding:8px}.stay-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:650px){.container{display:flex;flex-direction:column;width:94%;gap:15px}.mh-page-heading,.layout,.mh-progress{width:100%}.mh-progress{position:static;flex-direction:row;justify-content:space-around;border-radius:20px;margin:0;padding:12px 5px}.mh-progress .connector{display:none}.mh-progress .step{font-size:10px}.mh-step2-nav{grid-template-columns:1fr 1fr;padding:0 4%}.mh-step2-links{display:none}.left{padding:8px 15px}.mh-identity-grid{grid-template-columns:1fr}.hotel-row{flex-wrap:wrap}.contact-row{grid-template-columns:1fr}.summary-header{padding:15px}.total-box strong{font-size:22px}}
</style>
<style id="myhome-single-panel">
.container{max-width:1120px;grid-template-columns:112px minmax(0,1fr);gap:20px}
.layout{display:block;min-width:0}.left{padding:12px 30px 30px;background:rgba(25,25,32,.22);backdrop-filter:blur(22px)}
.left>.card{padding:24px 0;border-bottom:1px solid #ffffff38;border-radius:0}.left>.card:last-child{border-bottom:0;padding-bottom:0}
.left>.summary{background:transparent;border:0;box-shadow:none;backdrop-filter:none;overflow:visible}.summary-body{padding:0}.summary-body h2{font-family:Arial,sans-serif;font-style:normal;font-size:24px}
.hotel-image,.hotel-placeholder{width:145px;height:95px}.stay-box{padding:16px}.method{padding:14px 16px}.method-title{font-size:14px}.method-description{font-size:12px}.contact-row{padding:12px 14px}.total-box{margin-top:22px}.gateway-note{margin:18px 0 0}.pay-btn{margin-top:12px;min-height:52px}.notice{margin-top:16px}.mh-progress{top:24px}
@media(max-width:650px){.left{padding:8px 16px 20px}.left>.card{padding:20px 0}.hotel-image,.hotel-placeholder{width:110px;height:75px}.stay-box{padding:12px}.container{width:94%}}
</style>
<style id="myhome-final-payment-layout">
.container{max-width:1500px;width:94%}
.mh-personal-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.mh-personal-heading a{color:#fff;text-decoration:underline}
.mh-personal-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.mh-personal-grid .contact-row{display:flex;flex-direction:column;align-items:flex-start;gap:5px;margin:0;min-width:0}.mh-personal-grid span{overflow-wrap:anywhere}.mh-personal-grid+.small{margin-top:12px}
.mh-payment-columns{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.1fr);gap:28px;padding:24px 0;border-bottom:1px solid #ffffff38}
.left .mh-payment-columns>.card{background:transparent!important;color:#fff;border:0;box-shadow:none;padding:0;min-width:0;border-radius:0;backdrop-filter:none}
.left .mh-payment-columns>.summary{border-left:1px solid #ffffff38;padding-left:28px}.mh-payment-columns .summary-body{padding:0}.mh-payment-columns .method{background:rgba(255,255,255,.075);color:#fff;padding:10px;border:1px solid #ffffff55}.mh-payment-columns .method-title,.mh-payment-columns .method-description{color:#fff}.mh-payment-columns .method:hover,.mh-payment-columns .method:has(input:checked){background:#ffffff25;border-color:#fff}.mh-confirm-footer .pay-btn{width:100%}
@media(max-width:1000px){.mh-payment-columns{grid-template-columns:1fr}.left .mh-payment-columns>.summary{border-left:0;border-top:1px solid #ffffff38;padding:20px 0 0}}
@media(max-width:550px){.mh-personal-grid{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="../css/currency.css">
<style>
body .mh-unified-header{box-sizing:border-box!important;display:grid!important;grid-template-columns:1fr auto 1fr!important;align-items:start!important;gap:20px!important;width:100%!important;max-width:none!important;height:84px!important;min-height:84px!important;padding:16px 3%!important;margin:0!important;border:0!important;box-shadow:none!important;background:transparent!important;color:white!important;font:14px Inter,Arial,sans-serif!important;position:relative!important;z-index:20}
body .mh-unified-header.mh-mountain{height:144px!important;background:linear-gradient(rgba(10,15,28,.34),rgba(10,15,28,.34)),url('../assets/mount-kinabalu.png') center 43%/cover no-repeat!important}
.mh-unified-header a{text-decoration:none!important;color:#fff!important}.mh-u-logo{display:flex;align-items:center;height:53px}.mh-u-logo img{width:196px;height:auto;max-height:42px;object-fit:contain;object-position:left center}.mh-u-nav{display:flex!important;align-items:center;gap:5px;padding:6px 8px;border:1px solid #ffffff65;border-radius:999px;background:#ffffff35;backdrop-filter:blur(12px);height:53px;box-sizing:border-box;white-space:nowrap}.mh-u-nav a{padding:11px 16px;border-radius:999px;font-size:14px;font-weight:500}.mh-u-nav a.active,.mh-u-nav a:hover{background:#ffffff45}.mh-u-right{display:flex;justify-content:flex-end;align-items:center;gap:24px;height:53px;white-space:nowrap}.mh-u-right .currency-trigger{background:none!important;border:0!important;color:white!important;font:inherit!important;cursor:pointer;padding:8px!important}.mh-u-account{display:flex;align-items:center;gap:10px;border:1px solid #ffffff65;border-radius:999px;background:#ffffff20;padding:10px 17px;height:53px;box-sizing:border-box;font-weight:500}.mh-u-avatar{display:grid;place-items:center;width:32px;height:32px;border-radius:50%;background:white;color:#0a0f1c;overflow:hidden;font-weight:700;flex-shrink:0}.mh-u-avatar img{width:100%;height:100%;object-fit:cover}.mh-u-account:hover{background:#ffffff40}.mh-u-name{max-width:140px;overflow:hidden;text-overflow:ellipsis}
@media(max-width:1000px){body .mh-unified-header{grid-template-columns:1fr 1fr!important;height:auto!important;min-height:130px!important;gap:8px!important}.mh-u-nav{grid-row:2;grid-column:1/-1;justify-self:center;max-width:100%;overflow-x:auto}.mh-u-right{grid-row:1;grid-column:2;gap:8px}.mh-u-logo img{width:150px}.mh-u-nav a{padding:9px 11px}}@media(max-width:480px){.mh-u-name{max-width:70px}.mh-u-account{padding:7px}.mh-u-nav a{font-size:12px;padding:8px}.mh-u-logo img{width:120px}}
</style>
<link rel="stylesheet" href="../css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="../css/module-three-layer.css?v=2">
<link rel="stylesheet" href="../css/transaction-refined.css?v=20261128d">
</head>

<body class="mh-module-theme mh-transaction">

<header class="mh-unified-header" >
<a href="../index.php" class="mh-u-logo"><img src="../assets/myhome-logo-transparent.png" alt="MyHome"></a>
<nav class="mh-u-nav" aria-label="Main navigation"><a href="../index.php">Home</a><a class="active" href="../accommodation/stays.php">Stays</a><a href="../customer/history.php">My Bookings</a><a href="../index.php#contact">Contact</a><a href="../index.php#help">Help</a></nav>
<div class="mh-u-right"><button type="button" class="currency-trigger" data-currency-open aria-label="Choose currency">MYR ▾</button><a class="mh-u-account" href="../customer/profile.php" aria-label="Manage account"><span class="mh-u-avatar"><?php if (!empty(($accountRow['profile_image'] ?? ''))): ?><img src="<?= payment_e(($accountRow['profile_image'] ?? '')) ?>" alt="" onerror="this.style.display='none';this.nextElementSibling.hidden=false"><span hidden><?= payment_e(strtoupper(substr((string)$accountDisplayName, 0, 1))) ?></span><?php else: ?><?= payment_e(strtoupper(substr((string)$accountDisplayName, 0, 1))) ?><?php endif; ?></span><span class="mh-u-name"><?= payment_e($accountDisplayName) ?></span></a></div>
</header>
<main class="container">
    <div class="mh-page-heading">
        <p class="mh-step2-back"><a href="<?= payment_e($returnToBooking) ?>">← Back to your selection</a></p>
        <h1>Please confirm your <em>booking</em></h1>
    </div>
    <aside class="mh-progress" aria-label="Booking progress">
        <div class="step done"><span class="num">✓</span><span>Booking Details</span></div><span class="connector"></span>
        <div class="step done"><span class="num">✓</span><span>Personal Information</span></div><span class="connector"></span>
        <div class="step current" aria-current="step"><span class="num">3</span><span>Payment</span></div><span class="connector"></span>
        <div class="step future"><span class="num">4</span><span>Confirm Payment</span></div>
    </aside>

    <?php if ($paymentError !== ''): ?>
        <div class="payment-error">
            <?= payment_e($paymentError) ?>
        </div>
    <?php endif; ?>

    <div class="layout">

        <!-- SINGLE GLASS PANEL -->

        <div class="left">

            <!-- STAY DETAILS -->

            <section class="card">

                <h2>Your stay</h2><p class="mh-section-desc">Your selected room, dates and guests are brought forward from your accommodation selection.</p>

                <div class="hotel-row">

                    <?php if ($propertyImage !== ''): ?>

                        <img
                            class="hotel-image"
                            src="<?= payment_e($propertyImage) ?>"
                            alt="<?= payment_e($accommodationName) ?>"
                            onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
                        >

                        <div
                            class="hotel-placeholder"
                            style="display:none;"
                        >
                            MH
                        </div>

                    <?php else: ?>

                        <div class="hotel-placeholder">
                            MH
                        </div>

                    <?php endif; ?>

                    <div>

                        <div class="hotel-name">
                            <?= payment_e($accommodationName) ?>
                        </div>

                        <div class="hotel-type">
                            <?= payment_e($accommodationType) ?>
                            ·
                            <?= payment_e($roomName) ?>
                        </div>

                    </div>

                </div>

                <div class="stay-grid">

                    <div class="stay-box">
                        <span class="stay-label">
                            Check-in
                        </span>
                        <strong class="stay-value">
                            <?= payment_e(payment_date($checkIn)) ?>
                        </strong>
                        <small class="stay-time"><?= payment_e(stay_time_label(stay_property_time($accommodationId, 'checkin'))) ?></small>
                    </div>

                    <div class="stay-box">
                        <span class="stay-label">
                            Check-out
                        </span>
                        <strong class="stay-value">
                            <?= payment_e(payment_date($checkOut)) ?>
                        </strong>
                        <small class="stay-time"><?= payment_e(stay_time_label(stay_property_time($accommodationId, 'checkout'))) ?></small>
                    </div>

                    <div class="stay-box">
                        <span class="stay-label">
                            Duration
                        </span>
                        <strong class="stay-value">
                            <?= payment_e($durationText) ?>
                        </strong>
                    </div>

                    <div class="stay-box">
                        <span class="stay-label">
                            Guests
                        </span>
                        <strong class="stay-value">
                            <?= $guests ?> guest(s)
                        </strong>
                    </div>

                </div>

            </section>

            <section class="card" id="identity-details">
                <div class="mh-personal-heading"><h2>Personal Information</h2><a href="<?= payment_e($returnToBooking . '&next=1&edit_personal=1') ?>">Edit personal information</a></div>
                <p class="mh-section-desc">Review the details you entered in the previous step.</p>
                <?php if ($hasCustomerDetails && $identityReady): ?>
                <div class="mh-personal-grid">
                <?php foreach (['Full Name'=>$customerName,'Email Address'=>$customerEmail,'Country'=>$country,'Phone Number'=>$customerPhone,'ID Type'=>$identityType,'ID Number'=>$maskedIdentity] as $label=>$value): ?>
                    <div class="contact-row"><strong><?= payment_e($label) ?></strong><span><?= payment_e($value) ?></span></div>
                <?php endforeach; ?>
                </div>
                <p class="small">✓ Terms &amp; Conditions and Privacy Policy accepted.</p>
                <?php else: ?><div class="notice">Please return to Step 2 and complete your personal information.</div><?php endif; ?>
            </section>

            <!-- PAYMENT METHOD -->
            <div class="mh-payment-columns">
            <section class="card">

                <h2>Payment method</h2><p class="mh-section-desc">Select how you would like to pay.</p>

                <p class="small">
                    Choose your preferred payment method
                    to continue to payment checkout.
                </p>

                <div class="method-list">

                    <?php foreach ($methods as $method): ?>

                        <label class="method">

                            <input
                                type="radio"
                                name="payment_method"
                                value="<?= payment_e($method['id']) ?>"
                                data-title="<?= payment_e($method['name']) ?>"
                                form="paymentForm"
                                required
                            >

                            <div class="method-icon">

                                <?php if (isset($method['icon2'])): ?>

                                    <div class="card-logos">

                                        <img
                                            class="payment-logo"
                                            src="<?= payment_e($method['icon']) ?>"
                                            alt="Visa"
                                        >

                                        <img
                                            class="payment-logo"
                                            src="<?= payment_e($method['icon2']) ?>"
                                            alt="Mastercard"
                                        >

                                    </div>

                                <?php else: ?>

                                    <img
                                        class="payment-logo"
                                        src="<?= payment_e($method['icon']) ?>"
                                        alt="<?= payment_e($method['name']) ?>"
                                    >

                                <?php endif; ?>

                            </div>

                            <div>

                                <div class="method-title">
                                    <?= payment_e($method['name']) ?>
                                </div>

                                <div class="method-description">
                                    <?= payment_e($method['description']) ?>
                                </div>

                            </div>

                        </label>

                    <?php endforeach; ?>

                </div>

            </section>

            <section class="card summary">
            <div class="summary-body">

                <h2>Price Details</h2>

                <!-- ROOM PRICE -->

                <div class="price-row">

                    <div>

                        <strong>
                            <?= $isMonthly
                                ? 'Monthly Rental Price'
                                : 'Room Price' ?>
                        </strong>

                        <div class="price-description">

                            <?= payment_rm($rate) ?>
                            ×
                            <?= $durationCount ?>
                            <?= $isMonthly
                                ? 'month(s)'
                                : 'night(s)' ?>

                        </div>

                    </div>

                    <strong>
                        <?= payment_rm($subtotal + $mhDiscountAmount) ?>
                    </strong>

                </div>

                <?php if (!empty($mhDiscountAmount)): ?>
                <div class="price-row"><div><strong><?= payment_e($mhPromotion['name']??'Promotion') ?> savings</strong></div><strong style="color:#0A0F1C">−<?= payment_rm($mhDiscountAmount) ?></strong></div>
                <?php endif; ?>
                <!-- SURCHARGES -->

                <?php if (!$isMonthly): ?>

                    <div class="price-row">

                        <div style="width:100%">

                            <strong>
                                Weekend / Holiday Charges
                            </strong>

                            <div class="extra-row">
                                <span>
                                    Weekend surcharge
                                    (<?= $weekendCount ?> night)
                                </span>
                                <span>
                                    <?= payment_rm($weekendAmount) ?>
                                </span>
                            </div>

                            <div class="extra-row">
                                <span>
                                    Public holiday surcharge
                                    (<?= $holidayCount ?> night)
                                </span>
                                <span>
                                    <?= payment_rm($holidayAmount) ?>
                                </span>
                            </div>

                        </div>

                        <strong>
                            <?= payment_rm($surcharge) ?>
                        </strong>

                    </div>

                <?php endif; ?>

                <?php if ($securityDeposit > 0): ?>
    <div class="price-row">
        <div>
            <strong>Refundable Security Deposit</strong>
            <div class="price-description">
                <?= $isMonthly
                    ? 'A one-time security deposit per booking. Your deposit will be refunded to your original payment account within 14 days after move-out confirmation, subject to applicable deductions.'
                    : 'Your security deposit will be refunded to your original payment account within 14 days after check-out confirmation, subject to applicable late-checkout penalties or other valid deductions.'
                ?>
            </div>
        </div>
        <strong><?= payment_rm($securityDeposit) ?></strong>
    </div>
<?php endif; ?>

                <!-- BOOKING FEE -->

                <div class="price-row">

                    <span>
                        Booking Fee
                    </span>

                    <strong>
                        RM 0.00
                    </strong>

                </div>

                <!-- TOTAL -->

                <div class="total-box">

                    <span>
                        Total Payment
                    </span>

                    <strong>
    <?= payment_rm($totalPayable) ?>
</strong>

                </div>

                <!-- NO TIMER ON THIS PAGE -->

                <!-- IMPORTANT -->

                <div class="notice">

                    <strong>
                        ⓘ Important
                    </strong>

                    <ul>
                        <li>
                            Please verify your booking
                            and contact details.
                        </li>

                        <li>
                            The 15-minute payment window
                            begins when you proceed
                            to payment checkout.
                        </li>

                        <li>
                            No room is reserved until
                            payment is completed.
                        </li>
                    </ul>

                </div>

                <p
                    class="gateway-note"
                    id="paymentStatus"
                >
                    Select a payment method to continue.
                    No payment will be charged on this page.
                </p>

            </div>
            </section>
            </div>
            <section class="card mh-confirm-footer">
                <!-- PROCEED TO PAYMENT FORM -->

                <form
                    method="post"
                    action="create_payment.php"
                    id="paymentForm"
                >

                    <input
                        type="hidden"
                        name="payment_token"
                        value="<?= payment_e($token) ?>"
                    >
                    <input type="hidden" name="combined_step" value="2">


                    <button
    type="submit"
    class="pay-btn"
    id="payButton"
    data-loading="Preparing your payment..."
    disabled
>
    Proceed to payment
</button>

                </form>
            </section>
        </div>
    </div>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const methods = document.querySelectorAll(
        'input[name="payment_method"]'
    );

    const payButton = document.getElementById(
        'payButton'
    );

    const paymentStatus = document.getElementById(
        'paymentStatus'
    );

    methods.forEach(function (method) {

        method.addEventListener('change', function () {

            payButton.disabled = <?= ($identityReady && $hasCustomerDetails) ? 'false' : 'true' ?>;

            payButton.textContent =
                'Proceed to payment';

            paymentStatus.textContent =
                method.dataset.title +
                ' selected. Continue to payment checkout. ' +
                'Your 15-minute payment window will begin there.';

        });

    });

});
</script>


<style>
.mh-confirm-backdrop{position:fixed;inset:0;z-index:99999;background:rgba(10,15,28,.55);display:none;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(5px)}
.mh-confirm-backdrop.is-open{display:flex}
.mh-confirm-card{width:min(100%,440px);box-sizing:border-box;background:#fff;border-radius:22px;padding:30px;color:#101827;text-align:center;box-shadow:0 24px 80px rgba(0,0,0,.2)}
.mh-confirm-card h2{font-family:Georgia,serif;font-size:26px;margin:6px 0 12px}
.mh-confirm-card p{font-size:14px;line-height:1.6;color:#647084;margin:0 0 23px}
.mh-confirm-actions{display:flex;gap:12px}
.mh-confirm-actions button{flex:1;min-height:44px;border-radius:999px;border:1px solid #d9dee6;background:white;color:#101827;font-weight:700;cursor:pointer}
#mhConfirmCancel {
    background:#29394f;
    color:#fff;
    border-color:#29394f;
}
#mhConfirmCancel:hover {background:#40536b;border-color:#40536b}
#mhConfirmAccept {background:#fff;color:#29394f;border-color:#29394f}
#mhConfirmAccept:is(:active,.is-confirming) {
    background:#29394f!important;
    color:#fff!important;
    border-color:#29394f!important;
}
.mh-confirm-spinner{width:40px;height:40px;border-radius:50%;border:4px solid #e8eaf0;border-top-color:#0a0f1c;animation:mh-spin .8s linear infinite;margin:0 auto 22px}
@keyframes mh-spin{to{transform:rotate(360deg)}}
@media(max-width:440px){.mh-confirm-card{padding:24px}.mh-confirm-actions{flex-direction:column}}
</style>
<div class="mh-confirm-backdrop" id="mhConfirmModal" role="dialog" aria-modal="true" aria-labelledby="mhConfirmTitle">
  <div class="mh-confirm-card">
    <h2 id="mhConfirmTitle">Confirm your booking?</h2>
    <p>Please check your accommodation, dates, guests, payment method and total before continuing. Are you sure you want to book?</p>
    <div class="mh-confirm-actions">
      <button type="button" id="mhConfirmCancel">Go back</button>
      <button type="button" id="mhConfirmAccept">Yes, confirm booking</button>
    </div>
  </div>
</div>
<div class="mh-confirm-backdrop" id="mhLoadingModal" role="status" aria-live="polite">
  <div class="mh-confirm-card">
    <div class="mh-confirm-spinner" aria-hidden="true"></div>
    <h2>Preparing your booking</h2>
    <p>Checking your details and taking you to the next step. Please wait...</p>
  </div>
</div>
<script>
(function(){
 const form=document.getElementById('paymentForm');
 const modal=document.getElementById('mhConfirmModal');
 const loading=document.getElementById('mhLoadingModal');
 const cancel=document.getElementById('mhConfirmCancel');
 const accept=document.getElementById('mhConfirmAccept');
 if(!form||!modal||!loading||!cancel||!accept)return;
 let approved=false;
 form.addEventListener('submit',function(event){
   if(approved)return;
   event.preventDefault();
   if(!form.reportValidity())return;
   modal.classList.add('is-open');
   cancel.focus();
 });
 cancel.addEventListener('click',function(){modal.classList.remove('is-open')});
 modal.addEventListener('click',function(event){if(event.target===modal)modal.classList.remove('is-open')});
 document.addEventListener('keydown',function(event){if(event.key==='Escape')modal.classList.remove('is-open')});
accept.addEventListener('click', function () {
    if (approved) return;
    if (!form.reportValidity()) return;

    approved = true;
    accept.classList.add('is-confirming');
    modal.classList.remove('is-open');
    accept.disabled = true;

    form.requestSubmit(
        document.getElementById('payButton')
    );
});
})();
</script>
<script src="../js/currency.js?v=display2"></script>
<?php require_once __DIR__ . '/../includes/loading.php'; ?>
</body>
</html>
