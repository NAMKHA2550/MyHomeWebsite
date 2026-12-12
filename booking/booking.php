
<?php
/**
 * MyHome - Create Booking
 * File: C:/xampp/htdocs/MyHomeWebsite/booking.php
 *
 * One PHP file containing:
 * - Booking details
 * - Personal information
 * - Accommodation photo
 * - Nightly/monthly pricing
 * - Weekend/public holiday charges
 * - Price breakdown
 * - Terms & Conditions popup
 * - Privacy Policy popup
 * - Proceed to Payment
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


require_once __DIR__ . '/../includes/accommodation_helpers.php';


date_default_timezone_set('Asia/Kuching');

/* ==========================================
   HELPER FUNCTIONS
========================================== */

function booking_money($amount)
{
    return 'RM ' . number_format((float)$amount, 2);
}

function booking_escape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* ==========================================
   LOAD ACCOMMODATION
========================================== */

$isCheckoutPost = (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'checkout'
);

$accommodationId = filter_var(
    $isCheckoutPost
        ? ($_POST['id'] ?? null)
        : ($_GET['id'] ?? null),
    FILTER_VALIDATE_INT
);

if (!$accommodationId || $accommodationId < 1) {
    http_response_code(400);
    exit('Invalid accommodation ID.');
}

$accommodation = property_row($accommodationId);

if (!$accommodation) {
    http_response_code(404);
    exit('Accommodation not found.');
}

$rateRequest = strtolower(trim((string)($accommodation['accommodation_type'] ?? ''))) === 'hotel' ? 'nightly' : (strtolower(trim((string)($accommodation['accommodation_type'] ?? ''))) === 'apartment' ? 'monthly' : (strtolower(trim((string)($accommodation['rental_period'] ?? ''))) === 'monthly' ? 'monthly' : 'nightly'));
$accommodation=mh_apply_rate($accommodation,$rateRequest);
$selectedRentalMode=$accommodation['rental_period']==='Monthly'?'monthly':'nightly';
$rentalTerms = mh_booking_terms(rental_terms($accommodationId),$accommodation);

$isMonthly = (
    ($accommodation['rental_period'] ?? '') === 'Monthly'
);

$hasRoomTypes = has_room_types(
    $accommodation['accommodation_type']
);

$propertyCapacity = max(
    1,
    (int)($accommodation['max_guests'] ?? 1)
);

$propertyName = (string)$accommodation['accommodation_name'];
$propertyType = (string)$accommodation['accommodation_type'];
$priceUnit = $isMonthly ? 'month' : 'night';

/* ==========================================
   LOAD ROOM TYPES
========================================== */

$rooms = [];

if ($hasRoomTypes) {
    foreach (property_rooms($accommodationId) as $room) {
        if ((int)$room['room_count'] > 0) {
            $rooms[] = $room;
        }
    }
}

/* ==========================================
   BOOKING FORM VALUES
========================================== */

$savedQuote = $_SESSION['myhome_checkout'] ?? null;

$useSavedQuote = (
    $isCheckoutPost
    && is_array($savedQuote)
    && (int)($savedQuote['accommodation_id'] ?? 0)
        === $accommodationId
);

$roomId = (int)(
    $useSavedQuote
        ? ($savedQuote['room_id'] ?? 0)
        : ($_GET['room'] ?? 0)
);

$packageCode = 'counter'; // Legacy session compatibility; no package adjustment.

$checkIn = trim((string)(
    $useSavedQuote
        ? ($savedQuote['checkin'] ?? '')
        : ($_GET['checkin'] ?? '')
));

$checkOut = trim((string)(
    $useSavedQuote
        ? ($savedQuote['checkout'] ?? '')
        : ($_GET['checkout'] ?? '')
));

// Monthly duration is converted to the existing checkout date format.
$monthlyMin = 1;
$monthlyMax = 24;
$monthlyDuration = $monthlyMin;
if ($isMonthly) {
    $start = mh_date_object($checkIn);
    $end = mh_date_object($checkOut);
    if ($start && $end) {
        $monthlyDuration = max($monthlyMin, min($monthlyMax, ((int)$end->format('Y')-(int)$start->format('Y'))*12+(int)$end->format('n')-(int)$start->format('n')));
    }
    if (!$useSavedQuote && !isset($_GET['rental_months']) && $start && $end) {
        $target = $start->modify('first day of this month')->modify('+'.$monthlyDuration.' months');
        $checkOut = $target->setDate((int)$target->format('Y'), (int)$target->format('n'), min((int)$start->format('j'), (int)$target->format('t')))->format('Y-m-d');
    }
    if (!$useSavedQuote && isset($_GET['rental_months'])) {
        $requestedMonths = filter_var($_GET['rental_months'], FILTER_VALIDATE_INT);
        if ($requestedMonths !== false && $requestedMonths >= $monthlyMin && $requestedMonths <= $monthlyMax && $start) {
            $monthlyDuration = $requestedMonths;
            $target = $start->modify('first day of this month')->modify('+'.$monthlyDuration.' months');
            $checkOut = $target->setDate((int)$target->format('Y'), (int)$target->format('n'), min((int)$start->format('j'), (int)$target->format('t')))->format('Y-m-d');
        } else {
            $checkOut = '';
        }
    }
}

$guests = filter_var(
    $useSavedQuote
        ? ($savedQuote['guests'] ?? 1)
        : ($_GET['guests'] ?? 1),
    FILTER_VALIDATE_INT
);

// When the accommodation page already supplied a complete selection, do not
// ask the customer to enter the same dates or guests a second time.
$selectionComplete = $_SERVER['REQUEST_METHOD'] === 'GET'
    && $checkIn !== '' && $checkOut !== ''
    && (!$hasRoomTypes || $roomId > 0);
$isCalculating = $_SERVER['REQUEST_METHOD'] === 'GET'
    && ((($_GET['next'] ?? '') === '1') || $selectionComplete);

$selectedRoom = null;

foreach ($rooms as $room) {
    if ((int)$room['room_type_id'] === $roomId) {
        $selectedRoom = $room;
        break;
    }
}

$maxGuests = $selectedRoom
    ? min(
        $propertyCapacity,
        max(1, (int)$selectedRoom['max_guests'])
    )
    : $propertyCapacity;

/* ==========================================
   PERSONAL INFORMATION
========================================== */


$bookingCountries = json_decode('{"Malaysia": ["60", "1[0-9]{8,9}|[3-9][0-9]{7,8}", "[A-Z][0-9]{8}", "Malaysian"], "Singapore": ["65", "[3689][0-9]{7}", "[A-Z][0-9]{7}[A-Z]", "Singaporean"], "Indonesia": ["62", "[2-9][0-9]{7,11}", "[A-Z][0-9]{7}", "Indonesian"], "Thailand": ["66", "[2-9][0-9]{7,8}", "[A-Z]{2}[0-9]{7}", "Other"], "Brunei": ["673", "[2-8][0-9]{6}", "[A-Z][0-9]{7}", "Bruneian"], "Philippines": ["63", "[2-9][0-9]{7,9}", "[A-Z][0-9]{7}[A-Z]|[A-Z]{2}[0-9]{7}", "Filipino"], "China": ["86", "1[3-9][0-9]{9}|[2-9][0-9]{9,10}", "[A-Z][A-Z0-9][0-9]{7}", "Chinese"], "India": ["91", "[1-9][0-9]{9}", "[A-Z][0-9]{7}", "Indian"], "United Kingdom": ["44", "[1-9][0-9]{8,9}", "[0-9]{9}", "Other"], "United States": ["1", "[2-9][0-9]{2}[2-9][0-9]{6}", "[0-9]{9}|[A-Z][0-9]{8}", "Other"], "Australia": ["61", "[2-478][0-9]{8}", "[A-Z]{1,2}[0-9]{7}", "Other"], "Japan": ["81", "[1-9][0-9]{8,9}", "[A-Z]{2}[0-9]{7}", "Other"], "South Korea": ["82", "[1-9][0-9]{7,9}", "[A-Z][0-9]{8}|[A-Z][0-9]{3}[A-Z][0-9]{4}", "Other"]}', true);
$personal = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'id_type' => '',
    'id_number' => '',
    'nationality' => 'Malaysian',
    'country' => 'Malaysia'
];

$bookingUserId = (int)($_SESSION['user_id'] ?? 0);
if ($bookingUserId > 0 && ($_SESSION['role'] ?? '') === 'customer') {
    // The login session identifies the customer. Never trust a user ID from a form.
    $profileDb = $conn;
    $profileStmt = $profileDb->prepare('SELECT full_name, email, phone_number, profile_image FROM users WHERE user_id = ? LIMIT 1');
    $profileStmt->bind_param('i', $bookingUserId);
    $profileStmt->execute();
    $bookingProfile = $profileStmt->get_result()->fetch_assoc() ?: null;
    $profileStmt->close();

}

$draft = $_SESSION['myhome_guest_draft'] ?? [];

if (is_array($draft)) {
    foreach ($personal as $field => $default) {
        if (!in_array($field, ['id_number', 'full_name', 'email', 'phone'], true) && isset($draft[$field]) && is_string($draft[$field])) {
            $personal[$field] = $draft[$field];
        }
    }
}

$agreed = false;
// Restore only the authenticated guest’s matching checkout when editing.
$editDetails = $savedQuote['guest_details'] ?? [];
if (($_GET['edit_personal'] ?? '') === '1' && !$isCheckoutPost &&
    $bookingUserId > 0 && ($_SESSION['role'] ?? '') === 'customer' &&
    is_array($editDetails) && (int)($editDetails['customer_id'] ?? 0) === $bookingUserId &&
    (int)($savedQuote['accommodation_id'] ?? 0) === $accommodationId &&
    (int)($savedQuote['room_id'] ?? 0) === $roomId &&
    ($savedQuote['checkin'] ?? '') === $checkIn && ($savedQuote['checkout'] ?? '') === $checkOut &&
    (int)($savedQuote['guests'] ?? 0) === (int)$guests &&
    ($savedQuote['rental_mode'] ?? 'nightly') === $selectedRentalMode) {
    foreach ($personal as $field => $default) {
        if (isset($editDetails[$field]) && is_string($editDetails[$field])) $personal[$field] = $editDetails[$field];
    }
    $agreed = ($editDetails['agree_terms'] ?? false) === true;
    header('Cache-Control: no-store, private');
}

if ($isCheckoutPost) {
    foreach ($personal as $field => $default) {
        $personal[$field] = trim(
            (string)($_POST[$field] ?? '')
        );
    }

    $agreed = isset($_POST['agree_terms']);
}

/* ==========================================
   PRICE CALCULATION
========================================== */

$errors = [];
$quote = null;
$checkoutToken = null;

$baseTotal = 0.00;
$surchargeTotal = 0.00;
$totalPrice = null;
$securityDeposit = 0.00;
$totalPayable = null;
$units = 0;

if ($isCalculating || $isCheckoutPost) {

    if ($isCalculating) {
        unset(
            $_SESSION['myhome_checkout'],
            $_SESSION['myhome_checkout_open']
        );
    }

    $startDate = mh_date_object($checkIn);
    $endDate = mh_date_object($checkOut);

    if (
        !$startDate ||
        !$endDate ||
        $checkIn < date('Y-m-d') ||
        $endDate <= $startDate
    ) {
        $errors[] = 'Please select valid booking dates.';
    }

    // Apply the property's owner's default advance-booking rule to nightly stays.
    // Monthly rentals are excluded because they use a different rental arrangement.
    if (!$isMonthly && $startDate && $checkIn >= date('Y-m-d')) {
        try {
            $table = $conn->query("SHOW TABLES LIKE 'owner_booking_preferences'");
            if ($table && $table->num_rows > 0) {
                $rule = $conn->prepare('SELECT advance_days,same_day_booking FROM owner_booking_preferences WHERE owner_id=? LIMIT 1');
                $propertyOwnerId = (int)$accommodation['owner_id'];
                $rule->bind_param('i',$propertyOwnerId);
                $rule->execute();$ruleData=$rule->get_result()->fetch_assoc();$rule->close();
                if ($ruleData) {
                    $daysBefore = (int)(new DateTimeImmutable('today'))->diff(new DateTimeImmutable($checkIn))->format('%a');
                    $minimumDays = (int)$ruleData['advance_days'];
                    if ($daysBefore === 0 && !(int)$ruleData['same_day_booking']) {
                        $errors[]='This property does not accept same-day bookings.';
                    } elseif ($daysBefore < $minimumDays) {
                        $errors[]='This property requires booking at least '.$minimumDays.' day(s) before check-in.';
                    }
                }
            }
        } catch (Throwable $e) { error_log('MyHome booking rules: '.$e->getMessage()); }
    }

    if ($hasRoomTypes && !$selectedRoom) {
        $errors[] = 'Please select an available room type.';
    }

    if (
        $guests === false ||
        $guests < 1 ||
        $guests > $maxGuests
    ) {
        $errors[] = 'Please enter a valid number of guests.';
    }

    if (empty($errors)) {
        try {
            $rentalRate = $selectedRoom
                ? $selectedRoom['price']
                : $accommodation['rental_price'];



            if ($isMonthly) {
                $quote = mh_monthly_quote(
                    $accommodation,
                    $rentalRate,
                    $checkIn,
                    $checkOut,
                    $roomId,
                    $bookingUserId
                );

                $units = (int)$quote['months'];
                $baseTotal = (float)$quote['total'];
                $totalPrice = (float)$quote['total'];
                $mhDiscountAmount=(float)($quote['discount_amount']??0);
                $mhOriginalSubtotal=(float)($quote['original_subtotal']??$baseTotal);
                $mhPromotion=$quote['promotion']??['type'=>'none','name'=>'','percent'=>0];
            } else {
                $quote = mh_nightly_quote(
                    $accommodation,
                    $rentalRate,
                    $checkIn,
                    $checkOut,
                    $roomId,
                    $bookingUserId
                );

                $units = (int)$quote['nights'];
                $baseTotal = (float)$quote['base_total'];
                $totalPrice = (float)$quote['total'];
                $mhDiscountAmount=(float)($quote['discount_amount']??0);
                $mhOriginalSubtotal=(float)($quote['original_subtotal']??$baseTotal);
                $mhPromotion=$quote['promotion']??['type'=>'none','name'=>'','percent'=>0];

                foreach ($quote['rows'] as $day) {
                    $surchargeTotal += (float)$day['surcharge'];
                }
            }

            if ($isMonthly && ($units < $monthlyMin || $units > $monthlyMax)) {
                throw new RuntimeException('Please select a monthly rental duration from 1 to 24 months.');
            }
            if (!$isMonthly) {
                rental_check_duration($rentalTerms, $units);
            }

            if (
                $units < 1 ||
                $totalPrice <= 0 ||
                abs(
                    $baseTotal +
                    $surchargeTotal -
                    $totalPrice
                ) > 0.02
            ) {
                throw new RuntimeException(
                    'Unable to verify the booking price.'
                );
            }

            /* ==========================================
               REFUNDABLE HOTEL SECURITY DEPOSIT
               Based on the original nightly room rate.
            ========================================== */
            
$isHotel = strtolower(trim($propertyType)) === 'hotel';
$securityDeposit = 0.00;

error_log('MyHome property type: ' . $propertyType);
error_log('MyHome isHotel: ' . ($isHotel ? 'YES' : 'NO'));


            
if ($isMonthly) {
    $securityDeposit = 1000.00;
} elseif ($isHotel) {
    if ((float)$rentalRate < 250.00) {
        $securityDeposit = 200.00;
    } elseif ((float)$rentalRate < 350.00) {
        $securityDeposit = 300.00;
    } elseif ((float)$rentalRate < 450.00) {
        $securityDeposit = 400.00;
    } else {
        $securityDeposit = 500.00;
    }
}

            $totalPayable = $totalPrice + $securityDeposit;

error_log('MyHome booking price: ' . $totalPrice);
error_log('MyHome deposit: ' . $securityDeposit);
error_log('MyHome total payable: ' . $totalPayable);


            if ($isCalculating) {
                $checkoutToken = bin2hex(random_bytes(32));

                $_SESSION['myhome_checkout'] = [
                    'accommodation_id' => $accommodationId,
                    'rental_mode' => $selectedRentalMode,
                    'room_id' => $roomId,
                    'package' => $packageCode,
                    'checkin' => $checkIn,
                    'checkout' => $checkOut,
                    'guests' => (int)$guests,
                    'quoted_total' => $totalPrice,
                    'discount_amount' => $mhDiscountAmount,
                    'original_subtotal' => $mhOriginalSubtotal,
                    'promotion' => $mhPromotion,
                    'security_deposit' => $securityDeposit,
                    'total_payable' => $totalPayable,
                    'token' => $checkoutToken,
                    'expires_at' => time() + 900
                ];
                if (isset($editDetails) && $agreed && ($_GET['edit_personal'] ?? '') === '1') {
                    $_SESSION['myhome_checkout']['guest_details'] = $personal + ['agree_terms' => true, 'customer_id' => $bookingUserId];
                }
            } elseif ($isCheckoutPost && isset($_SESSION['myhome_checkout'])) {
                // Keep the same server-calculated amounts for the payment step.
                $_SESSION['myhome_checkout']['security_deposit'] = $securityDeposit;
                $_SESSION['myhome_checkout']['total_payable'] = $totalPayable;
            }

            if ($isCheckoutPost) {
                $submittedToken = (string)(
                    $_POST['checkout_token'] ?? ''
                );

                if (
                    !$useSavedQuote ||
                    empty($savedQuote['token']) ||
                    !hash_equals(
                        (string)$savedQuote['token'],
                        $submittedToken
                    ) ||
                    time() >= (int)(
                        $savedQuote['expires_at'] ?? 0
                    ) ||
                    (int)($savedQuote['room_id'] ?? 0)
                        !== $roomId ||
                    (string)($savedQuote['package'] ?? 'counter') !== $packageCode ||
                    (string)($savedQuote['checkin'] ?? '')
                        !== $checkIn ||
                    (string)($savedQuote['checkout'] ?? '')
                        !== $checkOut ||
                    (int)($savedQuote['guests'] ?? 0)
                        !== (int)$guests ||
                    abs(
                        (float)($savedQuote['quoted_total'] ?? 0)
                        - $totalPrice
                    ) > 0.02
                ) {
                    $errors[] =
                        'Your quote has expired or changed. '
                        . 'Updating your price automatically.';
                } else {
                    $checkoutToken = $submittedToken;
                }
            }
        } catch (Throwable $exception) {
            $errors[] = $exception->getMessage();
            $totalPrice = null;
            $checkoutToken = null;
        }
    }
}


/* ==========================================
   VALIDATE PERSONAL INFORMATION
========================================== */

if ($isCheckoutPost) {

    if (
        mb_strlen($personal['full_name']) < 2 ||
        mb_strlen($personal['full_name']) > 120
    ) {
        $errors[] = 'Please enter your full name.';
    }

    if (
        !filter_var($personal['email'], FILTER_VALIDATE_EMAIL) || !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/D', $personal['email'])
        || strlen($personal['email']) > 254
    ) {
        $errors[] = 'Please enter a valid email address.';
    }

    $countryRule = $bookingCountries[$personal['country']] ?? null;
    $passportRule = $countryRule;
    if (!$countryRule) {
        $errors[] = 'Please select a supported country.';
    } else {
        $rawPhone = $personal['phone'];
        $digits = $rawPhone;
        if (str_starts_with($digits, '+'.$countryRule[0])) {
            $digits = substr($digits, strlen($countryRule[0])+1);
        } elseif (str_starts_with($digits, '0') && !in_array($countryRule[0], ['1','65','673'], true)) {
            $digits = substr($digits, 1);
        }
        if (!preg_match('/^(?:'.$countryRule[1].')$/D', $digits)) {
            $errors[] = 'Please enter a valid phone number for your selected country.';
        } else {
            $personal['phone'] = '+'.$countryRule[0].$digits;
        }
        // Keep legacy nationality values for the existing payment page.
        $personal['nationality'] = $countryRule[3];
    }
    if ($personal['id_type'] === 'NRIC') {
        if (!preg_match('/^[0-9]{6}-[0-9]{2}-[0-9]{4}$/D', $personal['id_number'])) {
            $errors[] = 'NRIC must follow XXXXXX-XX-XXXX.';
        }
    } elseif ($personal['id_type'] === 'Passport') {
        $personal['id_number'] = strtoupper($personal['id_number']);
        if (!$passportRule || !preg_match('/^(?:'.$passportRule[2].')$/D', $personal['id_number'])) {
            $errors[] = 'Passport number does not match the selected country format.';
        }
    } else {
        $errors[] = 'Please select NRIC or Passport.';
    }

    if (!$agreed) {
        $errors[] =
            'Please agree to the Terms & Conditions '
            . 'and Privacy Policy.';
    }

    /*
     * Keep the draft only in this session.
     * Do not put personal information in the URL.
     */
    $_SESSION['myhome_guest_draft'] = array_diff_key($personal, ['id_number' => true]);

    if (empty($errors) && $checkoutToken !== null) {

        $_SESSION['myhome_checkout']['guest_details'] =
            $personal + ['agree_terms' => true, 'customer_id' => $bookingUserId];

        /*
         * Continue to the existing payment page
         * using the checkout token.
         */
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Continuing to Payment | MyHome</title>
        <style id="myhome-neutral-selection">
/* Neutral styling for the fallback selection stage; Step 2 is the payment page. */
body .summary-card,body .summary-card .summary-header,body .summary-card .price-box,body .summary-card .price-total,body .summary-card .total-payment,body .summary-card .stat-box,body .summary-card .stat,body .summary-card .booking-total,body .summary-card .checkout-note,body .summary-card .price-breakdown{background:#fff!important;color:#0b1324!important;border-color:#e3e5e9!important}
body .summary-card h2,body .summary-card h3,body .summary-card strong,body .summary-card .property-name,body .summary-card .total-amount{color:#0b1324!important}
body .summary-card .btn-gold,body .summary-card button[type=submit]{background:#0b1324!important;color:white!important;border-color:#0b1324!important}
body .summary-card .checkout-note{background:#f3f3f3!important}
</style><style>
.auto-price-info{display:flex;align-items:center;gap:12px;margin-top:22px;font-size:13px;line-height:1.5;padding:13px 16px}.auto-price-info>span:first-child{font-size:20px}.booking-card .section-description{color:#fff}.booking-card .btn-primary:disabled{opacity:.5;cursor:not-allowed}.booking-card .form-group{margin-bottom:18px}.booking-card .form-control{min-height:48px}.booking-card .btn-primary{min-height:48px}.booking-card [hidden]{display:none!important}
</style>
<style>
.summary-content .quick-stats .stat-box { display:flex; align-items:center; justify-content:center; gap:12px; }
.summary-content .quick-stats .stat-box > span { position:relative; left:6px; flex:0 0 auto; }
.summary-content .quick-stats .stat-box > span:last-child { text-align:left; }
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
            <form
                id="paymentRedirect"
                method="POST"
                
action="../payment/create_payment.php"

            >
                <input
                    type="hidden"
                    name="checkout_token"
                    value="<?= booking_escape($checkoutToken) ?>"
                >

                <p>Continuing to payment...</p>

                <button type="submit">
                    Continue to Payment
                </button>
            </form>

            <script>
                document.getElementById(
                    'paymentRedirect'
                ).submit();
            </script>
        </body>
        </html>
        <?php
        exit;
    }
}

/* ==========================================
   ACCOMMODATION PHOTO
========================================== */

$photos = property_images($accommodationId);
$propertyImage = '';

if (!empty($photos)) {
    $propertyImage = str_replace(
        '\\',
        '/',
        (string)($photos[0]['image_path'] ?? '')
    );
}

$hasQuote = (
    $totalPrice !== null &&
    $checkoutToken !== null
);

$personalStep = $hasQuote && ($isCheckoutPost || (($_GET['next'] ?? '') === '1')) && (!$errors || $isCheckoutPost);
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Create Booking | MyHome</title>

    <style>
        :root {
            --navy: #172542;
            --navy-dark: #0c1d3b;
            --gold: #f1c574;
            --cream: #f9f6f2;
            --white: #ffffff;
            --text: #172542;
            --muted: #667894;
            --border: #e8e2da;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--cream);
            color: var(--text);
            font-family: Arial, sans-serif;
            font-size: 13px;
        }

        button,
        input,
        select {
            font: inherit;
        }

        button {
            cursor: pointer;
        }

        a {
            text-decoration: none;
        }

        [hidden] {
            display: none !important;
        }

        /* HEADER */

        .topbar {
            height: 62px;
            padding: 0 5%;
            background: white;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .logo {
            font-family: Georgia, serif;
            font-size: 29px;
            font-weight: bold;
            color: var(--navy);
        }

        .back-link {
            color: var(--navy);
            font-weight: 600;
        }

        /* MAIN PAGE */

        .container {
            max-width: 1200px;
            margin: auto;
            padding: 24px 22px 35px;
        }

        .page-heading {
            margin-bottom: 21px;
        }

        .eyebrow {
            color: #a47737;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 1.3px;
        }

        .page-heading h1 {
            font-family: Georgia, serif;
            font-size: 38px;
            margin: 7px 0;
        }

        .subtitle {
            margin: 0;
            color: #526783;
            font-size: 14px;
        }

        /* TWO COLUMNS */

        .booking-layout {
            display: grid;
            grid-template-columns: 1.08fr .92fr;
            gap: 20px;
            align-items: start;
        }

        .card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 7px 22px rgba(15,31,58,.045);
        }

        .booking-card {
            padding: 23px;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 12px;
            font-family: Georgia, serif;
            font-size: 24px;
            margin: 0 0 18px;
            color: var(--navy);
        }

        .section-icon {
            font-family: Arial, sans-serif;
            font-size: 22px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-label {
            display: block;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 7px;
        }

        .form-control {
            width: 100%;
            height: 42px;
            border: 1px solid #d4dce7;
            border-radius: 9px;
            padding: 9px 12px;
            background: white;
            color: var(--navy);
            font-size: 13px;
        }

        .form-control:focus {
            outline: 2px solid #ead2a8;
            border-color: #d4ac6c;
        }

        .form-control::placeholder {
            color: #8b9bb1;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 16px;
        }

        .hint {
            margin: 5px 0 0;
            color: var(--muted);
            font-size: 11px;
        }

        /* GUEST COUNTER */

        .guest-counter {
            display: flex;
            align-items: center;
            height: 43px;
            border: 1px solid #d4dce7;
            border-radius: 9px;
        }

        .guest-counter input {
            flex: 1;
            width: 50px;
            min-width: 0;
            border: 0;
            outline: none;
            padding: 0 12px;
            color: var(--navy);
        }

        .counter-btn {
            width: 31px;
            height: 30px;
            margin-right: 5px;
            border: 0;
            border-radius: 7px;
            background: #f1f3f7;
            color: var(--navy);
            font-size: 20px;
        }

        .counter-btn:disabled {
            opacity: .4;
            cursor: not-allowed;
        }

        /* PERSONAL INFORMATION */

        .personal-section {
            border-top: 1px solid #e5e9ef;
            margin-top: 18px;
            padding-top: 20px;
        }

        .personal-section .section-title {
            margin-bottom: 7px;
        }

        .section-description {
            color: var(--muted);
            font-size: 12px;
            margin: 0 0 18px;
        }

        .required {
            color: #b94c42;
        }

        /* TERMS CHECKBOX */

        .terms-row {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin: 10px 0 5px;
            font-size: 12px;
            line-height: 1.6;
            color: #526783;
        }

        .terms-row input {
            accent-color: var(--navy);
            margin: 3px 0 0;
            flex-shrink: 0;
        }

        .policy-link {
            border: 0;
            padding: 0;
            background: transparent;
            color: #1766b3;
            font-size: inherit;
            font-weight: bold;
            text-decoration: underline;
            cursor: pointer;
        }

        .policy-link:hover {
            color: #b98843;
        }

        /* RENTAL INFORMATION */

        .rental-info {
            padding: 11px 13px;
            border-radius: 10px;
            background: #edf3fb;
            color: #334765;
            font-size: 11px;
            line-height: 1.6;
            margin: 0 0 15px;
        }

        .rental-info strong {
            color: var(--navy);
        }

        .rental-info p {
            margin: 3px 0 0;
        }

        /* BUTTONS */

        .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            width: 100%;
            min-height: 48px;
            border: 0;
            border-radius: 10px;
            font-weight: bold;
            font-size: 13px;
        }

        .btn-primary {
            background: var(--navy);
            color: white;
        }

        .btn-primary:hover {
            background: #253b62;
        }

        .btn-gold {
            background: var(--gold);
            color: var(--navy);
            font-size: 15px;
        }

        .btn-gold:hover {
            background: #f6d494;
        }

        .btn:disabled {
            opacity: .5;
            cursor: not-allowed;
        }

        /* ACCOMMODATION SUMMARY */

        .hotel-header {
            display: flex;
            align-items: center;
            gap: 16px;
            min-height: 113px;
            padding: 18px 20px;
            background: linear-gradient(
                110deg,
                #112442,
                #1c355b
            );
            color: white;
        }

        .hotel-photo,
        .hotel-placeholder {
            width: 130px;
            height: 78px;
            border-radius: 10px;
            flex-shrink: 0;
        }

        .hotel-photo {
            object-fit: cover;
            border: 2px solid #d7c398;
        }

        .hotel-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #304765;
            color: var(--gold);
            font-family: Georgia, serif;
            font-size: 28px;
        }

        .hotel-info h2 {
            font-family: Georgia, serif;
            font-size: 21px;
            line-height: 1.2;
            margin: 0 0 8px;
        }

        .hotel-info p {
            margin: 0;
            color: #dbe4ef;
            font-size: 12px;
        }

        .summary-content {
            padding: 20px;
        }

        .quick-stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 22px;
        }

        .stat-box {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 11px;
            padding: 12px;
            min-height: 61px;
            background: #fff1dc;
            border: 1px solid #f5dfbc;
            border-radius: 10px;
        }

        .stat-icon {
            font-size: 24px;
        }

        .stat-box strong {
            display: block;
            font-size: 14px;
        }

        .stat-box span:last-child {
            font-size: 12px;
        }

        /* PRICE BREAKDOWN */


        .price-title {
            font-family: Georgia, serif;
            font-size: 23px;
            margin: 0 0 13px;
        }

        .price-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px solid #e5e9ef;
            font-size: 12px;
        }

        .price-row span {
            color: #526783;
        }

        .price-row strong {
            white-space: nowrap;
        }

        .total-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 16px;
            padding: 16px;
            border-radius: 11px;
            background: #ffedcf;
            font-size: 20px;
            font-weight: bold;
        }

        .total-box strong {
            font-size: 25px;
        }

        .deposit-note {
            margin: 10px 2px 0;
            color: #526783;
            font-size: 11px;
            line-height: 1.6;
        }

        .nightly-details {
            margin-top: 16px;
            border-radius: 10px;
            background: #f5f3f1;
        }

        .nightly-details summary {
            padding: 14px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .nightly-table-wrap {
            padding: 0 12px 12px;
            max-height: 150px;
            overflow: auto;
        }

        .nightly-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }

        .nightly-table th,
        .nightly-table td {
            padding: 8px 5px;
            border-bottom: 1px solid #e5e9ef;
            text-align: left;
        }

        .checkout-area {
            margin-top: 22px;
        }

        .checkout-note {
            margin-top: 13px;
            padding: 14px;
            background: #f4f6fa;
            border-radius: 10px;
            text-align: center;
            font-size: 12px;
            line-height: 1.7;
            color: #526783;
        }

        .checkout-note strong {
            color: var(--navy);
        }

        .waiting-message {
            text-align: center;
            color: var(--muted);
            font-size: 12px;
        }

        .error {
            padding: 11px 13px;
            margin-bottom: 12px;
            background: #fff0f0;
            border: 1px solid #f0c3c3;
            border-radius: 9px;
            color: #a83232;
            font-size: 12px;
        }

        .stale-notice {
            color: #9b6e32;
            font-size: 12px;
            margin-top: 9px;
        }

        /* POLICY POPUP */

        .policy-modal {
            border: none;
            border-radius: 18px;
            width: min(600px, 92vw);
            max-height: 85vh;
            padding: 0;
            background: white;
            color: var(--navy);
            box-shadow: 0 20px 65px rgba(0,0,0,.22);
        }

        .policy-modal::backdrop {
            background: rgba(7,23,47,.65);
        }

        .policy-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 22px 25px;
            border-bottom: 1px solid var(--border);
        }

        .policy-header h2 {
            font-family: Georgia, serif;
            font-size: 25px;
            margin: 0;
        }

        .policy-close {
            border: none;
            background: #f1f3f7;
            border-radius: 8px;
            width: 35px;
            height: 35px;
            font-size: 24px;
            color: var(--navy);
        }

        .policy-body {
            padding: 20px 25px;
            max-height: 55vh;
            overflow-y: auto;
            font-size: 13px;
            line-height: 1.8;
            color: #526783;
        }

        .policy-body h3 {
            color: var(--navy);
            font-size: 14px;
            margin: 17px 0 5px;
        }

        .policy-body p {
            margin: 0 0 11px;
        }

        .policy-footer {
            padding: 16px 25px 22px;
            border-top: 1px solid var(--border);
        }

        .policy-done {
            width: 100%;
            background: var(--navy);
            color: white;
            border: none;
            border-radius: 9px;
            padding: 13px;
            font-weight: bold;
        }

        .policy-done:hover {
            background: #253b62;
        }

        /* RESPONSIVE */

        @media (max-width: 850px) {
            .booking-layout {
                grid-template-columns: 1fr;
            }

            .container {
                padding: 22px 16px;
            }
        }

        @media (max-width: 480px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .page-heading h1 {
                font-size: 31px;
            }

            .hotel-photo,
            .hotel-placeholder {
                width: 95px;
                height: 70px;
            }

            .hotel-info h2 {
                font-size: 17px;
            }

            .total-box strong {
                font-size: 20px;
            }
        }
    
/* Sunset glass booking layout */
:root{--navy:#fff;--text:#fff;--muted:#f5eae5;--border:rgba(255,255,255,.35)}
html{min-height:100%;background:#77574f}body{min-height:100vh;color:white;background:linear-gradient(rgba(20,15,25,.24),rgba(20,15,25,.24)),url('../assets/mount-kinabalu.png') center/cover fixed no-repeat;font-family:Arial,sans-serif;font-size:14px}
.topbar{height:76px;background:transparent;border-bottom:1px solid #ffffff30;padding:0 5.5%;gap:20px}.mh-booking-logo img{height:32px;width:auto;max-width:165px;object-fit:contain}.mh-booking-nav{display:flex;gap:5px;padding:5px 12px;border:1px solid #ffffff55;background:#ffffff20;border-radius:100px;backdrop-filter:blur(12px)}.mh-booking-nav a{color:white;padding:10px 18px;border-radius:100px}.mh-booking-nav a.active{background:#ffffff30;font-weight:bold}.mh-booking-user{display:flex;gap:22px;align-items:center}.mh-booking-user a{color:white;font-weight:bold}.mh-booking-avatar{width:28px;height:28px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:6px}
.container{max-width:1320px;width:94%;padding:35px 0;min-height:calc(100vh - 76px);display:flex;align-items:center}.booking-layout{width:100%;grid-template-columns:112px minmax(0,1.12fr) minmax(0,1fr);gap:22px;align-items:stretch}.stepper{align-self:center;display:flex;flex-direction:column;align-items:center;padding:22px 8px;gap:10px;border-radius:32px;text-align:center}.stepper,.card{background:rgba(100,65,58,.22);backdrop-filter:blur(18px);border:1px solid #ffffff50;box-shadow:0 10px 35px #00000015}.stepper .step{display:flex;flex-direction:column;align-items:center;gap:7px;font-size:13px;line-height:1.4}.stepper b{width:38px;height:38px;border:1px solid #ffffffaa;border-radius:50%;display:grid;place-items:center;font-size:18px}.stepper .active b,.stepper .done b{background:white;color:#171717}.stepper i{height:24px;width:1px;background:#ffffff65}.stepper .locked{opacity:.75}.card{border-radius:32px;min-width:0}.booking-card{padding:27px}.section-title{font-family:Arial,sans-serif;font-size:25px;margin-bottom:10px}.section-description{font-size:14px;margin-bottom:24px}.form-label{font-size:14px}.form-control,.guest-counter{background:#ffffff16;border:1px solid #ffffff65;color:white;border-radius:15px;height:45px}.form-control option{color:#222;background:#fff}.form-control::placeholder{color:#f2e5e0}.guest-counter input,.counter-btn{background:transparent;color:white}.counter-btn{font-size:24px}.form-control[type=date]{color-scheme:dark}.hint{font-size:13px}.rental-info,.stat-box,.total-box,.checkout-note{background:#ffffff17;border:1px solid #ffffff50;color:white;border-radius:17px}.rental-info{font-size:14px;padding:15px 20px}.rental-info-list{margin:5px 0 0;padding-left:22px}.rental-info-heading{display:flex;gap:12px}.btn-primary,.btn-gold{background:#fff4e9;color:#161616;border-radius:18px;font-size:16px;margin-top:22px}.btn-primary:hover,.btn-gold:hover{background:white;color:#161616}.hotel-header{background:transparent;padding:22px 24px 0;min-height:0}.hotel-photo,.hotel-placeholder{width:120px;height:70px;border:1px solid #ffffff66;border-radius:14px}.hotel-info h2{font-family:Arial,sans-serif;font-size:23px}.hotel-info p,.price-row span,.deposit-note,.terms-row,.policy-link{color:white}.summary-content{padding:18px 24px 25px}.quick-stats{margin-bottom:18px}.stat-box{min-height:54px}.price-title{font-style:italic;font-size:27px}.price-row{border-color:#ffffff35;font-size:14px;padding:9px 0}.total-box{font-size:20px;padding:14px}.total-box strong{font-size:26px}.deposit-note{font-size:13px}.checkout-note{margin-top:22px}.checkout-note strong{color:white}.personal-section{border:0;margin:0;padding:0}.policy-modal{color:#222}.policy-modal h2,.policy-modal h3,.policy-close{color:#222}.policy-done{background:#222;color:white}.stale-notice{color:#fff}.required{color:#fff}.price-row small{color:white!important}.edit-link{display:inline-block;color:white;text-decoration:underline;margin-bottom:16px}.summary-card{display:flex;flex-direction:column}.summary-content{flex:1;display:flex;flex-direction:column}.checkout-area{margin-top:auto;padding-top:15px}
@media(max-width:950px){.booking-layout{grid-template-columns:95px minmax(0,1fr)}.summary-card{grid-column:2}.stepper{grid-row:1/3;align-self:start}.container{display:block}.mh-booking-nav a{padding:8px}}@media(max-width:600px){.topbar{height:auto;flex-wrap:wrap;padding:12px}.mh-booking-nav{order:3;width:100%;justify-content:center}.booking-layout{grid-template-columns:1fr}.stepper{grid-row:auto;flex-direction:row;justify-content:space-around;border-radius:20px}.stepper i{height:1px;width:12px}.summary-card{grid-column:auto}.booking-card{padding:20px}.stepper .step{font-size:10px}.stepper b{width:28px;height:28px;font-size:14px}}
</style><style>.phone-wrap{display:flex;gap:5px;align-items:stretch}.phone-wrap #dialCode{display:grid;place-items:center;padding:0 10px;border:1px solid #ffffff65;border-radius:15px;background:#ffffff16;white-space:nowrap}.phone-wrap input{min-width:0}.form-control.user-valid{border-color:#7cdd91}.form-control.user-invalid{border-color:#ff9696}.personal-section .hint{min-height:15px;font-size:11px}.stat-icon svg,.section-icon svg{display:block}.personal-section select{color-scheme:dark}.personal-section select option{background:#303038;color:white}</style>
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

<!-- ==========================================
     TOP NAVIGATION
========================================== -->

<header class="mh-unified-header" >
<a href="../index.php" class="mh-u-logo"><img src="../assets/myhome-logo-transparent.png" alt="MyHome"></a>
<nav class="mh-u-nav" aria-label="Main navigation"><a href="../index.php">Home</a><a class="active" href="../accommodation/stays.php">Stays</a><a href="../customer/history.php">My Bookings</a><a href="../index.php#contact">Contact</a><a href="../index.php#help">Help</a></nav>
<div class="mh-u-right"><button type="button" class="currency-trigger" data-currency-open aria-label="Choose currency">MYR ▾</button><a class="mh-u-account" href="../customer/profile.php" aria-label="Manage account"><span class="mh-u-avatar"><?php if (!empty(($bookingProfile['profile_image'] ?? ''))): ?><img src="<?= booking_escape(($bookingProfile['profile_image'] ?? '')) ?>" alt="" onerror="this.style.display='none';this.nextElementSibling.hidden=false"><span hidden><?= booking_escape(strtoupper(substr((string)($bookingProfile['full_name'] ?? 'Guest'), 0, 1))) ?></span><?php else: ?><?= booking_escape(strtoupper(substr((string)($bookingProfile['full_name'] ?? 'Guest'), 0, 1))) ?><?php endif; ?></span><span class="mh-u-name"><?= booking_escape(($bookingProfile['full_name'] ?? 'Guest')) ?></span></a></div>
</header>

<main class="container">

    <div class="booking-layout">
        <aside class="stepper" aria-label="Booking progress">
          <?php foreach (['Booking Details','Personal Information','Payment','Confirm Payment'] as $i => $label): ?>
            <?php if ($i): ?><i aria-hidden="true"></i><?php endif; ?>
            <div class="step <?= $i === ($personalStep ? 1 : 0) ? 'active' : ($i === 0 && $personalStep ? 'done' : 'locked') ?>"><b><?= $i === 0 && $personalStep ? '✓' : $i+1 ?></b><span><?= booking_escape($label) ?></span></div>
          <?php endforeach; ?>
        </aside>
        <!-- ==================================
             LEFT: BOOKING DETAILS
        =================================== -->

        <section class="card booking-card">

            <h2 class="section-title" <?= $personalStep ? 'hidden' : '' ?>>
                <span class="section-icon">▣</span>
                1. Booking Details
            </h2>
            <p class="section-description" <?= $personalStep ? 'hidden' : '' ?>><?= $isMonthly ? 'Select your move-in date and rental duration.' : 'Select your room and stay dates.' ?></p>

            <?php foreach ($errors as $error): ?>
                <div class="error">
                    <?= booking_escape($error) ?>
                </div>
            <?php endforeach; ?>

            <form
                <?= $personalStep ? 'hidden' : '' ?>
                id="bookingForm"
                method="GET"
                action="booking.php"
            >

                <input
                    type="hidden"
                    name="id"
                    value="<?= (int)$accommodationId ?>"
                >

                <input type="hidden" name="package" value="<?= booking_escape($packageCode) ?>">
                <input type="hidden" name="rental_mode" value="<?=booking_escape($selectedRentalMode)?>">
                <!-- ROOM TYPE -->

                <?php if ($hasRoomTypes): ?>

                    <div class="form-group">

                        <label class="form-label" for="room">
                            Room Type
                        </label>

                        <select
                            id="room"
                            name="room"
                            class="form-control"
                            required
                        >

                            <option value="">
                                Select your room
                            </option>

                            <?php foreach ($rooms as $room): ?>

                                <?php
                                $currentRoomId =
                                    (int)$room['room_type_id'];

                                $roomCapacity = min(
                                    $propertyCapacity,
                                    max(1, (int)$room['max_guests'])
                                );

                                $roomPrice = discounted_price(
                                    $accommodation,
                                    $room['price']
                                );
                                ?>

                                <option
                                    value="<?= $currentRoomId ?>"
                                    data-capacity="<?= $roomCapacity ?>"
                                    <?= $roomId === $currentRoomId
                                        ? 'selected' : '' ?>
                                >
                                    <?= booking_escape($room['room_name']) ?>
                                    —
                                    <?= booking_money($roomPrice) ?>
                                    / <?= $priceUnit ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                <?php else: ?>

                    <div class="form-group">
                        <label class="form-label">
                            Accommodation Type
                        </label>

                        <div class="form-control">
                            Entire Accommodation
                        </div>
                    </div>

                <?php endif; ?>

                <!-- DATES -->

                <div class="form-grid">

                    <div class="form-group">

                        <label class="form-label" for="checkin">
                            <?= $isMonthly
                                ? 'Move-in Date'
                                : 'Check-in Date' ?>
                        </label>

                        <input
                            type="date"
                            id="checkin"
                            name="checkin"
                            class="form-control"
                            min="<?= $today ?>"
                            value="<?= booking_escape($checkIn) ?>"
                            required
                        >

                    </div>

                    <?php if ($isMonthly): ?>
                    <div class="form-group">
                        <label class="form-label" for="rental_months">Rental Duration</label>
                        <select id="rental_months" name="rental_months" class="form-control" required>
                            <?php for ($m=$monthlyMin; $m<=$monthlyMax; $m++): ?>
                                <option value="<?= $m ?>" <?= $m===$monthlyDuration?'selected':'' ?>><?= $m ?> <?= $m===1?'month':'months' ?></option>
                            <?php endfor; ?>
                        </select>
                        <input type="hidden" id="checkout" name="checkout" value="<?= booking_escape($checkOut) ?>">
                    </div>
                    <div class="rental-info" style="grid-column:1/-1;color:#000000!important" role="status">
                        Calculated move-out date: <strong id="monthlyMoveOut" style="color:#000000!important">—</strong>
                    </div>
                    <?php else: ?>
                    <div class="form-group">

                        <label class="form-label" for="checkout">
                            <?= $isMonthly
                                ? 'Move-out Date'
                                : 'Check-out Date' ?>
                        </label>

                        <input
                            type="date"
                            id="checkout"
                            name="checkout"
                            class="form-control"
                            min="<?= $tomorrow ?>"
                            value="<?= booking_escape($checkOut) ?>"
                            required
                        >

                    </div>

                    <?php endif; ?>
                </div>

                <!-- GUESTS -->

                <div class="form-group">

                    <label class="form-label" for="guests">
                        Number of Guests
                    </label>

                    <div class="guest-counter">

                        <input
                            type="number"
                            id="guests"
                            name="guests"
                            min="1"
                            max="<?= $maxGuests ?>"
                            value="<?= $guests === false
                                ? ''
                                : (int)$guests ?>"
                            required
                        >

                        <button
                            type="button"
                            id="decreaseGuests"
                            class="counter-btn"
                            aria-label="Decrease guests"
                        >
                            −
                        </button>

                        <button
                            type="button"
                            id="increaseGuests"
                            class="counter-btn"
                            aria-label="Increase guests"
                        >
                            +
                        </button>

                    </div>

                    <p class="hint" id="capacityText">
                        Maximum <?= $maxGuests ?> guests
                    </p>

                </div>

                <!-- RENTAL INFORMATION -->


<!-- RENTAL INFORMATION -->

<div class="rental-info auto-price-info" role="note"><span aria-hidden="true">ⓘ</span><span>Total price is automatically calculated based on your selected dates.</span></div>
                <!-- NEXT BUTTON -->

                <button
                    type="submit"
                    name="next"
                    value="1"
                    <?= !$hasQuote ? 'disabled' : '' ?>
                    class="btn btn-primary"
                >
                    Next →
                </button>

                <p
                    id="staleNotice"
                    class="stale-notice"
                    hidden
                >
                    Booking details changed.
                    Updating your price automatically.
                </p>

            </form>

            <!-- ==================================
                 PERSONAL INFORMATION
            =================================== -->

            <div class="personal-section" <?= !$personalStep ? 'hidden' : '' ?>>
                <a class="edit-link" href="?<?= booking_escape(http_build_query(['id'=>$accommodationId,'room'=>$roomId,'package'=>$packageCode,'rental_mode'=>$selectedRentalMode,'checkin'=>$checkIn,'checkout'=>$checkOut,'guests'=>$guests])) ?>">← Edit booking details</a>

                <h2 class="section-title">
                    <span class="section-icon"><svg aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg></span>
                    2. Personal Information
                </h2>

                <p class="section-description">
                    Please provide your details for booking
                    confirmation and check-in.
                </p>

                <form
                    id="personalForm"
                    method="POST"
                    action="booking.php"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="checkout"
                    >

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int)$accommodationId ?>"
                    >

                    <input
                        type="hidden"
                        name="checkout_token"
                        value="<?= booking_escape($checkoutToken ?? '') ?>"
                    >

                    <div class="form-grid">

                        <!-- FULL NAME -->

                        <div class="form-group">

                            <label class="form-label" for="full_name">
                                Full Name
                                <span class="required">*</span>
                            </label>

                            <input
                                type="text"
                                id="full_name"
                                name="full_name"
                                class="form-control"
                                placeholder="Enter your full name"
                                maxlength="120"
                                autocomplete="name"
                                value="<?= booking_escape($personal['full_name']) ?>"
                                required
                            >

                        </div>

                        <!-- EMAIL -->

                        <div class="form-group">

                            <label class="form-label" for="email">
                                Email Address
                                <span class="required">*</span>
                            </label>

                            <input
                                type="email"
                                id="email"
                                name="email"
                                class="form-control"
                                placeholder="you@example.com"
                                maxlength="254"
                                autocomplete="email"
                                value="<?= booking_escape($personal['email']) ?>"
                                required
                            >

                        </div>

                        <!-- ID TYPE -->

                        <div class="form-group">

                            <label class="form-label" for="id_type">
                                ID Type
                                <span class="required">*</span>
                            </label>

                            <select
                                id="id_type"
                                name="id_type"
                                class="form-control"
                                required
                            >

                                <option value="">
                                    Select ID Type
                                </option>

                                <?php foreach (
                                    ['NRIC', 'Passport']
                                    as $idType
                                ): ?>

                                    <option
                                        value="<?= booking_escape($idType) ?>"
                                        <?= $personal['id_type'] === $idType
                                            ? 'selected' : '' ?>
                                    >
                                        <?= $idType === 'NRIC' ? 'National ID (IC)' : 'Passport' ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- ID NUMBER -->

                        <div class="form-group">

                            <label class="form-label" for="id_number">
                                ID Number
                                <span class="required">*</span>
                            </label>

                            <input
                                type="text"
                                id="id_number"
                                name="id_number"
                                class="form-control"
                                placeholder="NRIC / Passport number" aria-describedby="idHint"
                                maxlength="30"
                                autocomplete="off"
                                value="<?= booking_escape($personal['id_number']) ?>"
                                required
                            >
                            <p class="hint" id="idHint"></p>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="country">Country *</label>
                            <select class="form-control" id="country" name="country" required>
                            <?php foreach ($bookingCountries as $country => $rule): ?>
                                <option <?= $personal['country'] === $country ? 'selected' : '' ?>><?= booking_escape($country) ?></option>
                            <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="phone">Phone Number *</label>
                            <div class="phone-wrap"><span id="dialCode">+60</span><input type="tel" inputmode="numeric" maxlength="15" id="phone" name="phone" class="form-control" autocomplete="off" placeholder="Enter phone number" value="<?= booking_escape($personal['phone']) ?>" required></div>
                            <p class="hint" id="phoneHint"></p>
                        </div>
                    </div>

                    <!-- ==================================
                         CLICKABLE POLICIES
                    =================================== -->

                    <div class="terms-row">

                        <input
                            type="checkbox"
                            id="agree_terms"
                            name="agree_terms"
                            value="1"
                            <?= $agreed ? 'checked' : '' ?>
                            required
                        >

                        <label for="agree_terms">

                            I have read and agree to the

                            <button
                                type="button"
                                class="policy-link"
                                data-policy="terms"
                            >
                                Terms & Conditions
                            </button>

                            and

                            <button
                                type="button"
                                class="policy-link"
                                data-policy="privacy"
                            >
                                Privacy Policy
                            </button>.

                        </label>

                    </div>

<button type="submit"
        class="btn btn-primary"
        id="proceedButton"
        data-loading="Preparing your payment...">
    Next →
</button>
                </form>

            </div>

        </section>

        <!-- ==================================
             RIGHT: BOOKING SUMMARY
        =================================== -->

        <section class="card summary-card">

            <div class="hotel-header">

                <?php if ($propertyImage !== ''): ?>

                    
<img
    src="<?= booking_escape(
        preg_match('~^(https?://|/|data:)~i', $propertyImage)
            ? $propertyImage
            : '../' . ltrim($propertyImage, './')
    ) ?>"
    alt="<?= booking_escape($propertyName) ?>"
    class="hotel-photo"
>


                <?php else: ?>

                    <div class="hotel-placeholder">
                        MH
                    </div>

                <?php endif; ?>

                <div class="hotel-info">

                    <h2>
                        <?= booking_escape($propertyName) ?>
                    </h2>

                    <p>
                        <?= booking_escape($propertyType) ?>
                        ·
                        <?= $isMonthly
                            ? 'Monthly Rental'
                            : 'Nightly Rental' ?>
                    </p>

                </div>

            </div>

            <div class="summary-content">

                <!-- SUMMARY STATS -->

                <div class="quick-stats">

                    <div class="stat-box">

                        <span class="stat-icon"><svg aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18V5m18 13v-7H3m0 5h18M7 11V7h5v4m0-4h6a3 3 0 0 1 3 3"/></svg></span>

                        <span>
                            <strong>
                                Max <?= $maxGuests ?>
                            </strong>
                            guests
                        </span>

                    </div>

                    <div class="stat-box">

                        <span class="stat-icon"><svg aria-hidden="true" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-13 4h2m4 0h2m-8 3h2"/></svg></span>

                        <span>
                            <strong>
                                <?= $hasQuote ? $units : '—' ?>
                            </strong>

                            <?= $isMonthly
                                ? 'month(s)'
                                : 'night(s)' ?>
                        </span>

                    </div>

                </div>

                <h3 class="price-title">
                    Price Breakdown
                </h3>

                <div id="priceContent">

                    <?php if ($hasQuote): ?>

                        <div class="price-row">

                            <span>
                                <?= $hasRoomTypes
                                    ? 'Room subtotal'
                                    : 'Accommodation subtotal' ?>

                                <?php if (!$isMonthly && $units > 0): ?>

                                    (<?= booking_money($baseTotal / $units) ?>
                                    × <?= $units ?> nights)

                                <?php endif; ?>
                            </span>

                            <strong>
                                <?= booking_money($baseTotal) ?>
                            </strong>

                        </div>

                        <div class="price-row">

                            <span>
                                Weekend / holiday charges
                            </span>

                            <strong>
                                <?= booking_money($surchargeTotal) ?>
                            </strong>

                        </div>

                        <?php if (!empty($mhDiscountAmount)): ?><div class="price-row"><span><?= booking_escape($mhPromotion['name']) ?> savings (included in subtotal)</span><strong style="color:#0A0F1C">−<?= booking_money($mhDiscountAmount) ?></strong></div><?php endif; ?>
                        <div class="price-row">
                            <span>Booking fee</span>
                            <strong>RM 0.00</strong>
                        </div>

                        <?php if ($securityDeposit > 0): ?>

                            <div class="price-row">
                                <span>
                                    Security deposit
                                    <small style="color:#a47737;">
                                        (Refundable)
                                    </small>
                                </span>
                                <strong>
                                    <?= booking_money($securityDeposit) ?>
                                </strong>
                            </div>

                        <?php endif; ?>

                        <div class="total-box">

                            <span>Total Payment</span>

                            <strong>
                                <?= booking_money($totalPayable ?? $totalPrice) ?>
                            </strong>

                        </div>

                        
<?php if ($securityDeposit > 0): ?>
    <p class="deposit-note">
        <?php if ($isMonthly): ?>
            Includes a one-time refundable security deposit of
            <?= booking_money($securityDeposit) ?>.
            Your deposit will be refunded to your original
            payment account within 14 days after move-out
            confirmation, subject to applicable deductions.
        <?php else: ?>
            Includes a refundable security deposit of
            <?= booking_money($securityDeposit) ?>.
            Your deposit will be refunded to your original
            payment account within 14 days after check-out
            confirmation, less any applicable late-checkout
            penalties or other valid deductions.
        <?php endif; ?>
    </p>
<?php endif; ?>


                    <?php else: ?>

                        <div class="price-row">
                            <span>Room subtotal</span>
                            <strong>—</strong>
                        </div>

                        <div class="price-row">
                            <span>Weekend / holiday charges</span>
                            <strong>—</strong>
                        </div>

                        <?php if (!empty($mhDiscountAmount)): ?><div class="price-row"><span><?= booking_escape($mhPromotion['name']) ?> savings (included in subtotal)</span><strong style="color:#0A0F1C">−<?= booking_money($mhDiscountAmount) ?></strong></div><?php endif; ?>
                        <div class="price-row">
                            <span>Booking fee</span>
                            <strong>RM 0.00</strong>
                        </div>

                        <div class="total-box">
                            <span>Total Payment</span>
                            <strong>RM 0.00</strong>
                        </div>

                    <?php endif; ?>

                </div>

                <!-- PROCEED TO PAYMENT -->

                <div class="checkout-area" id="checkoutArea">

                    <div class="checkout-note">

                        <strong>
                            ◷ &nbsp; Quote valid for 15 minutes
                        </strong>



                    </div>

                </div>

            </div>

        </section>

    </div>

</main>

<!-- ==========================================
     TERMS & PRIVACY POPUP
========================================== -->

<dialog id="policyModal" class="policy-modal">

    <div class="policy-header">

        <h2 id="policyTitle">
            Policy
        </h2>

        <button
            type="button"
            id="closePolicy"
            class="policy-close"
            aria-label="Close policy"
        >
            &times;
        </button>

    </div>

    <div class="policy-body" id="policyBody"></div>

    <div class="policy-footer">

        <button
            type="button"
            id="donePolicy"
            class="policy-done"
        >
            I Understand
        </button>

    </div>

</dialog>

<!-- ==========================================
     TERMS & CONDITIONS CONTENT
========================================== -->

<template id="termsContent">

    <h3>1. Booking Confirmation</h3>

    <p>
        A booking is confirmed only after the required
        payment has been successfully processed and
        a booking confirmation has been issued.
    </p>

    <h3>2. Accurate Booking Information</h3>

    <p>
        Guests must provide accurate personal
        information, booking dates, guest numbers
        and contact details.
    </p>

    <h3>3. Accommodation Pricing</h3>

    <p>
        Accommodation prices depend on the selected
        property, room type, rental period and dates.
        Weekend and public holiday surcharges may apply
        as displayed during booking.
    </p>

    <h3>4. Payment</h3>

    <p>
        Payments must be completed using the payment
        methods supported by MyHome. A quotation does
        not guarantee accommodation availability.
    </p>

    <h3>5. Cancellation and Refunds</h3>

    <p>
        Cancellation and refund eligibility depend
        on the applicable accommodation booking policy.
        Guests should review the cancellation
        requirements before making payment.
    </p>

    <h3>6. Check-in and Check-out</h3>

    <p>
        Guests must follow the accommodation owner's
        check-in and check-out requirements.
    </p>

    <h3>7. Guest Responsibilities</h3>

    <p>
        Guests must follow house rules, respect
        property facilities and comply with maximum
        guest limits.
    </p>

</template>

<!-- ==========================================
     PRIVACY POLICY CONTENT
========================================== -->

<template id="privacyContent">

    <h3>1. Personal Information Collected</h3>

    <p>
        MyHome may collect guest information such as
        full name, email address, phone number,
        nationality and identification details
        where required for booking and check-in.
    </p>

    <h3>2. Purpose of Collection</h3>

    <p>
        Guest information is used to process
        reservations, communicate booking updates,
        support check-in and provide guest support.
    </p>

    <h3>3. Sharing Information</h3>

    <p>
        Relevant booking information may be shared
        with accommodation owners and payment
        service providers where necessary.
    </p>

    <h3>4. Information Security</h3>

    <p>
        MyHome aims to protect personal information
        against unauthorised access, loss and misuse
        through appropriate security measures.
    </p>

    <h3>5. Data Retention</h3>

    <p>
        Personal information should be retained only
        for as long as necessary for booking operations,
        applicable legal requirements and legitimate
        business purposes.
    </p>

    <h3>6. Guest Rights</h3>

    <p>
        Guests may contact MyHome to request access
        to or correction of their personal information,
        subject to applicable law.
    </p>

    <h3>7. Contact</h3>

    <p>
        Guests may contact MyHome through its
        official guest support channel for
        privacy-related enquiries.
    </p>

</template>

<!-- ==========================================
     PAGE INTERACTIONS
========================================== -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const roomSelect =
        document.getElementById('room');

    const guestsInput =
        document.getElementById('guests');

    const decreaseGuests =
        document.getElementById('decreaseGuests');

    const increaseGuests =
        document.getElementById('increaseGuests');

    const capacityText =
        document.getElementById('capacityText');

    const checkInInput =
        document.getElementById('checkin');

    const checkOutInput =
        document.getElementById('checkout');

    const priceContent =
        document.getElementById('priceContent');

    const checkoutArea =
        document.getElementById('checkoutArea');

    const staleNotice =
        document.getElementById('staleNotice');

    const propertyCapacity =
        <?= (int)$propertyCapacity ?>;

    /* GUEST CAPACITY */

    function updateCapacity() {

        let maximum = propertyCapacity;

        if (
            roomSelect &&
            roomSelect.selectedOptions.length
        ) {
            const selected =
                roomSelect.selectedOptions[0];

            if (selected.dataset.capacity) {
                maximum = Number(
                    selected.dataset.capacity
                );
            }
        }

        guestsInput.max = maximum;

        capacityText.textContent =
            'Maximum ' + maximum + ' guests';

        if (Number(guestsInput.value) > maximum) {
            guestsInput.value = maximum;
        }

        updateCounterButtons();
    }

    function updateCounterButtons() {

        const current = Number(guestsInput.value);
        const maximum = Number(guestsInput.max);

        decreaseGuests.disabled = current <= 1;
        increaseGuests.disabled = current >= maximum;
    }

    decreaseGuests.addEventListener('click', function () {

        const current = Number(guestsInput.value) || 1;

        guestsInput.value = Math.max(1, current - 1);

        updateCounterButtons();
        invalidatePrice();
    });

    increaseGuests.addEventListener('click', function () {

        const current = Number(guestsInput.value) || 1;
        const maximum = Number(guestsInput.max);

        guestsInput.value = Math.min(maximum, current + 1);

        updateCounterButtons();
        invalidatePrice();
    });

    /* DATE VALIDATION */

    const rentalMonths = document.getElementById('rental_months');
    const monthlyMoveOut = document.getElementById('monthlyMoveOut');
    function updateCheckoutDate() {
        if (rentalMonths) {
            const parts = checkInInput.value.split('-').map(Number);
            const months = Number(rentalMonths.value);
            if (!checkInInput.value || !Number.isInteger(months) || months < 1) {
                checkOutInput.value = '';
                monthlyMoveOut.textContent = '—';
                return;
            }
            const target = new Date(Date.UTC(parts[0], parts[1]-1+months, 1));
            const last = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth()+1, 0)).getUTCDate();
            target.setUTCDate(Math.min(parts[2], last));
            checkOutInput.value = target.toISOString().slice(0,10);
            monthlyMoveOut.textContent = target.toLocaleDateString('en-GB', {day:'numeric',month:'short',year:'numeric',timeZone:'UTC'});
            return;
        }


        if (!checkInInput.value) {
            return;
        }

        const parts = checkInInput.value
            .split('-')
            .map(Number);

        const nextDay = new Date(
            Date.UTC(
                parts[0],
                parts[1] - 1,
                parts[2] + 1
            )
        );

        const minimumDate = nextDay
            .toISOString()
            .slice(0, 10);

        checkOutInput.min = minimumDate;

        if (
            checkOutInput.value &&
            checkOutInput.value < minimumDate
        ) {
            checkOutInput.value = '';
        }
    }

    /* INVALIDATE PRICE */

    const bookingForm = document.getElementById('bookingForm');
    const nextButton = bookingForm.querySelector('button[name="next"]');
    let quoteTimer;
    let quoteReady = <?= $hasQuote ? 'true' : 'false' ?>;
    bookingForm.addEventListener('submit', function(event) {
        if (!quoteReady || event.submitter !== nextButton || !bookingForm.checkValidity()) {
            event.preventDefault();
            invalidatePrice();
        }
    });
    function invalidatePrice() {
        if (bookingForm.hidden) return;
        clearTimeout(quoteTimer);
        quoteReady = false;
        nextButton.disabled = true;
        if (priceContent) priceContent.style.opacity = '0.45';
        if (staleNotice) staleNotice.hidden = true;
        if (!bookingForm.checkValidity() || !checkInInput.value || !checkOutInput.value || checkOutInput.value <= checkInInput.value) return;
        if (staleNotice) staleNotice.hidden = false;
        quoteTimer = setTimeout(function () {
            if (!bookingForm.checkValidity()) return;
            const url = new URL(bookingForm.action, location.href);
            const params = new URLSearchParams(new FormData(bookingForm));
            params.delete("next");
            url.search = params.toString();
            location.replace(url.href);
        }, 350);
    }
    nextButton.disabled = !<?= $hasQuote ? 'true' : 'false' ?>;

    if (roomSelect) {
        roomSelect.addEventListener('change', function () {
            updateCapacity();
            invalidatePrice();
        });
    }

    checkInInput.addEventListener('change', function () {
        updateCheckoutDate();
        invalidatePrice();
    });

    if (rentalMonths) rentalMonths.addEventListener('change', function () { updateCheckoutDate(); invalidatePrice(); });
    checkOutInput.addEventListener('change', invalidatePrice);
    checkInInput.addEventListener('input', function () { updateCheckoutDate(); invalidatePrice(); });
    checkOutInput.addEventListener('input', invalidatePrice);

    guestsInput.addEventListener('input', function () {
        updateCounterButtons();
        invalidatePrice();
    });

    updateCapacity();
    updateCheckoutDate();
    updateCounterButtons();
    if (!bookingForm.hidden && !bookingForm.checkValidity()) { quoteReady = false; nextButton.disabled = true; }

    /* ======================================
       TERMS & PRIVACY MODAL
    ====================================== */

    const modal =
        document.getElementById('policyModal');

    const modalTitle =
        document.getElementById('policyTitle');

    const modalBody =
        document.getElementById('policyBody');

    document.querySelectorAll('[data-policy]')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                const type = button.dataset.policy;

                const templateId = type === 'terms'
                    ? 'termsContent'
                    : 'privacyContent';

                modalTitle.textContent = type === 'terms'
                    ? 'Terms & Conditions'
                    : 'Privacy Policy';

                const template =
                    document.getElementById(templateId);

                modalBody.replaceChildren(
                    template.content.cloneNode(true)
                );

                modal.showModal();
            });
        });

    document.getElementById('closePolicy')
        .addEventListener('click', function () {
            modal.close();
        });

    document.getElementById('donePolicy')
        .addEventListener('click', function () {
            modal.close();
        });

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            modal.close();
        }
    });

});
</script>

<script>
(()=>{
const form=document.getElementById('personalForm');
if(!form || form.closest('[hidden]')) return;
const rules=<?= json_encode($bookingCountries, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const type=document.getElementById('id_type'), id=document.getElementById('id_number'), country=document.getElementById('country'), phone=document.getElementById('phone'), email=document.getElementById('email');
const hint=document.getElementById('idHint');
function mark(el,ok,msg){el.setCustomValidity(ok?'':msg);el.classList.toggle('user-valid',!!el.value&&ok);el.classList.toggle('user-invalid',!!el.value&&!ok);}
function identity(){const ic=type.value==='NRIC', passport=type.value==='Passport';id.maxLength=ic?14:30;id.inputMode=ic?'numeric':'text';id.placeholder=ic?'990212-08-1234':'Passport number';if(hint)hint.textContent=ic?'Format: XXXXXX-XX-XXXX':passport?'Enter the passport number for your selected country.':'Select an ID type first.';const pattern=ic?'[0-9]{6}-[0-9]{2}-[0-9]{4}':passport?rules[country.value][2]:'(?!)';mark(id,new RegExp('^(?:'+pattern+')$').test(id.value),'Enter the correct ID format.');}
function phoneCheck(){const r=rules[country.value];document.getElementById('dialCode').textContent='+'+r[0];document.getElementById('phoneHint').textContent='Enter your local number for '+country.value+' (country code added automatically).';let n=phone.value.replace(/[\s()-]/g,'');if(n.startsWith('+'+r[0]))n=n.slice(r[0].length+1);else if(n.startsWith('0')&&!['1','65','673'].includes(r[0]))n=n.slice(1);mark(phone,new RegExp('^(?:'+r[1]+')$').test(n),'Enter a valid phone number for '+country.value+'.');}
type.addEventListener('change',()=>{id.value='';identity();});id.addEventListener('input',()=>{if(type.value==='NRIC'){const d=id.value.replace(/[^0-9]/g,'').slice(0,12);id.value=d.slice(0,6)+(d.length>6?'-'+d.slice(6,8):'')+(d.length>8?'-'+d.slice(8):'');}else{id.value=id.value.toUpperCase();}identity();});country.addEventListener('change',()=>{phone.value='';phoneCheck();identity();});phone.addEventListener('input',()=>{phone.value=phone.value.replace(/[^0-9]/g,'');phoneCheck();});email.addEventListener('input',()=>mark(email,/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value),'Enter a valid email address.'));form.addEventListener('submit',e=>{identity();phoneCheck();if(!form.checkValidity()){e.preventDefault();form.reportValidity();}});if(phone.value.startsWith('+'+rules[country.value][0])) phone.value=phone.value.slice(rules[country.value][0].length+1);identity();phoneCheck();
})();
</script>
<script src="../js/currency.js?v=display2"></script>
<?php require_once __DIR__ . '/../includes/loading.php'; ?>
</body>
</html>
