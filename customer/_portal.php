<?php
/**
 * MyHome - Customer Portal Helpers
 *
 * Shared functions for customer pages:
 * - Authentication
 * - Database queries
 * - Booking information
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

/* ==========================================
   CUSTOMER AUTHENTICATION
========================================== */

$u = user('customer');

$uid = (int)$u['user_id'];

/* ==========================================
   CUSTOMER NAVIGATION PATHS
========================================== */

defined('MYHOME_CUSTOMER_PAYMENTS_URL')
    || define(
        'MYHOME_CUSTOMER_PAYMENTS_URL',
        myhome_url('customer/payments.php')
    );

/* ==========================================
   DATABASE QUERY HELPER
========================================== */

function customer_rows(
    string $sql,
    string $types = '',
    array $args = []
): array {

    global $conn;

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [];
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$args);
    }

    $stmt->execute();

    $rows = $stmt
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    return $rows;
}

/* ==========================================
   GET TABLE COLUMNS
========================================== */

function customer_table_columns(
    string $table
): array {

    global $conn;

    $table = preg_replace(
        '/[^a-z_]/i',
        '',
        $table
    );

    $result = $conn->query(
        "SHOW COLUMNS FROM `$table`"
    );

    if (!$result) {
        return [];
    }

    return array_column(
        $result->fetch_all(MYSQLI_ASSOC),
        'Field'
    );
}

/* ==========================================
   CUSTOMER BOOKING RECORDS
========================================== */

function customer_booking_rows(
    int $limit = 100
): array {

    global $uid;

    $limit = max(1, $limit);

    $sql = "
        SELECT
            b.*,
            a.accommodation_name,
            a.district,
            a.address

        FROM bookings b

        INNER JOIN accommodations a
            ON a.accommodation_id = b.accommodation_id

        WHERE b.customer_id = ?

        ORDER BY b.check_in DESC

        LIMIT $limit
    ";

    return customer_rows(
        $sql,
        'i',
        [$uid]
    );
}

/* ==========================================
   FORMAT BOOKING DATES
========================================== */

function customer_booking_date(
    array $booking
): string {

    $checkIn = $booking['check_in'] ?? '';
    $checkOut = $booking['check_out'] ?? '';

    return esc(
        mh_guest_date($checkIn, 'Y-m-d') . ' – ' . mh_guest_date($checkOut, 'Y-m-d')
    );
}
?>
