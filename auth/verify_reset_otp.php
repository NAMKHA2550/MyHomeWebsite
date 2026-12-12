<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/password_reset.php';
require_once __DIR__ . '/../includes/reset_page.php';
$uid = (int)($_SESSION['reset_pending_user_id'] ?? 0);
$requestedEmail = (string)($_SESSION['reset_requested_email'] ?? '');
if ($uid < 1 && !filter_var($requestedEmail, FILTER_VALIDATE_EMAIL)) { header('Location: forgot_password.php'); exit; }
$account = null;
if ($uid > 0) {
    $s = $conn->prepare('SELECT email FROM users WHERE user_id=? AND email_verified=1 LIMIT 1');
    $s->bind_param('i', $uid); $s->execute(); $account = $s->get_result()->fetch_assoc(); $s->close();
}
if (!$account) {
    unset($_SESSION['reset_pending_user_id']);
    $uid = 0;
    $account = ['email' => $requestedEmail];
}
$error = ''; $notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!reset_valid_csrf()) {
        $error = 'Invalid request. Refresh and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'verify') {
                if ($uid > 0 && mh_reset_verify($conn, $uid, trim((string)($_POST['otp'] ?? '')))) {
                    session_regenerate_id(true);
                    $_SESSION['reset_authorized_user_id'] = $uid;
                    unset($_SESSION['reset_pending_user_id'], $_SESSION['reset_requested_email']);
                    header('Location: reset_password.php'); exit;
                }
                $error = 'Incorrect, expired, or locked code. Request a new code if needed.';
            } elseif ($action === 'resend') {
                if ($uid === 0) {
                    if (time() >= (int)($_SESSION['reset_request_after'] ?? 0)) {
                        $_SESSION['reset_request_after'] = time()+60;
                        $notice = 'If this email is eligible, a new code will be sent.';
                    } else { $error = 'Please wait before requesting another code.'; }
                } elseif (mh_reset_issue($conn, $uid, $account['email'])) {
                    $notice = 'A new password reset code was sent to your email.';
                } else {
                    $error = 'Unable to resend. Please check the cooldown, resend limit, or email delivery.';
                }
            }
        } catch (Throwable $e) {
            error_log('MyHome reset OTP: ' . $e->getMessage());
            $error = 'Unable to process your request right now.';
        }
    }
}
$remaining = max(0, min(60, (int)($_SESSION['reset_request_after'] ?? 0) - time()));
$resendLimitReached = false;
$resendStatusError = false;
$quotaRemaining = 0;
try {
    if ($uid > 0) {
    $timer = $conn->prepare('SELECT GREATEST(0, 60 - TIMESTAMPDIFF(SECOND, last_sent_at, NOW())) AS seconds_left, send_count, last_sent_at FROM password_resets WHERE user_id=? LIMIT 1');
    $timer->bind_param('i', $uid); $timer->execute();
    $timerRow = $timer->get_result()->fetch_assoc(); $timer->close();
    $remaining = max(0, min(60, (int)($timerRow['seconds_left'] ?? 0)));
    $lastSent = $timerRow['last_sent_at'] ?? null;
    $recent = $lastSent && strtotime($lastSent) > time() - 86400;
    $resendLimitReached = $recent && (int)($timerRow['send_count'] ?? 0) >= 10;
    $quotaRemaining = $resendLimitReached ? max(0, 86400 - (time() - strtotime($lastSent))) : 0;
    }
} catch (Throwable $e) {
    error_log('MyHome reset OTP countdown: ' . $e->getMessage());
    $error = 'Unable to check resend availability right now.';
    $resendStatusError = true;
}
?>
<!doctype html>
<html lang="en">
<head><base href="../">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verify Reset Code | MyHome</title>
<style>
:root{--navy:#0b1f39;--panel:#163454;--gold:#e7c58b;--muted:#c0cfe0;--stroke:#385875}
*{box-sizing:border-box}body{margin:0;min-height:100vh;color:#fff;background:radial-gradient(ellipse at 80% 90%,#2c4c6b 0%,transparent 52%),linear-gradient(145deg,#0b1e38,#142f50 70%,#0b1e38);font-family:Arial,Helvetica,sans-serif}
.topbar{width:min(1200px,calc(100% - 44px));margin:auto;padding:28px 0;display:flex;justify-content:space-between;align-items:center;gap:12px}.brand{color:#fff;text-decoration:none;font:700 28px Georgia,serif;letter-spacing:.3px}.brand-mark{color:var(--gold);margin-right:8px}.tagline{color:#c7d5e5;font-size:13px}
.page{min-height:calc(100vh - 95px);display:flex;justify-content:center;align-items:center;padding:20px 20px 70px}
.card{position:relative;overflow:hidden;width:min(100%,510px);padding:39px 43px 34px;border-radius:23px;border:1px solid #466684;background:linear-gradient(145deg,rgba(24,60,96,.97),rgba(12,35,62,.98));box-shadow:0 28px 80px #04132699;text-align:center}
.symbol{width:78px;height:78px;border-radius:22px;background:#e7c58b1d;border:1px solid #e7c58b66;display:grid;place-items:center;margin:0 auto 18px;color:var(--gold)}.symbol svg{width:38px;height:38px}
h1{font:700 clamp(29px,5vw,39px) Georgia,serif;margin:0 0 13px}p{line-height:1.6;color:var(--muted);margin:0}.email{color:#fff;font-weight:700;overflow-wrap:anywhere}.expiry{font-size:13px;margin-top:5px;color:#aebed2}
.alert{margin:20px 0 0;padding:12px 14px;border-radius:10px;text-align:left;font-size:14px;line-height:1.5}.notice{background:#1d594e;border:1px solid #327c68}.error{background:#652e3a;border:1px solid #ad5668}
.verify-form{margin-top:28px}.field-label{display:block;text-align:left;font-size:13px;font-weight:700;margin-bottom:11px;color:#dce6f3}.otp-boxes{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px}.digit{min-width:0;width:100%;height:65px;text-align:center;font-size:27px;font-weight:700;color:#fff;background:#102944;border:1px solid #557392;border-radius:11px;outline:none;transition:border-color .2s,box-shadow .2s}.digit:focus{border:2px solid var(--gold);box-shadow:0 0 0 3px #e7c58b20}.primary,.secondary{display:flex;align-items:center;justify-content:center;width:100%;min-height:51px;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer;transition:filter .2s}.primary{margin-top:23px;border:0;background:var(--gold);color:#102747}.primary:hover,.secondary:not(:disabled):hover{filter:brightness(1.08)}.secondary{margin-top:15px;background:#ffffff09;border:1px solid #64829d;color:#fff}.secondary:disabled{cursor:not-allowed;opacity:.68}.secondary:disabled .count{color:var(--gold)}.divider{display:flex;align-items:center;gap:13px;margin-top:19px;color:#a7b8c9;font-size:13px}.divider:before,.divider:after{content:"";height:1px;background:#496782;flex:1}.back{display:inline-block;margin-top:23px;color:var(--gold);font-size:14px;text-decoration:none}.back:hover{text-decoration:underline}.hint{margin-top:13px;font-size:12px;color:#b7c9d9}.resend-status{margin-top:18px;display:flex;align-items:center;justify-content:center;gap:10px;color:#c9d8e8;font-size:13px}.timer-value{font-weight:700;font-size:20px;color:var(--gold);font-variant-numeric:tabular-nums}
@media(max-width:560px){.topbar{padding:19px 0}.tagline{display:none}.page{align-items:flex-start;padding-top:22px}.card{padding:32px 20px}.otp-boxes{gap:6px}.digit{height:54px;font-size:23px}.brand{font-size:25px}}
</style>
<link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
<style>
html body:has(.otp-boxes) .page .card{background:linear-gradient(145deg,rgba(255,255,255,.22),rgba(255,255,255,.08)),rgba(15,35,55,.66)!important;color:#fff!important;backdrop-filter:blur(18px);border:1px solid #ffffff80!important;--gold:#fff;--muted:#fff}
html body:has(.otp-boxes) .card :is(h1,p,.email,.expiry,.field-label,.divider,.resend-status,.timer-value,.back,.symbol){color:#fff!important}
html body:has(.otp-boxes) .card .digit{background:#ffffff24!important;border-color:#ffffff80!important;color:#fff!important;border-radius:15px}
html body:has(.otp-boxes) .card .primary{background:#fff!important;color:#10243b!important;border-radius:999px}
html body:has(.otp-boxes) .card .secondary{color:#fff!important;border-color:#ffffff80!important;border-radius:999px}
html body:has(.otp-boxes) .card .symbol{background:#ffffff18!important;border-color:#ffffff80!important}
.brand{display:inline-flex;align-items:center;gap:8px}.brand img{width:30px;height:30px}
</style><style id="mh-action-polish">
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
</style></head>
<body id="mh-auth-final" class="mh-auth-light">
<header class="topbar"><a class="brand" href="index.php"><img src="assets/images/myhome-mark.svg" alt="">MyHome</a><span class="tagline">Stay in Sabah, Feel at Home.</span></header>
<main class="page"><section class="card" aria-labelledby="heading">
<div class="symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="15" rx="2"/><path d="m3 7 9 7 9-7"/><path d="m16 3 2 2 4-4"/></svg></div>
<h1 id="heading">Verify Reset Code</h1>
<p>If your account is eligible, enter the 6-digit code sent to<br><span class="email"><?=reset_e($account['email'])?></span></p>
<p class="expiry">Your code expires in 5 minutes.</p>
<?php if ($notice): ?><div class="alert notice" role="status"><?=reset_e($notice)?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error" role="alert"><?=reset_e($error)?></div><?php endif; ?>
<form class="verify-form" method="post" id="verifyForm">
<input type="hidden" name="csrf_token" value="<?=reset_e(reset_csrf())?>"><input type="hidden" name="action" value="verify"><input type="hidden" name="otp" id="otp">
<label class="field-label" for="digit0">Verification code</label>
<div class="otp-boxes" id="otpBoxes">
<?php for($i=0;$i<6;$i++): ?><input class="digit" id="digit<?=$i?>" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="<?=$i===0?'one-time-code':'off'?>" aria-label="Digit <?=$i+1?> of 6" <?=$i===0?'autofocus':''?>><?php endfor; ?>
</div>
<button class="primary" type="submit">Verify Code</button>
</form>
<div class="divider">or</div>
<div class="resend-status" role="status" aria-live="off"><span id="timerLabel">Resend available in</span> <span class="timer-value" id="timerValue"><?=sprintf("%02d:%02d", intdiv($remaining, 60), $remaining % 60)?></span></div>
<form method="post" id="resendForm"><input type="hidden" name="csrf_token" value="<?=reset_e(reset_csrf())?>"><input type="hidden" name="action" value="resend"><button class="secondary" type="submit" id="resendButton" disabled>Resend OTP</button></form>
<?php if ($resendLimitReached): ?><p class="hint" role="status">Daily resend limit reached. You can request another code after the 24-hour limit resets.</p><?php else: ?><p class="hint">Didn't receive it? Check your spam folder.</p><?php endif; ?>
<a class="back" href="auth/forgot_password.php">← Back to Forgot Password</a>
</section></main>
<script>
(() => {
  const digits = [...document.querySelectorAll('.digit')];
  const hidden = document.getElementById('otp');
  const sync = () => { hidden.value = digits.map(el => el.value).join(''); };
  const fill = (text, start = 0) => {
    const nums = text.replace(/\D/g, '').slice(0, 6 - start);
    for(let i=0;i<nums.length;i++) digits[start+i].value=nums[i];
    sync(); digits[Math.min(start+nums.length,5)].focus();
  };
  digits.forEach((el,i) => {
    el.addEventListener('input', () => {
      const value=el.value.replace(/\D/g,'');
      if(value.length>1){el.value='';fill(value,i);return;}
      el.value=value;sync();if(value&&i<5)digits[i+1].focus();
    });
    el.addEventListener('keydown', e => {
      if(e.key==='Backspace'&&!el.value&&i>0){digits[i-1].value='';digits[i-1].focus();sync();}
      if(e.key==='ArrowLeft'&&i>0)digits[i-1].focus();
      if(e.key==='ArrowRight'&&i<5)digits[i+1].focus();
    });
    el.addEventListener('paste', e => {e.preventDefault();fill((e.clipboardData||window.clipboardData).getData('text'),i);});
  });
  document.getElementById('verifyForm').addEventListener('submit',e=>{
    sync();if(!/^\d{6}$/.test(hidden.value)){e.preventDefault();digits.find(x=>!x.value)?.focus();alert('Please enter all 6 digits.');}
  });
  const resend = document.getElementById('resendButton');
  let remaining = <?=json_encode($remaining)?>;
  const limitReached = <?=json_encode($resendLimitReached)?>;
  const statusError = <?=json_encode($resendStatusError)?>;
  let quotaRemaining = <?=json_encode($quotaRemaining)?>;
  const timerLabel = document.getElementById('timerLabel');
  const timerValue = document.getElementById('timerValue');
  // Server calculates initial remaining time; this only updates the display.
  const render = () => {
    timerLabel.textContent = statusError ? 'Resend status unavailable' : limitReached && quotaRemaining > 0 ? 'Daily limit resets in' : remaining > 0 ? 'Resend available in' : 'Ready to resend';
    const seconds = limitReached && quotaRemaining > 0 ? quotaRemaining : remaining;
    timerValue.textContent = limitReached && quotaRemaining > 0 ? String(Math.floor(seconds / 3600)).padStart(2,'0') + ':' + String(Math.floor(seconds % 3600 / 60)).padStart(2,'0') + ':' + String(seconds % 60).padStart(2,'0') : String(Math.floor(seconds / 60)).padStart(2,'0') + ':' + String(seconds % 60).padStart(2,'0');
    resend.disabled=remaining>0 || (limitReached && quotaRemaining>0) || statusError;
    resend.textContent = 'Resend OTP';
  };
  render();
  const timer=setInterval(()=>{remaining=Math.max(0,remaining-1);quotaRemaining=Math.max(0,quotaRemaining-1);render();if(remaining===0 && quotaRemaining===0)clearInterval(timer);},1000);
  document.getElementById('resendForm').addEventListener('submit', e=>{if(remaining>0 || (limitReached && quotaRemaining>0) || statusError){e.preventDefault();return;} resend.disabled=true;});
})();
</script>
</body></html>
