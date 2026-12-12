<?php
require_once __DIR__ . '/../includes/owner_data.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/payment_status.php';
require_once __DIR__ . '/../includes/status_filters.php';

$statuses = [
    'all' => 'All Payments',
    'completed' => 'Completed',
    'pending' => 'Pending',
    'failed' => 'Failed',
    'refunded' => 'Refunded',
];
$selectedStatus = ($_GET['status'] ?? '') === 'expired' ? 'failed' : mh_selected_status($statuses);
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 150) : '';
$paymentNumber = preg_match('/^(?:payment\s+)?#?\s*(\d+)$/iD', $search, $match)
    ? ltrim($match[1], '0')
    : null;

$date = is_string($_GET['date'] ?? null) ? substr(trim($_GET['date']), 0, 32) : '';
$dateInvalid = $date !== '' && (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
    || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))
);
$searchFilters = array_filter(['q' => $search, 'date' => $date], static fn($value) => $value !== '');

$owner = user('owner');
$ownerId = (int)$owner['user_id'];
mh_expire_pending_payments($conn, 'owner', $ownerId);
[$checkoutJoin, $started] = mh_payment_start_sql($conn);
$rows = owner_rows("SELECT p.payment_id, p.payment_date, p.payment_amount, p.payment_status,
        a.accommodation_name, a.district, a.accommodation_type, c.full_name,
        UNIX_TIMESTAMP($started) + 900 AS expires_at
    FROM payments p
    JOIN bookings b ON b.booking_id=p.booking_id
    JOIN accommodations a ON a.accommodation_id=b.accommodation_id
    JOIN users c ON c.user_id=b.customer_id
    $checkoutJoin
    WHERE a.owner_id=?
    ORDER BY p.payment_date DESC, p.payment_id DESC", 'i', [$ownerId]);
$refreshAt = null;
$visibleRows = [];
$accommodationSuggestions = [];
$paymentSuggestions = [];
foreach ($rows as $row) {
    $name = (string)$row['accommodation_name'];
    $accommodationSuggestions[$name] = [
        'name' => $name,
        'district' => $row['district'] ?? '',
        'type' => $row['accommodation_type'] ?? '',
    ];
    $paymentSuggestions[] = [
        'name' => 'Payment #' . (int)$row['payment_id'],
        'details' => $name,
    ];

    if ($dateInvalid || ($date !== '' && substr((string)$row['payment_date'], 0, 10) !== $date)) {
        continue;
    }
    if ($search !== '' && $paymentNumber !== (string)$row['payment_id']
        && mb_stripos($name, $search) === false) {
        continue;
    }

    [$label, $reason] = mh_payment_display($row['payment_status'] ?? '');
    if ($label === 'Pending' && $row['expires_at']) {
        $expiry = (int)$row['expires_at'];
        $refreshAt = $refreshAt === null ? $expiry : min($refreshAt, $expiry);
    }
    if ($selectedStatus === 'all' || $selectedStatus === strtolower($label)) {
        $visibleRows[] = $row + ['label' => $label, 'reason' => $reason];
    }
}
$suggestions = array_merge(array_values($accommodationSuggestions), $paymentSuggestions);
begin_page('Receipts & Invoices', 'owner', $owner);
?>
<link rel="stylesheet" href="../css/owner-record-status.css?v=20261209">
<link rel="stylesheet" href="../css/status-filters.css?v=1">
<link rel="stylesheet" href="../css/owner-search.css?v=20261210e">
<form class="owner-search-bar owner-record-search owner-invoice-search" method="get" role="search" aria-label="Search payments">
    <input type="hidden" name="status" value="<?= esc($selectedStatus) ?>">
    <div class="owner-search-field">
        <label for="invoiceSearch">Payment number or accommodation name</label>
        <div class="owner-suggestion-controls">
            <input id="invoiceSearch" type="search" name="q" maxlength="150" value="<?= esc($search) ?>"
                placeholder="e.g. #181 or Padas Courtyard Hotel" autocomplete="off"
                data-name-suggestions="invoice-suggestions" data-name-index="invoice-name-index"
                data-name-show-all="Clear text filter">
            <button type="button" class="mh-name-search-toggle" aria-label="Show payment and accommodation suggestions" hidden></button>
        </div>
        <ul class="owner-search-suggestions" id="invoice-suggestions" role="listbox"
            aria-label="Matching payments and accommodations" hidden></ul>
    </div>
    <div class="owner-search-field owner-record-search-narrow">
        <label for="invoiceDate">Payment date</label>
        <input id="invoiceDate" type="date" name="date" value="<?= esc($dateInvalid ? '' : $date) ?>">
    </div>
    <button class="owner-search-submit" type="submit">Search</button>
    <?php if ($searchFilters): ?>
        <a class="owner-search-clear" href="?status=<?= esc($selectedStatus) ?>">Clear search</a>
    <?php endif; ?>
</form>
<script type="application/json" id="invoice-name-index"><?= json_encode($suggestions,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="../js/accommodation-name-search.js?v=20261210d" defer></script>
<section class="panel">
    <?php mh_status_filter_bar($statuses, $selectedStatus, 'Filter invoices by payment status', $searchFilters); ?>
    <div class="owner-table-wrap">
        <table class="owner-table">
            <thead><tr><th>Payment</th><th>Accommodation / guest</th><th>Amount</th><th>Status</th><th>Receipt</th></tr></thead>
            <tbody>
                <?php foreach ($visibleRows as $row): ?>
                    <tr>
                        <td>#<?= (int)$row['payment_id'] ?><br><small><?= esc($row['payment_date']) ?></small></td>
                        <td><?= esc($row['accommodation_name']) ?><br><small><?= esc($row['full_name']) ?></small></td>
                        <td><?= owner_money($row['payment_amount']) ?></td>
                        <td><?= owner_status($row['label']) ?><small class="owner-record-note"><?= esc($row['reason']) ?></small></td>
                        <td><?php if ($row['label'] === 'Completed'): ?>
                            <a href="receipt.php?id=<?= (int)$row['payment_id'] ?>" target="_blank" rel="noopener">Print receipt ↗</a>
                        <?php else: ?>—<?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$visibleRows): ?>
                    <tr><td colspan="5" role="status"><?php
                        if ($dateInvalid) {
                            echo 'Enter a valid payment date.';
                        } elseif ($searchFilters || $selectedStatus !== 'all') {
                            echo 'No payments match these filters.';
                        } else {
                            echo 'No payment records yet.';
                        }
                    ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php if ($refreshAt !== null): ?>
<script>window.setTimeout(() => window.location.reload(), <?= max(1, $refreshAt - time() + 1) * 1000 ?>);</script>
<?php endif; ?>
<?php end_page(); ?>
