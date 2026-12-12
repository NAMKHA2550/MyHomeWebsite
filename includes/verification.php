<?php

function mh_lock_verification_account(mysqli $conn, int $userId): bool
{
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id=? AND role IN ('owner','customer') AND email_verified=1 FOR UPDATE");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows === 1;
    $stmt->close();
    return $exists;
}

function mh_review_status_label(?string $status): string
{
    return match ($status) {
        'pending' => 'Pending review',
        'approved' => 'Approved',
        'verified' => 'Verified',
        'rejected' => 'Rejected',
        default => 'Not submitted',
    };
}

function mh_owner_can_submit_verification(?string $status): bool
{
    return $status === null || $status === 'rejected';
}

function mh_owner_review_label(?string $status): string
{
    return $status === 'pending' ? 'Pending approval' : mh_review_status_label($status);
}

function mh_render_verification_status(?string $status, ?string $note, bool $ownerApproval = false): void
{
    ?>
    <p class="unified-verification-status" data-status="<?= esc($status ?? 'not-submitted') ?>">Verification status <strong><?= esc($ownerApproval ? mh_owner_review_label($status) : mh_review_status_label($status)) ?></strong></p>
    <?php if ($status === 'rejected' && $note): ?>
        <p class="note"><strong>Admin feedback</strong><br><?= nl2br(esc($note), false) ?></p>
    <?php endif; ?>
    <?php
}

require_once __DIR__ . '/verification_documents.php';

function mh_identity_approved(mysqli $conn, int $userId): bool
{
    $row = mh_verification_row($conn, 'SELECT status FROM identity_verifications WHERE user_id=?', 'i', $userId);
    return ($row['status'] ?? null) === 'verified';
}

function mh_owner_approved(mysqli $conn, int $userId): bool
{
    $row = mh_verification_row($conn, 'SELECT review_status, owner_type, registration_file FROM owner_business WHERE user_id=?', 'i', $userId);
    return ($row['review_status'] ?? null) === 'approved'
        && ($row['owner_type'] === 'individual' || mh_has_verification_file($conn, $userId, $row['registration_file']))
        && mh_identity_approved($conn, $userId);
}

function mh_property_approval(mysqli $conn, int $id): ?array
{
    return mh_verification_row($conn, 'SELECT * FROM mh_property_verification WHERE accommodation_id=?', 'i', $id);
}

function mh_property_edit_locked(mysqli $conn, int $id): bool
{
    if (!$conn->query("SHOW TABLES LIKE 'mh_property_verification'")->num_rows) {
        return false;
    }
    $proof = mh_verification_row($conn, 'SELECT review_status FROM mh_property_verification WHERE accommodation_id=?', 'i', $id);
    return ($proof['review_status'] ?? null) === 'pending';
}

function mh_property_approved(mysqli $conn, int $id, string $address): bool
{
    $proof = mh_property_approval($conn, $id);
    return ($proof['review_status'] ?? null) === 'approved' && $proof['submitted_address'] === $address;
}
