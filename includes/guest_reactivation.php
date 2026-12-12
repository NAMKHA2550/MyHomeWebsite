<?php
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/owner_listing_pause.php';
require_once __DIR__ . '/guest_account_state.php';

function mh_reactivation_account(mysqli $conn, int $id, string $role, string $deactivatedAt, bool $lock = false): ?array
{
    $column = mh_account_deactivation_column($role);
    if ($column === null) {
        return null;
    }
    $sql = "SELECT user_id, role, full_name, email, DATE_ADD($column, INTERVAL 1 YEAR) AS deadline
        FROM users WHERE user_id=? AND role=? AND email_verified=1 AND $column=?
        AND DATE_ADD($column, INTERVAL 1 YEAR)>UTC_TIMESTAMP()";
    return mh_verification_row($conn, $sql . ($lock ? ' FOR UPDATE' : ''), 'iss', $id, $role, $deactivatedAt);
}

function mh_reactivation_code(mysqli $conn, int $id, string $deactivatedAt, bool $lock = false): ?array
{
    $sql = 'SELECT otp_hash, attempts, expires_at > UTC_TIMESTAMP() AS valid,
        GREATEST(0, 60 - TIMESTAMPDIFF(SECOND, sent_at, UTC_TIMESTAMP())) AS wait_seconds,
        CASE WHEN sent_at > UTC_TIMESTAMP() - INTERVAL 1 DAY THEN send_count ELSE 0 END AS recent_sends
        FROM mh_guest_reactivation_codes WHERE user_id=? AND deactivated_at=?';
    return mh_verification_row($conn, $sql . ($lock ? ' FOR UPDATE' : ''), 'is', $id, $deactivatedAt);
}

function mh_send_reactivation_code(mysqli $conn, int $id, string $role, string $deactivatedAt): ?string
{
    $conn->begin_transaction();
    try {
        $account = mh_reactivation_account($conn, $id, $role, $deactivatedAt, true);
        if (!$account) {
            $conn->rollback();
            return 'This reactivation request is no longer available.';
        }
        $previous = mh_reactivation_code($conn, $id, $deactivatedAt, true);
        $sends = (int)($previous['recent_sends'] ?? 0);
        if (!empty($previous['wait_seconds']) || $sends >= 10) {
            $conn->rollback();
            return $sends >= 10 ? 'You reached the send limit. Try again 24 hours after your last code.' : 'Wait 60 seconds between requests for a new code.';
        }

        $code = (string)random_int(100000, 999999);
        $hash = password_hash($code, PASSWORD_DEFAULT);
        mh_verification_query($conn, 'INSERT INTO mh_guest_reactivation_codes
            (user_id,deactivated_at,otp_hash,sent_at,expires_at,send_count)
            VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP() + INTERVAL 5 MINUTE,?)
            ON DUPLICATE KEY UPDATE deactivated_at=VALUES(deactivated_at),otp_hash=VALUES(otp_hash),
                sent_at=VALUES(sent_at),expires_at=VALUES(expires_at),send_count=VALUES(send_count),attempts=0',
            'issi', $id, $deactivatedAt, $hash, $sends + 1)->close();
        $sent = myhome_send_email($account['email'], 'Your MyHome account reactivation code',
            "<p>Your account reactivation code is <strong>$code</strong>. It expires in 5 minutes.</p>",
            "Your account reactivation code is $code. It expires in 5 minutes.");
        if (!$sent) {
            $conn->rollback();
            return 'The email could not be sent. Try again in a moment.';
        }
        $conn->commit();
        return null;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function mh_verify_reactivation_code(mysqli $conn, int $id, string $role, string $deactivatedAt, string $code): ?array
{
    if (!preg_match('/^[0-9]{6}$/D', $code)) {
        return null;
    }
    $conn->begin_transaction();
    try {
        $account = mh_reactivation_account($conn, $id, $role, $deactivatedAt, true);
        $record = $account ? mh_reactivation_code($conn, $id, $deactivatedAt, true) : null;
        if (!$record || !(int)$record['valid'] || (int)$record['attempts'] >= 5) {
            $conn->rollback();
            return null;
        }
        if (!password_verify($code, $record['otp_hash'])) {
            mh_verification_query($conn, 'UPDATE mh_guest_reactivation_codes SET attempts=attempts+1 WHERE user_id=?', 'i', $id)->close();
            $conn->commit();
            return null;
        }

        $column = mh_account_deactivation_column($role);
        $stmt = mh_verification_query($conn, "UPDATE users SET $column=NULL WHERE user_id=?
            AND $column=? AND DATE_ADD($column, INTERVAL 1 YEAR)>UTC_TIMESTAMP()",
            'is', $id, $deactivatedAt);
        $updated = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$updated) {
            $conn->rollback();
            return null;
        }
        if ($role === 'owner') {
            mh_restore_owner_listings($conn, $id);
        }
        mh_verification_query($conn, 'DELETE FROM mh_guest_reactivation_codes WHERE user_id=?', 'i', $id)->close();
        $conn->commit();
        return $account;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
