<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/guest_reactivation.php';
require_once __DIR__ . '/../includes/reset_page.php';

header('Cache-Control: private, no-store');
if (isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}
$restricted = $_SESSION['guest_reactivation'] ?? [];
if (empty($restricted['user_id']) || time() >= ($restricted['expires'] ?? 0)) {
    unset($_SESSION['guest_reactivation']);
    header('Location: login.php', true, 303);
    exit;
}
$id = (int)$restricted['user_id'];
$deactivatedAt = $restricted['deactivated_at'];
$role = $restricted['role'] ?? 'customer';
$account = mh_reactivation_account($conn, $id, $role, $deactivatedAt);
if (!$account) {
    unset($_SESSION['guest_reactivation']);
    $_SESSION['guest_reactivation_notice'] = 'That reactivation session has ended. Sign in again to check your account.';
    header('Location: login.php', true, 303);
    exit;
}

$error = '';
$record = null;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_token();
        $action = $_POST['action'] ?? '';
        if ($action === 'send') {
            $error = mh_send_reactivation_code($conn, $id, $role, $deactivatedAt) ?? '';
        } elseif ($action === 'verify') {
            $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
            $verified = mh_verify_reactivation_code($conn, $id, $role, $deactivatedAt, $code);
            if ($verified) {
                session_regenerate_id(true);
                $_SESSION = [
                    'user_id' => (int)$verified['user_id'],
                    'role' => $verified['role'],
                    'full_name' => $verified['full_name'],
                    'guest_reactivation_success' => true,
                ];
                $dashboard = $role === 'owner' ? 'owner/dashboard.php' : 'customer/dashboard.php';
                header('Location: ../' . $dashboard, true, 303);
                exit;
            }
            $error = 'The code is incorrect, expired, or locked. Request a new code if needed.';
        }
    }
    $record = mh_reactivation_code($conn, $id, $deactivatedAt);
} catch (mysqli_sql_exception $e) {
    error_log('MyHome guest reactivation database error ' . $e->getCode());
    $error = 'Reactivation is temporarily unavailable. Please try again later.';
}

$deadline = new DateTimeImmutable($account['deadline'], new DateTimeZone('UTC'));
$deadlineLabel = $deadline->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))->format('j M Y, g:i A');
$waiting = (int)($record['wait_seconds'] ?? 0);
$limited = (int)($record['recent_sends'] ?? 0) >= 10;
ob_start();
?>
<?php if ($record): ?>
    <form class="reactivation-verify" method="post">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <input type="hidden" name="action" value="verify">
        <div class="field">
            <label id="reactivation-code-label" for="code">Verification code</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code"
                   maxlength="6" pattern="[0-9]{6}" required>
            <div class="reactivation-digits" role="group" aria-labelledby="reactivation-code-label" hidden>
                <?php for ($digit = 1; $digit <= 6; ++$digit): ?>
                    <input type="text" inputmode="numeric" maxlength="<?= $digit === 1 ? 6 : 1 ?>"
                           autocomplete="<?= $digit === 1 ? 'one-time-code' : 'off' ?>"
                           aria-label="Digit <?= $digit ?> of 6" disabled>
                <?php endfor; ?>
            </div>
        </div>
        <button class="btn" type="submit">Verify and reactivate</button>
    </form>
    <div class="reactivation-divider" aria-hidden="true"><span>or</span></div>
    <form class="reactivation-resend" method="post" data-wait="<?= $waiting ?>" data-limited="<?= (int)$limited ?>">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <input type="hidden" name="action" value="send">
        <?php if ($limited): ?>
            <p>Send limit reached. Try again 24 hours after your last code.</p>
        <?php else: ?>
            <p class="reactivation-countdown" <?= !$waiting ? 'hidden' : '' ?>>
                Resend available in <strong><?= sprintf('%02d:%02d', intdiv($waiting, 60), $waiting % 60) ?></strong>
            </p>
        <?php endif; ?>
        <button class="reactivation-secondary" type="submit" <?= $waiting || $limited ? 'disabled' : '' ?>>Resend OTP</button>
    </form>
    <p class="reactivation-hint">Check your spam folder if the code hasn’t arrived.</p>
<?php else: ?>
    <div class="reactivation-details">
        <p><span>Registered email</span><strong><?= esc($account['email']) ?></strong></p>
        <p><span>Reactivate before</span><strong><?= esc($deadlineLabel) ?> (Malaysia time)</strong></p>
    </div>
    <form class="reactivation-send" method="post">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <input type="hidden" name="action" value="send">
        <button class="btn" type="submit">Send verification code</button>
    </form>
<?php endif; ?>
<p class="reactivation-signout"><a href="auth/logout.php">Sign out</a></p>
<script src="js/guest-reactivation.js?v=1" defer></script>
<?php
$content = ob_get_clean();
ob_start(static fn(string $html): string => preg_replace('~(<head\b[^>]*>)~i',
    '$1<base href="../"><link rel="stylesheet" href="css/guest-reactivation.css?v=1">', $html, 1));
if ($record) {
    $description = 'Enter the six-digit code sent to ' . $account['email'] . '. It expires 5 minutes after it’s sent.';
    reset_page('Verify Reactivation Code', $description, $content, $error);
} else {
    $accountType = $role === 'owner' ? 'owner' : 'guest';
    reset_page("Reactivate your $accountType account", 'Verify your email to restore access to your account and saved records.',
        $content, $error);
}
