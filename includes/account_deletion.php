<?php
require_once __DIR__ . '/stay_completion.php';
require_once __DIR__ . '/payment_status.php';
require_once __DIR__ . '/accommodation_deletion.php';

function mh_account_deletion_blocks(int $id, string $role, bool $lock = false): array
{
    global $conn;
    mh_expire_pending_payments($conn, $role, $id);
    $scope = $role === 'owner' ? 'a.owner_id' : 'b.customer_id';
    $join = $role === 'owner'
        ? 'FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id'
        : 'FROM bookings b';
    $hasConfirmations = $conn->query("SHOW TABLES LIKE 'booking_checkout_confirmations'")->num_rows > 0;
    $confirmationFields = $hasConfirmations ? ', c.*' : '';
    $confirmationJoin = $hasConfirmations ? ' LEFT JOIN booking_checkout_confirmations c ON c.booking_id=b.booking_id' : '';
    // Select the booking ID last because legacy confirmation rows also carry it.
    $lockRows = $lock ? ' FOR UPDATE' : '';
    $bookings = stay_rows("SELECT b.*$confirmationFields, b.booking_id $join $confirmationJoin WHERE $scope=?" . $lockRows, 'i', [$id]);
    $openStay = false;
    foreach ($bookings as $booking) {
        $status = strtolower((string)$booking['booking_status']);
        $terminal = in_array($status, ['completed', 'cancelled', 'expired', 'rejected', 'refunded', 'no-show'], true);
        $checkedOut = $status === 'confirmed' && (
            !empty($booking['customer_confirmed_at']) || !empty($booking['actual_checkout_at'])
            || !empty($booking['owner_confirmed_at']) || !empty($booking['owner_checkout_confirmed_at'])
        );
        if (!$terminal && !$checkedOut && !stay_is_no_show($booking)) {
            $openStay = true;
            break;
        }
    }

    $paid = ['successful', 'paid', 'completed', 'success'];
    $finishedDeposits = ['refunded', 'refund completed', 'fully refunded', 'partially refunded', 'fully deducted', 'withheld'];
    $payments = stay_rows("SELECT p.* $join JOIN payments p ON p.booking_id=b.booking_id
        WHERE $scope=? AND p.payment_status IN ('Pending','Successful','Paid','Completed','Success')" . $lockRows, 'i', [$id]);
    $openPayment = false;
    foreach ($payments as $payment) {
        $status = strtolower((string)$payment['payment_status']);
        $deposit = max((float)($payment['security_deposit'] ?? 0), (float)($payment['security_deposit_paid'] ?? 0));
        $depositStatus = strtolower(trim((string)($payment['deposit_status'] ?? '')));
        $refundStatus = strtolower(trim((string)($payment['deposit_refund_status'] ?? '')));
        if ($status === 'pending' || (in_array($status, $paid, true) && $deposit > 0
            && !in_array($depositStatus, $finishedDeposits, true)
            && !in_array($refundStatus, $finishedDeposits, true))) {
            $openPayment = true;
            break;
        }
    }

    $blocks = [];
    if ($openStay) $blocks[] = 'Complete or cancel unfinished bookings and resolve any outstanding check-in or checkout.';
    if ($openPayment) $blocks[] = 'Resolve pending payments and deposit refunds before deactivating your account.';
    return $blocks;
}

function mh_close_account(int $id, string $role): array
{
    global $conn;
    if ($role === 'owner') {
        $deletedAt = mh_accommodation_has_deleted_at($conn) ? ', deleted_at=COALESCE(deleted_at,CURRENT_TIMESTAMP)' : '';
        stay_execute("UPDATE accommodations SET status='Unavailable'$deletedAt WHERE owner_id=?", 'i', [$id]);
    }

    $email = 'deleted-' . bin2hex(random_bytes(16)) . MH_DELETED_GUEST_DOMAIN;
    $password = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $name = $role === 'owner' ? 'Deleted property owner' : 'Deleted guest';
    stay_execute('UPDATE users SET full_name=?, email=?, password=?, email_verified=0,
        phone_number=NULL, profile_image=NULL, date_of_birth=NULL, gender=NULL, address=NULL,
        identity_number=NULL, area=NULL WHERE user_id=? AND role=?', 'sssis', [$name, $email, $password, $id, $role]);

    $identity = $conn->query("SHOW TABLES LIKE 'identity_verifications'")->num_rows
        ? stay_rows('SELECT front_file, back_file FROM identity_verifications WHERE user_id=? FOR UPDATE', 'i', [$id]) : [];
    $accountData = [
        'password_resets' => 'user_id',
        'email_verifications' => 'user_id',
        'identity_verifications' => 'user_id',
        'mh_verification_decisions' => 'user_id',
        'mh_verification_files' => 'user_id',
        'account_preferences' => 'user_id',
    ] + ($role === 'owner' ? [
        'owner_business' => 'user_id',
        'owner_portal_preferences' => 'owner_id',
        'owner_booking_preferences' => 'owner_id',
        'owner_notifications' => 'owner_id',
        'owner_deletion_requests' => 'owner_id',
    ] : [
        'customer_portal_preferences' => 'customer_id',
        'favourites' => 'customer_id',
        'accommodation_favourites' => 'customer_id',
        'customer_notifications' => 'customer_id',
    ]);

    foreach ($accountData as $table => $column) {
        try {
            stay_execute("DELETE FROM `$table` WHERE `$column`=?", 'i', [$id]);
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() !== 1146) throw $e;
        }
    }
    if ($role === 'owner' && $conn->query("SHOW TABLES LIKE 'mh_property_verification'")->num_rows) {
        stay_execute('DELETE pv FROM mh_property_verification pv JOIN accommodations a ON a.accommodation_id=pv.accommodation_id WHERE a.owner_id=?', 'i', [$id]);
    }
    return $identity[0] ?? [];
}
