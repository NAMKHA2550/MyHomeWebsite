<?php

function mh_payment_start_sql(mysqli $db): array
{
    $hasCheckoutRecords = $db->query("SHOW TABLES LIKE 'checkout_test_records'")->num_rows > 0;
    $checkoutJoin = $hasCheckoutRecords ? 'LEFT JOIN checkout_test_records r ON r.booking_id=b.booking_id AND r.customer_id=b.customer_id' : '';
    $started = $hasCheckoutRecords ? 'COALESCE(r.created_at,p.payment_date)' : 'p.payment_date';
    return [$checkoutJoin, $started];
}

// Checkout records carry the original session start. Older payment rows can use payment_date.
function mh_expire_pending_payments(mysqli $db, string $scope, int $id): void
{
    $filter = match ($scope) {
        'owner' => 'a.owner_id',
        'customer' => 'b.customer_id',
        'booking' => 'b.booking_id',
    };
    [$checkoutJoin, $started] = mh_payment_start_sql($db);
    $stmt = $db->prepare("UPDATE bookings b
        JOIN accommodations a ON a.accommodation_id=b.accommodation_id
        JOIN payments p ON p.booking_id=b.booking_id
        $checkoutJoin
        LEFT JOIN payments paid ON paid.booking_id=b.booking_id AND paid.payment_status IN ('Successful','Paid','Completed','Success','Refunded')
        SET p.payment_status='Failed',
            b.booking_status=CASE WHEN b.booking_status='Pending' AND paid.payment_id IS NULL THEN 'Expired' ELSE b.booking_status END
        WHERE $filter=? AND p.payment_status='Pending'
            AND $started <= CURRENT_TIMESTAMP - INTERVAL 15 MINUTE");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
}

function mh_payment_display(string $status): array
{
    return match (strtolower(trim($status))) {
        'successful', 'paid', 'completed', 'success' => ['Completed', 'The guest paid successfully.'],
        'pending' => ['Pending', 'Waiting for the guest to pay within 15 minutes.'],
        'failed' => ['Failed', 'Payment was unsuccessful or the 15-minute window expired.'],
        'expired' => ['Failed', 'The 15-minute payment window ended.'],
        'refunded' => ['Refunded', 'Payment has been refunded.'],
        default => [$status ?: 'Unknown', ''],
    };
}
