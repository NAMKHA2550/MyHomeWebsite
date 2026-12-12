<?php

function mh_accommodation_has_deleted_at(mysqli $db): bool
{
    return $db->query("SHOW COLUMNS FROM accommodations LIKE 'deleted_at'")->num_rows > 0;
}

function mh_accommodation_enable_deletion(mysqli $db): bool
{
    if (mh_accommodation_has_deleted_at($db)) return true;

    try {
        $db->query('ALTER TABLE accommodations ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL');
        return true;
    } catch (mysqli_sql_exception $e) {
        // Another request may have applied the migration first.
        if ($e->getCode() === 1060) return true;
        error_log('Accommodation deletion migration: ' . $e->getMessage());
        return false;
    }
}
