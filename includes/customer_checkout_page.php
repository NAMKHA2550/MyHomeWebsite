
<?php
/**
 * MyHome - Customer Checkout Page
 * File: includes/customer_checkout_page.php
 */

require_once __DIR__ . '/stay_completion.php';
require_once __DIR__ . '/layout.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$role = 'customer';
$u = user($role);
$customerId = (int)$u['user_id'];
$bookingId = (int)($_GET['booking_id'] ?? 0);

$error = '';
$ready = stay_ready();
$booking = null;

if ($ready && $bookingId > 0) {
    $booking = stay_booking(
        $bookingId,
        $customerId,
        'customer'
    );
}

if (!$booking && $ready) {
    http_response_code(404);
}

/*
 * Handle checkout confirmation
 */
if (
    $ready &&
    $booking &&
    $_SERVER['REQUEST_METHOD'] === 'POST'
) {
    check_token();

    try {
        if (
            ($_POST['action'] ?? '') !==
            'confirm_checkout'
        ) {
            throw new RuntimeException(
                'Invalid checkout action.'
            );
        }

        if (!stay_can_customer_checkout($booking)) {
            throw new RuntimeException(
                'Checkout is not available yet.'
            );
        }

        stay_action(
            $bookingId,
            $customerId,
            'customer',
            $_POST
        );

        header(
            'Location: checkout.php?booking_id=' .
            $bookingId,
            true,
            303
        );
        exit;

    } catch (RuntimeException $e) {
        $error = $e->getMessage();

    } catch (Throwable $e) {
        error_log(
            'Customer checkout: ' . $e->getMessage()
        );

        $error = 'Unable to confirm checkout. Please try again.';
    }
}

/*
 * Determine checkout state
 */
$customerCheckedOut = $booking &&
    !empty($booking['customer_confirmed_at']);

$ownerConfirmed = $booking &&
    !empty($booking['owner_confirmed_at']);

$canCheckout = $booking &&
    stay_can_customer_checkout($booking);

$hasDeposit = $booking &&
    isset($booking['security_deposit']) &&
    (float)$booking['security_deposit'] > 0;

$accommodationName = $booking
    ? (string)$booking['accommodation_name']
    : '';

$checkoutDate = $booking
    ? (string)$booking['check_out']
    : '';

begin_page(
    'Checkout | MyHome',
    'customer',
    $u
);
?>

<style>
.myhome-checkout {
    max-width: 620px;
    margin: 45px auto 70px;
    padding: 0 18px;
    font-family: Arial, sans-serif;
    color: #102341;
}

.checkout-card {
    background: #fff;
    border: 1px solid #e9e4dd;
    border-radius: 22px;
    padding: 42px 32px;
    text-align: center;
    box-shadow: 0 8px 30px rgba(16,35,65,.045);
}

.checkout-icon {
    width: 76px;
    height: 76px;
    border-radius: 50%;
    background: #fff3dc;
    color: #b98537;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 38px;
    margin: 0 auto 22px;
}

.checkout-icon.success {
    background: #e8f7ed;
    color: #18804b;
}

.checkout-card h1 {
    font-family: Georgia, serif;
    font-size: 30px;
    margin: 0 0 14px;
    color: #102341;
}

.checkout-description {
    color: #65758d;
    line-height: 1.8;
    font-size: 14px;
    margin: 0 0 26px;
}

.checkout-details {
    background: #faf7f3;
    border-radius: 13px;
    padding: 20px;
    margin: 25px 0;
    text-align: left;
}

.checkout-detail-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 10px 0;
    font-size: 13px;
}

.checkout-detail-row span {
    color: #65758d;
}

.checkout-detail-row strong {
    text-align: right;
}

.checkout-btn {
    width: 100%;
    display: block;
    box-sizing: border-box;
    padding: 15px 20px;
    border: 0;
    border-radius: 10px;
    background: #f1c474;
    color: #102341;
    font-weight: 700;
    font-size: 14px;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
}

.checkout-btn:hover {
    background: #e9b65d;
}

.checkout-btn.secondary {
    background: #102341;
    color: #fff;
}

.checkout-message {
    background: #faf7f3;
    padding: 18px;
    border-radius: 12px;
    text-align: left;
    margin: 22px 0;
    line-height: 1.7;
    font-size: 13px;
}

.checkout-message p {
    margin: 8px 0;
}

.checkout-divider {
    border: 0;
    border-top: 1px solid #e9e4dd;
    margin: 16px 0;
}

.checkout-error {
    background: #fff0f1;
    color: #a43b42;
    border-radius: 10px;
    padding: 14px;
    margin-bottom: 20px;
}

/* Confirmation popup */
.checkout-modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(16,35,65,.55);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.checkout-modal.open {
    display: flex;
}

.checkout-modal-card {
    background: #fff;
    border-radius: 20px;
    padding: 35px 28px;
    max-width: 420px;
    width: 100%;
    text-align: center;
}

.checkout-modal-card h2 {
    font-family: Georgia, serif;
    margin: 0 0 12px;
}

.checkout-modal-card p {
    color: #65758d;
    line-height: 1.7;
    font-size: 14px;
}

.checkout-modal-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-top: 25px;
}

.checkout-cancel {
    background: #f4f5f7;
}

@media (max-width: 520px) {
    .checkout-card {
        padding: 32px 20px;
    }

    .checkout-card h1 {
        font-size: 26px;
    }
}
</style>

<div class="myhome-checkout">

<?php if ($error): ?>
    <div class="checkout-error">
        <?= esc($error) ?>
    </div>
<?php endif; ?>

<?php if (!$ready): ?>

    <div class="checkout-card">
        <h1>Checkout Unavailable</h1>
        <p class="checkout-description">
            The checkout feature is not ready.
            Please check your database setup.
        </p>
    </div>

<?php elseif (!$booking): ?>

    <div class="checkout-card">
        <h1>Booking Not Found</h1>
        <p class="checkout-description">
            We could not find this booking.
        </p>
        <a href="history.php"
           class="checkout-btn secondary">
            Back to My Bookings
        </a>
    </div>

<?php elseif ($customerCheckedOut): ?>

    <!-- CHECKOUT SUCCESS -->

    <div class="checkout-card">

        <div class="checkout-icon success">
            &#10003;
        </div>

        <h1>Have a Nice Day!</h1>

        <p class="checkout-description">
            Your checkout request has been submitted
            successfully. Thank you for staying with
            MyHome!
        </p>

        <div class="checkout-message">

            <?php if ($ownerConfirmed): ?>

                <p>
                    <strong>
                        ✓ Checkout confirmed by owner
                    </strong>
                </p>

            <?php else: ?>

                <p>
                    <strong>
                        ◷ Waiting for owner confirmation
                    </strong>
                </p>

            <?php endif; ?>

            <?php if ($hasDeposit): ?>

                <hr class="checkout-divider">

                <p>
                    Your refundable security deposit
                    will be returned within 14 days
                    after checkout confirmation,
                    subject to any applicable deductions.
                </p>

            <?php endif; ?>

        </div>

        <a href="history.php"
           class="checkout-btn secondary">
            Back to My Bookings
        </a>

    </div>

<?php elseif ($canCheckout): ?>

    <!-- READY TO CHECKOUT -->

    <div class="checkout-card">

        <div class="checkout-icon">
            &#x1F6AA;
        </div>

        <h1>Ready to Check Out?</h1>

        <p class="checkout-description">
            We hope you enjoyed your stay with MyHome!
        </p>

        <div class="checkout-details">

            <div class="checkout-detail-row">
                <span>Accommodation</span>
                <strong>
                    <?= esc($accommodationName) ?>
                </strong>
            </div>

            <div class="checkout-detail-row">
                <span>Checkout Date</span>
                <strong>
                    <?= esc(date(
                        'd M Y',
                        strtotime($checkoutDate)
                    )) ?>
                </strong>
            </div>

        </div>

        <button
            type="button"
            class="checkout-btn"
            id="openCheckoutModal"
        >
            Ready to Checkout
        </button>

    </div>


<?php else: ?>

    <!-- NOT YET AVAILABLE -->

    <div class="checkout-card">

        <div class="checkout-icon">
            &#128197;
        </div>

        <h1>Checkout Not Available Yet</h1>

        <p class="checkout-description">
            Checkout will be available from 12:00 AM
            on <?= esc(date('d M Y', strtotime($checkoutDate))) ?>.
        </p>

        <a href="history.php"
           class="checkout-btn secondary">
            Back to My Bookings
        </a>

    </div>

<?php endif; ?>


</div>

<?php if ($booking && $canCheckout): ?>

<!-- CONFIRMATION POPUP -->

<div class="checkout-modal" id="checkoutModal">

    <div class="checkout-modal-card"
         role="dialog"
         aria-modal="true"
         aria-labelledby="checkoutModalTitle">

        <div class="checkout-icon">
            ?
        </div>

        <h2 id="checkoutModalTitle">
            Confirm Checkout?
        </h2>

        <p>
            Are you sure you want to check out?
            Please confirm that you have already
            left the accommodation.
        </p>

        <div class="checkout-modal-actions">

            <button
                type="button"
                class="checkout-btn checkout-cancel"
                id="cancelCheckout"
            >
                Cancel
            </button>

            <form method="post">

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= esc(token()) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="confirm_checkout"
                >

                <button
                    type="submit"
                    class="checkout-btn"
                >
                    Yes, Check Out
                </button>

            </form>

        </div>

    </div>

</div>

<script>
(function () {
    const modal = document.getElementById(
        'checkoutModal'
    );

    const openButton = document.getElementById(
        'openCheckoutModal'
    );

    const cancelButton = document.getElementById(
        'cancelCheckout'
    );

    if (!modal || !openButton || !cancelButton) {
        return;
    }

    openButton.addEventListener('click', function () {
        modal.classList.add('open');
    });

    cancelButton.addEventListener('click', function () {
        modal.classList.remove('open');
    });

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            modal.classList.remove('open');
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            modal.classList.remove('open');
        }
    });
})();
</script>

<?php endif; ?>

<?php end_page(); ?>
