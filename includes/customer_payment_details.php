<?php

function mh_booking_contacts_available(mysqli $db): bool
{
    return $db->query("SHOW TABLES LIKE 'booking_contact_details'")->num_rows > 0;
}

function mh_customer_payment_details(mysqli $db, int $paymentId, int $customerId): ?array
{
    $hasContact = mh_booking_contacts_available($db);
    $contactFields = $hasContact
        ? ', c.full_name AS contact_name, c.email AS contact_email, c.phone_number AS contact_phone'
        : '';
    $contactJoin = $hasContact ? 'LEFT JOIN booking_contact_details c ON c.booking_id = b.booking_id' : '';

    $stmt = $db->prepare("
        SELECT p.*, b.booking_status, b.check_in, b.check_out, b.number_of_guests,
            b.total_price, a.accommodation_name, a.accommodation_type, a.rental_period,
            a.address AS accommodation_address, a.district,
            u.full_name AS profile_name, u.email AS profile_email, u.phone_number AS profile_phone
            $contactFields
        FROM payments p
        JOIN bookings b ON b.booking_id = p.booking_id
        JOIN users u ON u.user_id = b.customer_id
        LEFT JOIN accommodations a ON a.accommodation_id = b.accommodation_id
        $contactJoin
        WHERE p.payment_id = ? AND b.customer_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('ii', $paymentId, $customerId);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$payment) return null;

    foreach (['name', 'email', 'phone'] as $field) {
        $payment['customer_' . $field] = ($payment['contact_' . $field] ?? '')
            ?: (($payment['billing_' . $field] ?? '') ?: $payment['profile_' . $field]);
    }

    return $payment;
}
