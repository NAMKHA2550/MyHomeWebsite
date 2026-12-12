
<?php
require_once __DIR__ . '/../includes/auth.php';

$customer = user('customer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../customer/history.php');
    exit;
}

check_token();

$bookingId = filter_input(
    INPUT_POST,
    'booking_id',
    FILTER_VALIDATE_INT
);

if (!$bookingId || $bookingId <= 0) {
    http_response_code(400);
    exit('Invalid booking ID.');
}

$customerId = (int)$customer['user_id'];

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare(
        'SELECT booking_status, check_in
         FROM bookings
         WHERE booking_id = ?
           AND customer_id = ?
         FOR UPDATE'
    );

    $stmt->bind_param('ii', $bookingId, $customerId);
    $stmt->execute();
    $booking = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$booking) {
        throw new RuntimeException('Booking not found.');
    }

    if ($booking['booking_status'] !== 'Confirmed') {
        throw new RuntimeException(
            'Only confirmed bookings can be cancelled.'
        );
    }

    $today = new DateTimeImmutable(
        'today',
        new DateTimeZone('Asia/Kuala_Lumpur')
    );

    $checkIn = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        (string)$booking['check_in']
    );

    if (!$checkIn || $today > $checkIn->modify('-7 days')) {
        throw new RuntimeException(
            'Cancellation is only allowed at least 7 days before check-in.'
        );
    }

    $stmt = $conn->prepare(
        "UPDATE bookings
         SET booking_status = 'Cancelled'
         WHERE booking_id = ?
           AND customer_id = ?
           AND booking_status = 'Confirmed'"
    );

    $stmt->bind_param('ii', $bookingId, $customerId);
    $stmt->execute();
    $stmt->close();

    // Payment/refund records are intentionally unchanged.
    // Cancellation does not automatically mean a refund.

    $conn->commit();

    $_SESSION['booking_notice'] =
        'Your booking has been cancelled successfully.';

} catch (Throwable $e) {
    $conn->rollback();

    $_SESSION['booking_notice'] = $e->getMessage();
}

header('Location: ../customer/history.php');
exit;
