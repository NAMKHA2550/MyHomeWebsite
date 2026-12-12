<?php

const MH_DELETED_GUEST_DOMAIN = '@deleted.myhome.invalid';

function mh_guest_account_deleted(array $account): bool
{
    return (int)($account['email_verified'] ?? 1) === 0
        && str_ends_with((string)($account['email'] ?? ''), MH_DELETED_GUEST_DOMAIN);
}

function mh_account_deactivation_column(string $role): ?string
{
    return match ($role) {
        'customer' => 'guest_deactivated_at',
        'owner' => 'owner_deactivated_at',
        default => null,
    };
}

function mh_account_deactivation_date(array $account): ?string
{
    $column = mh_account_deactivation_column($account['role'] ?? '');
    return $column === null ? null : ($account[$column] ?? null);
}

function mh_account_deactivated(array $account): bool
{
    return mh_account_deactivation_date($account) !== null;
}

// Serialize account deletion and checkout for the same guest. MySQL releases
// this advisory lock when the request's non-persistent connection closes.
function mh_lock_guest_checkout(mysqli $conn, int $guestId): bool
{
    $stmt = $conn->prepare("SELECT GET_LOCK(SHA2(CONCAT(DATABASE(), ':myhome-guest-checkout:', ?), 256), 5)");
    $stmt->bind_param('i', $guestId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();

    return (int)($row[0] ?? 0) === 1;
}
