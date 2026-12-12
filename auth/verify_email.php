<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/email_otp.php';
if (empty($_SESSION['otp_csrf'])) $_SESSION['otp_csrf'] = bin2hex(random_bytes(32));
$uid = (int)($_SESSION['pending_email_user_id'] ?? 0);
if (!$uid) { header('Location: login.php'); exit; }
$s = $conn->prepare('SELECT email,email_verified FROM users WHERE user_id=? LIMIT 1');
$s->bind_param('i', $uid); $s->execute(); $account = $s->get_result()->fetch_assoc(); $s->close();
if (!$account || (int)$account['email_verified'] === 1) {
    unset($_SESSION['pending_email_user_id']); header('Location: login.php'); exit;
}
$notice = (string)($_SESSION['otp_notice'] ?? ''); unset($_SESSION['otp_notice']); $error = '';
if ($notice && (stripos($notice, 'failed') !== false || stripos($notice, 'could not') !== false)) { $error = $notice; $notice = ''; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['otp_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Invalid request. Refresh and try again.';
    } elseif (($_POST['action'] ?? '') === 'verify') {
        try {
            if (mh_otp_verify($conn, $uid, trim((string)($_POST['otp'] ?? '')))) {
                // Verification succeeded: sign in this newly verified account and return home.
                $verifiedQuery=$conn->prepare('SELECT user_id,role,full_name FROM users WHERE user_id=? AND email_verified=1 LIMIT 1');
                $verifiedQuery->bind_param('i',$uid);
                $verifiedQuery->execute();
                $verifiedUser=$verifiedQuery->get_result()->fetch_assoc();
                $verifiedQuery->close();
                if (!$verifiedUser) throw new RuntimeException('Verified account not found.');
                session_regenerate_id(true);
                $_SESSION['user_id']=(int)$verifiedUser['user_id'];
                $_SESSION['role']=$verifiedUser['role'];
                $_SESSION['full_name']=$verifiedUser['full_name'];
                unset($_SESSION['pending_email_user_id'],$_SESSION['otp_csrf']);
                header('Location: ../index.php'); exit;
            }
            $error = 'Incorrect, expired, or locked code. Request a new code if needed.';
        } catch (Throwable $e) { error_log('OTP verify: ' . $e->getMessage()); $error = 'Unable to verify right now.'; }
    } elseif (($_POST['action'] ?? '') === 'resend') {
        try {
            $sent = mh_otp_issue($conn, $uid, $account['email']);
            $notice = $sent ? 'A new verification code was sent to your email.' : '';
            if (!$sent) $error = 'Unable to resend. Please check the cooldown, resend limit, or email delivery.';
        } catch (Throwable $e) { error_log('OTP resend: ' . $e->getMessage()); $error = 'Unable to resend right now.'; }
    }
}
// Calculate cooldown on the database server, not from the browser's clock.
$remaining = 0;
$resendLimitReached = false;
try {
    [$remaining, $sendCount] = mh_otp_resend_state($conn, $uid);
    $resendLimitReached = $sendCount >= 10;
} catch (Throwable $e) { error_log('OTP countdown: ' . $e->getMessage()); }
function eh($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head><base href="../">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verify Your Email | MyHome</title>
<style>
*{box-sizing:border-box}html{min-height:100%}body{margin:0;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;background:#29394F url('assets/approved-kinabalu-summit.png') center/cover fixed no-repeat;color:#29394F;font:14px Inter,Arial,sans-serif}
.topbar{margin:12px 30px 0;padding:12px 28px;min-height:58px;border-radius:24px;background:#29394F;display:flex;align-items:center;justify-content:space-between;gap:12px;color:white}.brand{display:flex;align-items:center;gap:10px;color:white;text-decoration:none;font:700 27px Georgia,serif}.brand img{width:26px;height:26px}.tagline{font-size:12px}.page{flex:1;display:grid;place-items:center;padding:20px 16px}.card{width:min(100%,440px);margin:0;padding:22px 28px;border:1px solid white;border-radius:26px;background:linear-gradient(145deg,#f7faff,#e1eaf5);box-shadow:0 16px 44px #17283e55;text-align:center}.symbol{display:grid;place-items:center;width:46px;height:46px;margin:0 auto 10px;border-radius:15px;background:#dce7f4;border:1px solid #c9d7e6}.symbol svg{width:26px;height:26px}h1{font:700 29px/1.15 Georgia,serif;margin:0 0 10px}p{margin:0;line-height:1.5}.email{font-weight:700;overflow-wrap:anywhere}.expiry{font-size:12px;margin-top:4px;color:#52647a}.alert{margin:12px 0 0;padding:9px 12px;border-radius:10px;font-size:12px;text-align:left;line-height:1.4}.notice{background:#dcefe7;color:#205644;border:1px solid #badbc9}.error{background:#fbe9eb;color:#8b2638;border:1px solid #e6bdc5}.verify-form{margin-top:15px}.field-label{display:block;text-align:left;font-size:12px;font-weight:700;margin-bottom:8px}.otp-boxes{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px}.digit{width:100%;min-width:0;height:46px;border:1px solid #b9c9db;border-radius:12px;background:#f8faff;color:#29394F;text-align:center;font:700 23px Arial;padding:0;outline:none}.digit:focus{outline:2px solid #71859d;outline-offset:2px}.primary,.secondary{width:100%;min-height:42px;border-radius:999px;font:700 14px Inter,Arial,sans-serif;cursor:pointer}.primary{margin-top:14px;background:#29394F;color:white;border:1px solid #29394F}.primary:hover{background:#40536b}.divider{display:flex;align-items:center;gap:12px;margin-top:12px;font-size:12px}.divider:before,.divider:after{content:'';height:1px;background:#c5d1df;flex:1}.resend-status{display:flex;justify-content:center;align-items:center;gap:8px;margin-top:10px;font-size:12px}.timer-value{font-weight:700;font-size:15px;background:#dce7f4;padding:3px 9px;border-radius:8px;font-variant-numeric:tabular-nums}.secondary{margin-top:8px;background:white;color:#29394F;border:1px solid #29394F}.secondary:disabled{background:#dce2e9;color:#52647a;border-color:#c5ced9;cursor:not-allowed}.hint{font-size:12px;margin-top:9px;color:#52647a}.back{display:inline-block;margin-top:10px;color:#29394F;text-decoration:none;font-size:13px}.back:hover{text-decoration:underline}button:focus-visible,a:focus-visible{outline:2px solid #71859d;outline-offset:3px}@media(max-width:560px){.topbar{margin:10px 12px 0;padding:12px 16px}.tagline{display:none}.card{padding:20px 16px}.otp-boxes{gap:6px}h1{font-size:26px}}
</style></head>
<body id="mh-auth-final" class="mh-verify-page">
<header class="topbar"><a class="brand" href="index.php"><img src="assets/images/myhome-mark.svg" alt=""><span>MyHome</span></a><span class="tagline">Stay in Sabah, Feel at Home.</span></header>
<main class="page"><section class="card" aria-labelledby="heading">
<div class="symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="15" rx="2"/><path d="m3 7 9 7 9-7"/><path d="m16 3 2 2 4-4"/></svg></div>
<h1 id="heading">Verify Your Email</h1>
<p>Enter the 6-digit verification code sent to<br><span class="email"><?=eh($account['email'])?></span></p>
<p class="expiry">Your code expires in 5 minutes.</p>
<?php if ($notice): ?><div class="alert notice" role="status"><?=eh($notice)?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error" role="alert"><?=eh($error)?></div><?php endif; ?>
<form class="verify-form" method="post" id="verifyForm">
<input type="hidden" name="csrf" value="<?=eh($_SESSION['otp_csrf'])?>"><input type="hidden" name="action" value="verify"><input type="hidden" name="otp" id="otp">
<label class="field-label" for="digit0">Verification code</label>
<div class="otp-boxes" id="otpBoxes">
<?php for($i=0;$i<6;$i++): ?><input class="digit" id="digit<?=$i?>" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="<?=$i===0?'one-time-code':'off'?>" aria-label="Digit <?=$i+1?> of 6" <?=$i===0?'autofocus':''?>><?php endfor; ?>
</div>
<button class="primary" type="submit">Verify Email</button>
</form>
<div class="divider">or</div>
<div class="resend-status" role="status" aria-live="off"><span id="timerLabel">Resend available in</span> <span class="timer-value" id="timerValue"><?=sprintf("%02d:%02d", intdiv($remaining, 60), $remaining % 60)?></span></div>
<form method="post" id="resendForm"><input type="hidden" name="csrf" value="<?=eh($_SESSION['otp_csrf'])?>"><input type="hidden" name="action" value="resend"><button class="secondary" type="submit" id="resendButton" disabled>Resend OTP</button></form>
<?php if ($resendLimitReached): ?><p class="hint" role="status">The resend limit has been reached. You can try again 24 hours after the last send.</p><?php else: ?><p class="hint">Didn't receive it? Check your spam folder.</p><?php endif; ?>
<a class="back" href="auth/login.php">← Back to Login</a>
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
  const timerLabel = document.getElementById('timerLabel');
  const timerValue = document.getElementById('timerValue');
  // Server calculates initial remaining time; this only updates the display.
  const render = () => {
    timerLabel.textContent = limitReached ? 'Resend limit reached' : remaining > 0 ? 'Resend available in' : 'Ready to resend';
    timerValue.textContent = String(Math.floor(remaining / 60)).padStart(2,'0') + ':' + String(remaining % 60).padStart(2,'0');
    resend.disabled=remaining>0 || limitReached;
    resend.textContent = 'Resend OTP';
  };
  render();
  const timer=setInterval(()=>{remaining=Math.max(0,remaining-1);render();if(remaining===0)clearInterval(timer);},1000);
  document.getElementById('resendForm').addEventListener('submit', e=>{if(remaining>0 || limitReached){e.preventDefault();return;} resend.disabled=true;});
})();
</script>
</body></html>
