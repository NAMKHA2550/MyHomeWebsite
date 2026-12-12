<?php
/** MyHome — Security Deposit Refund Details (display only; no transfers). */
require_once __DIR__ . '/_portal.php';
date_default_timezone_set('Asia/Kuala_Lumpur');

function refund_e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function refund_money($value): string {
    return 'RM ' . number_format((float)$value, 2);
}
function refund_date($value): string {
    if (!$value || !strtotime((string)$value)) return 'Not available';
    return date('d M Y', strtotime((string)$value));
}

$paymentId = filter_input(INPUT_GET, 'payment_id', FILTER_VALIDATE_INT);
if (!$paymentId || $paymentId < 1) {
    http_response_code(400);
    $error = 'Please select a payment from your payment history.';
} else {
    // Query is restricted to the signed-in customer; another customer's payment cannot be viewed.
    $stmt = $conn->prepare("SELECT p.payment_id, p.booking_id, p.payment_method,
        p.payment_status, p.security_deposit, p.deposit_refund_amount,
        p.late_checkout_penalty, p.deposit_status,
        b.check_out, b.booking_status, a.accommodation_name, a.accommodation_type
        FROM payments p
        JOIN bookings b ON b.booking_id = p.booking_id
        JOIN accommodations a ON a.accommodation_id = b.accommodation_id
        WHERE p.payment_id = ? AND b.customer_id = ? LIMIT 1");
    $stmt->bind_param('ii', $paymentId, $uid);
    $stmt->execute();
    $refund = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$refund) {
        http_response_code(404);
        $error = 'Refund details not found for this account.';
    } elseif ((float)$refund['security_deposit'] <= 0) {
        $error = 'This booking has no refundable security deposit.';
    }
}

if (empty($error)) {
    $deposit = (float)$refund['security_deposit'];
    $deduction = max(0.0, (float)$refund['late_checkout_penalty']);
    $checkout = $refund['check_out'];
    $expected = $checkout ? date('d M Y', strtotime($checkout . ' +14 days')) : 'Not available';
    $rawStatus = trim((string)($refund['deposit_status'] ?? 'Pending'));
    $completed = strcasecmp((string)$refund['booking_status'], 'Completed') === 0;
    $refunded = in_array(strtolower($rawStatus), ['refunded', 'refund completed', 'fully refunded', 'partially refunded'], true);
    $fullyDeducted = in_array(strtolower($rawStatus), ['fully deducted', 'withheld'], true);
    $refundAmount = $completed ? max(0.0, (float)$refund['deposit_refund_amount']) : max(0.0, $deposit - $deduction);
    if ($refunded) {
        $statusLabel = $deduction > 0 ? 'Partially Refunded' : 'Refunded';
    } elseif ($fullyDeducted) {
        $statusLabel = 'Fully Deducted';
    } elseif ($completed) {
        $statusLabel = 'Refund Due (Demo)';
    } else {
        $statusLabel = 'Awaiting Checkout';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Refund Details | MyHome</title>
<style>
:root{--navy:#102341;--gold:#f1c474;--cream:#faf7f3;--muted:#65758d;--line:#e9e4dd}
*{box-sizing:border-box}body{margin:0;background:var(--cream);color:var(--navy);font:14px Arial,sans-serif}
a{color:inherit;text-decoration:none}.header{background:white;border-bottom:1px solid var(--line);padding:20px max(22px,calc((100% - 900px)/2));display:flex;align-items:center;justify-content:space-between;gap:14px}
.logo{font:bold 29px Georgia,serif}.back{font-weight:600;color:#876126}.wrap{max-width:760px;margin:40px auto;padding:0 18px}.eyebrow{text-align:center;color:#b67c2d;font-size:11px;letter-spacing:2px;font-weight:bold}h1{text-align:center;font:normal 34px Georgia,serif;margin:10px 0 10px}.sub{text-align:center;color:var(--muted);line-height:1.7;margin-bottom:28px}
.card{background:white;border:1px solid var(--line);border-radius:18px;padding:28px;box-shadow:0 6px 24px #10234108}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.top h2{font:normal 23px Georgia,serif;margin:0}.pill{background:#fff0d7;color:#8b5c1b;border-radius:30px;padding:8px 13px;font-size:12px;font-weight:bold}.amount{text-align:center;padding:28px 0}.amount strong{display:block;font-size:37px;margin:8px 0}.muted{color:var(--muted);font-size:12px}.row{display:flex;justify-content:space-between;gap:20px;padding:16px 0;border-bottom:1px solid var(--line)}.row span{color:var(--muted)}.row strong{text-align:right}.info{background:#faf5e9;border-radius:12px;padding:18px;margin-top:22px;line-height:1.8}.info h3{margin:0 0 8px;font-size:15px}.info p{margin:7px 0}.note{font-size:12px;color:var(--muted);margin-top:16px;line-height:1.7}.button{display:block;margin-top:22px;padding:14px;text-align:center;border-radius:10px;background:var(--navy);color:white;font-weight:bold}@media(max-width:520px){.card{padding:19px}.amount strong{font-size:30px}.row{font-size:12px}h1{font-size:29px}}
</style>
<link rel="stylesheet" href="../css/summit-sitewide.css?v=20261128fix">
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
</style></head>
<body>
<header class="header"><a class="logo" href="../index.php">MyHome</a><a class="back" href="payments.php">← Back to Payments</a></header>
<main class="wrap">
<div class="eyebrow">MYHOME · REFUND</div><h1>Refund Details</h1>
<p class="sub">View your security deposit and estimated refund information.</p>
<div class="card">
<?php if (!empty($error)): ?>
<h2><?= refund_e($error) ?></h2><a class="button" href="payments.php">Return to Payment History</a>
<?php else: ?>
<div class="top"><h2>Security Deposit Refund</h2><span class="pill"><?= refund_e($statusLabel) ?></span></div>
<div class="amount"><span class="muted">Estimated Refund Amount</span><strong><?= refund_money($refundAmount) ?></strong><span class="muted">Original Deposit: <?= refund_money($deposit) ?></span></div>
<div class="row"><span>Accommodation</span><strong><?= refund_e($refund['accommodation_name']) ?></strong></div>
<div class="row"><span>Booking ID</span><strong>#<?= (int)$refund['booking_id'] ?></strong></div>
<div class="row"><span>Your Checkout Date</span><strong><?= refund_e(refund_date($checkout)) ?></strong></div>
<div class="row"><span>Expected Refund By</span><strong><?= refund_e($expected) ?></strong></div>
<div class="row"><span>Refund Method</span><strong>Original Payment Method (<?= refund_e($refund['payment_method']) ?>)</strong></div>
<?php if ($deduction > 0): ?><div class="row"><span>Late Checkout Deduction</span><strong>− <?= refund_money($deduction) ?></strong></div><?php endif; ?>
<div class="row"><span>Refund Status</span><strong><?= refund_e($statusLabel) ?></strong></div>
<div class="info"><h3>ⓘ Refund Information</h3><p>Your refundable security deposit will be returned within 14 days from your checkout date, subject to any applicable deductions.</p><p>The refund is intended to be credited to the <strong>original payment method</strong> used during booking. No further action is required.</p></div>
<p class="note">Demo only: This page displays refund information. No money is transferred, and a refund is not automatically marked as completed.</p>
<a class="button" href="payments.php">Back to My Payments</a>
<?php endif; ?>
</div>
</main>
</body>
</html>
