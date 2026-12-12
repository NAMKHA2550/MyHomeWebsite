<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/password_visibility.php';
require_once __DIR__ . '/../includes/guest_account_state.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . (($_SESSION['role'] ?? '') === 'admin' ? '../admin/dashboard.php' : '../index.php'));
    exit;
}

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}
$adminMode = ($_GET['role'] ?? '') === 'admin' || ($_GET['admin'] ?? '') === '1';
$email = '';
$notice = (string)($_SESSION['verified_notice'] ?? $_SESSION['password_reset_notice'] ?? '');
$error = (string)($_SESSION['guest_reactivation_notice'] ?? '');
unset($_SESSION['verified_notice'], $_SESSION['password_reset_notice'], $_SESSION['guest_reactivation_notice']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $token = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['login_csrf'], $token)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter a valid email address and password.';
    } else {
        // Include the account-state columns on installations that support deactivation.
        $stmt = $conn->prepare('SELECT * FROM users WHERE email=? LIMIT 1');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$account || !password_verify($password, $account['password']) ||
            ($adminMode && $account['role'] !== 'admin') || mh_guest_account_deleted($account)) {
            $error = 'Incorrect email address or password.';
        } else {
            $userId = (int)$account['user_id'];
            $role = $account['role'];
            $deactivatedAt = mh_account_deactivation_date($account);
            unset($_SESSION['guest_reactivation'], $_SESSION['pending_email_user_id']);

            if ($deactivatedAt !== null) {
                require_once __DIR__ . '/../includes/guest_reactivation.php';
                try {
                    if (!mh_reactivation_account($conn, $userId, $role, $deactivatedAt)) {
                        $error = 'This account is no longer eligible for reactivation.';
                    } elseif (!session_regenerate_id(true)) {
                        $error = 'Could not start reactivation. Please try signing in again.';
                    } else {
                        $_SESSION = [
                            'guest_reactivation' => [
                                'user_id' => $userId,
                                'role' => $role,
                                'deactivated_at' => $deactivatedAt,
                                'expires' => time() + 15 * 60,
                            ],
                        ];
                        header('Location: reactivate_guest.php', true, 303);
                        exit;
                    }
                } catch (mysqli_sql_exception $e) {
                    error_log('MyHome login reactivation database error ' . $e->getCode());
                    $error = 'Reactivation is temporarily unavailable. Please try again later.';
                }
            } elseif ((int)$account['email_verified'] !== 1) {
                $_SESSION['pending_email_user_id'] = $userId;
                header('Location: verify_email.php');
                exit;
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $userId;
                $_SESSION['role'] = $role;
                $_SESSION['full_name'] = $account['full_name'];
                header('Location: ' . ($role === 'admin' ? '../admin/dashboard.php' : '../index.php'));
                exit;
            }
        }
    }
}
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head><base href="../">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Log in | MyHome</title>
<style>
:root{--navy:#081a35;--navy2:#102b50;--gold:#e6c58c;--muted:#a9b8cd;--border:#32455f}*{box-sizing:border-box}body{margin:0;background:#07172f;color:#fff;font-family:Arial,Helvetica,sans-serif}a{color:inherit;text-decoration:none}a:hover{text-decoration:underline}.header{height:86px;padding:0 clamp(20px,5vw,78px);display:flex;align-items:center;justify-content:space-between;gap:24px;border-bottom:1px solid rgba(230,197,140,.2);background:#081a35}.brand{display:flex;align-items:center;gap:12px;font-size:26px;font-weight:800}.brand img{width:48px;height:48px;object-fit:contain}.nav{display:flex;gap:35px;font-size:14px;color:#d0d8e4}.nav a:first-child{color:var(--gold)}.header-actions{display:flex;align-items:center;gap:18px;font-size:14px}.host{color:var(--gold);font-weight:700}.outline{padding:11px 17px;border:1px solid #5d6b7d;border-radius:30px}.page{max-width:1320px;min-height:calc(100vh - 86px);margin:auto;padding:40px clamp(20px,4vw,60px);display:grid;grid-template-columns:1.05fr 1fr;gap:clamp(30px,6vw,90px);align-items:center}.photo{height:min(690px,calc(100vh - 170px));min-height:520px;border-radius:22px;position:relative;overflow:hidden;background:#253e4c url('assets/images/main-page.jpeg') center/cover no-repeat}.photo:after{content:"";position:absolute;inset:30% 0 0;background:linear-gradient(transparent,rgba(2,14,31,.7))}.photo-copy{position:absolute;z-index:1;bottom:24px;left:24px;right:24px;background:rgba(8,26,53,.95);border:1px solid rgba(230,197,140,.22);padding:26px 30px;border-radius:16px}.photo-copy h1{font-size:clamp(30px,3vw,46px);line-height:1.14;margin:0 0 15px}.photo-copy p{margin:0;color:#d1d9e5;font-size:15px}.form-wrap{width:100%;max-width:485px;margin:auto}.eyebrow{color:var(--gold);font-size:12px;letter-spacing:2px;font-weight:800;margin:0 0 15px}.form-wrap h2{font-size:clamp(29px,3vw,39px);line-height:1.15;margin:0 0 12px}.subtitle{color:var(--muted);font-size:15px;line-height:1.6;margin:0 0 36px}.field{margin-bottom:24px}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:10px}.field input{display:block;width:100%;height:53px;border:1px solid var(--border);border-radius:9px;background:#0d2340;color:#fff;padding:0 16px;font:inherit;outline:none}.field input::placeholder{color:#91a1b8}.field input:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(230,197,140,.12)}.password-box{position:relative}.password-box input{padding-right:65px}.toggle{position:absolute;right:12px;top:50%;transform:translateY(-50%);border:0;background:none;color:var(--gold);cursor:pointer;padding:8px;font-size:12px}.btn{display:block;width:100%;padding:17px;border:0;border-radius:9px;background:var(--gold);color:#081a35;font-weight:800;font-size:15px;cursor:pointer;margin-top:27px}.btn:hover{background:#f1d6a7}.bottom{text-align:center;margin-top:30px;font-size:13px;color:var(--muted)}.bottom a{color:var(--gold);font-weight:700}.error{background:#4c2028;color:#ffe7e7;border:1px solid #a95b68;border-radius:9px;padding:13px 15px;font-size:13px;line-height:1.5;margin-bottom:23px}.divider{display:flex;align-items:center;gap:12px;margin:26px 0;color:#8393a8;font-size:12px}.divider:before,.divider:after{content:"";height:1px;flex:1;background:#33465e}.roles{display:flex;justify-content:center;gap:22px;font-size:13px}.roles a{color:var(--gold)}@media(max-width:900px){.nav{display:none}.page{gap:30px;grid-template-columns:1fr 1fr}.photo{min-height:490px;height:600px}.photo-copy{padding:20px}.photo-copy h1{font-size:30px}}@media(max-width:680px){.header{height:72px}.brand{font-size:23px}.brand img{width:40px;height:40px}.host{display:none}.page{display:flex;flex-direction:column;padding:22px 20px 45px;gap:30px}.photo{width:100%;min-height:220px;height:240px}.photo-copy{left:12px;right:12px;bottom:12px;padding:15px}.photo-copy h1{font-size:25px;margin-bottom:6px}.photo-copy p{font-size:12px}.form-wrap{max-width:100%}.subtitle{margin-bottom:26px}}
</style>
<link rel="stylesheet" href="css/brand-unified.css?v=20261114e"><link rel="stylesheet" href="css/auth-refined.css?v=20261116a"><link rel="stylesheet" href="css/auth-glass-2026.css?v=3"><link rel="stylesheet" href="css/auth-sunset-update.css?v=5"><link rel="stylesheet" href="css/myhome-final-polish.css?v=20261122c"><link rel="stylesheet" href="css/myhome-approved-prototypes.css?v=20261122approved1"><link rel="stylesheet" href="css/approved-summit-auth.css?v=20261128">
<link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="css/home-auth-gradient.css?v=20261128readable">
<style id="mh-action-polish">
/* Midnight Slate action contrast; preserve semantic and icon controls. */
@media screen {
html body.mh-module-theme.property-body .mh-package-row .mh-package-offer {border-radius:22px!important;background:#f5f8fc!important;border:1px solid #d6e2ee!important;min-width:0;box-sizing:border-box;}
html body.mh-module-theme.property-body .mh-package-offer .mh-package-bottom {min-width:0;}
html body.mh-module-theme.property-body .mh-package-offer .mh-room-price-stack {overflow-wrap:anywhere;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.dark-button,.select-room,.search-button,.find-btn,.checkout-btn,.receipt-btn-primary,.mh-confirm-btn,.mh-success-button,.stay-modal-confirm,.bh-stay-btn,.full-button) {background:#29394F!important;color:#fff!important;border-color:#29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a):is(.btn-secondary,.secondary,.summary-contact,.mh-cancel-btn,.stay-modal-cancel,.checkout-cancel,.mh-keep-btn) {background:#fff!important;color:#29394F!important;border:1px solid #29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.select-room,.search-button,.find-btn,.checkout-btn):not(:disabled):not([aria-disabled=true]):hover {background:#40536B!important;color:#fff!important;}
html body :is(button,a,input[type=submit]):is(:disabled,[aria-disabled=true]):not(.heart):not(.detail-heart) {background:#dce2e9!important;color:#435269!important;border-color:#c5ced9!important;opacity:1!important;text-shadow:none!important;}
html body.mh-module-theme.property-body .mh-package-offer .select-room:is(.selected,.active,[aria-pressed=true]) {outline:2px solid #71859D!important;outline-offset:2px;}
html body :is(button,a,input[type=submit]):focus-visible {outline:2px solid #71859D;outline-offset:3px;}
}
</style><style id="mh-auth-light-theme">
html body.mh-auth-light{margin:0!important;min-height:100vh;background:#29394F url('assets/approved-kinabalu-summit.png') center/cover fixed no-repeat!important;}
html body.mh-auth-light > :is(header,.header,.topbar){box-sizing:border-box;width:calc(100% - 64px)!important;max-width:none!important;margin:12px auto 0!important;padding:14px 30px!important;min-height:64px;height:auto!important;background:#29394F!important;border:1px solid #ffffff40!important;border-radius:24px!important;}
html body.mh-auth-light > header :is(a,span){color:#fff!important;}
html body.mh-auth-light :is(.page,.wrap){padding-top:24px!important;padding-bottom:32px!important;}
html body.mh-auth-light :is(.page,.wrap) :is(.card,.form-wrap){background:#f4f7fb!important;color:#29394F!important;border:1px solid #fff!important;border-radius:26px!important;box-shadow:0 0 0 10px #dce8f44d,0 0 0 11px #ffffff65,0 18px 55px #14263b40!important;backdrop-filter:blur(18px)!important;padding:30px 36px!important;}
html body.mh-auth-light :is(.card,.form-wrap) :is(h1,h2,p,em,label,a,.eyebrow,.subtitle,.email,.expiry,.field-label,.divider,.resend-status,.hint,.toggle,.timer-value){color:#29394F!important;text-shadow:none!important;}
html body.mh-auth-light :is(.card,.form-wrap) :is(.field input:not([type=hidden]),.roles a){background:#fff!important;color:#29394F!important;border:1px solid #b9c9db!important;border-radius:14px!important;}
html body.mh-auth-light :is(.card,.form-wrap) .field input::placeholder{color:#617187!important;opacity:1!important;}
html body.mh-auth-light :is(.card,.form-wrap) :is(.btn,.primary){background:#29394F!important;color:#fff!important;border:1px solid #29394F!important;border-radius:999px!important;}
html body.mh-auth-light :is(.card,.form-wrap) :is(.btn,.primary):hover{background:#40536b!important;}
html body.mh-auth-light .form-wrap .roles a{border-radius:999px!important;}
html body.mh-auth-light .form-wrap .toggle{background:transparent!important;color:#29394F!important;}
html body.mh-auth-light .card .symbol{background:#e2eaf4!important;color:#29394F!important;border:1px solid #c9d7e6!important;border-radius:18px!important;}
html body.mh-auth-light .card .digit{background:#29394F!important;color:#fff!important;border:1px solid #71859d!important;border-radius:13px!important;min-width:0;}
html body.mh-auth-light :is(.card,.form-wrap) input:focus{outline:2px solid #71859d!important;outline-offset:2px;}
html body.mh-auth-light :is(.card,.form-wrap) :is(.notice,.good,[role=status].error){background:#e1f1e9!important;color:#205644!important;border:1px solid #badbc9!important;}
html body.mh-auth-light :is(.card,.form-wrap) .error:not([role=status]){background:#fbe9eb!important;color:#8b2638!important;border:1px solid #e6bdc5!important;}
html body.mh-auth-light .card .timer-value{background:#e2eaf4!important;border-radius:10px;padding:4px 10px;}
html body.mh-auth-light .card .secondary{background:#fff!important;color:#29394F!important;border:1px solid #b9c9db!important;border-radius:999px!important;}
html body.mh-auth-light .card .secondary:disabled{background:#dce2e9!important;color:#435269!important;}
html body.mh-auth-light :is(.card,.form-wrap) .divider:before,html body.mh-auth-light :is(.card,.form-wrap) .divider:after{background:#c5d1df!important;}
@media(max-width:600px){html body.mh-auth-light > header{width:calc(100% - 24px)!important;padding:12px 16px!important;}html body.mh-auth-light :is(.page,.wrap) :is(.card,.form-wrap){padding:24px 18px!important;box-shadow:0 0 0 5px #ffffff50!important;} }
</style><style id="mh-final-auth-20261128">
html body#mh-auth-final .page .form-wrap,html body#mh-auth-final .card{box-sizing:border-box!important;background:linear-gradient(145deg,#f7faff,#e1eaf5)!important;color:#29394F!important;border:1px solid white!important;border-radius:26px!important;box-shadow:0 16px 44px #17283e55!important;padding:24px 28px!important;width:100%!important;max-width:440px!important;min-width:0!important;transform:none!important;filter:none!important;opacity:1!important;}
html body#mh-auth-final .page .form-wrap{max-width:480px!important;justify-self:center!important;}
html body#mh-auth-final .registration-page .form-wrap{max-width:540px!important;}
html body#mh-auth-final > header{background:#29394F!important;border-radius:24px!important;width:calc(100% - 64px)!important;margin:12px auto!important;padding:12px 28px!important;min-height:60px!important;height:auto!important;box-sizing:border-box!important;}
html body#mh-auth-final > header a,html body#mh-auth-final > header span{color:white!important;}
html body#mh-auth-final :is(.form-wrap,.card) :is(h1,h2,em,p,label,a,small,.subtitle,.eyebrow,.hint,.divider,.bottom,.toggle,.expiry,.email,.field-label,.resend-status,.timer-value,.password-rules){color:#29394F!important;text-shadow:none!important;}
html body#mh-auth-final :is(.form-wrap,.card) :is(h1,h2){font-size:30px!important;line-height:1.15!important;margin:8px 0 12px!important;}
html body#mh-auth-final :is(.form-wrap,.card) :is(input:not([type=hidden]):not([type=radio]):not([type=checkbox]):not([type=file]),select,.date-trigger,.avatar-control,.mh-select-trigger,.mh-rounded-trigger){background:#f8faff!important;color:#29394F!important;border:1px solid #b9c9db!important;border-radius:14px!important;min-height:42px!important;box-shadow:none!important;}
html body#mh-auth-final :is(.form-wrap,.card) input::placeholder{color:#63748a!important;opacity:1!important;}
html body#mh-auth-final :is(.form-wrap,.card) :is(.btn,.primary,.role-select input:checked + span){background:#29394F!important;color:white!important;border:1px solid #29394F!important;border-radius:999px!important;min-height:44px!important;}
html body#mh-auth-final :is(.form-wrap,.card) :is(.roles a,.role-select span,.secondary){background:#e1eaf5!important;color:#29394F!important;border:1px solid #b9c9db!important;border-radius:999px!important;}
html body#mh-auth-final .card input.digit{background:#29394F!important;color:white!important;width:100%!important;min-width:0!important;height:48px!important;}
html body#mh-auth-final .card .otp-boxes{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr))!important;gap:7px!important;}
html body#mh-auth-final .card .symbol{background:#dce7f4!important;color:#29394F!important;width:52px!important;height:52px!important;margin:0 auto 12px!important;}
html body#mh-auth-final :is(.form-wrap,.card) :is(.good,.success,.notice){background:#dcefe7!important;color:#205644!important;}
html body#mh-auth-final :is(.form-wrap,.card) .error{background:#fbe9eb!important;color:#8b2638!important;}
html body#mh-auth-final :is(.form-wrap,.card) .field{margin-bottom:12px!important;}
html body#mh-auth-final :is(.form-wrap,.card) .secondary:disabled{opacity:.7!important;}
@media(min-width:1000px){html body#mh-auth-final .page:has(.form-wrap){grid-template-columns:minmax(0,1fr) minmax(0,540px)!important;gap:32px!important;}}
@media(max-width:600px){html body#mh-auth-final > header{width:calc(100% - 24px)!important;padding:10px 14px!important;}html body#mh-auth-final :is(.form-wrap,.card){padding:20px 16px!important;}}
</style><style id="mh-auth-position-approved">
html body#mh-auth-final .page:has(.form-wrap){display:grid!important;box-sizing:border-box!important;width:100%!important;max-width:1240px!important;margin:0 auto!important;padding:24px 32px 40px!important;grid-template-columns:minmax(0,1fr) minmax(0,1.12fr)!important;gap:clamp(32px,6vw,92px)!important;align-items:start!important;min-height:calc(100vh - 96px)!important;}
html body#mh-auth-final .page .photo{position:sticky!important;top:100px!important;display:flex!important;align-items:center!important;justify-content:flex-end!important;height:calc(100vh - 130px)!important;min-height:380px!important;width:100%!important;background:transparent!important;border:0!important;box-shadow:none!important;overflow:visible!important;}
html body#mh-auth-final .page .photo::after{display:none!important;}
html body#mh-auth-final .page .photo-copy{position:relative!important;inset:auto!important;transform:none!important;width:100%!important;max-width:390px!important;margin:0!important;padding:0!important;background:transparent!important;border:0!important;box-shadow:none!important;backdrop-filter:none!important;text-align:left!important;color:white!important;}
html body#mh-auth-final .page .photo-copy h1{font:italic 700 clamp(34px,3.2vw,49px)/1.13 Fraunces,Georgia,serif!important;color:white!important;margin:0 0 18px!important;}
html body#mh-auth-final .page .photo-copy p{font:500 15px/1.5 Inter,Arial,sans-serif!important;color:white!important;}
html body#mh-auth-final .page .form-wrap{justify-self:start!important;align-self:center!important;margin:0!important;max-width:480px!important;transform:none!important;}
html body#mh-auth-final .registration-page .form-wrap{max-width:540px!important;align-self:start!important;}
html body#mh-auth-final .page .form-wrap h2{font-size:30px!important;}
html body#mh-auth-final .page .form-wrap :is(.field label,.hint,.bottom,.divider,.eyebrow){font-size:13px!important;}
html body#mh-auth-final .page .form-wrap :is(.field input,.field select,.subtitle,.btn,.role-select span){font-size:14px!important;}
@media(max-width:850px){html body#mh-auth-final .page:has(.form-wrap){grid-template-columns:minmax(0,1fr)!important;gap:24px!important;padding:20px 20px 36px!important;}html body#mh-auth-final .page .photo{position:relative!important;top:auto!important;height:auto!important;min-height:0!important;justify-content:center!important;padding:12px 0!important;}html body#mh-auth-final .page .photo-copy{text-align:center!important;max-width:540px!important;}html body#mh-auth-final .page .form-wrap{justify-self:center!important;} }
</style><style id="mh-white-registration-buttons">
html body#mh-auth-final .page .form-wrap .roles > a,
html body#mh-auth-final .page .form-wrap .roles > a:hover,
html body#mh-auth-final .page .form-wrap .roles > a:focus-visible {
 background: #FFFFFF !important;
 color: #29394F !important;
}
html body#mh-auth-final .form-wrap .login-notice {
    border: 1px solid #a6cbb9;
    border-radius: 12px;
    padding: 13px 15px;
    margin: 0 0 24px;
    font-size: 14px;
    line-height: 1.5;
}
</style>
<?php mh_password_visibility_assets(''); ?>
<style id="mh-login-layout">
html body#mh-auth-final main#mh-login-page.page {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) !important;
    place-items: center !important;
    gap: 0 !important;
    box-sizing: border-box !important;
    width: 100% !important;
    max-width: none !important;
    min-height: calc(100vh - 110px) !important;
    margin: 0 auto !important;
    padding: 24px clamp(12px, 4vw, 32px) 32px !important;
    position: relative !important;
    inset: auto !important;
    transform: none !important;
}

html body#mh-auth-final main#mh-login-page.page > section.form-wrap {
    grid-area: auto !important;
    place-self: center !important;
    box-sizing: border-box !important;
    width: 100% !important;
    max-width: 500px !important;
    margin: 0 !important;
    padding: 28px clamp(18px, 5vw, 32px) !important;
    position: relative !important;
    inset: auto !important;
    transform: none !important;
}

html body#mh-auth-final main#mh-login-page .form-wrap .subtitle {
    margin-bottom: 20px !important;
}
</style>
</head>
<body id="mh-auth-final" class="mh-auth-light">
<header class="header">
 <a class="brand" href="index.php"><img src="assets/images/myhome-mark.svg" alt="MyHome logo"><span>MyHome</span></a>
 <nav class="nav" aria-label="Main navigation"><a href="index.php">Home</a><a href="index.php#stays">Explore MyHome</a><a href="index.php#about">How it Works</a></nav>
</header>
<main id="mh-login-page" class="page">
 <section class="form-wrap" aria-labelledby="login-title">
  <p class="eyebrow">WELCOME BACK</p><h2 id="login-title"><?= $adminMode ? 'Admin login' : 'Make yourself at <em>MyHome.</em>' ?></h2><p class="subtitle"><?= $adminMode ? 'Log in with your administrator account.' : 'Log in to plan your next Kota Kinabalu getaway.' ?></p>
  <?php if ($notice !== ''): ?><div class="notice login-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="auth/login.php<?= $adminMode ? '?role=admin' : '' ?>">
   <input type="hidden" name="csrf_token" value="<?= e($_SESSION['login_csrf']) ?>">
   <div class="field"><label for="email">Email address</label><input type="email" id="email" name="email" placeholder="you@example.com" value="<?= e($email) ?>" autocomplete="email" required maxlength="190"></div>
   <div class="field"><label for="password">Password</label><div class="mh-password-field"><input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required><?php mh_password_toggle('password', 'password'); ?></div></div>
   <div style="text-align:right;margin-top:-10px;margin-bottom:18px"><a href="auth/forgot_password.php" class="forgot-link">Forgot password?</a></div>
   <button class="btn" type="submit">Log in</button>
  </form>
  <div style="text-align:center;margin-top:14px;font-weight:700;font-size:14px;"><a href="auth/login.php<?= $adminMode ? '' : '?role=admin' ?>"><?= $adminMode ? 'Back to login' : 'Admin' ?></a></div>
  <p class="bottom">New to MyHome? <a href="auth/register.php">Create an account</a></p>
  <div class="divider">REGISTER AS</div>
  <div class="roles"><a href="auth/register.php?role=customer">Guest</a><a href="auth/register.php?role=owner">Owner</a></div>
 </section>
</main>
<script defer src="js/myhome-rounded-selects.js?v=20261122c"></script></body>
</html>
