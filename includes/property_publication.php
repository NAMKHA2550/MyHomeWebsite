<?php

require_once __DIR__ . '/verification.php';
require_once __DIR__ . '/accommodation_deletion.php';

function mh_publication_ready(mysqli $conn): bool
{
    static $ready = null;
    return $ready ??= $conn->query("SHOW TABLES LIKE 'mh_accommodation_publish_requests'")->num_rows > 0;
}

// Call while saving or pausing the listing, in the same transaction.
function mh_cancel_publication(mysqli $conn, int $accommodationId): void
{
    if (mh_publication_ready($conn)) {
        mh_verification_query($conn, 'DELETE FROM mh_accommodation_publish_requests WHERE accommodation_id=?',
            'i', $accommodationId)->close();
    }
}

function mh_start_publication(mysqli $conn, int $accommodationId): int
{
    mh_verification_query($conn, 'INSERT INTO mh_accommodation_publish_requests (accommodation_id) VALUES (?)',
        'i', $accommodationId)->close();
    return (int)$conn->insert_id;
}

// Call in a transaction that already holds the owner's account lock.
function mh_publish_approved_requests(mysqli $conn, int $ownerId, ?int $requestId = null): bool
{
    if (!mh_publication_ready($conn) || !mh_owner_approved($conn, $ownerId)) {
        return false;
    }

    $active = mh_accommodation_has_deleted_at($conn) ? ' AND a.deleted_at IS NULL' : '';
    $one = $requestId === null ? '' : ' AND q.request_id=?';
    $params = $requestId === null ? [$ownerId] : [$ownerId, $requestId];
    $stmt = mh_verification_query($conn, "SELECT a.accommodation_id,a.accommodation_name,a.status,q.request_id
        FROM mh_accommodation_publish_requests q
        JOIN accommodations a ON a.accommodation_id=q.accommodation_id
        JOIN mh_property_verification pv ON pv.accommodation_id=a.accommodation_id
        WHERE a.owner_id=? AND q.ready_for_review=1 AND pv.review_status='approved'
            AND BINARY pv.submitted_address=BINARY a.address$active$one
        ORDER BY a.accommodation_id FOR UPDATE", $requestId === null ? 'i' : 'ii', ...$params);
    $listings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($listings as $listing) {
        $id = (int)$listing['accommodation_id'];
        if ($listing['status'] !== 'Available') {
            mh_verification_query($conn, "UPDATE accommodations SET status='Available' WHERE accommodation_id=? AND owner_id=?",
                'ii', $id, $ownerId)->close();
            mh_verification_query($conn, "INSERT INTO owner_notifications
                (owner_id,event_type,event_id,title,link,created_at)
                VALUES (?,'accommodation_published',?,?,?,CURRENT_TIMESTAMP)", 'iiss',
                $ownerId, (int)$listing['request_id'], 'Accommodation published · ' . $listing['accommodation_name'],
                'accommodation/accommodation.php?id=' . $id)->close();
        }
        mh_cancel_publication($conn, $id);
    }
    return $listings !== [];
}

function mh_finish_publication_request(mysqli $conn, int $ownerId, int $id, int $requestId): string
{
    $conn->begin_transaction();
    try {
        if (!mh_lock_verification_account($conn, $ownerId)) {
            throw new RuntimeException('Account is no longer active.');
        }
        $active = mh_accommodation_has_deleted_at($conn) ? ' AND deleted_at IS NULL' : '';
        $listing = mh_verification_row($conn, 'SELECT accommodation_id FROM accommodations WHERE accommodation_id=? AND owner_id=?'
            . $active . ' FOR UPDATE', 'ii', $id, $ownerId);
        if (!$listing) {
            $conn->rollback();
            return 'superseded';
        }
        $stmt = mh_verification_query($conn, 'UPDATE mh_accommodation_publish_requests SET ready_for_review=1
            WHERE request_id=? AND accommodation_id=?', 'ii', $requestId, $id);
        $ready = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$ready) {
            $conn->rollback();
            return 'superseded';
        }
        $published = mh_publish_approved_requests($conn, $ownerId, $requestId);
        $conn->commit();
        return $published ? 'published' : 'awaiting';
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}


function mh_redirect_pending_property_edit(int $id): void
{
    header('Location: ../owner/business.php?property_id=' . $id . '#property-evidence', true, 303);
    exit;
}
