<?php
/**
 * MyHome - Customer Insights
 *
 * Shared helpers for customer booking and payment pages.
 */

require_once __DIR__ . '/_portal.php';
require_once __DIR__ . '/../includes/payment_status.php';

/* ==========================================
   CUSTOMER BOOKING HISTORY
========================================== */

function mh_customer_bookings()
{
    global $uid, $conn;

    try {
        mh_expire_pending_payments($conn, 'customer', (int)$uid);
        $sql = "
            SELECT
                b.*,
                a.accommodation_name,
                a.address,
                a.district,
                a.accommodation_type
            FROM bookings b
            LEFT JOIN accommodations a
                ON a.accommodation_id = b.accommodation_id
            WHERE b.customer_id = ?
              AND b.customer_deleted_at IS NULL
            ORDER BY
                b.booking_date DESC,
                b.booking_id DESC
        ";

        $table = str_contains($sql, 'FROM payments p') ? 'payments' : 'bookings';
        if (!$conn->query("SHOW COLUMNS FROM `$table` LIKE 'customer_deleted_at'")->num_rows) {
            $sql = str_replace(['AND b.customer_deleted_at IS NULL','AND p.customer_deleted_at IS NULL'], '', $sql);
        }
        return customer_rows($sql, 'i', [$uid]);

    } catch (Throwable $e) {
        error_log(
            'MyHome customer bookings error: ' .
            $e->getMessage()
        );

        return [];
    }
}

/* ==========================================
   CUSTOMER PAYMENT HISTORY
========================================== */

function mh_customer_payments()
{
    global $uid, $conn;

    try {
        mh_expire_pending_payments($conn, 'customer', (int)$uid);
        $sql = "
            SELECT
                p.*,
                b.booking_status,
                b.customer_deleted_at AS booking_deleted_at,
                b.total_price,
                a.accommodation_name,
                a.district,
                a.accommodation_type
            FROM payments p
            INNER JOIN bookings b
                ON b.booking_id = p.booking_id
            LEFT JOIN accommodations a
                ON a.accommodation_id = b.accommodation_id
            WHERE b.customer_id = ?
              AND p.customer_deleted_at IS NULL
            ORDER BY p.payment_id DESC
        ";

        $table = str_contains($sql, 'FROM payments p') ? 'payments' : 'bookings';
        if (!$conn->query("SHOW COLUMNS FROM `$table` LIKE 'customer_deleted_at'")->num_rows) {
            $sql = str_replace(['AND b.customer_deleted_at IS NULL','AND p.customer_deleted_at IS NULL'], '', $sql);
        }
        return customer_rows($sql, 'i', [$uid]);

    } catch (Throwable $e) {
        error_log(
            'MyHome customer payments error: ' .
            $e->getMessage()
        );

        return [];
    }
}

/* ==========================================
   PAYMENT AMOUNT
========================================== */

function mh_amt($payment)
{
    return (float)(
        $payment['payment_amount']
        ?? $payment['amount']
        ?? 0
    );
}

/* ==========================================
   PAYMENT STATUS
========================================== */

function mh_paid($payment)
{
    return mh_payment_display((string)($payment['payment_status'] ?? ''))[0] === 'Completed';
}

/* ==========================================
   DATE FORMAT
========================================== */

function mh_date($date)
{
    if (empty($date)) {
        return 'Not set';
    }

    $timestamp = strtotime((string)$date);

    if ($timestamp === false) {
        return 'Not set';
    }

    return mh_guest_date($date);
}

/* ==========================================
   CUSTOMER STYLESHEET
========================================== */

function mh_style()
{
    echo '<link rel="stylesheet"
        href="../css/customer-enhanced.css?v=3">';
}
?>
