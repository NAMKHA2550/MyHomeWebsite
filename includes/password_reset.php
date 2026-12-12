<?php
declare(strict_types=1);
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/guest_account_state.php';

function mh_reset_account_is_active(mysqli $conn, int $userId): bool
{
    $stmt = $conn->prepare('SELECT * FROM users WHERE user_id=? AND email_verified=1 FOR UPDATE');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $account = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $account && !mh_account_deactivated($account);
}

function mh_start_password_reset(mysqli $conn, string $email): void
{
    $_SESSION['reset_request_after'] = time() + 60;
    unset($_SESSION['reset_pending_user_id'], $_SESSION['reset_authorized_user_id']);
    $_SESSION['reset_requested_email'] = $email;

    try {
        $statement = $conn->prepare('SELECT * FROM users WHERE email=? AND email_verified=1 LIMIT 1');
        $statement->bind_param('s', $email);
        $statement->execute();
        $account = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($account && !mh_account_deactivated($account)) {
            $userId = (int)$account['user_id'];
            $_SESSION['reset_pending_user_id'] = $userId;
            mh_reset_issue($conn, $userId, $email);
        }
    } catch (Throwable $e) {
        error_log('MyHome reset request: ' . $e->getMessage());
    }
}

/** Send a reset OTP. Failed SMTP deliveries do not consume the cooldown or resend quota. */
function mh_reset_issue(mysqli $conn, int $uid, string $email): bool {
    $otp = (string) random_int(100000, 999999);
    $hash = password_hash($otp, PASSWORD_DEFAULT);
    $conn->begin_transaction();
    try {
        if (!mh_reset_account_is_active($conn, $uid)) { $conn->rollback(); return false; }
        $s = $conn->prepare('SELECT send_count, last_sent_at, (last_sent_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)) AS cooling FROM password_resets WHERE user_id=? FOR UPDATE');
        $s->bind_param('i', $uid); $s->execute(); $row = $s->get_result()->fetch_assoc(); $s->close();
        // Reset the daily quota after 24 hours, rather than permanently blocking the account.
        $recent = $row && strtotime($row['last_sent_at']) > time() - 86400;
        if ($row && (int)$row['cooling'] === 1) { $conn->rollback(); return false; }
        if ($recent && (int)$row['send_count'] >= 10) { $conn->rollback(); return false; }
        $count = $recent ? (int)$row['send_count'] + 1 : 1;
        // SMTP is attempted before committing the OTP and quota. If delivery fails, rollback.
        $sent = myhome_send_email($email, 'MyHome password reset code',
            '<h2>Reset your MyHome password</h2><p>Your six-digit code is:</p><h1>'.htmlspecialchars($otp, ENT_QUOTES, 'UTF-8').'</h1><p>Expires in 5 minutes. If you did not request this, ignore this message.</p>',
            'Your MyHome password reset code is '.$otp.'. It expires in 5 minutes.');
        if (!$sent) {
            $conn->rollback();
            error_log('MyHome password reset email delivery failed for user_id='.$uid);
            return false;
        }
        $s = $conn->prepare('INSERT INTO password_resets (user_id, otp_hash, expires_at, attempts, last_sent_at, send_count, verified_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0, NOW(), ?, NULL) ON DUPLICATE KEY UPDATE otp_hash=VALUES(otp_hash), expires_at=VALUES(expires_at), attempts=0, last_sent_at=NOW(), send_count=VALUES(send_count), verified_at=NULL');
        $s->bind_param('isi', $uid, $hash, $count); $s->execute(); $s->close();
        $conn->commit();
        return true;
    } catch (Throwable $e) { $conn->rollback(); throw $e; }
}

function mh_reset_cooldown(mysqli $conn, int $uid): int {
    $s=$conn->prepare('SELECT GREATEST(0, 60 - TIMESTAMPDIFF(SECOND, last_sent_at, NOW())) AS seconds_left FROM password_resets WHERE user_id=?');
    $s->bind_param('i',$uid); $s->execute(); $row=$s->get_result()->fetch_assoc(); $s->close();
    return max(0, (int)($row['seconds_left'] ?? 0));
}

function mh_reset_verify(mysqli $conn, int $uid, string $code): bool {
    if (!preg_match('/^[0-9]{6}$/D', $code)) return false;
    $conn->begin_transaction();
    try {
        if (!mh_reset_account_is_active($conn, $uid)) { $conn->rollback(); return false; }
        $s=$conn->prepare('SELECT otp_hash, attempts, (expires_at <= NOW()) AS expired, verified_at FROM password_resets WHERE user_id=? FOR UPDATE');
        $s->bind_param('i',$uid); $s->execute(); $row=$s->get_result()->fetch_assoc(); $s->close();
        if (!$row || $row['verified_at'] !== null || (int)$row['attempts']>=5 || (int)$row['expired']===1) { $conn->commit(); return false; }
        if (!password_verify($code, $row['otp_hash'])) {
            $s=$conn->prepare('UPDATE password_resets SET attempts=attempts+1 WHERE user_id=?');
            $s->bind_param('i',$uid); $s->execute(); $s->close(); $conn->commit(); return false;
        }
        $s=$conn->prepare('UPDATE password_resets SET verified_at=NOW() WHERE user_id=? AND verified_at IS NULL');
        $s->bind_param('i',$uid); $s->execute(); $s->close(); $conn->commit(); return true;
    } catch (Throwable $e) { $conn->rollback(); throw $e; }
}

function mh_reset_finish(mysqli $conn, int $uid, string $newPassword): bool {
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $conn->begin_transaction();
    try {
        if (!mh_reset_account_is_active($conn, $uid)) { $conn->rollback(); return false; }
        $s=$conn->prepare('SELECT (verified_at IS NOT NULL AND verified_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)) AS authorized FROM password_resets WHERE user_id=? FOR UPDATE');
        $s->bind_param('i',$uid); $s->execute(); $row=$s->get_result()->fetch_assoc(); $s->close();
        if (!$row || (int)$row['authorized']!==1) { $conn->rollback(); return false; }
        $s=$conn->prepare('UPDATE users SET password=? WHERE user_id=?');
        $s->bind_param('si',$hash,$uid); $s->execute(); $s->close();
        $s=$conn->prepare('DELETE FROM password_resets WHERE user_id=?');
        $s->bind_param('i',$uid); $s->execute(); $s->close();
        $conn->commit(); return true;
    } catch (Throwable $e) { $conn->rollback(); throw $e; }
}
