<?php
require_once __DIR__.'/owner_data.php';
require_once __DIR__.'/promotion_rules.php';
require_once __DIR__.'/site_url.php';
function owner_notifications_ready(){global $conn;static $ready=null;if($ready===null){$r=$conn->query("SHOW TABLES LIKE 'owner_notifications'");$ready=$r&&$r->num_rows>0;}return $ready;}
function owner_notification_sync($id){global $conn;if(!owner_notifications_ready())return;
if(mh_event_window()){$year=mh_event_year();$s=$conn->prepare("INSERT IGNORE INTO owner_notifications(owner_id,event_type,event_id,title,link,created_at) VALUES (?,'promotion',?,'12.12 invitation: select accommodations for 12% off','promotions.php?event=1212#event-invitation',NOW())");$s->bind_param('ii',$id,$year);$s->execute();$s->close();}
$queries=[
"INSERT IGNORE INTO owner_notifications(owner_id,event_type,event_id,title,link,created_at) SELECT a.owner_id,'booking',b.booking_id,CONCAT('New reservation request · ',a.accommodation_name),'history.php',b.booking_date FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=?",
"INSERT IGNORE INTO owner_notifications(owner_id,event_type,event_id,title,link,created_at) SELECT c.owner_id,'message',m.message_id,CONCAT('New guest message · ',a.accommodation_name),'messages.php',m.created_at FROM accommodation_messages m JOIN accommodation_conversations c ON c.conversation_id=m.conversation_id JOIN accommodations a ON a.accommodation_id=c.accommodation_id WHERE c.owner_id=? AND m.sender_id<>c.owner_id",
"INSERT IGNORE INTO owner_notifications(owner_id,event_type,event_id,title,link,created_at) SELECT a.owner_id,'review',r.review_id,CONCAT('New guest review · ',a.accommodation_name),'reviews.php',r.review_date FROM reviews r JOIN accommodations a ON a.accommodation_id=r.accommodation_id WHERE a.owner_id=?"];
if ($conn->query("SHOW TABLES LIKE 'mh_verification_decisions'")->num_rows) {
    $queries[] = "INSERT IGNORE INTO owner_notifications (owner_id,event_type,event_id,title,link,created_at)
        SELECT d.user_id, 'property_verification', d.decision_id,
            CONCAT('Property evidence ', d.review_status, ' · ', a.accommodation_name),
            CONCAT('business.php?property_id=', a.accommodation_id, '#property-evidence'), d.reviewed_at
        FROM mh_verification_decisions d
        JOIN accommodations a ON a.accommodation_id=d.record_id AND a.owner_id=d.user_id
        WHERE d.user_id=? AND d.review_type='property' AND d.review_status IN ('approved','rejected')";
}
foreach($queries as $sql){$s=$conn->prepare($sql);$s->bind_param('i',$id);$s->execute();$s->close();}}

function owner_notification_name_joins(): string
{
    global $conn;
    $hasDecisions = $conn->query("SHOW TABLES LIKE 'mh_verification_decisions'")->num_rows > 0;
    $propertyJoin = $hasDecisions ? "LEFT JOIN mh_verification_decisions d ON n.event_type='property_verification'
        AND n.event_id=d.decision_id AND d.user_id=n.owner_id AND d.review_type='property'" : '';
    $propertyId = $hasDecisions ? ', d.record_id' : '';

    return "LEFT JOIN bookings b ON n.event_type = 'booking' AND n.event_id = b.booking_id
        LEFT JOIN reviews r ON n.event_type = 'review' AND n.event_id = r.review_id
        LEFT JOIN accommodation_messages m ON n.event_type = 'message' AND n.event_id = m.message_id
        LEFT JOIN accommodation_conversations c ON m.conversation_id = c.conversation_id AND c.owner_id = n.owner_id
        $propertyJoin
        LEFT JOIN accommodations a ON a.accommodation_id = COALESCE(b.accommodation_id, r.accommodation_id, c.accommodation_id$propertyId)
            AND a.owner_id = n.owner_id
        LEFT JOIN users g ON a.accommodation_id IS NOT NULL AND g.user_id = COALESCE(b.customer_id, r.customer_id, c.customer_id)";
}

function owner_notification_name_suggestions(int $id): array
{
    if (!owner_notifications_ready()) return [];

    $joins = owner_notification_name_joins();
    $names = owner_rows(
        "SELECT DISTINCT a.accommodation_name, g.full_name
         FROM owner_notifications n $joins
         WHERE n.owner_id = ? AND n.event_type IN ('booking', 'review', 'message', 'property_verification')",
        'i', [$id]
    );
    $suggestions = [];
    foreach ($names as $row) {
        foreach (['accommodation_name' => 'Accommodation', 'full_name' => 'Guest'] as $column => $label) {
            $name = trim((string)$row[$column]);
            if ($name !== '') $suggestions[$label . ':' . $name] = ['name' => $name, 'details' => $label];
        }
    }
    usort($suggestions, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
    return $suggestions;
}

function owner_notification_items($id, $limit = 8, $category = 'all', $date = '', $search = '')
{
    if (!owner_notifications_ready()) return [];

    $conditions = ['n.owner_id = ?'];
    $types = 'i';
    $params = [$id];

    if ($category === 'unread') {
        $conditions[] = 'n.is_read = 0';
    } elseif ($category === 'property_verification') {
        $conditions[] = "n.event_type IN ('property_verification', 'accommodation_published')";
    } elseif ($category !== 'all') {
        $conditions[] = 'n.event_type = ?';
        $types .= 's';
        $params[] = $category;
    }

    if ($date !== '') {
        $conditions[] = 'DATE(n.created_at) = ?';
        $types .= 's';
        $params[] = $date;
    }

    $guestName = 'NULL';
    $joins = '';
    if ($search !== '') {
        $guestName = 'g.full_name';
        $joins = owner_notification_name_joins();
        $conditions[] = '(LOCATE(?, n.title) > 0 OR LOCATE(?, a.accommodation_name) > 0 OR LOCATE(?, g.full_name) > 0)';
        $types .= 'sss';
        array_push($params, $search, $search, $search);
    }

    $where = implode(' AND ', $conditions);
    $items = owner_rows(
        "SELECT n.notification_id, n.event_type, n.title,
          CASE WHEN n.event_type = 'promotion' AND n.link = 'notifications.php#event-invitation'
               THEN 'promotions.php?event=1212#event-invitation' ELSE n.link END AS link,
          n.created_at, n.is_read, $guestName AS guest_name
          FROM owner_notifications n $joins WHERE $where
          ORDER BY n.created_at DESC, n.notification_id DESC LIMIT " . max(1, min(50, (int)$limit)),
        $types, $params
    );
    foreach ($items as &$item) {
        if ($item['event_type'] === 'property_verification') {
            $item['link'] = myhome_url('owner/' . $item['link']);
        } elseif ($item['event_type'] === 'accommodation_published') {
            $item['link'] = myhome_url($item['link']);
        }
        $item['title'] = preg_replace('/^New customer (message|review) · /u', 'New guest $1 · ', $item['title']);
    }
    unset($item);
    return $items;
}
function owner_notification_count($id){if(!owner_notifications_ready())return 0;$r=owner_one('SELECT COUNT(*) n FROM owner_notifications WHERE owner_id=? AND is_read=0','i',[$id]);return (int)($r['n']??0);}
