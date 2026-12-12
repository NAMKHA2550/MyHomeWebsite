<?php

require_once __DIR__ . '/accommodation_deletion.php';
require_once __DIR__ . '/verification_documents.php';

// Call with the owner and their accommodation rows locked in the current transaction.
function mh_pause_owner_listings(mysqli $conn, int $ownerId): void
{
    $active = mh_accommodation_has_deleted_at($conn) ? ' AND deleted_at IS NULL' : '';
    mh_verification_query($conn, "INSERT INTO mh_owner_paused_listings (accommodation_id)
        SELECT accommodation_id FROM accommodations WHERE owner_id=? AND status='Available'$active", 'i', $ownerId)->close();
    mh_verification_query($conn, "UPDATE accommodations a JOIN mh_owner_paused_listings p USING (accommodation_id)
        SET a.status='Unavailable' WHERE a.owner_id=?", 'i', $ownerId)->close();
}

function mh_restore_owner_listings(mysqli $conn, int $ownerId): void
{
    $active = mh_accommodation_has_deleted_at($conn) ? ' AND a.deleted_at IS NULL' : '';
    mh_verification_query($conn, "UPDATE accommodations a JOIN mh_owner_paused_listings p USING (accommodation_id)
        SET a.status='Available' WHERE a.owner_id=?$active", 'i', $ownerId)->close();
    mh_verification_query($conn, 'DELETE p FROM mh_owner_paused_listings p
        JOIN accommodations a USING (accommodation_id) WHERE a.owner_id=?', 'i', $ownerId)->close();
}
