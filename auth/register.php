<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/avatar.php';
require_once __DIR__ . '/../includes/email_otp.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}
if (empty($_SESSION['register_csrf'])) {
    $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
}
function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
$role = (string)($_POST['role'] ?? $_GET['role'] ?? 'customer');
if (!in_array($role, ['customer', 'owner'], true)) $role = 'customer';
$name = '';
$email = '';
$phone = '';
require_once __DIR__ . '/../includes/phone_country.php';
$phoneCountry = 'Malaysia'; $phoneLocal = '';
$area = '';
$dob = ''; $gender = '';
$ageCutoff = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur')))->modify('-18 years')->format('Y-m-d'); 
$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phoneLocal = trim((string)($_POST['phone'] ?? ''));
    $phoneCountry = (string)($_POST['phone_country'] ?? '');
    $phone = mh_phone_normalize($phoneCountry,$phoneLocal);
    $area = trim((string)($_POST['area'] ?? ''));
    $dob = trim((string)($_POST['date_of_birth'] ?? ''));
    $gender = trim((string)($_POST['gender'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['register_csrf'], $csrf)) $errors[] = 'Your session expired. Refresh the page and try again.';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) $errors[] = 'Enter a full name between 2 and 120 characters.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors[] = 'Enter a valid email address.';
    if ($phone === null) $errors[] = 'Enter a valid phone number for your selected country.';
    $areas = require __DIR__ . '/../includes/sabah_areas.php';
    if (!in_array($area, $areas, true)) $errors[] = 'Please select your area in Sabah.';
    if (!DateTime::createFromFormat('!Y-m-d',$dob) || DateTime::createFromFormat('!Y-m-d',$dob)->format('Y-m-d') !== $dob || $dob > date('Y-m-d')) $errors[] = 'Enter a valid birthday.';
    elseif ($dob > $ageCutoff) $errors[] = 'You must be at least 18 years old to register.';
    if (!in_array($gender,['Male','Female','Other','Prefer not to say'],true)) $errors[] = 'Please select your gender.';
    if (strlen($password) < 8 || strlen($password) > 72) $errors[] = 'Password must contain 8–72 characters.';
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9\s]/',$password)) $errors[] = 'Password must be 8–72 characters and include an uppercase letter, a lowercase letter, a number and a special symbol.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        try {
            $check = $conn->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
            if (!$check) throw new RuntimeException('Unable to prepare duplicate email check.');
            $check->bind_param('s', $email);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();
            if ($existing) {
                $errors[] = 'An account with this email already exists. Please log in.';
            } else {
                $avatarError='';
                $avatar=save_avatar_upload($_FILES['avatar'] ?? null, $avatarError);
                if ($avatar === false) { $errors[]=$avatarError; }
                if (!$errors) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                // The Sabah area is stored in users.address in the existing myhome_test schema.
                // Never silently omit required registration fields.
                $insert = $conn->prepare('INSERT INTO users (role, full_name, email, phone_number, profile_image, password, date_of_birth, gender, address, email_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)');
                if (!$insert) throw new RuntimeException('Unable to prepare registration.');
                $insert->bind_param('sssssssss', $role, $name, $email, $phone, $avatar, $hash, $dob, $gender, $area);
                $insert->execute();
                $insert->close();
                $newId = (int)$conn->insert_id;
                $_SESSION['pending_email_user_id'] = $newId;
                $sent = mh_otp_issue($conn, $newId, $email);
                $_SESSION['otp_notice'] = $sent
                    ? 'We sent a verification code to your email.'
                    : 'Account created, but email delivery failed. Select Resend after the email setup is fixed.';
                header('Location: verify_email.php');
                exit;
                }
                $success = true;
                $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
            }
        } catch (mysqli_sql_exception $e) {
            if ((int)$e->getCode() === 1062) $errors[] = 'An account with this email already exists. Please log in.';
            else { error_log('MyHome registration: ' . $e->getMessage()); $errors[] = 'Registration is temporarily unavailable. Please try again.'; }
        } catch (Throwable $e) {
            error_log('MyHome registration: ' . $e->getMessage());
            $errors[] = 'Registration is temporarily unavailable. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head><base href="../">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create an account | MyHome</title>
<style>
:root{--navy:#102747;--navy2:#183B63;--gold:#6ca9f2;--muted:#b7c6db;--border:#355679}*{box-sizing:border-box}body{margin:0;background:#102747;color:#fff;font-family:Arial,Helvetica,sans-serif}a{color:inherit;text-decoration:none}a:hover{text-decoration:underline}.header{height:86px;padding:0 clamp(20px,5vw,78px);display:flex;align-items:center;justify-content:space-between;gap:24px;border-bottom:1px solid rgba(108,169,242,.2);background:#102747}.brand{display:flex;align-items:center;gap:12px;font-size:26px;font-weight:800}.brand img{width:48px;height:48px;object-fit:contain}.nav{display:flex;gap:35px;font-size:14px;color:#d0d8e4}.nav a:first-child{color:var(--gold)}.header-actions{display:flex;align-items:center;gap:18px;font-size:14px}.host{color:var(--gold);font-weight:700}.outline{padding:11px 17px;border:1px solid #5d6b7d;border-radius:30px}.page{max-width:1320px;min-height:calc(100vh - 86px);margin:auto;padding:40px clamp(20px,4vw,60px);display:grid;grid-template-columns:1.05fr 1fr;gap:clamp(30px,6vw,90px);align-items:center}.photo{height:min(760px,calc(100vh - 150px));min-height:580px;border-radius:22px;position:relative;overflow:hidden;background:#253e4c url('assets/images/main-page.jpeg') center/cover no-repeat}.photo:after{content:"";position:absolute;inset:30% 0 0;background:linear-gradient(transparent,rgba(2,14,31,.7))}.photo-copy{position:absolute;z-index:1;bottom:24px;left:24px;right:24px;background:rgba(16,39,71,.95);border:1px solid rgba(108,169,242,.22);padding:26px 30px;border-radius:16px}.photo-copy h1{font-size:clamp(30px,3vw,46px);line-height:1.14;margin:0 0 15px}.photo-copy p{margin:0;color:#d1d9e5;font-size:15px}.form-wrap{width:100%;max-width:485px;margin:auto;padding:24px 0}.eyebrow{color:var(--gold);font-size:12px;letter-spacing:2px;font-weight:800;margin:0 0 15px}.form-wrap h2{font-size:clamp(29px,3vw,39px);line-height:1.15;margin:0 0 12px}.subtitle{color:var(--muted);font-size:15px;line-height:1.6;margin:0 0 25px}.role-select{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:25px}.role-select label{cursor:pointer}.role-select input{position:absolute;opacity:0;width:1px;height:1px}.role-select span{display:block;padding:15px 12px;text-align:center;border:1px solid var(--border);border-radius:10px;background:#183B63;font-weight:700;font-size:13px}.role-select input:checked+span{border-color:var(--gold);background:#244c78;color:var(--gold)}.role-select input:focus-visible+span{outline:2px solid var(--gold);outline-offset:3px}.fields{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}.field{margin-bottom:19px}.field.full{grid-column:1/-1}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:9px}.field input,.field select{display:block;width:100%;height:51px;border:1px solid var(--border);border-radius:9px;background:#183B63;color:#fff;padding:0 14px;font:inherit;outline:none}.field select{appearance:auto}.field select option{background:#183B63;color:#fff}.field input::placeholder{color:#91a1b8}.field input:focus,.field select:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(108,169,242,.12)}.hint{font-size:12px;color:var(--muted);margin:-4px 0 16px}.btn{display:block;width:100%;padding:17px;border:0;border-radius:9px;background:var(--gold);color:#102747;font-weight:800;font-size:15px;cursor:pointer;margin-top:8px}.btn:hover{background:#94c1f5}.bottom{text-align:center;margin-top:25px;font-size:13px;color:var(--muted)}.bottom a{color:var(--gold);font-weight:700}.error{background:#4c2028;color:#ffe7e7;border:1px solid #a95b68;border-radius:9px;padding:13px 15px;font-size:13px;line-height:1.7;margin-bottom:20px}.success{background:#173d36;color:#e2fff3;border:1px solid #4b9d83;border-radius:12px;padding:25px;line-height:1.7}.success h3{margin:0 0 6px}.success p{margin:0 0 15px}.success a{display:inline-block;background:var(--gold);color:var(--navy);padding:12px 20px;border-radius:8px;font-weight:800}@media(max-width:900px){.nav{display:none}.page{gap:30px;grid-template-columns:1fr 1fr}.photo{min-height:490px;height:640px}.photo-copy{padding:20px}}@media(max-width:680px){.header{height:72px}.brand{font-size:23px}.brand img{width:40px;height:40px}.host{display:none}.page{display:flex;flex-direction:column;padding:22px 20px 45px;gap:24px}.photo{width:100%;min-height:220px;height:240px}.photo-copy{left:12px;right:12px;bottom:12px;padding:15px}.photo-copy h1{font-size:25px;margin-bottom:6px}.photo-copy p{font-size:12px}.form-wrap{max-width:100%;padding:0}.fields{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="css/brand-unified.css?v=20261114e"><link rel="stylesheet" href="css/auth-refined.css?v=20261116a"><style>.registration-page{align-items:start}.registration-page .photo{position:sticky;top:105px;min-height:560px;height:min(740px,calc(100vh - 130px))}.registration-page .form-wrap{padding-top:18px}@media(max-width:680px){.registration-page .photo{position:relative;top:auto;height:240px;min-height:240px}}</style><link rel="stylesheet" href="css/auth-glass-2026.css?v=3"><link rel="stylesheet" href="css/auth-sunset-update.css?v=5"><link rel="stylesheet" href="css/myhome-final-polish.css?v=20261122c"><link rel="stylesheet" href="css/myhome-approved-prototypes.css?v=20261122approved1"><link rel="stylesheet" href="css/myhome-small-adjustments.css?v=20261122"><link rel="stylesheet" href="css/approved-summit-auth.css?v=20261128">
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
#birthday-dialog #birthday-save {
    background: #29394f !important;
    color: #fff !important;
}
#birthday-dialog #birthday-save:hover {
    background: #40536b !important;
}
#birthday-dialog #birthday-save:focus-visible {
    outline: 2px solid #536e8b;
    outline-offset: 3px;
}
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
html body#mh-auth-final .registration-page .role-select input:checked + .role-option {
    background: #29394f !important;
    color: #fff !important;
    border-color: #29394f !important;
}
#mh-auth-final .role-details {
    width: min(440px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    padding: clamp(18px, 5vw, 28px);
    border: 1px solid #b9c9db;
    border-radius: 20px;
    background: #f7faff;
    color: #29394f;
    box-shadow: 0 16px 44px #17283e55;
}
#mh-auth-final .role-details::backdrop {
    background: rgb(10 21 38 / 58%);
}
.role-details h2 {
    margin: 0;
    font: 700 clamp(22px, 5vw, 28px)/1.2 Fraunces, Georgia, serif;
}
.role-details ul {
    margin: 16px 0 20px;
    padding-left: 1.25em;
    font-size: .95rem;
    line-height: 1.5;
}
.role-details li + li {
    margin-top: 7px;
}
#mh-auth-final .role-details .role-details-continue {
    width: 100%;
    min-height: 44px;
    padding: 10px 16px;
    border: 0;
    border-radius: 999px;
    background: #29394f;
    color: #fff;
    font: inherit;
    font-weight: 700;
    cursor: pointer;
}
#mh-auth-final .role-details .role-details-continue:hover {
    background: #40536b;
}
#mh-auth-final .role-details .role-details-continue:focus-visible {
    outline: 2px solid #536e8b;
    outline-offset: 3px;
}
@media (max-width: 420px) {
    html body#mh-auth-final .registration-page .role-select {
        grid-template-columns: 1fr;
    }
}
</style><style>html body#mh-auth-final .mh-register-password{position:relative!important;width:100%!important}html body#mh-auth-final .mh-register-password input{padding-right:44px!important;width:100%!important}html body#mh-auth-final .mh-register-password button.mh-register-eye{position:absolute!important;right:5px!important;top:50%!important;transform:translateY(-50%)!important;width:36px!important;height:36px!important;min-height:0!important;padding:7px!important;margin:0!important;display:grid!important;place-items:center!important;background:transparent!important;color:#29394F!important;border:0!important;box-shadow:none!important;cursor:pointer!important;z-index:2!important;opacity:1!important;visibility:visible!important}html body#mh-auth-final .mh-register-eye svg{width:22px!important;height:22px!important;display:block!important;stroke:#29394F!important;fill:none!important} .mh-register-eye[aria-pressed="true"] .mh-eye-slash{display:none}</style><style id="mh-register-phone-layout">
#mh-auth-final .registration-page .mh-register-phone {min-width:0;}
#mh-auth-final .registration-page .mh-phone-control {display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);column-gap:14px;row-gap:8px;align-items:center;}
#mh-auth-final .registration-page .mh-phone-control > label {margin:0!important;}
#mh-auth-final .registration-page .mh-phone-control > label[for="phone_country"] {grid-area:1/1;}
#mh-auth-final .registration-page .mh-phone-control > label[for="mh_phone_local"] {grid-area:1/2;}
#mh-auth-final .registration-page .mh-phone-control > select {grid-area:2/1;min-width:0;width:100%;}
#mh-auth-final .registration-page .mh-phone-control > div {grid-area:2/2;min-width:0;}
#mh-auth-final .registration-page .mh-phone-control > small {grid-column:1/-1;margin:0;font-size:12px;line-height:1.4;}
#mh-auth-final .registration-page .mh-phone-control #mh_phone_code {white-space:nowrap;}
@media(max-width:480px){#mh-auth-final .registration-page .mh-phone-control {grid-template-columns:minmax(0,1fr);}#mh-auth-final .registration-page .mh-phone-control > label[for="phone_country"],#mh-auth-final .registration-page .mh-phone-control > label[for="mh_phone_local"],#mh-auth-final .registration-page .mh-phone-control > select,#mh-auth-final .registration-page .mh-phone-control > div {grid-area:auto;}}
</style>
<style id="mh-centred-auth">
html body#mh-auth-final .page:has(.form-wrap){grid-template-columns:minmax(0,1fr)!important;justify-items:center!important;gap:0!important;padding:24px clamp(16px,4vw,32px) 40px!important;}
html body#mh-auth-final .page .photo{display:none!important;}
html body#mh-auth-final .page .form-wrap{justify-self:center!important;width:100%!important;box-sizing:border-box!important;margin:0 auto!important;}
html body#mh-auth-final .registration-page .form-wrap{align-self:start!important;}
</style>
<style id="mh-center-v2">
html body#mh-auth-final main.page:has(> .form-wrap){display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:flex-start!important;grid-template-columns:none!important;gap:0!important;width:100%!important;max-width:none!important;margin:0!important;padding:24px 16px 40px!important;box-sizing:border-box!important;position:relative!important;left:auto!important;right:auto!important;transform:none!important;min-height:calc(100vh - 110px)!important;}
html body#mh-auth-final main.page > section.form-wrap{position:relative!important;inset:auto!important;float:none!important;grid-area:auto!important;align-self:center!important;flex:0 0 auto!important;width:100%!important;max-width:660px!important;margin:0 auto!important;transform:none!important;box-sizing:border-box!important;padding:28px 32px!important;}
html body#mh-auth-final main.page > .photo{display:none!important;}
html body#mh-auth-final main.page > .form-wrap .subtitle{margin-bottom:20px!important;}
@media(max-width:600px){html body#mh-auth-final main.page > section.form-wrap{padding:22px 18px!important;}html body#mh-auth-final main.page:has(> .form-wrap){padding:16px 12px 28px!important;}}
</style>
</head>
<body id="mh-auth-final">
<header class="header"><a class="brand" href="index.php"><img src="assets/images/myhome-mark.svg" alt="MyHome logo"><span>MyHome</span></a><nav class="nav" aria-label="Main navigation"><a href="index.php">Home</a><a href="index.php#stays">Explore MyHome</a><a href="auth/login.php">Login</a><a href="index.php#about">How it Works</a></nav></header>
<main class="page registration-page">
<section class="form-wrap" aria-labelledby="register-title"><p class="eyebrow">JOIN MYHOME</p><h2 id="register-title">Create your <em>account</em></h2><p class="subtitle">Choose your account type, then enter your details. Identity verification and profile setup will follow after registration.</p>
<?php if ($success): ?>
<div class="success" role="status"><h3>Account created successfully!</h3><p>Your <?= $role === 'owner' ? 'Home owner' : 'guest' ?> account is ready. Log in to continue setting up your profile<?= $role === 'owner' ? ' and add accommodation when you are ready' : '' ?>.</p><a href="auth/login.php">Continue to log in →</a></div>
<?php else: ?>
<?php if ($errors): ?><div class="error" role="alert"><strong>We couldn't create your account:</strong><ul><?php foreach ($errors as $message): ?><li><?= h($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" action="auth/register.php" enctype="multipart/form-data" autocomplete="on"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['register_csrf']) ?>">
<div class="role-select" role="group" aria-label="Account type">
    <label>
        <input type="radio" name="role" value="customer" aria-controls="customer-role-details" <?= $role === 'customer' ? 'checked' : '' ?>>
        <span class="role-option">I'm a guest</span>
    </label>
    <label>
        <input type="radio" name="role" value="owner" aria-controls="owner-role-details" <?= $role === 'owner' ? 'checked' : '' ?>>
        <span class="role-option">I'm a Home owner</span>
    </label>
</div>
<div class="fields"><div class="field full"><label for="full_name">Full name</label><input id="full_name" name="full_name" type="text" value="<?= h($name) ?>" placeholder="Enter your full name" required maxlength="120" autocomplete="name"></div><div class="field full"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= h($email) ?>" placeholder="you@example.com" required maxlength="190" autocomplete="email"></div><div class="field full mh-register-phone"><?php mh_phone_field("phone",$phoneLocal,true,$phoneCountry); ?></div><div class="field"><label for="date_of_birth">Birthday</label><button type="button" class="date-trigger" id="birthday-open">Select your birth date <span>▦</span></button><input id="date_of_birth" name="date_of_birth" type="hidden" value="<?=h($dob)?>"></div><div class="field"><label for="gender">Gender</label><select id="gender" name="gender" required><option value="">Select gender</option><?php foreach(['Male','Female','Other','Prefer not to say'] as $g):?><option value="<?=h($g)?>" <?=$gender===$g?'selected':''?>><?=h($g)?></option><?php endforeach;?></select></div><div class="field full"><label for="avatar">Profile picture (optional)</label><div class="avatar-control"><span id="avatar-label">Upload your profile picture</span><label class="camera-upload" for="avatar" title="Choose profile picture" aria-label="Choose profile picture"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="25" height="25"><path d="M4 7h4l2-3h4l2 3h4v12H4z"/><circle cx="12" cy="13" r="3.5"/></svg></label><input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" hidden></div><small>JPG, PNG or WebP · Maximum 2 MB</small></div><div class="field full"><label for="area">Your location in Sabah</label><select id="area" name="area" required><option value="">Select your area</option><?php foreach ((require __DIR__ . '/../includes/sabah_areas.php') as $option): ?><option value="<?= h($option) ?>" <?= $area === $option ? 'selected' : '' ?>><?= h($option) ?></option><?php endforeach; ?></select></div><div class="field"><label for="password">Password</label><div class="mh-register-password"><input id="password" name="password" type="password" placeholder="Create a password" required minlength="8" maxlength="72" autocomplete="new-password"><button type="button" class="mh-register-eye" aria-controls="password" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="mh-eye-slash" d="M3 3l18 18"/></svg></button></div></div><div class="field"><label for="confirm_password">Confirm password</label><div class="mh-register-password"><input id="confirm_password" name="confirm_password" type="password" placeholder="Repeat your password" required minlength="8" maxlength="72" autocomplete="new-password"><button type="button" class="mh-register-eye" aria-controls="confirm_password" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="mh-eye-slash" d="M3 3l18 18"/></svg></button></div></div></div>
<div id="password-condition-error" role="alert" style="display:none;margin:10px 0;padding:11px 13px;border-radius:14px;background:#fff;color:#0A0F1C;font:500 12px Inter,Arial,sans-serif">Password must be 8–72 characters and include an uppercase letter, a lowercase letter, a number and a special symbol.</div><button class="btn" type="submit">Create account</button></form><p class="bottom">Already have an account? <a href="auth/login.php">Log in</a></p>
<?php endif; ?></section></main>
<?php if (!$success): ?>
<?php
$roleDetails = [
    'customer' => [
        'title' => 'What you can do as a guest',
        'continue' => 'Continue as a guest',
        'features' => [
            'Find, compare, and book stays in Sabah.',
            'Save favourite accommodations and message home owners.',
            'Manage your bookings and check in or out online.',
            'Leave a review and rating after your stay.',
        ],
    ],
    'owner' => [
        'title' => 'What you can do as a home owner',
        'continue' => 'Continue as a home owner',
        'features' => [
            'List accommodations and update prices and availability.',
            'Manage reservations and message guests.',
            'Create discounts and track their performance.',
            'Read and respond to guest reviews.',
        ],
    ],
];
foreach ($roleDetails as $accountType => $details):
?>
<dialog id="<?= h($accountType) ?>-role-details" class="role-details" aria-labelledby="<?= h($accountType) ?>-role-details-title">
    <h2 id="<?= h($accountType) ?>-role-details-title"><?= h($details['title']) ?></h2>
    <ul>
        <?php foreach ($details['features'] as $feature): ?>
            <li><?= h($feature) ?></li>
        <?php endforeach; ?>
    </ul>
    <form method="dialog">
        <button type="submit" class="role-details-continue" autofocus><?= h($details['continue']) ?></button>
    </form>
</dialog>
<?php endforeach; ?>
<script>
document.querySelectorAll('.role-select input[aria-controls]').forEach(function (input) {
    const dialog = document.getElementById(input.getAttribute('aria-controls'));
    if (!dialog || typeof dialog.showModal !== 'function') return;

    input.addEventListener('click', function () {
        dialog.showModal();
    });
    input.addEventListener('keydown', function (event) {
        if (event.key !== ' ' && event.key !== 'Enter') return;

        event.preventDefault();
        if (!event.repeat) input.click();
    });
});
</script>
<?php endif; ?>
<dialog id="birthday-dialog" data-age-cutoff="<?= h($ageCutoff) ?>" class="birthday-dialog"><div class="birthday-head">SET BIRTHDAY <button type="button" id="birthday-close" aria-label="Close">×</button></div><div class="birthday-wheels"><select id="birth-year" aria-label="Birth year"></select><select id="birth-month" aria-label="Birth month"></select><select id="birth-day" aria-label="Birth day"></select></div><button type="button" id="birthday-save">SUBMIT</button></dialog><script src="js/auth-register-update.js?v=1" defer></script><script src="js/birthday-wheels.js?v=2" defer></script><script src="js/myhome-location-dropdown.js?v=5" defer></script><script defer src="js/myhome-rounded-selects.js?v=20261122c"></script><script>
document.addEventListener('DOMContentLoaded',function(){
 const f=document.querySelector('form[action="auth/register.php"]');if(!f)return;
 const p=document.getElementById('password'),c=document.getElementById('confirm_password'),error=document.getElementById('password-condition-error');
 if(!p||!c||!error)return;
 f.addEventListener('submit',function(e){
  const ok=p.value.length>=8&&p.value.length<=72&&/[A-Z]/.test(p.value)&&/[a-z]/.test(p.value)&&/[0-9]/.test(p.value)&&/[^A-Za-z0-9\s]/.test(p.value);
  if(!ok){e.preventDefault();error.style.display='block';p.focus();}
  else{error.style.display='none';if(p.value!==c.value){e.preventDefault();error.textContent='Passwords do not match.';error.style.display='block';c.focus();}}
 });
});
</script><script>document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('.mh-register-eye').forEach(function(button){const input=document.getElementById(button.getAttribute('aria-controls'));if(!input)return;input.type='password';button.addEventListener('click',function(){const show=input.type==='password';input.type=show?'text':'password';button.setAttribute('aria-pressed',String(show));button.setAttribute('aria-label',show?'Hide password':'Show password');});});});</script></body></html>
