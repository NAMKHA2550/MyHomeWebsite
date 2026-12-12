<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/guest_preferences.php';

function customer_notifications_ready(): bool
{
    global $conn;
    static $ready;
    if ($ready === null) {
        $result = $conn->query("SHOW TABLES LIKE 'customer_notifications'");
        $ready = $result && $result->num_rows > 0;
    }
    return $ready;
}

function customer_notification_sync($id): void
{
    global $conn;
    if (!customer_notifications_ready()) return;
    static $synced = [];
    if (isset($synced[$id])) return;
    $synced[$id] = true;

    $prefs = array_replace(mh_guest_defaults(), mh_guest_preferences((int)$id));
    $prefix = 'INTO customer_notifications(customer_id,event_type,event_id,title,link,created_at) ';
    $update = ' ON DUPLICATE KEY UPDATE is_read=IF(customer_notifications.title<>VALUES(title),0,customer_notifications.is_read),
                created_at=IF(customer_notifications.title<>VALUES(title),NOW(),customer_notifications.created_at),title=VALUES(title)';
    $queries = [
        'booking_reminders' => "INSERT $prefix
            SELECT b.customer_id,'booking',b.booking_id,CONCAT('Booking #',b.booking_id,' · ',a.accommodation_name,' · ',b.booking_status),'history.php',b.booking_date
            FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id
            WHERE b.customer_id=? $update",
        'message_alerts' => "INSERT IGNORE $prefix
            SELECT c.customer_id,'message',m.message_id,CONCAT('Message from property owner · ',a.accommodation_name),'messages.php',m.created_at
            FROM accommodation_messages m JOIN accommodation_conversations c ON c.conversation_id=m.conversation_id
            JOIN accommodations a ON a.accommodation_id=c.accommodation_id WHERE c.customer_id=? AND m.sender_id<>c.customer_id",
        'owner_reply' => "INSERT IGNORE $prefix
            SELECT r.customer_id,'review',r.review_id,CONCAT('Review activity · ',a.accommodation_name),'reviews.php',COALESCE(r.owner_reply_date,r.review_date)
            FROM reviews r JOIN accommodations a ON a.accommodation_id=r.accommodation_id
            WHERE r.customer_id=? AND r.owner_reply IS NOT NULL AND r.owner_reply<>''",
        'payment_alerts' => "INSERT $prefix
            SELECT b.customer_id,'payment',p.payment_id,CONCAT('Payment for booking #',b.booking_id,' · ',p.payment_status),'payments.php',COALESCE(p.payment_date,NOW())
            FROM payments p JOIN bookings b ON b.booking_id=p.booking_id
            WHERE b.customer_id=? AND p.payment_status IN ('Successful','Failed','Refunded')
            AND p.payment_date>=DATE_SUB(NOW(),INTERVAL 30 DAY) $update",
        'checkin_reminders' => "INSERT $prefix
            SELECT b.customer_id,'checkin',b.booking_id,CONCAT('Upcoming check-in · ',a.accommodation_name,' · ',DATE(b.check_in)),'history.php',NOW()
            FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id
            WHERE b.customer_id=? AND b.booking_status='Confirmed'
            AND DATE(b.check_in) BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 1 DAY) $update",
        'review_reminders' => "INSERT IGNORE $prefix
            SELECT b.customer_id,'review_reminder',b.booking_id,CONCAT('How was your stay at ',a.accommodation_name,'?'),'history.php',NOW()
            FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id
            WHERE b.customer_id=? AND b.booking_status='Completed' AND b.check_out>=DATE_SUB(CURDATE(),INTERVAL 30 DAY)
            AND NOT EXISTS(SELECT 1 FROM reviews r WHERE r.booking_id=b.booking_id AND r.customer_id=b.customer_id)",
    ];
    foreach ($queries as $key => $sql) {
        if ($key !== 'owner_reply' && empty($prefs[$key])) continue;
        try {
            $statement = $conn->prepare($sql);
            $statement->bind_param('i', $id);
            $statement->execute();
            $statement->close();
        } catch (Throwable $e) {
            error_log('Customer notification sync: ' . $e->getMessage());
        }
    }
}

function customer_notification_conditions(int $id): string
{
    $prefs = array_replace(mh_guest_defaults(), mh_guest_preferences($id));
    $types = ['booking_reminders' => 'booking', 'message_alerts' => 'message', 'payment_alerts' => 'payment',
              'checkin_reminders' => 'checkin', 'review_reminders' => 'review_reminder'];
    $sql = 'customer_notifications.customer_id=?';
    foreach ($types as $key => $type) {
        if (empty($prefs[$key])) $sql .= " AND customer_notifications.event_type<>'$type'";
    }
    return $sql . "
        AND (customer_notifications.event_type<>'checkin' OR EXISTS (
            SELECT 1 FROM bookings b WHERE b.booking_id=customer_notifications.event_id
            AND b.customer_id=customer_notifications.customer_id AND b.booking_status='Confirmed'
            AND DATE(b.check_in) BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 1 DAY)))
        AND (customer_notifications.event_type<>'review_reminder' OR EXISTS (
            SELECT 1 FROM bookings b WHERE b.booking_id=customer_notifications.event_id
            AND b.customer_id=customer_notifications.customer_id AND b.booking_status='Completed'
            AND b.check_out>=DATE_SUB(CURDATE(),INTERVAL 30 DAY)
            AND NOT EXISTS(SELECT 1 FROM reviews r WHERE r.booking_id=b.booking_id AND r.customer_id=b.customer_id)))";
}

function customer_notification_name_joins(): string
{
    return "LEFT JOIN payments notice_payment ON customer_notifications.event_type='payment'
            AND notice_payment.payment_id=customer_notifications.event_id
        LEFT JOIN bookings notice_booking ON notice_booking.customer_id=customer_notifications.customer_id
            AND notice_booking.booking_id=CASE WHEN customer_notifications.event_type='payment' THEN notice_payment.booking_id
                WHEN customer_notifications.event_type IN ('booking','checkin','review_reminder') THEN customer_notifications.event_id END
        LEFT JOIN reviews notice_review ON customer_notifications.event_type='review'
            AND notice_review.review_id=customer_notifications.event_id
            AND notice_review.customer_id=customer_notifications.customer_id
        LEFT JOIN accommodation_messages notice_message ON customer_notifications.event_type='message'
            AND notice_message.message_id=customer_notifications.event_id
        LEFT JOIN accommodation_conversations notice_conversation ON notice_conversation.conversation_id=notice_message.conversation_id
            AND notice_conversation.customer_id=customer_notifications.customer_id
        LEFT JOIN accommodations notice_property ON notice_property.accommodation_id=
            COALESCE(notice_booking.accommodation_id, notice_review.accommodation_id, notice_conversation.accommodation_id)
        LEFT JOIN users notice_owner ON notice_owner.user_id=COALESCE(notice_conversation.owner_id, notice_property.owner_id)";
}

function customer_notification_name_suggestions(int $id): array
{
    global $conn;
    if (!customer_notifications_ready()) return [];

    $joins = customer_notification_name_joins();
    $where = customer_notification_conditions($id);
    $statement = $conn->prepare("SELECT DISTINCT notice_property.accommodation_name, notice_owner.full_name
        FROM customer_notifications $joins WHERE $where");
    $statement->bind_param('i', $id);
    $statement->execute();
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();

    $suggestions = [];
    foreach ($rows as $row) {
        foreach (['accommodation_name' => 'Accommodation', 'full_name' => 'Property owner'] as $column => $label) {
            $name = trim((string)$row[$column]);
            if ($name !== '') {
                $suggestions[$label . ':' . $name] = ['name' => $name, 'details' => $label];
            }
        }
    }
    usort($suggestions, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    return $suggestions;
}

function customer_notification_items($id, $limit = 8, string $category = 'all', string $date = '', string $search = ''): array
{
    global $conn;
    if (!customer_notifications_ready()) return [];

    $limit = max(1, min(50, (int)$limit));
    $where = customer_notification_conditions((int)$id);
    $where .= match ($category) {
        'unread' => ' AND customer_notifications.is_read=0',
        'booking' => " AND customer_notifications.event_type IN ('booking','checkin')",
        'review' => " AND customer_notifications.event_type IN ('review','review_reminder')",
        'message' => " AND customer_notifications.event_type='message'",
        'payment' => " AND customer_notifications.event_type='payment'",
        default => '',
    };
    $types = 'i';
    $params = [$id];
    if ($date !== '') {
        $where .= ' AND DATE(customer_notifications.created_at)=?';
        $types .= 's';
        $params[] = $date;
    }

    $joins = '';
    if ($search !== '') {
        $joins = customer_notification_name_joins();
        $where .= ' AND (LOCATE(?, customer_notifications.title)>0
            OR LOCATE(?, notice_property.accommodation_name)>0 OR LOCATE(?, notice_owner.full_name)>0)';
        $types .= 'sss';
        array_push($params, $search, $search, $search);
    }

    $statement = $conn->prepare("SELECT customer_notifications.notification_id, customer_notifications.event_type,
            customer_notifications.title, customer_notifications.link, customer_notifications.created_at, customer_notifications.is_read
        FROM customer_notifications $joins WHERE $where
        ORDER BY customer_notifications.created_at DESC, customer_notifications.notification_id DESC LIMIT $limit");
    $statement->bind_param($types, ...$params);
    $statement->execute();
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();
    foreach ($rows as &$notice) {
        $notice['title'] = preg_replace('/^MyHome Customer Support · Report /u', 'MyHome Guest Support · Report ', $notice['title']);
    }
    unset($notice);
    return $rows;
}

function customer_notification_count($id): int
{
    global $conn;
    if (!customer_notifications_ready()) return 0;
    $where = customer_notification_conditions((int)$id);
    $statement = $conn->prepare("SELECT COUNT(*) n FROM customer_notifications WHERE $where AND is_read=0");
    $statement->bind_param('i', $id);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return (int)($row['n'] ?? 0);
}
