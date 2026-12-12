<?php
declare(strict_types=1);
session_start();
require_once __DIR__.'/config/db.php';
require_once __DIR__.'/includes/password_reset.php';
require_once __DIR__.'/includes/reset_page.php';
require_once __DIR__.'/includes/password_visibility.php';
$uid=(int)($_SESSION['reset_authorized_user_id']??0);
if ($uid<1) { header('Location: forgot_password.php');exit; }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $password=(string)($_POST['password']??'');$confirm=(string)($_POST['confirm']??'');
    if (!reset_valid_csrf()) $error='Your session expired. Refresh and try again.';
    elseif (strlen($password)<8 || strlen($password)>72 || !preg_match('/[A-Z]/',$password) || !preg_match('/[a-z]/',$password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9\s]/',$password)) $error='Password must be 8–72 characters and include an uppercase letter, a lowercase letter, a number and a special symbol.';
    elseif (!hash_equals($password,$confirm)) $error='The passwords do not match.';
    else {
        try {
            if (mh_reset_finish($conn,$uid,$password)) {
                unset($_SESSION['reset_authorized_user_id'],$_SESSION['reset_pending_user_id'],$_SESSION['reset_csrf'],$_SESSION['reset_request_after']);
                session_regenerate_id(true);
                $_SESSION['password_reset_notice']='Your password has been changed. Please log in with your new password.';
                header('Location: login.php');exit;
            }
            $error='Reset authorization expired. Request a new code.';
        } catch(Throwable $e) { error_log('MyHome reset finish: '.$e->getMessage());$error='Unable to update your password. Please try again.'; }
    }
}
ob_start();
mh_password_visibility_assets(''); ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= reset_e(reset_csrf()) ?>"><div class="field"><label for="password">New password</label><div class="mh-password-field"><input type="password" id="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required placeholder="Create a password" pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s]).{8,72}" title="Password must be 8–72 characters and include an uppercase letter, a lowercase letter, a number and a special symbol."><?php mh_password_toggle('password', 'new password'); ?></div><small style="display:block;margin-top:8px;color:#b9cde3">Password must be 8–72 characters and include an uppercase letter, a lowercase letter, a number and a special symbol.</small></div><div class="field"><label for="confirm">Confirm new password</label><div class="mh-password-field"><input type="password" id="confirm" name="confirm" minlength="8" maxlength="72" autocomplete="new-password" required placeholder="Re-enter your new password"><?php mh_password_toggle('confirm', 'password confirmation'); ?></div></div><button class="btn" type="submit">Reset Password</button></form><p class="back"><a href="login.php">← Back to Login</a></p>
<?php reset_page('Create New Password','Choose a strong password you have not used before.',ob_get_clean(),$error);
