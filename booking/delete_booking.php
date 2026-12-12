
<?php
/**
 * MyHome - Delete Booking (CRUD)
 *
 * Customer can hide their own unpaid Pending, Cancelled, Expired or No-show
 * booking from booking history.
 *
 * Uses soft delete to preserve financial records.
 */

require_once __DIR__ . '/../includes/stay_completion.php';

// Only logged-in customers can delete bookings.
$customer = user('customer');

// Deletion must be submitted through POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// Verify CSRF token.
check_token();

// Validate booking ID.
$bookingId = filter_input(
    INPUT_POST,
    'booking_id',
    FILTER_VALIDATE_INT
);

if (!$bookingId || $bookingId <= 0) {
    http_response_code(400);
    exit('Invalid booking ID.');
}

$customerId = (int) $customer['user_id'];

try {

    $conn->begin_transaction();
    $rows = stay_rows('SELECT * FROM bookings WHERE booking_id=? AND customer_id=? FOR UPDATE', 'ii', [$bookingId, $customerId]);
    $booking = $rows[0] ?? null;
    if (!$booking || $booking['customer_deleted_at'] !== null) {
        throw new RuntimeException('Booking not found or already removed.');
    }
    if (strtolower((string)$booking['booking_status']) === 'confirmed') {
        if (!stay_ready()) throw new RuntimeException('Stay records are unavailable.');
        $booking = stay_booking($bookingId, $customerId, 'customer', true);
    }
    $pending = $booking && strtolower((string)$booking['booking_status']) === 'pending';
    if (!$booking || (!$pending && !stay_can_remove_booking($booking))) {
        throw new RuntimeException('Only unpaid pending, cancelled, expired or no-show bookings can be deleted.');
    }
    if ($pending) {
        $payments = stay_rows('SELECT payment_status FROM payments WHERE booking_id=? FOR UPDATE', 'i', [$bookingId]);
        foreach ($payments as $payment) {
            if (!in_array(strtolower(trim((string)$payment['payment_status'])), ['pending','failed'], true)) {
                throw new RuntimeException('This booking has a payment record that prevents deletion.');
            }
        }
        $stmt = $conn->prepare("UPDATE payments SET payment_status='Failed' WHERE booking_id=? AND payment_status='Pending'");
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $stmt->close();
    }

    // Eligibility was checked under the booking row lock. Retain financial records.
    $deleteSql = "UPDATE bookings
        SET customer_deleted_at=NOW(),
            booking_status=CASE WHEN booking_status='Pending' THEN 'Cancelled' ELSE booking_status END
        WHERE booking_id=? AND customer_id=? AND customer_deleted_at IS NULL";

    $deleteStmt = $conn->prepare($deleteSql);

    $deleteStmt->bind_param(
        'ii',
        $bookingId,
        $customerId
    );

    $deleteStmt->execute();

    $deleted = $deleteStmt->affected_rows > 0;

    $deleteStmt->close();

    if (!$deleted) throw new RuntimeException('Unable to remove this booking.');
    $conn->commit();
    if ($deleted) {
    $_SESSION['booking_notice'] =
        'Booking deleted successfully.';
} else {
    $_SESSION['booking_notice'] =
        'Unable to remove this booking.';
}

} catch (Throwable $e) {
    $conn->rollback();

    error_log(
        'MyHome delete booking error: ' .
        $e->getMessage()
    );

    $_SESSION['booking_notice'] =
        $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again.';
}

header('Location: ../customer/history.php');
exit;
