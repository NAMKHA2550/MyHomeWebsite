
<?php
require_once __DIR__ . '/stay_completion.php';
require_once __DIR__ . '/layout.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

$role = basename(dirname($_SERVER['SCRIPT_FILENAME']));
$u = user($role);
$id = (int)($_GET['booking_id'] ?? 0);
$error = '';
$ready = stay_ready();
$checkinReady = stay_checkin_ready();

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();

    try {
        stay_action(
            $id,
            (int)$u['user_id'],
            $role,
            $_POST
        );

        $noticeBooking = stay_booking($id, (int)$u['user_id'], $role);
        $_SESSION['stay_notice'] = match ($_POST['action'] ?? '') {
            'review' => 'Your review has been submitted.',
            'confirm_checkin' => 'Check-in confirmed.',
            'owner_checkout_action' => 'Hotel follow-up action saved.',
            default => 'Checkout confirmed.',
        };

        if ($role === 'customer') $_SESSION['stay_notice'] = stay_guest_wording($_SESSION['stay_notice'], $noticeBooking ?? []);
        header(
            'Location: checkout.php?booking_id=' . $id,
            true,
            303
        );
        exit;

    } catch (RuntimeException $e) {
        $error = $e->getMessage();

    } catch (Throwable $e) {
        error_log('Stay confirmation: ' . $e->getMessage());
        $error = 'Unable to save. Please try again.';
    }
}

$b = $ready
    ? stay_booking($id, (int)$u['user_id'], $role)
    : null;

if ($ready && !$b) {
    http_response_code(404);
}

$move = $role === 'customer' && stay_is_apartment($b ?? []);
$canConfirm = $b
    && in_array(
        $b['booking_status'],
        ['Confirmed', 'Completed'],
        true
    );

$checkin = $b ? stay_schedule($b, 'checkin') : null;
$checkout = $b ? stay_schedule($b, 'checkout') : null;

$hasDeposit = $b
    && stay_deposit_ready()
    && (float)($b['security_deposit'] ?? 0) > 0;

$deposit = $hasDeposit
    ? (float)$b['security_deposit']
    : 0;

$refundDeadline = null;

if ($b && !empty($b['check_out'])) {
    try {
        $refundDeadline = (new DateTimeImmutable(
            $b['check_out'],
            new DateTimeZone('Asia/Kuala_Lumpur')
        ))->modify('+14 days')->format('d M Y');
    } catch (Throwable $e) {
        $refundDeadline = null;
    }
}

$checkoutPolicy = $b ? stay_checkout_policy($b, (string)($b['customer_confirmed_at'] ?: date('Y-m-d H:i:s'))) : null;
$policyApplies = $b && strtolower(trim((string)($b['accommodation_type'] ?? ''))) === 'hotel';
$estimatedDeduction = $checkoutPolicy ? min($deposit, $checkoutPolicy['penalty']) : 0.0;
$estimatedRefund = max(0.0, $deposit - $estimatedDeduction);

begin_page(
    $role === 'customer' ? ($move ? 'Move-out & Review' : 'Checkout & Review') : 'Stay Confirmations',
    $role,
    $u
);
?>
<style>
/* COMPACT CHECKOUT DESIGN */

.stay-card {
    padding: 20px 24px;
    margin: 10px 0;
}

.stay-title {
    font-size: 23px;
    margin: 10px 0;
}

.stay-dates {
    padding-top: 10px;
    margin-top: 10px;
    gap: 10px;
}

.stay-deposit {
    padding: 14px 18px;
    margin: 12px 0;
}

.stay-deposit hr {
    margin: 8px 0;
}

.stay-deposit p {
    margin: 5px 0;
    line-height: 1.5;
}

.stay-reminder {
    margin: 10px 0;
}

.stay-reminder p {
    margin: 5px 0;
}

.stay-button {
    padding: 10px 18px;
}

.stay-card {
    background: #fff;
    border: 1px solid #e5e8ed;
    border-radius: 17px;
    padding: 30px;
    margin: 20px 0;
    max-width: 800px;
}

.stay-back {
    color: #142747;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.stay-title {
    font-family: Georgia, serif;
    color: #142747;
    font-size: 27px;
    margin: 22px 0;
}

.stay-property {
    color: #142747;
    font-family: Georgia, serif;
    font-size: 20px;
    font-weight: 700;
}

.stay-muted {
    color: #77869b;
    font-size: 13px;
    line-height: 1.7;
}

.stay-dates {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    border-top: 1px solid #e7eaf0;
    padding-top: 22px;
    margin-top: 22px;
}

.stay-label {
    color: #77869b;
    font-size: 12px;
    margin-bottom: 6px;
}

.stay-value {
    color: #142747;
    font-size: 14px;
    font-weight: 700;
}

.stay-deposit {
    background: #faf7f3;
    border-radius: 12px;
    padding: 22px;
    margin: 25px 0;
}

.stay-deposit-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.stay-deposit-head strong {
    color: #142747;
}

.stay-amount {
    color: #142747;
    font-size: 23px;
    font-weight: 800;
}

.stay-deposit hr {
    border: 0;
    border-top: 1px solid #e7e0d7;
    margin: 18px 0;
}

.stay-deposit p {
    color: #65748a;
    font-size: 13px;
    line-height: 1.8;
}

.stay-refund-title {
    font-weight: 700;
    color: #142747;
    font-size: 14px;
}

.stay-reminder {
    margin: 24px 0;
}

.stay-reminder strong {
    color: #142747;
    font-size: 14px;
}

.stay-reminder p {
    color: #65748a;
    font-size: 13px;
    line-height: 1.8;
}

.stay-button {
    display: inline-block;
    background: #142747;
    color: #fff !important;
    border: 0;
    border-radius: 9px;
    padding: 13px 20px;
    text-decoration: none;
    cursor: pointer;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
}

.stay-button:hover {
    background: #263e61;
}

.stay-button:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.stay-note {
    background: #f4f0e9;
    padding: 16px;
    border-radius: 10px;
    color: #142747;
    font-size: 13px;
    line-height: 1.8;
    margin: 18px 0;
}

.stay-success {
    background: #e9f7ed;
    color: #267348;
}

.stay-error {
    background: #fff0ef;
    color: #a93f3f;
}

/* CHECKOUT POPUP */

.stay-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 99999;
    background: rgba(11, 22, 43, .65);
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.stay-modal.open {
    display: flex;
}

.stay-modal-box {
    position: relative;
    background: #fff;
    width: 100%;
    max-width: 450px;
    max-height: 90vh;
    overflow-y: auto;
    border-radius: 20px;
    padding: 30px;
    box-shadow: 0 25px 65px rgba(0,0,0,.2);
    text-align: center;
}

.stay-modal-close {
    position: absolute;
    right: 17px;
    top: 12px;
    border: 0;
    background: transparent;
    font-size: 25px;
    cursor: pointer;
    color: #77869b;
}

.stay-modal-icon {
    width: 65px;
    height: 65px;
    border-radius: 50%;
    background: #fff1e9;
    color: #e97152;
    display: grid;
    place-items: center;
    margin: 5px auto 20px;
    font-size: 30px;
}

.stay-modal-title {
    font-family: Georgia, serif;
    font-size: 25px;
    color: #142747;
    margin: 0 0 12px;
}

.stay-modal-description {
    color: #65748a;
    font-size: 13px;
    line-height: 1.8;
}

.stay-modal-details {
    background: #faf7f3;
    padding: 18px;
    border-radius: 11px;
    margin: 20px 0;
    text-align: left;
}

.stay-modal-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin: 10px 0;
    font-size: 12px;
    color: #142747;
}

.stay-modal-row strong {
    text-align: right;
}

.stay-modal-actions {
    display: flex;
    gap: 12px;
    margin-top: 22px;
}

.stay-modal-actions button {
    flex: 1;
    padding: 13px;
    border-radius: 9px;
    font-weight: 700;
    cursor: pointer;
    font-family: inherit;
}

.stay-modal-cancel {
    background: #fff;
    border: 1px solid #bdc5d0;
    color: #142747;
}

.stay-modal-confirm {
    background: #142747;
    border: 1px solid #142747;
    color: #fff;
}

/* EXISTING REVIEW FORM */

.stay-scores {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 18px;
    margin: 20px 0;
}

.stay-stars {
    border: 0;
    padding: 0;
    min-width: 0;
}

.stay-stars legend {
    font-weight: 600;
    margin-bottom: 8px;
}

.stay-star-row {
    display: flex;
    flex-direction: row-reverse;
    justify-content: flex-end;
    gap: 4px;
}

.stay-star-row input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}

.stay-star-row label {
    font-size: 32px;
    color: #a8b0bc;
    cursor: pointer;
}

.stay-star-row input:checked ~ label,
.stay-star-row label:hover,
.stay-star-row label:hover ~ label {
    color: #c58b22;
}

.stay-star-row input:focus-visible + label {
    outline: 2px solid #112747;
}

.stay-comment {
    display: block;
    width: 100%;
    box-sizing: border-box;
    padding: 12px;
    border: 1px solid #b7bfca;
    border-radius: 8px;
    margin: 8px 0 16px;
}

@media(max-width:600px) {
    .stay-card {
        padding: 20px;
    }

    .stay-dates {
        grid-template-columns: 1fr;
    }

    .stay-modal-box {
        padding: 25px 20px;
    }

    .stay-modal-actions {
        flex-direction: column;
    }
}
.stay-card.stay-card-owner {
    box-sizing: border-box;
    width: 100%;
    margin-inline: auto;
}

.stay-policy-warning {background:#fff2eb;border:1px solid #e8b19d;border-radius:11px;padding:15px 18px;margin:16px 0;color:#843b2b;font-size:13px;line-height:1.7}
.stay-policy-warning strong {color:#9b3426}
.stay-action-comment {width:100%;min-height:85px;padding:12px;border:1px solid #bdc5d0;border-radius:8px;margin:12px 0}
</style>

<div class="stay-card<?= $role === 'owner' ? ' stay-card-owner' : '' ?>">

    <a href="history.php" class="stay-back">
        &larr; Back to bookings
    </a>

    <?php if (!$ready): ?>

        <p class="stay-note">
            Stay confirmation is unavailable.
            Please check the required database setup.
        </p>

    <?php elseif (!$b): ?>

        <p class="stay-note">
            Booking not found for this account.
        </p>

    <?php else: ?>

        <h2 class="stay-title">
            <?= $role === 'customer'
                ? ($move ? 'Ready to Move Out?' : 'Ready to Check Out?')
                : 'Stay Confirmations' ?>
        </h2>

        <div class="stay-property">
            <?= esc($b['accommodation_name']) ?>
        </div>

        <p class="stay-muted">
            Booking #<?= $id ?>
            · <?= esc($b['booking_status']) ?>
        </p>

        <div class="stay-dates">
            <div>
                <div class="stay-label"> <?= $move ? 'Move-in' : 'Check-in' ?> </div>
                <div class="stay-value">
                    <?= esc(date('d M Y', strtotime($b['check_in']))) ?>
                </div>
            </div>

            <div>
                <div class="stay-label"> <?= $move ? 'Move-out' : 'Check-out' ?> </div>
                <div class="stay-value">
                    <?= esc(date('d M Y', strtotime($b['check_out']))) ?>
                </div>
            </div>
        </div>

        <?php if ($role === 'owner'): ?>
            <p class="stay-muted">
                Guest: <?= esc($b['customer_name']) ?>
                · <?= esc($b['customer_email']) ?>
            </p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p class="stay-note stay-error" role="alert">
                <?= esc($move ? stay_guest_wording($error, $b) : $error) ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($_SESSION['stay_notice'])): ?>
            <p class="stay-note stay-success" role="status">
                <?= esc($_SESSION['stay_notice']) ?>
            </p>
            <?php unset($_SESSION['stay_notice']); ?>
        <?php endif; ?>

        <!-- SECURITY DEPOSIT -->

        <?php if ($hasDeposit): ?>

            <div class="stay-deposit">

                <div class="stay-deposit-head">
                    <strong>Security Deposit</strong>

                    <span class="stay-amount">
                        RM <?= number_format($deposit, 2) ?>
                    </span>
                </div>

                <hr>

                
<div class="stay-refund-title">
    Deposit Refund Information
</div>

<p>
    Your eligible deposit will be refunded within
    <?= $move ? '14 days after move-out confirmation, subject' : '14 days after checkout confirmation, subject' ?>
    to applicable deductions.
</p>

<?php if ($refundDeadline): ?>
    <p>
        Expected deadline:
        <strong><?= esc($refundDeadline) ?></strong>
    </p>
<?php endif; ?>

<p>
    Refund destination:
    <strong>Original payment account</strong>
</p>

<?php if (!empty($b['owner_confirmed_at'])): ?>

    <hr>

    <p>
        <?= $move ? 'Late move-out penalty:' : 'Late checkout penalty:' ?>
        <strong>
            RM <?= number_format(
                (float)($b['late_checkout_penalty'] ?? 0),
                2
            ) ?>
        </strong>
    </p>

    <p>
        Calculated refundable amount:
        <strong>
            RM <?= number_format(
                (float)($b['deposit_refund_amount'] ?? 0),
                2
            ) ?>
        </strong>
    </p>

    <p>
        Deposit status:
        <strong>
            <?= esc($b['deposit_status'] ?? 'Pending') ?>
        </strong>
    </p>

<?php endif; ?>

</div>

<?php endif; ?>


        <!-- CUSTOMER CHECKOUT -->

        <?php if ($role === 'customer'): ?>

            <?php if (!$canConfirm): ?>

                <p class="stay-note">
                    <?= $move ? 'Move-out is available for confirmed bookings.' : 'Checkout is available for confirmed bookings.' ?>
                </p>

            <?php elseif (!empty($b['owner_confirmed_at'])): ?>

                <div class="stay-note stay-success">
                    <strong> <?= $move ? 'Move-out Completed' : 'Checkout Completed' ?> </strong>
                    <p>
                        <?= $move ? 'Your move-out has been confirmed' : 'Your checkout has been confirmed' ?>
                        by the owner.
                    </p>
                </div>

            <?php elseif (!empty($b['customer_confirmed_at'])): ?>

                <div class="stay-note stay-success">
                    <strong> <?= $move ? 'Move-out Submitted Successfully' : 'Checkout Submitted Successfully' ?> </strong>
                    <p>
                        <?= $move ? 'Your move-out has been recorded.' : 'Your checkout has been recorded.' ?>
                        Waiting for owner confirmation.
                    </p>
                </div>

            <?php elseif (stay_can_customer_checkout($b)): ?>

                <?php if ($policyApplies && $checkoutPolicy && $checkoutPolicy['reminder']): ?>
                    <div class="stay-policy-warning" role="alert">
                        <strong><?= $checkoutPolicy['hotel_action'] ? 'Final checkout deadline exceeded' : 'Urgent checkout reminder' ?></strong>
                        <p><?= $checkoutPolicy['hotel_action']
                            ? 'It is 2:00 PM or later. The full security deposit will be forfeited if you confirm checkout now. Hotel staff may take follow-up action.'
                            : 'It is 1:00 PM or later. Please vacate the room and confirm checkout immediately.' ?></p>
                    </div>
                <?php endif; ?>
                <div class="stay-reminder">
                    <strong> <?= $move ? 'Before you move out' : 'Before you check out' ?> </strong>
                    <p>
                        Please ensure you have left the
                        accommodation, collected your
                        belongings, and returned any keys.
                    </p>
                </div>

                <button
                    type="button"
                    class="stay-button"
                    id="openCheckoutButton"
                    onclick="openCheckoutModal()"
                >
                    <?= $move ? 'Confirm My Move-out' : 'Confirm My Checkout' ?>
                </button>

                <p class="stay-muted">
                    A confirmation popup will appear
                    <?= $move ? 'before move-out is submitted.' : 'before checkout is submitted.' ?>
                </p>

            <?php else: ?>

                <p class="stay-note">
                    <?= $move ? 'Move-out is not available yet.' : 'Checkout is not available yet.' ?>
                    <?= $move ? 'Your scheduled move-out date is' : 'Your scheduled checkout date is' ?>
                    <?= esc(date(
                        'd M Y',
                        strtotime($b['check_out'])
                    )) ?>.
                </p>

            <?php endif; ?>

        <?php endif; ?>

        <!-- OWNER CONFIRMATION -->

        <?php if ($role === 'owner' && $canConfirm): ?>

            <?php if (!$checkinReady): ?>

                <p class="stay-note">
                    Owner check-in is not available.
                </p>

            <?php elseif (
                empty($b['owner_checked_in_at'])
                && empty($b['owner_confirmed_at'])
            ): ?>

                <?php if (stay_due($b, 'checkin')): ?>

                    <form method="post">
                        <input type="hidden"
                               name="csrf"
                               value="<?= esc(token()) ?>">

                        <input type="hidden"
                               name="action"
                               value="confirm_checkin">

                        <button type="submit" class="stay-button">
                            Confirm Check-in
                        </button>
                    </form>

                <?php elseif ($checkin): ?>

                    <p class="stay-note">
                        Check-in opens
                        <?= esc($checkin->format('j M Y, g:i A')) ?>
                        Malaysia time.
                    </p>

                <?php endif; ?>

            <?php elseif (empty($b['owner_confirmed_at'])): ?>

                <?php if (!empty($b['customer_confirmed_at'])): ?>

                    <?php if (stay_due($b, 'checkout')): ?>

                        <form method="post">
                            <input type="hidden"
                                   name="csrf"
                                   value="<?= esc(token()) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="confirm_checkout">

                            <button type="submit" class="stay-button">
                                Confirm Guest Checkout
                            </button>
                        </form>

                    <?php endif; ?>

                <?php else: ?>

                    <p class="stay-note">
                        Waiting for the guest to
                        confirm checkout.
                    </p>

                <?php endif; ?>

            <?php else: ?>

                <p class="stay-note stay-success">
                    Checkout has been confirmed.
                </p>

            <?php endif; ?>

        <?php endif; ?>

        <!-- HOTEL OWNER FOLLOW-UP AFTER 2:00 PM -->
        <?php if ($role === 'owner' && $policyApplies && $checkoutPolicy && $checkoutPolicy['hotel_action'] && empty($b['customer_confirmed_at'])): ?>
            <div class="stay-policy-warning">
                <strong>Final checkout deadline passed — hotel follow-up</strong>
                <p>The guest has not confirmed checkout by 2:00 PM. Record the action taken below. The deposit will be forfeited when the late checkout is confirmed.</p>
                <?php if (stay_owner_action_ready()): ?>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
                        <input type="hidden" name="action" value="owner_checkout_action">
                        <label for="action_comment">Hotel action / comment</label>
                        <textarea id="action_comment" name="action_comment" class="stay-action-comment" maxlength="1000" required placeholder="Example: Called the guest and requested immediate checkout."></textarea>
                        <button class="stay-button" type="submit">Save Hotel Action</button>
                    </form>
                <?php else: ?>
                    <p>Import the checkout actions SQL to enable owner comments.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($role === 'owner' && !empty($b['checkout_actions'])): ?>
            <section class="stay-note"><strong>Hotel action history</strong>
            <?php foreach ($b['checkout_actions'] as $entry): ?>
                <p><?= esc($entry['created_at']) ?> — <?= esc($entry['action_comment']) ?></p>
            <?php endforeach; ?></section>
        <?php endif; ?>

        <!-- CUSTOMER REVIEW -->

        <?php if (!empty($b['review_id'])): ?>

            <p class="stay-note">
                Review submitted.
                <a href="../accommodation.php?id=<?= (int)$b['accommodation_id'] ?>#reviews">
                    View review
                </a>
            </p>

        <?php elseif (
            $role === 'customer'
            && stay_can_review($b)
        ): ?>

            <hr style="border:0;border-top:1px solid #e7eaf0;margin:30px 0">

            <h3 class="stay-property">
                Review Your Stay
            </h3>

            <p class="stay-muted">
                Share your experience with other guests.
            </p>

            <form method="post">

                <input type="hidden"
                       name="csrf"
                       value="<?= esc(token()) ?>">

                <input type="hidden"
                       name="action"
                       value="review">

                <div class="stay-scores">

                    <?php foreach ([
                        'rating' => 'Overall rating',
                        'cleanliness' => 'Cleanliness',
                        'facilities' => 'Facilities',
                        'location' => 'Location',
                        'service' => 'Service',
                        'comfort' => 'Comfort'
                    ] as $key => $label): ?>

                        <fieldset class="stay-stars">

                            <legend><?= esc($label) ?></legend>

                            <div class="stay-star-row">

                                <?php for ($n = 5; $n >= 1; $n--): ?>

                                    <input
                                        type="radio"
                                        id="<?= $key ?>-<?= $n ?>"
                                        name="<?= $key ?>"
                                        value="<?= $n ?>"
                                        required
                                        <?= (
                                            (string)($_POST[$key] ?? '')
                                            === (string)$n
                                        ) ? 'checked' : '' ?>
                                    >

                                    <label
                                        for="<?= $key ?>-<?= $n ?>"
                                        title="<?= $n ?> out of 5"
                                        aria-label="<?= $n ?> out of 5"
                                    >★</label>

                                <?php endfor; ?>

                            </div>

                        </fieldset>

                    <?php endforeach; ?>

                </div>

                <label for="comment">
                    Your review
                </label>

                <textarea
                    class="stay-comment"
                    id="comment"
                    name="comment"
                    maxlength="2000"
                    rows="5"
                    required
                    placeholder="Tell us about your stay."
                ><?= esc($_POST['comment'] ?? '') ?></textarea>

                <button type="submit" class="stay-button">
                    Submit Review
                </button>

            </form>

        <?php endif; ?>

    <?php endif; ?>

</div>

<!-- CUSTOMER CHECKOUT CONFIRMATION POPUP -->

<?php if (
    $b
    && $role === 'customer'
    && $canConfirm
    && empty($b['customer_confirmed_at'])
    && empty($b['owner_confirmed_at'])
    && stay_can_customer_checkout($b)
): ?>

<div
    class="stay-modal"
    id="checkoutModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="checkoutModalTitle"
>

    <div class="stay-modal-box">

        <button
            type="button"
            class="stay-modal-close"
            onclick="closeCheckoutModal()"
            aria-label="Close"
        >&times;</button>

        <div class="stay-modal-icon">
            &#10003;
        </div>

        <h2 class="stay-modal-title" id="checkoutModalTitle">
            <?= $move ? 'Confirm Move-out?' : 'Confirm Checkout?' ?>
        </h2>

        <p class="stay-modal-description">
            <?= $move ? 'Are you sure you have moved out of' : 'Are you sure you have checked out of' ?>
            <strong><?= esc($b['accommodation_name']) ?></strong>?
        </p>

        <?php if ($policyApplies && $checkoutPolicy && ($checkoutPolicy['penalty'] > 0 || $checkoutPolicy['forfeited'])): ?>
            <div class="stay-policy-warning" role="alert">
                <strong><?= $checkoutPolicy['forfeited'] ? 'Full Security Deposit Forfeiture' : 'Late Checkout Penalty' ?></strong>
                <p><?= $checkoutPolicy['forfeited']
                    ? 'The 2:00 PM final deadline has passed. Your full security deposit will be forfeited.'
                    : 'The 12:30 PM grace period has ended. RM100 applies per started hour.' ?></p>
                <p>Deduction: <strong>RM <?= number_format($estimatedDeduction, 2) ?></strong></p>
                <p>Estimated deposit refund: <strong>RM <?= number_format($estimatedRefund, 2) ?></strong></p>
                <small>The final amount is calculated when checkout is submitted and verified by the hotel.</small>
            </div>
        <?php endif; ?>
        <div class="stay-modal-details">

            <div class="stay-modal-row">
                <span>Booking</span>
                <strong>#<?= $id ?></strong>
            </div>

            <div class="stay-modal-row">
                <span> <?= $move ? 'Move-in' : 'Check-in' ?> </span>
                <strong>
                    <?= esc(date('d M Y', strtotime($b['check_in']))) ?>
                </strong>
            </div>

            <div class="stay-modal-row">
                <span> <?= $move ? 'Move-out' : 'Check-out' ?> </span>
                <strong>
                    <?= esc(date('d M Y', strtotime($b['check_out']))) ?>
                </strong>
            </div>

            <div class="stay-modal-row">
                <span>Guests</span>
                <strong>
                    <?= (int)$b['number_of_guests'] ?>
                </strong>
            </div>

        </div>

        <p class="stay-modal-description">
            Please make sure you have collected your
            belongings, left the accommodation, and
            returned any keys.
        </p>

        <form
            method="post"
            id="checkoutConfirmForm"
        >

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

            <div class="stay-modal-actions">

                <button
                    type="button"
                    class="stay-modal-cancel"
                    onclick="closeCheckoutModal()"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="stay-modal-confirm"
                    id="checkoutSubmitButton"
                >
                    <?= $move ? 'Yes, Confirm Move-out' : 'Yes, Confirm Checkout' ?>
                </button>

            </div>

        </form>

    </div>

</div>

<?php endif; ?>

<script>
function openCheckoutModal() {
    const modal = document.getElementById('checkoutModal');

    if (!modal) return;

    modal.classList.add('open');
    document.body.style.overflow = 'hidden';

    const closeButton = modal.querySelector('.stay-modal-close');
    if (closeButton) closeButton.focus();
}

function closeCheckoutModal() {
    const modal = document.getElementById('checkoutModal');

    if (!modal) return;

    modal.classList.remove('open');
    document.body.style.overflow = '';
}

const checkoutModal = document.getElementById('checkoutModal');

if (checkoutModal) {
    checkoutModal.addEventListener('click', function(event) {
        if (event.target === checkoutModal) {
            closeCheckoutModal();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeCheckoutModal();
        }
    });
}

</script>

<?php if ($role === 'customer'): ?>
<style>
#mhStayLoading{position:fixed;inset:0;z-index:2147483647;display:none;place-content:center;justify-items:center;gap:16px;background:rgba(243,243,243,.65);backdrop-filter:blur(8px);color:#0a0f1c;font:600 16px Inter,Arial,sans-serif}
#mhStayLoading.open{display:grid}#mhStayLoading path{stroke-dasharray:100;animation:mhStayDraw 1.4s ease-in-out infinite alternate}@keyframes mhStayDraw{from{stroke-dashoffset:100}to{stroke-dashoffset:0}}
</style>
<div id="mhStayLoading" role="status" aria-live="polite"><svg width="110" height="110" viewBox="0 0 120 120" aria-hidden="true"><g fill="none" stroke="#0a0f1c" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"><path pathLength="100" d="M16 106 L16 24 L43 51 L77 17 L104 44"/><path pathLength="100" d="M104 24 L104 106"/><circle cx="60" cy="100" r="8" fill="#EC6940" stroke="none"/></g></svg><span></span></div>
<script>
(()=>{const loader=document.getElementById('mhStayLoading');document.body.appendChild(loader);let busy=false;let active=null;
for(const form of document.querySelectorAll('form[method="post"]')){const action=form.elements.namedItem('action')?.value;const message={confirm_checkout:<?= json_encode($move ? 'Processing your move-out...' : 'Checking you out...') ?>,review:'Submitting your review...',confirm_customer_checkin:'Checking you in...'}[action];if(!message)continue;
form.addEventListener('submit',e=>{e.preventDefault();if(busy||!form.reportValidity())return;busy=true;active=form;closeCheckoutModal();loader.querySelector('span').textContent=message;loader.classList.add('open');document.body.style.overflow='hidden';requestAnimationFrame(()=>requestAnimationFrame(()=>setTimeout(()=>HTMLFormElement.prototype.submit.call(form),1500)));});}
window.addEventListener('pageshow',()=>{if(busy){busy=false;active=null;loader.classList.remove('open');document.body.style.overflow='';}});})();
</script>
<?php endif; ?>
<?php end_page(); ?>
