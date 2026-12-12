
<?php
/**
 * MyHome - Booking History and Reports
 * Includes custom Cancel and Delete confirmation popups.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/booking_summary_3.php';

$role = basename(dirname($_SERVER['SCRIPT_FILENAME']));
$u = user($role);
$d = myhome_report($conn, $u, $role);

$report = basename($_SERVER['SCRIPT_NAME']) === 'report.php';

$title = $report
    ? ($role === 'owner'
        ? 'Business performance report'
        : 'My travel insights')
    : ($role === 'owner'
        ? 'Reservation records'
        : 'My booking history');


/* =========================================
   BOOKING ACTION RULES
========================================= */

function mh_can_cancel_reservation(array $booking): bool
{
    if (
        strtolower(trim((string)($booking['status'] ?? '')))
        !== 'confirmed'
    ) {
        return false;
    }

    $date = (string)($booking['checkin'] ?? '');

    $timezone = new DateTimeZone('Asia/Kuala_Lumpur');

    $checkIn = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $date,
        $timezone
    );

    if (!$checkIn || $checkIn->format('Y-m-d') !== $date) {
        return false;
    }

    $today = new DateTimeImmutable('today', $timezone);

    return $today <= $checkIn->modify('-7 days');
}


function mh_cancel_disabled_reason(array $booking): string
{
    $status = strtolower(trim((string)($booking['status'] ?? '')));

    switch ($status) {
        case 'cancelled':
            return 'Already cancelled';

        case 'completed':
            return 'Stay completed';

        case 'pending':
            return 'Awaiting confirmation';

        case 'confirmed':
            return 'Cancellation deadline passed';

        default:
            return 'Cancellation unavailable';
    }
}


function mh_edit_disabled_reason(array $booking): string
{
    $status = strtolower(trim((string)($booking['status'] ?? '')));

    switch ($status) {
        case 'cancelled':
            return 'Already cancelled';

        case 'completed':
            return 'Stay completed';

        case 'pending':
            return 'Awaiting confirmation';

        case 'confirmed':
            return 'Modification deadline passed';

        default:
            return 'Booking modification unavailable';
    }
}


function mh_can_delete_reservation(array $booking): bool
{
    return strtolower(trim((string)($booking['status'] ?? '')))
        === 'cancelled';
}


/* =========================================
   SESSION NOTICES
========================================= */

$bookingNotice = $_SESSION['booking_notice'] ?? '';
unset($_SESSION['booking_notice']);

$bookingCancelledSuccessfully =
    $role === 'customer'
    && !$report
    && $bookingNotice === 'Your booking has been cancelled successfully.';
	
	$bookingDeletedSuccessfully =
    $role === 'customer'
    && !$report
    && $bookingNotice === 'Booking deleted successfully.';


begin_page($title, $role, $u);
?>

<style>
/* =========================================
   BOOKING ACTION BUTTONS
========================================= */

.mh-action-cell {
    min-width: 160px;
    text-align: center;
    vertical-align: top;
}

.mh-view-booking-btn,
.mh-edit-booking-btn,
.mh-cancel-btn,
.mh-delete-btn {
    display: block;
    width: 135px;
    min-height: 40px;
    box-sizing: border-box;
    margin: 0 auto 8px;
    padding: 10px 8px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    line-height: 18px;
    text-align: center;
    text-decoration: none;
    white-space: nowrap;
    transition: .2s ease;
}

/* VIEW DETAILS */

.mh-view-booking-btn {
    background: #102341;
    border: 1px solid #102341;
    color: #ffffff !important;
}

.mh-view-booking-btn:hover {
    background: #213d65;
    border-color: #213d65;
}

/* EDIT BOOKING */

.mh-edit-booking-btn {
    background: #102341;
    border: 1px solid #102341;
    color: #ffffff !important;
    cursor: pointer;
}

.mh-edit-booking-btn:hover:not(:disabled) {
    background: #213d65;
    border-color: #213d65;
}

.mh-edit-booking-btn:disabled {
    background: #f1f2f4 !important;
    border: 1px solid #e5e7eb !important;
    color: #9ca3af !important;
    cursor: not-allowed !important;
    pointer-events: none;
    opacity: 1 !important;
}

/* CANCEL BOOKING */

.mh-cancel-btn {
    background: #ffffff;
    border: 1px solid #e5b7bb;
    color: #a43b42;
    cursor: pointer;
}

.mh-cancel-btn:hover:not(:disabled) {
    background: #fff0f1;
    border-color: #d68d95;
}

.mh-cancel-btn:disabled {
    background: #f1f2f4 !important;
    border: 1px solid #e5e7eb !important;
    color: #9ca3af !important;
    cursor: not-allowed !important;
    opacity: 1 !important;
}

/* DELETE BOOKING */

.mh-delete-btn {
    background: #a43b42;
    border: 1px solid #a43b42;
    color: #ffffff !important;
    cursor: pointer;
}

.mh-delete-btn:hover {
    background: #872d34;
    border-color: #872d34;
}

.mh-cancel-form,
.mh-delete-form {
    width: 135px;
    margin: 0 auto;
}

.mh-cancel-note {
    display: block;
    margin: 3px auto 10px;
    color: #8792a2;
    font-size: 11px;
    line-height: 1.5;
    text-align: center;
}

/* =========================================
   NOTICES AND POLICY
========================================= */

.mh-booking-notice {
    margin: 16px 0;
    padding: 14px 18px;
    background: #f0f5fa;
    border: 1px solid #dce5f0;
    color: #102341;
    border-radius: 10px;
    font-size: 13px;
}

.mh-policy-box {
    margin-top: 18px;
    padding: 16px 19px;
    background: #faf7f3;
    border: 1px solid #e9e4dd;
    border-radius: 12px;
    color: #65758d;
    font-size: 12px;
    line-height: 1.8;
}

.mh-policy-box strong {
    color: #102341;
}

.mh-policy-box p {
    margin: 5px 0;
}

/* =========================================
   CUSTOM CONFIRMATION POPUPS
========================================= */

.mh-modal-overlay[hidden] {
    display: none !important;
}

.mh-modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 99999;
    background: rgba(5, 15, 35, .68);
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;
    backdrop-filter: blur(5px);
}

.mh-modal {
    position: relative;
    width: 100%;
    max-width: 440px;
    max-height: 90vh;
    overflow-y: auto;
    background: #fffdf9;
    padding: 34px;
    border-radius: 18px;
    box-shadow: 0 25px 70px rgba(0, 0, 0, .25);
    text-align: center;
    animation: mhModalAppear .22s ease;
}

@keyframes mhModalAppear {
    from {
        opacity: 0;
        transform: translateY(15px) scale(.97);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.mh-modal-close {
    position: absolute;
    top: 13px;
    right: 17px;
    padding: 4px 9px;
    border: none;
    background: transparent;
    color: #7b8492;
    font-size: 27px;
    cursor: pointer;
}

.mh-modal-icon {
    width: 58px;
    height: 58px;
    margin: 0 auto 18px;
    background: #fff0e9;
    color: #b65a42;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 29px;
    font-weight: bold;
}

.mh-delete-modal-icon {
    background: #fff0f1;
    color: #a43b42;
}

.mh-modal-kicker {
    display: block;
    margin-bottom: 10px;
    color: #b58a50;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.5px;
}

.mh-modal h2 {
    margin: 0 0 14px;
    color: #102341;
    font-family: Georgia, serif;
    font-size: 27px;
}

.mh-modal-description {
    color: #66758a;
    font-size: 14px;
    line-height: 1.7;
}

.mh-modal-description strong {
    color: #102341;
}

.mh-modal-info {
    margin-top: 22px;
    padding: 15px 18px;
    background: #faf4e9;
    border: 1px solid #eee0c8;
    border-radius: 10px;
    text-align: left;
}

.mh-modal-info strong {
    color: #87652f;
    font-size: 12px;
}

.mh-modal-info p {
    margin: 6px 0 0;
    color: #746b5d;
    font-size: 12px;
    line-height: 1.7;
}

.mh-modal-actions {
    display: flex;
    gap: 12px;
    margin-top: 25px;
}

.mh-keep-btn,
.mh-confirm-btn {
    flex: 1;
    min-height: 44px;
    padding: 10px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.mh-keep-btn {
    background: #fff;
    border: 1px solid #d9dfe7;
    color: #102341;
}

.mh-keep-btn:hover {
    background: #f3f5f8;
}

.mh-confirm-btn {
    background: #102341;
    border: 1px solid #102341;
    color: #fff;
}

.mh-confirm-btn:hover {
    background: #213d65;
}

.mh-confirm-delete-btn {
    background: #a43b42;
    border-color: #a43b42;
}

.mh-confirm-delete-btn:hover {
    background: #872d34;
    border-color: #872d34;
}

.mh-confirm-btn:disabled {
    opacity: .6;
    cursor: not-allowed;
}

/* =========================================
   SUCCESS POPUP
========================================= */

.mh-success-overlay {
    position: fixed;
    inset: 0;
    z-index: 100001;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(5, 15, 35, .68);
    backdrop-filter: blur(5px);
}

.mh-success-popup {
    width: 100%;
    max-width: 420px;
    padding: 38px 30px;
    background: #fffdf9;
    border-radius: 20px;
    text-align: center;
    box-shadow: 0 25px 70px rgba(0, 0, 0, .25);
    animation: mhModalAppear .25s ease;
}

.mh-success-icon {
    width: 72px;
    height: 72px;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: #eaf6ef;
    color: #328454;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 36px;
    font-weight: bold;
}

.mh-success-kicker {
    display: block;
    margin-bottom: 12px;
    color: #b58a50;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.5px;
}

.mh-success-popup h2 {
    margin: 0 0 12px;
    color: #102341;
    font-family: Georgia, serif;
    font-size: 28px;
}

.mh-success-popup p {
    margin: 0 0 25px;
    color: #66758a;
    font-size: 14px;
    line-height: 1.8;
}

.mh-success-button {
    width: 100%;
    min-height: 46px;
    padding: 12px;
    background: #102341;
    color: #fff;
    border: none;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.mh-success-button:hover {
    background: #213d65;
}

@media (max-width: 480px) {
    .mh-modal {
        padding: 28px 22px;
    }

    .mh-modal-actions {
        flex-direction: column;
    }
}
</style>


<!-- =========================================
     MAIN PANEL
========================================= -->

<div class="panel insights-panel">

    <div class="card-heading">
        <div>
            <span class="section-kicker">
                <?= $role === 'owner'
                    ? 'OWNER WORKSPACE · SABAH'
                    : 'YOUR STAYS · SABAH' ?>
            </span>

            <h2><?= esc($title) ?></h2>

            <p class="muted">
                <?= $role === 'owner'
                    ? 'Understand reservations, guests and income for your own properties.'
                    : 'Explore your stays, favourite places and booking activity.' ?>
            </p>
        </div>

        <a
            class="button secondary"
            href="<?= $report ? 'history.php' : 'report.php' ?>"
        >
            <?= $report
                ? 'Reservation / booking details'
                : 'View summary report' ?> →
        </a>
    </div>


    <?php if (
    $bookingNotice !== ''
    && !$bookingCancelledSuccessfully
    && !$bookingDeletedSuccessfully
): ?>

        <div class="mh-booking-notice" role="status">
            <?= esc($bookingNotice) ?>
        </div>

    <?php endif; ?>


    <?php if (!$d['available']): ?>

        <div class="note">
            <?= esc($d['reason']) ?>
            Please connect the Booking module.
        </div>

    <?php else: ?>


        <!-- DASHBOARD STATISTICS -->

        <div class="report-metrics">

            <div class="report-stat">
                Total reservations
                <strong><?= esc($d['total']) ?></strong>
            </div>

            <div class="report-stat">
                Completed
                <strong><?= esc($d['completed']) ?></strong>
            </div>

            <div class="report-stat">
                Cancelled
                <strong><?= esc($d['cancelled']) ?></strong>
            </div>

            <div class="report-stat">
                Upcoming
                <strong><?= esc($d['upcoming']) ?></strong>
            </div>

        </div>


        <div class="report-total">

            <span>
                <?= $role === 'owner'
                    ? 'Confirmed payments received'
                    : 'Confirmed payments made' ?>
            </span>

            <strong>
                <?= mh_money($d['paid_amount']) ?>
            </strong>

        </div>

        <p class="muted" style="font-size:12px">
            <?= esc($d['note']) ?>
        </p>


        <?php if (!$report): ?>


            <!-- =====================================
                 BOOKING HISTORY
            ===================================== -->

            <h3>
                <?= $role === 'owner'
                    ? 'Reservation register'
                    : 'Your accommodation bookings' ?>
            </h3>


            <?php if (!$d['rows']): ?>

                <div class="note">
                    No reservations yet. Your bookings will appear here once created.
                </div>

            <?php else: ?>

                <div class="table-scroll">

                    <table class="history-table">

                        <thead>
                            <tr>
                                <th>
                                    <?= $role === 'owner'
                                        ? 'Guest'
                                        : 'Accommodation' ?>
                                </th>

                                <th>
                                    <?= $role === 'owner'
                                        ? 'Property / location'
                                        : 'Location / type' ?>
                                </th>

                                <th>Check-in · 3:00 PM</th>
                                <th>Check-out · 12:00 PM</th>
                                <th>Guests</th>
                                <th>Status</th>
                                <th>Booking value</th>
                                <th>Paid</th>

                                <?php if ($role === 'customer'): ?>
                                    <th>Action</th>
                                <?php endif; ?>
                            </tr>
                        </thead>


                        <tbody>

                        <?php foreach ($d['rows'] as $r): ?>

                            <?php
                            $bookingId = (int)$r['id'];

                            $canCancel = mh_can_cancel_reservation($r);
                            $canEdit = mh_can_cancel_reservation($r);
                            $canDelete = mh_can_delete_reservation($r);
                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= esc(
                                            $role === 'owner'
                                                ? $r['customer']
                                                : $r['name']
                                        ) ?>
                                    </strong>

                                    <br>

                                    <small>
                                        #<?= esc($r['id']) ?>
                                    </small>
                                </td>


                                <td>
                                    <?= esc(
                                        $role === 'owner'
                                            ? $r['name']
                                            : $r['location']
                                    ) ?>

                                    <br>

                                    <small>
                                        <?= esc(
                                            $role === 'owner'
                                                ? $r['location']
                                                : $r['type']
                                        ) ?>
                                    </small>
                                </td>


                                <td>
                                    <?= esc(mh_date($r['checkin'])) ?>
                                </td>

                                <td>
                                    <?= esc(mh_date($r['checkout'])) ?>
                                </td>

                                <td>
                                    <?= esc($r['guests'] ?? '—') ?>
                                </td>

                                <td>
                                    <span class="status-pill">
                                        <?= esc(
                                            ucwords(
                                                str_replace(
                                                    '_',
                                                    ' ',
                                                    $r['status']
                                                )
                                            )
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= mh_money($r['amount']) ?>
                                </td>

                                <td>
                                    <?= mh_money($r['paid']) ?>
                                </td>


                                <?php if ($role === 'customer'): ?>

                                    <td class="mh-action-cell">


                                        <!-- VIEW DETAILS -->

                                        <a
                                            href="../booking/view_booking.php?id=<?= $bookingId ?>"
                                            class="mh-view-booking-btn"
                                        >
                                            View Details
                                        </a>


                                        <!-- EDIT BOOKING -->

                                        <?php if ($canEdit): ?>

                                            <a
                                                href="../booking/update_booking.php?id=<?= $bookingId ?>"
                                                class="mh-edit-booking-btn"
                                                title="Edit your booking"
                                            >
                                                Edit Booking
                                            </a>

                                        <?php else: ?>

                                            <button
                                                type="button"
                                                class="mh-edit-booking-btn"
                                                disabled
                                                title="<?= esc(
                                                    mh_edit_disabled_reason($r)
                                                ) ?>"
                                            >
                                                Edit Booking
                                            </button>

                                        <?php endif; ?>


                                        <!-- CANCEL BOOKING -->

                                        <?php if ($canCancel): ?>

                                            <form
                                                id="mh-cancel-form-<?= $bookingId ?>"
                                                class="mh-cancel-form"
                                                method="post"
                                                action="../booking/cancel_booking.php"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="csrf"
                                                    value="<?= esc(token()) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="booking_id"
                                                    value="<?= $bookingId ?>"
                                                >

                                                <button
                                                    type="button"
                                                    class="mh-cancel-btn"
                                                    data-booking-id="<?= $bookingId ?>"
                                                    data-property-name="<?= esc($r['name']) ?>"
                                                    onclick="mhOpenCancel(this)"
                                                >
                                                    Cancel Booking
                                                </button>
                                            </form>

                                            <small class="mh-cancel-note">
                                                Cancellation available
                                            </small>

                                        <?php else: ?>

                                            <button
                                                type="button"
                                                class="mh-cancel-btn"
                                                disabled
                                                title="<?= esc(
                                                    mh_cancel_disabled_reason($r)
                                                ) ?>"
                                            >
                                                Cancel Booking
                                            </button>

                                            <small class="mh-cancel-note">
                                                <?= esc(
                                                    mh_cancel_disabled_reason($r)
                                                ) ?>
                                            </small>

                                        <?php endif; ?>


                                        <!-- DELETE BOOKING -->

                                        <?php if ($canDelete): ?>

                                            <form
                                                id="mh-delete-form-<?= $bookingId ?>"
                                                class="mh-delete-form"
                                                method="post"
                                                action="../booking/delete_booking.php"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="csrf"
                                                    value="<?= esc(token()) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="booking_id"
                                                    value="<?= $bookingId ?>"
                                                >

                                                <button
                                                    type="button"
                                                    class="mh-delete-btn"
                                                    data-booking-id="<?= $bookingId ?>"
                                                    data-property-name="<?= esc($r['name']) ?>"
                                                    onclick="mhOpenDelete(this)"
                                                >
                                                    Delete Booking
                                                </button>
                                            </form>

                                        <?php endif; ?>


                                    </td>

                                <?php endif; ?>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <?php if ($role === 'customer'): ?>

                    <div class="mh-policy-box">

                        <strong>
                            Booking Modification &amp; Cancellation Policy
                        </strong>

                        <p>
                            You may edit or cancel a confirmed booking
                            at least 7 calendar days before your check-in date.
                        </p>

                        <p>
                            If your check-in is less than 7 days away,
                            both Edit Booking and Cancel Booking will be disabled.
                        </p>

                        <p>
                            Cancelled, pending and completed bookings
                            cannot be modified.
                        </p>

                        <p>
                            Cancelled bookings can be removed from your
                            booking history. The booking record remains
                            stored for administrative and financial purposes.
                        </p>

                        <p>
                            Cancelling a booking does not automatically
                            issue a refund. Refunds are subject to
                            the applicable payment policy.
                        </p>

                    </div>

                <?php endif; ?>


                <p
                    class="muted"
                    style="font-size:12px;margin-top:15px"
                >
                    Check-in 3:00 PM and check-out 12:00 PM are
                    MyHome's standard times, not timestamps
                    recorded for individual arrivals or departures.
                </p>


            <?php endif; ?>


        <?php else: ?>


            <!-- =====================================
                 SUMMARY REPORT
            ===================================== -->

            <div class="insight-grid">


                <!-- FINANCIAL OVERVIEW -->

                <section class="insight-card">

                    <h3>
                        <?= $role === 'owner'
                            ? 'Financial overview'
                            : 'Your travel spending' ?>
                    </h3>

                    <p class="muted">
                        Based on confirmed payments, where available.
                    </p>

                    <div class="insight-rows">

                        <?php if ($role === 'owner'): ?>

                            <?php foreach (
                                [
                                    'today' => 'Today',
                                    'week' => 'This week',
                                    'month' => 'This month',
                                    'year' => 'This year'
                                ] as $k => $label
                            ): ?>

                                <div>
                                    <span><?= esc($label) ?></span>

                                    <strong>
                                        <?= $d['paid_available']
                                            ? mh_money($d['periods'][$k])
                                            : 'Not available' ?>
                                    </strong>
                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <div>
                                <span>Confirmed spending</span>

                                <strong>
                                    <?= mh_money($d['paid_amount']) ?>
                                </strong>
                            </div>

                            <div>
                                <span>Non-cancelled booking value</span>

                                <strong>
                                    <?= mh_money($d['amount']) ?>
                                </strong>
                            </div>

                        <?php endif; ?>

                    </div>

                </section>


                <!-- MOST BOOKED PROPERTIES -->

                <section class="insight-card">

                    <h3>
                        <?= $role === 'owner'
                            ? 'Most booked properties'
                            : 'Your favourite accommodations' ?>
                    </h3>

                    <p class="muted">
                        Ranked by booking frequency, not saved favourites.
                    </p>

                    <?php if (!$d['top']): ?>

                        <p class="note">No booking activity yet.</p>

                    <?php else: ?>

                        <?php foreach ($d['top'] as $i => $t): ?>

                            <div class="rank-row">

                                <span class="rank-number">
                                    <?= $i + 1 ?>
                                </span>

                                <div>
                                    <strong><?= esc($t['name']) ?></strong>

                                    <small>
                                        <?= esc($t['count']) ?> booking(s)
                                    </small>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </section>


                <!-- BOOKING STATUS -->

                <section class="insight-card">

                    <h3>Booking status breakdown</h3>

                    <?php if (!$d['status']): ?>

                        <p class="note">No data yet.</p>

                    <?php else: ?>

                        <?php foreach ($d['status'] as $k => $n): ?>

                            <div class="insight-rows">
                                <div>

                                    <span>
                                        <?= esc(
                                            ucwords(
                                                str_replace('_', ' ', $k)
                                            )
                                        ) ?>
                                    </span>

                                    <strong><?= esc($n) ?></strong>

                                </div>
                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </section>


                <!-- GUEST INSIGHTS -->

                <section class="insight-card">

                    <h3>
                        <?= $role === 'owner'
                            ? 'Guest group insights'
                            : 'How you like to travel' ?>
                    </h3>

                    <p class="muted">
                        Group sizes inferred from reservation guest counts,
                        not sensitive guest demographics.
                    </p>

                    <?php if (!$d['guest_counts']): ?>

                        <p class="note">
                            Guest-count data is not available yet.
                        </p>

                    <?php else: ?>

                        <?php arsort($d['guest_counts']); ?>

                        <?php foreach (
                            $d['guest_counts'] as $label => $n
                        ): ?>

                            <div class="insight-rows">
                                <div>

                                    <span><?= esc($label) ?></span>

                                    <strong>
                                        <?= esc($n) ?> booking(s)
                                    </strong>

                                </div>
                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </section>

            </div>


            <!-- OWNER MONTHLY INCOME -->

            <?php if ($role === 'owner'): ?>

                <section
                    class="insight-card"
                    style="margin-top:18px"
                >

                    <h3>Monthly confirmed income</h3>

                    <p class="muted">
                        Only successful payments are counted.
                        Refunds are not yet deducted.
                    </p>

                    <?php if (!$d['monthly']): ?>

                        <div class="note">
                            No dated successful payment records
                            available yet.
                        </div>

                    <?php else: ?>

                        <div class="insight-rows">

                            <?php foreach (
                                array_slice(
                                    $d['monthly'],
                                    -12,
                                    12,
                                    true
                                ) as $month => $value
                            ): ?>

                                <div>

                                    <span>
                                        <?= esc(
                                            date(
                                                'M Y',
                                                strtotime($month . '-01')
                                            )
                                        ) ?>
                                    </span>

                                    <strong>
                                        <?= mh_money($value) ?>
                                    </strong>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </section>

                <div class="note" style="margin-top:18px">
                    Guest feedback and comments will appear here
                    when the Review &amp; Rating module is connected.
                    Avoid showing IC details or other sensitive
                    identity information in reservation reports.
                </div>

            <?php else: ?>

                <div class="note" style="margin-top:18px">
                    Travel preferences can be edited under Stay Preferences.
                    Recommendations will become available once linked
                    with Accommodation Management.
                </div>

            <?php endif; ?>


        <?php endif; ?>

    <?php endif; ?>

</div>


<?php if ($role === 'customer' && !$report): ?>


<!-- =========================================
     DELETE BOOKING POPUP
========================================= -->

<div
    id="mhDeleteModal"
    class="mh-modal-overlay"
    hidden
>
    <div
        class="mh-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="mhDeleteTitle"
        aria-describedby="mhDeleteDescription"
        tabindex="-1"
    >

        <button
            type="button"
            class="mh-modal-close"
            onclick="mhCloseDelete()"
            aria-label="Close popup"
        >
            &times;
        </button>

        <div class="mh-modal-icon mh-delete-modal-icon">
            &#128465;
        </div>

        <span class="mh-modal-kicker">
            MYHOME · BOOKING MANAGEMENT
        </span>

        <h2 id="mhDeleteTitle">
            Delete your booking?
        </h2>

        <p
            id="mhDeleteDescription"
            class="mh-modal-description"
        >
            Are you sure you want to remove your cancelled
            booking at

            <strong id="mhDeleteProperty"></strong>

            from your booking history?
        </p>

        <div class="mh-modal-info">

            <strong>Please note</strong>

            <p>
                This booking will disappear from your booking history
                and cannot be restored from your account.
                The record will remain in MyHome for
                administrative and financial purposes.
            </p>

        </div>

        <div class="mh-modal-actions">

            <button
                type="button"
                class="mh-keep-btn"
                onclick="mhCloseDelete()"
            >
                Keep Booking
            </button>

            <button
                type="button"
                class="mh-confirm-btn mh-confirm-delete-btn"
                id="mhConfirmDelete"
                onclick="mhConfirmDeletion()"
            >
                Yes, Delete Booking
            </button>

        </div>

    </div>
</div>


<!-- =========================================
     CANCEL BOOKING POPUP
========================================= -->

<div
    id="mhCancelModal"
    class="mh-modal-overlay"
    hidden
>
    <div
        class="mh-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="mhCancelTitle"
        aria-describedby="mhCancelDescription"
        tabindex="-1"
    >

        <button
            type="button"
            class="mh-modal-close"
            onclick="mhCloseCancel()"
            aria-label="Close popup"
        >
            &times;
        </button>

        <div class="mh-modal-icon">!</div>

        <span class="mh-modal-kicker">
            MYHOME · BOOKING MANAGEMENT
        </span>

        <h2 id="mhCancelTitle">
            Cancel your booking?
        </h2>

        <p
            id="mhCancelDescription"
            class="mh-modal-description"
        >
            Are you sure you want to cancel your reservation at

            <strong id="mhCancelProperty"></strong>?
        </p>

        <div class="mh-modal-info">

            <strong>Please note</strong>

            <p>
                Once cancelled, this booking cannot be restored
                automatically. Any refund is subject to the
                applicable cancellation policy.
            </p>

        </div>

        <div class="mh-modal-actions">

            <button
                type="button"
                class="mh-keep-btn"
                onclick="mhCloseCancel()"
            >
                Keep Booking
            </button>

            <button
                type="button"
                class="mh-confirm-btn"
                id="mhConfirmCancel"
                onclick="mhConfirmCancellation()"
            >
                Yes, Cancel Booking
            </button>

        </div>

    </div>
</div>


<!-- =========================================
     POPUP JAVASCRIPT
========================================= -->

<script>
(function () {
    'use strict';

    /*
     * DELETE BOOKING
     */

    const deleteModal = document.getElementById(
        'mhDeleteModal'
    );

    const deleteProperty = document.getElementById(
        'mhDeleteProperty'
    );

    const deleteConfirm = document.getElementById(
        'mhConfirmDelete'
    );

    let deleteForm = null;
    let deleteFocus = null;
    let deleting = false;


    window.mhOpenDelete = function (button) {

        const bookingId = button.getAttribute(
            'data-booking-id'
        );

        const propertyName = button.getAttribute(
            'data-property-name'
        );

        const form = document.getElementById(
            'mh-delete-form-' + bookingId
        );

        if (!form || !deleteModal) {
            return;
        }

        deleteForm = form;
        deleteFocus = document.activeElement;
        deleting = false;

        deleteProperty.textContent =
            propertyName || 'this accommodation';

        deleteConfirm.disabled = false;
        deleteConfirm.textContent = 'Yes, Delete Booking';

        deleteModal.hidden = false;

        document.body.style.overflow = 'hidden';

        deleteModal.querySelector('.mh-keep-btn').focus();
    };


    window.mhCloseDelete = function () {

        if (!deleteModal || deleting) {
            return;
        }

        deleteModal.hidden = true;

        document.body.style.overflow = '';

        deleteForm = null;

        if (deleteFocus) {
            deleteFocus.focus();
        }
    };


    window.mhConfirmDeletion = function () {

        if (!deleteForm || deleting) {
            return;
        }

        deleting = true;

        deleteConfirm.disabled = true;

        deleteConfirm.textContent = 'Deleting...';

        deleteForm.submit();
    };


    deleteModal.addEventListener('click', function (event) {

        if (event.target === deleteModal) {
            window.mhCloseDelete();
        }
    });


    /*
     * CANCEL BOOKING
     */

    const cancelModal = document.getElementById(
        'mhCancelModal'
    );

    const cancelProperty = document.getElementById(
        'mhCancelProperty'
    );

    const cancelConfirm = document.getElementById(
        'mhConfirmCancel'
    );

    let cancelForm = null;
    let cancelFocus = null;
    let cancelling = false;


    window.mhOpenCancel = function (button) {

        const bookingId = button.getAttribute(
            'data-booking-id'
        );

        const propertyName = button.getAttribute(
            'data-property-name'
        );

        const form = document.getElementById(
            'mh-cancel-form-' + bookingId
        );

        if (!form || !cancelModal) {
            return;
        }

        cancelForm = form;
        cancelFocus = document.activeElement;
        cancelling = false;

        cancelProperty.textContent =
            propertyName || 'this accommodation';

        cancelConfirm.disabled = false;

        cancelConfirm.textContent = 'Yes, Cancel Booking';

        cancelModal.hidden = false;

        document.body.style.overflow = 'hidden';

        cancelModal.querySelector('.mh-keep-btn').focus();
    };


    window.mhCloseCancel = function () {

        if (!cancelModal || cancelling) {
            return;
        }

        cancelModal.hidden = true;

        document.body.style.overflow = '';

        cancelForm = null;

        if (cancelFocus) {
            cancelFocus.focus();
        }
    };


    window.mhConfirmCancellation = function () {

        if (!cancelForm || cancelling) {
            return;
        }

        cancelling = true;

        cancelConfirm.disabled = true;

        cancelConfirm.textContent = 'Cancelling...';

        cancelForm.submit();
    };


    cancelModal.addEventListener('click', function (event) {

        if (event.target === cancelModal) {
            window.mhCloseCancel();
        }
    });


    /*
     * ESCAPE KEY
     */

    document.addEventListener('keydown', function (event) {

        if (event.key !== 'Escape') {
            return;
        }

        if (!deleteModal.hidden && !deleting) {

            event.preventDefault();
            window.mhCloseDelete();

        } else if (!cancelModal.hidden && !cancelling) {

            event.preventDefault();
            window.mhCloseCancel();
        }
    });

})();
</script>

<?php endif; ?>


<!-- =========================================
     BOOKING CANCELLED SUCCESS POPUP
========================================= -->

<?php if ($bookingCancelledSuccessfully): ?>

<div
    id="mhSuccessModal"
    class="mh-success-overlay"
>
    <div
        class="mh-success-popup"
        role="dialog"
        aria-modal="true"
        aria-labelledby="mhSuccessTitle"
        aria-describedby="mhSuccessDescription"
        tabindex="-1"
    >

        <div class="mh-success-icon">
            &#10003;
        </div>

        <span class="mh-success-kicker">
            MYHOME · BOOKING MANAGEMENT
        </span>

        <h2 id="mhSuccessTitle">
            Booking Cancelled!
        </h2>

        <p id="mhSuccessDescription">
            Your booking has been successfully cancelled.
            You can still view this reservation
            in your booking history.
        </p>

        <button
            type="button"
            class="mh-success-button"
            id="mhSuccessButton"
            onclick="mhCloseSuccess()"
        >
            Back to My Bookings
        </button>

    </div>
</div>


<script>
(function () {

    const modal = document.getElementById(
        'mhSuccessModal'
    );

    const button = document.getElementById(
        'mhSuccessButton'
    );

    const previousOverflow =
        document.body.style.overflow;

    document.body.style.overflow = 'hidden';

    button.focus();


    window.mhCloseSuccess = function () {

        modal.remove();

        document.body.style.overflow =
            previousOverflow;
    };


    document.addEventListener('keydown', function (event) {

        if (!document.getElementById('mhSuccessModal')) {
            return;
        }

        if (event.key === 'Escape') {

            event.preventDefault();

            window.mhCloseSuccess();
        }

        if (event.key === 'Tab') {

            event.preventDefault();

            button.focus();
        }
    });

})();
</script>

<?php endif; ?>


<?php end_page(); ?>

<?php if ($bookingDeletedSuccessfully): ?>

<!-- =========================================
     DELETE BOOKING SUCCESS POPUP
========================================= -->

<div
    id="mhDeleteSuccessModal"
    class="mh-success-overlay"
>
    <div
        class="mh-success-popup"
        role="dialog"
        aria-modal="true"
        aria-labelledby="mhDeleteSuccessTitle"
        aria-describedby="mhDeleteSuccessDescription"
        tabindex="-1"
    >

        <div class="mh-success-icon">
            &#10003;
        </div>

        <span class="mh-success-kicker">
            MYHOME · BOOKING MANAGEMENT
        </span>

        <h2 id="mhDeleteSuccessTitle">
            Booking Deleted Successfully!
        </h2>

        <p id="mhDeleteSuccessDescription">
            Your cancelled booking has been successfully
            removed from your booking history.

            Thank you for using MyHome!
        </p>

        <button
            type="button"
            class="mh-success-button"
            id="mhDeleteSuccessButton"
            onclick="mhCloseDeleteSuccess()"
        >
            Back to My Bookings
        </button>

    </div>
</div>

<script>
(function () {
    'use strict';

    const modal = document.getElementById(
        'mhDeleteSuccessModal'
    );

    const button = document.getElementById(
        'mhDeleteSuccessButton'
    );

    const previousOverflow =
        document.body.style.overflow;

    document.body.style.overflow = 'hidden';

    button.focus();

    window.mhCloseDeleteSuccess = function () {
        modal.remove();

        document.body.style.overflow =
            previousOverflow;
    };

    document.addEventListener('keydown', function (event) {

        if (!document.getElementById('mhDeleteSuccessModal')) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            window.mhCloseDeleteSuccess();
        }

        if (event.key === 'Tab') {
            event.preventDefault();
            button.focus();
        }
    });

})();
</script>

<?php endif; ?>

