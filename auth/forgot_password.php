<?php
declare(strict_types=1);
ob_start(static function($html){return preg_replace('~(<head\b[^>]*>)~i', '$1<base href="../">', $html, 1);});

session_start();
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/password_reset.php';
require_once __DIR__.'/../includes/reset_page.php';
$error=''; $email='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $email=trim((string)($_POST['email']??''));
    if (!reset_valid_csrf()) $error='Your session expired. Refresh and try again.';
    elseif (!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Please enter a valid email address.';
    elseif (time() < (int)($_SESSION['reset_request_after']??0)) $error='Please wait a minute before requesting another code.';
    elseif (in_array(false, myhome_mail_setup_checks(), true)) {
        $error = 'Reset emails are temporarily unavailable. Please try again later.';
    } else {
        mh_start_password_reset($conn, $email);
        header('Location: verify_reset_otp.php', true, 303);
        exit;
    }
}
ob_start(); ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= reset_e(reset_csrf()) ?>"><div class="field"><label for="email">Registered email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="190" required placeholder="you@example.com" value="<?= reset_e($email) ?>"></div><button class="btn" type="submit">Send Verification Code</button></form>
<p class="back"><a href="auth/login.php">← Back to Login</a></p>
<?php reset_page('Forgot Your Password?', 'Enter your registered email address. We will send a six-digit verification code if the account is eligible.', ob_get_clean(), $error);
