<?php
declare(strict_types=1);
require_once __DIR__ . '/mailer.php';
function mh_otp_resend_state(mysqli $conn, int $uid, bool $lock = false): array
{
    $sql = 'SELECT GREATEST(0, 60 - TIMESTAMPDIFF(SECOND, last_sent_at, NOW())) AS seconds_left,
        CASE WHEN last_sent_at > NOW() - INTERVAL 1 DAY THEN send_count ELSE 0 END AS active_send_count
        FROM email_verifications WHERE user_id=?';
    $stmt = $conn->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $state = $stmt->get_result()->fetch_assoc() ?? [];
    $stmt->close();
    return [max(0, min(60, (int)($state['seconds_left'] ?? 0))), (int)($state['active_send_count'] ?? 0)];
}

function mh_otp_issue(mysqli $conn, int $uid, string $email): bool
{
    $otp = (string)random_int(100000, 999999);
    $hash = password_hash($otp, PASSWORD_DEFAULT);
    $conn->begin_transaction();
    try {
        [$remaining, $count] = mh_otp_resend_state($conn, $uid, true);
        if ($remaining > 0 || $count >= 10) {
            $conn->rollback();
            return false;
        }
        ++$count;
        $stmt = $conn->prepare('INSERT INTO email_verifications (user_id,otp_hash,expires_at,attempts,last_sent_at,send_count)
            VALUES (?,?,NOW() + INTERVAL 5 MINUTE,0,NOW(),?)
            ON DUPLICATE KEY UPDATE otp_hash=VALUES(otp_hash),expires_at=VALUES(expires_at),
                attempts=0,last_sent_at=NOW(),send_count=VALUES(send_count)');
        $stmt->bind_param('isi', $uid, $hash, $count);
        $stmt->execute();
        $stmt->close();

        // Roll back the replacement and resend counter if SMTP rejects the email.
        $sent = myhome_send_email($email, 'Your MyHome verification code',
            '<h2>Verify your MyHome email</h2><p>Your code is:</p><h1>' . $otp . '</h1><p>Expires in 5 minutes. If you did not register, ignore this email.</p>',
            'Your MyHome verification code is ' . $otp . '. It expires in 5 minutes.');
        if (!$sent) {
            $conn->rollback();
            return false;
        }
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function mh_otp_verify(mysqli $conn,int $uid,string $code): bool {
    if (!preg_match('/^[0-9]{6}$/D',$code)) return false;
    $conn->begin_transaction();
    try {
        $s=$conn->prepare('SELECT otp_hash, attempts, (expires_at <= NOW()) AS is_expired FROM email_verifications WHERE user_id=? FOR UPDATE');
        $s->bind_param('i',$uid);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();
        if (!$row || (int)$row['attempts']>=5 || (int)$row['is_expired'] === 1) { $conn->commit(); return false; }
        if (!password_verify($code,$row['otp_hash'])) {
            $s=$conn->prepare('UPDATE email_verifications SET attempts=attempts+1 WHERE user_id=?');$s->bind_param('i',$uid);$s->execute();$s->close();$conn->commit();return false;
        }
        $s=$conn->prepare('UPDATE users SET email_verified=1 WHERE user_id=?');$s->bind_param('i',$uid);$s->execute();$s->close();
        $s=$conn->prepare('DELETE FROM email_verifications WHERE user_id=?');$s->bind_param('i',$uid);$s->execute();$s->close();
        $conn->commit();return true;
    } catch(Throwable $e) {$conn->rollback();throw $e;}
}
