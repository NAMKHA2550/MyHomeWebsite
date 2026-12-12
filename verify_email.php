<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/email_otp.php';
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
                header('Location: index.php'); exit;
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
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verify Your Email | MyHome</title>
<style>
:root{--navy:#0b1f39;--panel:#163454;--gold:#e7c58b;--muted:#c0cfe0;--stroke:#385875}
*{box-sizing:border-box}body{margin:0;min-height:100vh;color:#fff;background:radial-gradient(ellipse at 80% 90%,#2c4c6b 0%,transparent 52%),linear-gradient(145deg,#0b1e38,#142f50 70%,#0b1e38);font-family:Arial,Helvetica,sans-serif}
.topbar{width:min(1200px,calc(100% - 44px));margin:auto;padding:28px 0;display:flex;justify-content:space-between;align-items:center;gap:12px}.brand{color:#fff;text-decoration:none;font:700 28px Georgia,serif;letter-spacing:.3px}.brand-mark{color:var(--gold);margin-right:8px}.tagline{color:#c7d5e5;font-size:13px}
.page{min-height:calc(100vh - 95px);display:flex;justify-content:center;align-items:center;padding:20px 20px 70px}
.card{position:relative;overflow:hidden;width:min(100%,510px);padding:39px 43px 34px;border-radius:23px;border:1px solid #466684;background:linear-gradient(145deg,rgba(24,60,96,.97),rgba(12,35,62,.98));box-shadow:0 28px 80px #04132699;text-align:center}
.card:after{content:"";position:absolute;pointer-events:none;bottom:-95px;right:-65px;width:270px;height:170px;border-radius:50%;background:#2c52732b}.symbol{width:78px;height:78px;border-radius:22px;background:#e7c58b1d;border:1px solid #e7c58b66;display:grid;place-items:center;margin:0 auto 18px;color:var(--gold)}.symbol svg{width:38px;height:38px}
h1{font:700 clamp(29px,5vw,39px) Georgia,serif;margin:0 0 13px}p{line-height:1.6;color:var(--muted);margin:0}.email{color:#fff;font-weight:700;overflow-wrap:anywhere}.expiry{font-size:13px;margin-top:5px;color:#aebed2}
.alert{margin:20px 0 0;padding:12px 14px;border-radius:10px;text-align:left;font-size:14px;line-height:1.5}.notice{background:#1d594e;border:1px solid #327c68}.error{background:#652e3a;border:1px solid #ad5668}
.verify-form{margin-top:28px}.field-label{display:block;text-align:left;font-size:13px;font-weight:700;margin-bottom:11px;color:#dce6f3}.otp-boxes{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px}.digit{min-width:0;width:100%;height:65px;text-align:center;font-size:27px;font-weight:700;color:#fff;background:#102944;border:1px solid #557392;border-radius:11px;outline:none;transition:border-color .2s,box-shadow .2s}.digit:focus{border:2px solid var(--gold);box-shadow:0 0 0 3px #e7c58b20}.primary,.secondary{display:flex;align-items:center;justify-content:center;width:100%;min-height:51px;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer;transition:filter .2s}.primary{margin-top:23px;border:0;background:var(--gold);color:#102747}.primary:hover,.secondary:not(:disabled):hover{filter:brightness(1.08)}.secondary{margin-top:15px;background:#ffffff09;border:1px solid #64829d;color:#fff}.secondary:disabled{cursor:not-allowed;opacity:.68}.secondary:disabled .count{color:var(--gold)}.divider{display:flex;align-items:center;gap:13px;margin-top:19px;color:#a7b8c9;font-size:13px}.divider:before,.divider:after{content:"";height:1px;background:#496782;flex:1}.back{display:inline-block;margin-top:23px;color:var(--gold);font-size:14px;text-decoration:none}.back:hover{text-decoration:underline}.hint{margin-top:13px;font-size:12px;color:#b7c9d9}.resend-status{margin-top:18px;display:flex;align-items:center;justify-content:center;gap:10px;color:#c9d8e8;font-size:13px}.timer-value{font-weight:700;font-size:20px;color:var(--gold);font-variant-numeric:tabular-nums}
@media(max-width:560px){.topbar{padding:19px 0}.tagline{display:none}.page{align-items:flex-start;padding-top:22px}.card{padding:32px 20px}.otp-boxes{gap:6px}.digit{height:54px;font-size:23px}.brand{font-size:25px}}
</style>
</head>
<body>
<header class="topbar"><a class="brand" href="index.php"><span class="brand-mark">⌂</span>MyHome</a><span class="tagline">Stay in Sabah, Feel at Home.</span></header>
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
<a class="back" href="login.php">← Back to Login</a>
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
