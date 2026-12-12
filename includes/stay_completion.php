<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/stay_facts.php';
function stay_is_apartment(array $booking): bool {
    // Prefer the booking snapshot; fall back to the registered property period.
    $period = '';
    if (!empty($booking['booking_id'])) {
        try { $r = stay_rows('SELECT rental_period FROM booking_rental_modes WHERE booking_id=? LIMIT 1', 'i', [(int)$booking['booking_id']]); $period = strtolower(trim((string)($r[0]['rental_period'] ?? ''))); } catch (Throwable $e) {}
    }
    if (in_array($period, ['monthly','nightly'], true)) return $period === 'monthly';
    $type = strtolower(trim((string)($booking['accommodation_type'] ?? '')));
    if ($type === 'hotel') return false;
    if ($type === 'apartment') return true;
    $period = strtolower(trim((string)($booking['rental_period'] ?? '')));
    if ($period === '' && !empty($booking['accommodation_id'])) {
        try { $r = stay_rows('SELECT rental_period FROM accommodations WHERE accommodation_id=?', 'i', [(int)$booking['accommodation_id']]); $period = strtolower(trim((string)($r[0]['rental_period'] ?? ''))); } catch (Throwable $e) {}
    }
    return $period === 'monthly';
}
function stay_guest_wording(string $text, array $booking): string {
    if (!stay_is_apartment($booking)) return $text;
    return strtr($text, ['Checking you in'=>'Moving you in','Checking you out'=>'Processing your move-out','Checked In'=>'Moved In','checked out of'=>'moved out of','Check-In'=>'Move-In','Check-in'=>'Move-in','Check-out'=>'Move-out','Check Out'=>'Move Out','Check In'=>'Move In','Checkout'=>'Move-out','checkout'=>'move-out','check-in'=>'move-in','check-out'=>'move-out','Check in'=>'Move in','check in'=>'move in','check out'=>'move out']);
}
function stay_rows(string $sql, string $types = '', array $args = []): array {
    global $conn;
    $s = $conn->prepare($sql);
    if ($types !== '') $s->bind_param($types, ...$args);
    $s->execute();
    $rows = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $rows;
}
function stay_execute(string $sql, string $types, array $args): void {
    global $conn;
    $s = $conn->prepare($sql);
    $s->bind_param($types, ...$args);
    $s->execute();
    $s->close();
}
function stay_ready(): bool {
    global $conn;
    foreach (['booking_checkout_confirmations', 'review_category_scores'] as $table) {
        if (!$conn->query("SHOW TABLES LIKE '$table'")->num_rows) return false;
    }
    return true;
}
function stay_checkin_ready(): bool {
    global $conn;
    return stay_ready() && $conn->query(
        "SHOW COLUMNS FROM booking_checkout_confirmations WHERE Field = 'owner_checked_in_at'"
    )->num_rows > 0;
}
function stay_deposit_ready(): bool {
    global $conn;
    $required = ['security_deposit', 'deposit_refund_amount',
        'late_checkout_penalty', 'deposit_status'];
    foreach ($required as $field) {
        if (!$conn->query(
            "SHOW COLUMNS FROM payments WHERE Field = '" . $conn->real_escape_string($field) . "'"
        )->num_rows) return false;
    }
    return true;
}
function stay_checkout_policy(array $booking, string $actualCheckout): array {
    $scheduled = stay_schedule($booking, 'checkout');
    $result = ['penalty' => 0.0, 'hours' => 0, 'forfeited' => false,
        'reminder' => false, 'hotel_action' => false];
    if (!$scheduled || strtolower(trim((string)($booking['accommodation_type'] ?? ''))) !== 'hotel') return $result;
    $actual = new DateTimeImmutable($actualCheckout, new DateTimeZone('Asia/Kuala_Lumpur'));
    $graceEnd = $scheduled->modify('+30 minutes');
    $reminderAt = $scheduled->setTime(13, 0);
    $finalAt = $scheduled->setTime(14, 0);
    $result['reminder'] = $actual >= $reminderAt;
    $result['hotel_action'] = $actual >= $finalAt;
    if ($actual >= $finalAt) {
        $result['forfeited'] = true;
        $result['penalty'] = max(0.0, (float)($booking['security_deposit'] ?? 0));
    } elseif ($actual > $graceEnd) {
        $result['hours'] = (int)ceil(($actual->getTimestamp() - $graceEnd->getTimestamp()) / 3600);
        $result['penalty'] = $result['hours'] * 100.0;
    }
    return $result;
}

function stay_owner_action_ready(): bool {
    global $conn;
    return (bool)$conn->query("SHOW TABLES LIKE 'booking_checkout_actions'")->num_rows;
}

function stay_late_checkout_penalty(array $booking, string $actualCheckout): float {
    return stay_checkout_policy($booking, $actualCheckout)['penalty'];
}

function stay_schedule(array $booking, string $event): ?DateTimeImmutable {
    $date = $booking[$event === 'checkin' ? 'check_in' : 'check_out'] ?? null;
    if (!$date || $date === '0000-00-00') return null;

    $time = stay_property_time((int)$booking['accommodation_id'], $event);
    return new DateTimeImmutable($date . ' ' . $time, new DateTimeZone('Asia/Kuala_Lumpur'));
}


function stay_due(array $booking, string $event = 'checkout'): bool {
    $scheduled = stay_schedule($booking, $event);

    if (!$scheduled) {
        return false;
    }

    $now = new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Kuala_Lumpur')
    );

    // Customer checkout is available from midnight
    // on the scheduled checkout date.
    if ($event === 'checkout') {
        return $now->format('Y-m-d')
            >= $scheduled->format('Y-m-d');
    }

    // Keep the original check-in time requirement.
    return $now >= $scheduled;
}


function stay_has_departed(array $booking): bool
{
    return !empty($booking['customer_confirmed_at'])
        || !empty($booking['actual_checkout_at'])
        || !empty($booking['owner_confirmed_at'])
        || !empty($booking['owner_checkout_confirmed_at'])
        || strtolower(trim((string)($booking['booking_status'] ?? ''))) === 'completed'
        || in_array(strtolower(trim((string)($booking['checkout_status'] ?? ''))), ['owner confirmed', 'completed'], true);
}

function stay_can_customer_checkout(array $booking): bool
{
    return ($booking['booking_status'] ?? '') === 'Confirmed'
    && !stay_has_departed($booking)
    && (!empty($booking['customer_checked_in_at']) || !empty($booking['actual_checkin_at']) || !empty($booking['owner_checked_in_at']))
    && date('Y-m-d') === substr((string)$booking['check_out'], 0, 10);
}




// A no-show is a confirmed booking whose entire checkout date has passed.
function stay_is_no_show(array $booking): bool {
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    $end = substr((string)($booking['check_out'] ?? ''), 0, 10);
    if (strtolower((string)($booking['booking_status'] ?? '')) !== 'confirmed'
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $end) || $end === '0000-00-00' || $end >= $today) return false;
    if (stay_has_departed($booking)) return false;
    foreach (['customer_checked_in_at','owner_checked_in_at','actual_checkin_at','review_id'] as $field) {
        if (!empty($booking[$field])) return false;
    }
    return true;
}
/**
 * The guest records their own arrival and departure. Legacy actual timestamps
 * and completed bookings also remain readable.
 */
function stay_guest_progress(array $booking, bool $monthly = false): array
{
    $status = strtolower(trim((string)($booking['booking_status'] ?? '')));
    if ($status === 'pending') return ['awaiting payment', 'Awaiting Payment', 'Waiting for the guest to pay.'];
    if (!in_array($status, ['confirmed', 'completed'], true)) {
        return [$status, ucwords($status ?: 'Unknown'), ''];
    }
    if (stay_has_departed($booking)) {
        return ['completed', 'Completed', $monthly ? 'The guest has moved out.' : 'The guest has checked out.'];
    }
    if (stay_is_no_show($booking)) return ['no-show', 'No-show', 'The guest missed check-in.'];
    if (empty($booking['customer_checked_in_at']) && empty($booking['actual_checkin_at'])
        && empty($booking['owner_checked_in_at'])) {
        return ['pending', 'Pending', $monthly ? 'Waiting for the guest to move in.' : 'Waiting for the guest to check in.'];
    }
    if (stay_due($booking)) {
        return ['pending', 'Pending', $monthly ? 'Waiting for the guest to move out.' : 'Waiting for the guest to check out.'];
    }
    return ['confirmed', 'Confirmed', $monthly ? 'The guest has moved in.' : 'The guest has checked in.'];
}

function stay_can_remove_booking(array $booking): bool {
    return in_array(strtolower((string)($booking['booking_status'] ?? '')), ['cancelled','expired'], true)
        || stay_is_no_show($booking);
}

function stay_review_deleted(int $id): bool {
    global $conn;
    if (!$conn->query("SHOW TABLES LIKE 'deleted_booking_reviews'")->num_rows) return false;
    return (bool)stay_rows('SELECT booking_id FROM deleted_booking_reviews WHERE booking_id=?','i',[$id]);
}
function stay_can_review(array $booking): bool {
    if (stay_review_deleted((int)($booking['booking_id'] ?? 0))) return false;
    return in_array(
        $booking['booking_status'] ?? '',
        ['Confirmed', 'Completed'],
        true
    ) && !empty($booking['customer_confirmed_at']);
}

function stay_booking(int $id, int $actor, string $role, bool $lock = false): ?array {
    global $conn;
    $scope = $role === 'owner' ? 'a.owner_id' : 'b.customer_id';
    $rows = stay_rows("SELECT b.*, a.owner_id, a.accommodation_name, a.accommodation_type, a.address AS accommodation_address,
        u.full_name AS customer_name, u.email AS customer_email, u.phone_number AS customer_phone
        FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id
        JOIN users u ON u.user_id=b.customer_id
        WHERE b.booking_id=? AND $scope=?" . ($lock ? ' FOR UPDATE' : ''), 'ii', [$id,$actor]);
    if (!$rows) return null;
    $b = $rows[0];
    $c = $conn->query("SHOW TABLES LIKE 'booking_checkout_confirmations'")->num_rows
        ? stay_rows('SELECT * FROM booking_checkout_confirmations WHERE booking_id=?', 'i', [$id]) : [];
    $r = stay_rows('SELECT review_id FROM reviews WHERE booking_id=?', 'i', [$id]);
    $p = stay_deposit_ready()
        ? stay_rows('SELECT security_deposit, deposit_refund_amount, late_checkout_penalty, deposit_status FROM payments WHERE booking_id=? ORDER BY payment_id DESC LIMIT 1', 'i', [$id])
        : [];
    $b['security_deposit'] = (float)($p[0]['security_deposit'] ?? 0);
    $b['deposit_refund_amount'] = $p[0]['deposit_refund_amount'] ?? null;
    $b['late_checkout_penalty'] = (float)($p[0]['late_checkout_penalty'] ?? 0);
    $b['deposit_status'] = $p[0]['deposit_status'] ?? null;
    $b['customer_checked_in_at'] = $c[0]['customer_checked_in_at'] ?? null;
    $b['owner_checked_in_at'] = $c[0]['owner_checked_in_at'] ?? null;
    $b['customer_confirmed_at'] = $c[0]['customer_confirmed_at'] ?? null;
    $b['owner_confirmed_at'] = $c[0]['owner_confirmed_at'] ?? null;
    $b['checkout_actions'] = stay_owner_action_ready()
        ? stay_rows('SELECT action_comment, created_at FROM booking_checkout_actions WHERE booking_id=? ORDER BY created_at DESC, action_id DESC', 'i', [$id])
        : [];
    $b['review_id'] = $r[0]['review_id'] ?? null;
    return $b;
}
function stay_action(int $id, int $actor, string $role, array $input): void {
    global $conn;
    $conn->begin_transaction();
    try {
        $b = stay_booking($id,$actor,$role,true);
        if (!$b) throw new RuntimeException('Booking not found for this account.');
        $action = $input['action'] ?? '';
        if ($action === 'owner_checkout_action') {
            if ($role !== 'owner') throw new RuntimeException('Owner access required.');
            if (!stay_owner_action_ready()) throw new RuntimeException('Please import the checkout actions SQL first.');
            if (strtolower(trim((string)($b['accommodation_type'] ?? ''))) !== 'hotel')
                throw new RuntimeException('This action is for hotel bookings only.');
            if (!empty($b['customer_confirmed_at']))
                throw new RuntimeException('Guest already confirmed checkout.');
            $policy = stay_checkout_policy($b, date('Y-m-d H:i:s'));
            if (!$policy['hotel_action']) throw new RuntimeException('Hotel action opens at 2:00 PM on the checkout date.');
            $comment = trim((string)($input['action_comment'] ?? ''));
            if ($comment === '' || mb_strlen($comment) > 1000)
                throw new RuntimeException('Enter an action comment up to 1,000 characters.');
            stay_execute('INSERT INTO booking_checkout_actions(booking_id, owner_id, action_comment) VALUES(?,?,?)',
                'iis', [$id, $actor, $comment]);
        } elseif ($action === 'review') {
            if ($role !== 'customer' || !stay_can_review($b))
                throw new RuntimeException(stay_guest_wording('Please confirm your checkout before submitting a review.', $b));
            if ($b['review_id']) throw new RuntimeException('You have already reviewed this booking.');
            $scores = [];
            foreach (['rating','cleanliness','facilities','location','service','comfort'] as $key) {
                $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT);
                if ($value === false || $value < 1 || $value > 5)
                    throw new RuntimeException('Choose a score from 1 to 5 for every rating.');
                $scores[] = $value;
            }
            $comment = trim((string)($input['comment'] ?? ''));
            if (mb_strlen($comment) > 2000)
                throw new RuntimeException('Review must not exceed 2,000 characters.');
            stay_execute('INSERT INTO reviews(customer_id,accommodation_id,booking_id,rating,review_comment) VALUES(?,?,?,?,?)',
                'iiiis', [$actor,(int)$b['accommodation_id'],$id,$scores[0],$comment]);
            $reviewId = (int)$conn->insert_id;
            stay_execute('INSERT INTO review_category_scores(review_id,cleanliness,facilities,location,service,comfort) VALUES(?,?,?,?,?,?)',
                'iiiiii', [$reviewId,...array_slice($scores,1)]);
        } elseif ($action === 'confirm_checkin' || $action === 'confirm_checkout') {
            if (!in_array($b['booking_status'], ['Confirmed', 'Completed'], true)) {
                throw new RuntimeException('Stay confirmations are available for confirmed bookings.');
            }
            $event = $action === 'confirm_checkin' ? 'checkin' : 'checkout';
            if (!stay_due($b, $event)) {
                throw new RuntimeException('Confirmation opens at the scheduled time in Malaysia.');
            }
            if ($event === 'checkin' && ($role !== 'owner' || !stay_checkin_ready())) {
                throw new RuntimeException('Owner check-in confirmation is unavailable.');
            }
            if ($event === 'checkout' && $role === 'owner') {
                if (!empty($b['owner_confirmed_at'])) throw new RuntimeException('Checkout is already confirmed.');
                if (empty($b['owner_checked_in_at'])) {
                    throw new RuntimeException('Confirm check-in before confirming checkout.');
                }
                if (empty($b['customer_confirmed_at'])) {
                    throw new RuntimeException('Wait for the guest to confirm checkout first.');
                }
            }
            
if ($event === 'checkout' && $role === 'customer') {
    if (!stay_can_customer_checkout($b)) {
        throw new RuntimeException(
            'Checkout is not available yet. ' .
            'You must have a confirmed booking, ' .
            'you must check in first, ' .
            'and the checkout date must have arrived.'
        );
    }
}


            stay_execute('INSERT INTO booking_checkout_confirmations(booking_id) VALUES(?) ON DUPLICATE KEY UPDATE booking_id=booking_id', 'i', [$id]);
            $column = $event === 'checkin' ? 'owner_checked_in_at'
                : ($role === 'owner' ? 'owner_confirmed_at' : 'customer_confirmed_at');
            $confirmedAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d H:i:s');
            stay_execute("UPDATE booking_checkout_confirmations SET $column=COALESCE($column,?) WHERE booking_id=?", 'si', [$confirmedAt, $id]);

            if ($action === 'confirm_checkout') {
                // The customer's confirmation timestamp is used as the actual departure time.
                $actualCheckout = $role === 'customer' ? $confirmedAt : (string)$b['customer_confirmed_at'];
                $penalty = 0.00;
                $policy = stay_checkout_policy($b, $actualCheckout);
                $penalty = $policy['penalty'];
                if (stay_deposit_ready()) {
                    $payments = stay_rows(
                        "SELECT payment_id, security_deposit FROM payments
                         WHERE booking_id=? AND payment_status='Successful'
                         ORDER BY payment_id DESC LIMIT 1 FOR UPDATE",
                        'i', [$id]
                    );
                    if ($payments) {
                        $paymentId = (int)$payments[0]['payment_id'];
                        $deposit = (float)$payments[0]['security_deposit'];
                        $refund = $policy['forfeited'] ? 0.00 : max(0.00, $deposit - $penalty);
                        $depositStatus = $deposit <= 0 ? 'Not Applicable'
                            : ($refund <= 0 ? 'Withheld' : 'Processing');
                        stay_execute(
                            "UPDATE payments SET late_checkout_penalty=?, deposit_refund_amount=?, deposit_status=?
                             WHERE payment_id=?",
                            'ddsi', [$penalty, $refund, $depositStatus, $paymentId]
                        );
                    }
                }
                stay_execute("UPDATE bookings SET booking_status='Completed' WHERE booking_id=?", 'i', [$id]);
            }
        } else throw new RuntimeException('Unknown action.');
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
