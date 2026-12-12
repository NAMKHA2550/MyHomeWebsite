<?php
function reset_e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function reset_csrf(): string { if (empty($_SESSION['reset_csrf'])) $_SESSION['reset_csrf']=bin2hex(random_bytes(32)); return $_SESSION['reset_csrf']; }
function reset_valid_csrf(): bool { return hash_equals(reset_csrf(), (string)($_POST['csrf_token'] ?? '')); }
function reset_page(string $heading, string $description, string $content, string $error='', string $notice=''): void {
    $heading=reset_e($heading); $description=reset_e($description);
    $error=$error!==''?'<div class="alert error" role="alert">'.reset_e($error).'</div>':'';
    $notice=$notice!==''?'<div class="alert good" role="status">'.reset_e($notice).'</div>':'';
    echo <<<HTML
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{$heading} | MyHome</title>
<style>
:root{--gold:#e6c58c;--muted:#bed0e4}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(circle at 50% 55%,#193a5d,#081a35 72%);font-family:Arial,sans-serif;color:#fff}header{padding:24px clamp(20px,6vw,85px);display:flex;justify-content:space-between;align-items:center}header a{font-family:Georgia,serif;color:#fff;text-decoration:none;font-weight:bold;font-size:27px}header span{color:var(--muted);font-size:13px}.wrap{display:flex;justify-content:center;padding:24px 18px 70px}.card{width:100%;max-width:510px;border:1px solid #345878;border-radius:22px;padding:38px;background:linear-gradient(145deg,#1b4064,#112944);box-shadow:0 20px 65px #03101f88}.symbol{margin:auto auto 18px;width:70px;height:70px;display:grid;place-items:center;border-radius:22px;border:1px solid #8a785d;background:#ffffff12;color:var(--gold);font-size:30px}h1{text-align:center;font:700 clamp(30px,5vw,40px) Georgia,serif;margin:10px 0 15px}.description{text-align:center;color:var(--muted);line-height:1.6;font-size:15px;margin:0 0 27px}.field{margin:19px 0}.field label{display:block;font-size:13px;font-weight:bold;margin-bottom:10px}.field input{width:100%;height:55px;border-radius:10px;border:1px solid #466481;background:#102944;color:white;padding:0 15px;font:inherit}.field input:focus{outline:2px solid var(--gold);outline-offset:1px}.btn{width:100%;border:0;border-radius:10px;padding:17px;background:var(--gold);color:#0b223c;font-weight:800;cursor:pointer;font-size:15px;margin:12px 0}.btn:disabled{opacity:.48;cursor:not-allowed}.secondary{background:transparent;border:1px solid #5d7894;color:#fff}.back{text-align:center;margin-top:20px}.back a{color:var(--gold);text-decoration:none;font-size:14px}.alert{border-radius:9px;padding:14px;margin:15px 0;font-size:14px;line-height:1.5}.error{background:#652b39;border:1px solid #a85e6a}.good{background:#195347;border:1px solid #3d967c}.hint{text-align:center;color:var(--muted);font-size:13px;line-height:1.5}.timer{text-align:center;color:var(--muted);font-size:14px;margin:12px 0}.timer strong{color:var(--gold);font-size:19px}.digits{display:flex;gap:8px;margin:13px 0 24px}.digits input{width:16.66%;min-width:0;height:60px;text-align:center;font-size:24px;border-radius:10px;border:1px solid #53718f;background:#102944;color:white}.digits input:focus{outline:2px solid var(--gold)}@media(max-width:540px){header span{display:none}.card{padding:24px 19px}.digits{gap:5px}.digits input{height:53px}}
</style><link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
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
</style></head><body id="mh-auth-final" class="mh-auth-light"><header><a href="index.php"><img src="assets/images/myhome-mark.svg" alt="" style="width:30px;height:30px;vertical-align:middle;margin-right:8px">MyHome</a><span>Stay in Sabah, Feel at Home.</span></header><main class="wrap"><section class="card"><div class="symbol">✉</div><h1>{$heading}</h1><p class="description">{$description}</p>{$error}{$notice}{$content}</section></main></body></html>
HTML;
}
