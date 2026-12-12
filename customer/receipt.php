<?php
/**
 * MyHome - Payment Receipt
 *
 * Displays successful payments only.
 * Shows updated billing information while
 * preserving the original payment transaction.
 */

require_once __DIR__ . '/_insights.php';
require_once __DIR__ . '/../includes/customer_payment_details.php';

date_default_timezone_set('Asia/Kuala_Lumpur');

/* ==========================================
   VALIDATE PAYMENT ID
========================================== */

$paymentId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$paymentId || $paymentId < 1) {
    http_response_code(400);
    exit('Invalid payment ID.');
}

/* ==========================================
   LOAD CUSTOMER PAYMENT
========================================== */

$payment = mh_customer_payment_details($conn, $paymentId, $uid);

/* ==========================================
   CHECK PAYMENT STATUS
========================================== */

if (!$payment || !mh_paid($payment)) {
    http_response_code(404);

    exit(
        'Paid receipt not available for this payment.'
    );
}

/* ==========================================
   BILLING INFORMATION
========================================== */

$billingName = $payment['customer_name'] ?? '';

$billingEmail = $payment['customer_email'] ?? '';

$billingPhone = $payment['customer_phone'] ?? '';

$billingUpdated = !empty(
    $payment['billing_updated_at']
);

$amount = (float)$payment['payment_amount'];

$propertyName = $payment['accommodation_name']
    ?? 'Accommodation';

$address = implode(', ', array_filter([
    $payment['accommodation_address'] ?? '',
    $payment['district'] ?? ''
]));

$paymentDate = $payment['payment_date']
    ?? null;

// Optional booking metadata: older databases may not have these tables.
$mode = ''; $reference = '';
try { $r = customer_rows('SELECT rental_period FROM booking_rental_modes WHERE booking_id = ? LIMIT 1', 'i', [(int)$payment['booking_id']]); $mode = strtolower($r[0]['rental_period'] ?? ''); } catch (Throwable $e) {}
try { $r = customer_rows('SELECT test_reference FROM checkout_test_records WHERE booking_id = ? LIMIT 1', 'i', [(int)$payment['booking_id']]); $reference = $r[0]['test_reference'] ?? ''; } catch (Throwable $e) {}
$monthly = in_array($mode, ['monthly','nightly'], true) ? $mode === 'monthly' : (strtolower($payment['accommodation_type'] ?? '') === 'apartment' || (strtolower($payment['accommodation_type'] ?? '') !== 'hotel' && strtolower($payment['rental_period'] ?? '') === 'monthly'));
$deposit = (float)($payment['security_deposit'] ?? 0);
$printOnly = ($_GET['print'] ?? '') === '1';
if (!$printOnly) { begin_page('Payment Receipt', 'customer', $u); }
else { header('Cache-Control: no-store'); echo '<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>MyHome Payment Receipt</title></head><body class="receipt-print-only">'; }
?>
<style>
.mhr{box-sizing:border-box;max-width:760px;margin:24px auto;padding:32px;background:#fff;color:#0a0f1c;border:1px solid #dce1e7;border-radius:16px;font:14px/1.45 Inter,Arial,sans-serif;overflow-wrap:anywhere}.mhr *{box-sizing:border-box}.mhr-head,.mhr-total,.mhr-line{display:flex;justify-content:space-between;align-items:center;gap:16px}.mhr-head{border-bottom:2px solid #29394f;padding-bottom:14px}.mhr-brand{display:flex;align-items:center;gap:9px;font-size:25px;font-weight:700}.mhr-brand svg{width:36px;height:36px}.mhr-paid{color:#166534;font-weight:700}.mhr h1{font: bold 30px Georgia,serif;margin:18px 0 4px;color:#0a0f1c}.mhr h2{font-size:15px;margin:18px 0 9px;color:#0a0f1c}.mhr-muted{color:#586273;font-size:12px}.mhr-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px 24px}.mhr-grid strong{display:block}.mhr-section{border-top:1px solid #dce1e7;margin-top:16px;padding-top:1px}.mhr-line{padding:9px 0;border-bottom:1px solid #e5e7eb}.mhr-tablehead{background:#f1f3f5;padding:9px;font-weight:700}.mhr-total{margin-top:14px;padding:14px;background:#29394f;color:white;border-radius:8px;font-weight:700}.mhr-total strong{font-size:24px;color:inherit}.mhr-foot{text-align:center;border-top:1px solid #dce1e7;margin-top:18px;padding-top:12px}.mhr-actions{display:flex;justify-content:center;align-items:center;gap:10px;flex-wrap:wrap;margin-top:18px}.mhr-actions a{padding:10px 16px;border:1px solid #29394f;border-radius:999px;background:#fff;color:#29394f;text-decoration:none;font-weight:600}
.mhr-actions a:hover{background:#e7eef5}
.mhr-actions a:first-child{background:#29394f;color:#fff}
.mhr-actions a:first-child:hover{background:#40536b;border-color:#40536b}
.mhr-actions a:focus-visible{outline:2px solid #40536b;outline-offset:3px}.receipt-print-only{margin:0;background:white}.receipt-print-only .mhr-actions{display:none}@page{size:A4 portrait;margin:14mm}@media print{html,body.receipt-print-only{display:block!important;margin:0!important;padding:0!important;background:white!important;height:auto!important;min-height:0!important}.receipt-print-only .mhr{margin:0!important;padding:0!important;border:0!important;border-radius:0!important;max-width:none!important;font-size:11pt;box-shadow:none!important}.mhr h1{font-size:25pt;margin-top:12px}.mhr h2{margin-top:12px}.mhr-section{margin-top:12px;break-inside:avoid}.mhr-total{background:white!important;color:#0a0f1c!important;border:2px solid #0a0f1c;break-inside:avoid}.mhr-actions{display:none!important}.mhr-foot{break-inside:avoid}.mhr-grid{gap:8px 20px}.mhr-line{padding:6px 0}}@media screen and (max-width:550px){.mhr{padding:18px}.mhr-grid{grid-template-columns:1fr}}
</style>
<article class="mhr">
<div class="mhr-head"><div class="mhr-brand"><svg viewBox="0 0 120 120" aria-hidden="true"><path d="M16 106 L16 24 L43 51 L77 17 L104 44 M104 24 L104 106" fill="none" stroke="#0a0f1c" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/><circle cx="60" cy="100" r="8" fill="#ec6940"/></svg>MyHome</div><span class="mhr-paid">&#10003; Paid (Demo)</span></div>
<h1>Payment Receipt</h1><div class="mhr-muted">Receipt #<?= (int)$paymentId ?> · <?= esc($paymentDate ? date('d M Y, h:i A',strtotime($paymentDate)) : 'Date unavailable') ?></div>
<div class="mhr-section"><h2>Billing &amp; Payment Information</h2><div class="mhr-grid"><div><span class="mhr-muted">Billed to</span><strong><?= esc($billingName) ?></strong><?= esc($billingEmail) ?><br><?= esc($billingPhone ?: 'Not provided') ?></div><div><span class="mhr-muted">Payment method</span><strong><?= esc($payment['payment_method']) ?></strong>Booking #<?= (int)$payment['booking_id'] ?><?php if ($reference): ?><br><?= esc($reference) ?><?php endif; ?></div></div></div>
<div class="mhr-section"><h2>Accommodation Details</h2><strong><?= esc($propertyName) ?></strong><div class="mhr-muted"><?= esc($address) ?><?= $monthly ? ' · Monthly rental' : '' ?></div><div class="mhr-grid" style="margin-top:10px"><div><span class="mhr-muted"><?= $monthly ? 'Move-in' : 'Check-in' ?></span><strong><?= mh_date($payment['check_in']) ?></strong></div><div><span class="mhr-muted"><?= $monthly ? 'Move-out' : 'Check-out' ?></span><strong><?= mh_date($payment['check_out']) ?></strong></div></div></div>
<div class="mhr-section"><h2>Payment Breakdown</h2><div class="mhr-line mhr-tablehead"><span>Description</span><span>Amount (MYR)</span></div><div class="mhr-line"><span>Accommodation charges</span><strong>RM <?= number_format($amount-$deposit,2) ?></strong></div><?php if ($deposit>0): ?><div class="mhr-line"><span>Refundable security deposit</span><strong>RM <?= number_format($deposit,2) ?></strong></div><?php endif; ?><div class="mhr-total"><span>Total Paid</span><strong>RM <?= number_format($amount,2) ?></strong></div></div>
<?php if ($deposit>0): ?><h2>Security Deposit Policy</h2><div class="mhr-muted">Your refundable security deposit will be returned to your original payment account within 14 days after <?= $monthly ? 'move-out' : 'check-out' ?> confirmation, subject to applicable deductions.</div><?php endif; ?>
<?php if ($billingUpdated): ?><p class="mhr-muted">Billing information updated; original payment transaction unchanged.</p><?php endif; ?>
<div class="mhr-foot"><strong>Thank you for choosing MyHome.</strong><div class="mhr-muted">Demonstration receipt only. No actual funds have been transferred.</div></div>
<div class="mhr-actions"><a target="_blank" rel="noopener" href="receipt.php?id=<?= (int)$paymentId ?>&amp;print=1">Print / Save as PDF</a><a href="../payment/view_payment.php?payment_id=<?= (int)$paymentId ?>">View Payment Details</a><a href="payments.php">Back to Payments</a></div>
</article>
<?php if (!$printOnly) { end_page(); } else { ?><script>window.addEventListener('load',()=>window.print());</script></body></html><?php } ?>
