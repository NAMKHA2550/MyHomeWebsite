<?php
require_once '../includes/auth.php';
require_once '../includes/layout.php';

date_default_timezone_set('Asia/Kuching');

$u = user('owner');
$ownerId = (int)$u['user_id'];

/* ==========================================
   HELPER FUNCTIONS
========================================== */

function reportMoney($amount) {
    return 'RM ' . number_format((float)$amount, 2);
}

function reportPercent($current, $previous) {
    if ($previous == 0) {
        return $current == 0 ? 0 : null;
    }
    return (($current - $previous) / $previous) * 100;
}

function reportChange($current, $previous) {
    $percent = reportPercent($current, $previous);

    if ($percent === null) {
        return 'No previous data';
    }

    return ($percent > 0 ? '+' : '') .
        number_format($percent, 2) . '%';
}

function reportComment($name, $current, $previous, $money = false) {
    $format = function($number) use ($money) {
        return $money
            ? reportMoney($number)
            : number_format($number);
    };

    if ($previous == 0 && $current > 0) {
        return "$name recorded " . $format($current) .
            " with no activity in the previous period.";
    }

    if ($current == $previous) {
        return "$name remained unchanged at " .
            $format($current) . ".";
    }

    $percent = abs(reportPercent($current, $previous));

    return "$name " .
        ($current > $previous ? 'increased' : 'decreased') .
        " by " . number_format($percent, 2) . "%" .
        " compared with the previous period, from " .
        $format($previous) . " to " .
        $format($current) . ".";
}

/* ==========================================
   FILTERS
========================================== */

$mode = $_GET['mode'] ?? 'monthly';

if (!in_array($mode, ['weekly', 'monthly'], true)) {
    $mode = 'monthly';
}

$today = new DateTimeImmutable('today');

$defaultPeriod = $mode === 'monthly'
    ? $today->format('Y-m')
    : $today->format('o-\WW');

$selected = $_GET['period'] ?? $defaultPeriod;

if ($mode === 'monthly') {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $selected)) {
        $selected = $defaultPeriod;
    }

    $start = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $selected . '-01'
    );

    $end = $start->modify('+1 month');
    $previousStart = $start->modify('-1 month');

} else {
    if (!preg_match('/^(\d{4})-W(0[1-9]|[1-4]\d|5[0-3])$/', $selected, $matches)) {
        $selected = $defaultPeriod;
        preg_match('/^(\d{4})-W(\d{2})$/', $selected, $matches);
    }

    $start = (new DateTimeImmutable())
        ->setISODate((int)$matches[1], (int)$matches[2], 1)
        ->setTime(0, 0);

    $end = $start->modify('+1 week');
    $previousStart = $start->modify('-1 week');
}

$startDate = $start->format('Y-m-d H:i:s');
$endDate = $end->format('Y-m-d H:i:s');
$previousDate = $previousStart->format('Y-m-d H:i:s');

$periodLabel = $mode === 'monthly'
    ? $start->format('F Y')
    : $start->format('d M') . ' - ' .
      $end->modify('-1 day')->format('d M Y');

/* ==========================================
   CHECK DATABASE TABLES
========================================== */

function reportTableExists($conn, $table) {
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
         AND table_name = ?"
    );

    $stmt->bind_param('s', $table);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)$result['total'] > 0;
}

$ready =
    reportTableExists($conn, 'accommodations') &&
    reportTableExists($conn, 'bookings') &&
    reportTableExists($conn, 'payments');

/* ==========================================
   SQL CALCULATION FUNCTIONS
========================================== */

function reportBookings($conn, $ownerId, $from, $to) {
    $sql = "
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(
                CASE WHEN b.booking_status = 'Cancelled'
                THEN 1 ELSE 0 END
            ), 0) AS cancelled,
            COALESCE(SUM(
                CASE WHEN b.booking_status = 'Confirmed'
                THEN 1 ELSE 0 END
            ), 0) AS confirmed,
            COALESCE(SUM(
                CASE WHEN b.booking_status = 'Completed'
                THEN 1 ELSE 0 END
            ), 0) AS completed,
            COALESCE(SUM(
                CASE WHEN b.booking_status = 'Pending'
                THEN 1 ELSE 0 END
            ), 0) AS pending
        FROM bookings b
        JOIN accommodations a
          ON a.accommodation_id = b.accommodation_id
        WHERE a.owner_id = ?
          AND b.booking_date >= ?
          AND b.booking_date < ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iss', $ownerId, $from, $to);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $result;
}

function reportPayments($conn, $ownerId, $from, $to) {
    $sql = "
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(p.payment_amount-COALESCE(p.security_deposit,0)), 0) AS revenue
        FROM payments p
        JOIN bookings b ON b.booking_id = p.booking_id
        JOIN accommodations a
          ON a.accommodation_id = b.accommodation_id
        WHERE a.owner_id = ?
          AND p.payment_status = 'Successful'
          AND p.payment_date >= ?
          AND p.payment_date < ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iss', $ownerId, $from, $to);
    $stmt->execute();

    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $result;
}

/* ==========================================
   FETCH REAL SQL DATA
========================================== */

$currentBookings = [
    'total'=>0, 'cancelled'=>0,
    'confirmed'=>0, 'completed'=>0, 'pending'=>0
];

$previousBookings = $currentBookings;

$currentPayments = ['total'=>0, 'revenue'=>0];
$previousPayments = $currentPayments;

$chartLabels = [];
$chartValues = [];
$properties = [];

if ($ready) {

    $currentBookings = reportBookings(
        $conn, $ownerId, $startDate, $endDate
    );

    $previousBookings = reportBookings(
        $conn, $ownerId, $previousDate, $startDate
    );

    $currentPayments = reportPayments(
        $conn, $ownerId, $startDate, $endDate
    );

    $previousPayments = reportPayments(
        $conn, $ownerId, $previousDate, $startDate
    );

    /* Revenue chart: six reporting periods */

    for ($i = 5; $i >= 0; $i--) {
        $chartStart = $start->modify(
            '-' . $i . ($mode === 'monthly' ? ' months' : ' weeks')
        );

        $chartEnd = $chartStart->modify(
            $mode === 'monthly' ? '+1 month' : '+1 week'
        );

        $result = reportPayments(
            $conn,
            $ownerId,
            $chartStart->format('Y-m-d H:i:s'),
            $chartEnd->format('Y-m-d H:i:s')
        );

        $chartLabels[] = $mode === 'monthly'
            ? $chartStart->format('M Y')
            : $chartStart->format('d M');

        $chartValues[] = (float)$result['revenue'];
    }

    /* Accommodation-level booking and revenue */

    $sql = "
        SELECT
            a.accommodation_id,
            a.accommodation_name,

            (
                SELECT COUNT(*)
                FROM bookings b
                WHERE b.accommodation_id = a.accommodation_id
                  AND b.booking_date >= ?
                  AND b.booking_date < ?
            ) AS booking_count,

            (
                SELECT COALESCE(SUM(p.payment_amount-COALESCE(p.security_deposit,0)), 0)
                FROM payments p
                JOIN bookings b ON b.booking_id = p.booking_id
                WHERE b.accommodation_id = a.accommodation_id
                  AND p.payment_status = 'Successful'
                  AND p.payment_date >= ?
                  AND p.payment_date < ?
            ) AS revenue

        FROM accommodations a
        WHERE a.owner_id = ?
        ORDER BY revenue DESC, booking_count DESC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        'ssssi',
        $startDate,
        $endDate,
        $startDate,
        $endDate,
        $ownerId
    );

    $stmt->execute();
    $properties = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$revenue = (float)$currentPayments['revenue'];
$previousRevenue = (float)$previousPayments['revenue'];

$totalBookings = (int)$currentBookings['total'];
$previousTotal = (int)$previousBookings['total'];

$successfulPayments = (int)$currentPayments['total'];
$previousSuccessful = (int)$previousPayments['total'];

$cancelled = (int)$currentBookings['cancelled'];
$previousCancelled = (int)$previousBookings['cancelled'];

$cancellationRate = $totalBookings > 0
    ? ($cancelled / $totalBookings) * 100
    : 0;

$confirmedRate = $totalBookings > 0
    ? (
        ((int)$currentBookings['confirmed'] +
         (int)$currentBookings['completed']) /
        $totalBookings
      ) * 100
    : 0;

/* ==========================================
   CSV EXPORT
========================================== */

if ($ready && ($_GET['export'] ?? '') === 'csv') {

    header('Content-Type: text/csv; charset=UTF-8');
    header(
        'Content-Disposition: attachment; filename="myhome_report.csv"'
    );

    $out = fopen('php://output', 'w');

    fputcsv($out, ['MyHome Owner Sales Analytics Dashboard']);
    fputcsv($out, ['Period', $periodLabel]);
    fputcsv($out, ['Metric', 'Value']);
    fputcsv($out, ['Revenue', $revenue]);
    fputcsv($out, ['Bookings', $totalBookings]);
    fputcsv($out, ['Successful payment records', $successfulPayments]);
    fputcsv($out, ['Cancellations', $cancelled]);
    fputcsv($out, ['Cancellation rate', $cancellationRate]);

    fputcsv($out, []);
    fputcsv($out, ['Accommodation', 'Bookings', 'Revenue']);

    foreach ($properties as $property) {
        fputcsv($out, [
            $property['accommodation_name'],
            $property['booking_count'],
            $property['revenue']
        ]);
    }

    fclose($out);
    exit;
}

/* ==========================================
   USE EXISTING MYHOME LAYOUT
========================================== */

// Monthly target: independent of existing report calculations and CSV export.
$targetMonth = $mode === 'monthly' ? $start->format('Y-m-01') : $today->format('Y-m-01');
$targetStart = new DateTimeImmutable($targetMonth);
$targetEnd = $targetStart->modify('+1 month');
$targetReady = false;
$targetAmount = 0.0;
$targetError = '';
$targetRevenue = 0.0;
if ($ready) {
    try {
        $targetReady = reportTableExists($conn, 'owner_monthly_targets');
        if ($targetReady) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_monthly_target') {
                check_token();
                $raw = trim((string)($_POST['target_amount'] ?? ''));
                if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) || (float)$raw <= 0) {
                    $targetError = 'Enter a positive target amount with up to two decimal places.';
                } else {
                    $q = $conn->prepare('INSERT INTO owner_monthly_targets (owner_id, target_month, target_amount) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE target_amount=VALUES(target_amount)');
                    $q->bind_param('iss', $ownerId, $targetMonth, $raw);
                    $q->execute(); $q->close();
                    header('Location: report.php?' . http_build_query(['mode'=>$mode,'period'=>$selected,'target_saved'=>1]), true, 303); exit;
                }
            }
            $q = $conn->prepare('SELECT target_amount FROM owner_monthly_targets WHERE owner_id=? AND target_month=?');
            $q->bind_param('is', $ownerId, $targetMonth); $q->execute();
            $targetAmount = (float)($q->get_result()->fetch_assoc()['target_amount'] ?? 0); $q->close();
            $targetRevenue = (float)reportPayments($conn, $ownerId, $targetStart->format('Y-m-d H:i:s'), $targetEnd->format('Y-m-d H:i:s'))['revenue'];
        }
    } catch (Throwable $e) {
        $targetReady = false;
        error_log('Monthly target: ' . $e->getMessage());
    }
}
$targetProgress = $targetAmount > 0 ? max(0, $targetRevenue / $targetAmount * 100) : 0;
$targetRemaining = max(0, $targetAmount - $targetRevenue);
$targetCurrent = $targetMonth === $today->format('Y-m-01');
$targetDays = $targetCurrent ? (int)$today->diff($targetEnd)->days : ($targetStart > $today ? (int)$targetStart->diff($targetEnd)->days : 0);

begin_page('Owner Sales Analytics Dashboard', 'owner', $u, true);
?>

<link rel="stylesheet" href="../css/trend-chart.css?v=1">
<style>
/* Scoped styles: existing sidebar remains unchanged */

.mh-report {
    --report-navy:#172641;
    --report-gold:#d6a052;
    --report-muted:#718098;
    max-width:1250px;
    margin:0 auto;
}

.mh-report * {
    box-sizing:border-box;
}

.mh-report-kicker {
    color:#c18b39;
    font-size:11px;
    font-weight:800;
    letter-spacing:1.2px;
}

.mh-report h2 {
    font-family:Georgia,serif;
    font-size:27px;
    color:var(--report-navy);
    margin:8px 0;
}

.mh-report h3 {
    font-family:Georgia,serif;
    color:var(--report-navy);
    font-size:21px;
    margin:0;
}

.mh-report-subtitle {
    color:var(--report-muted);
    font-size:13px;
    line-height:1.6;
}

.mh-report-controls {
    display:flex;
    gap:9px;
    align-items:center;
    flex-wrap:wrap;
}

.mh-report-controls input[name="period"] {
    width:160px !important;
    max-width:100% !important;
    box-sizing:border-box;
}
.mh-report-controls > .mh-report-action {
    width:auto !important;
    white-space:nowrap;
}
.mh-target .mh-create-discount {
    display:inline-flex;
    align-items:center;
    background:#263649;
    color:#fff;
    white-space:nowrap;
    width:auto;
}
.mh-target .mh-create-discount:hover {background:#172641;color:#fff;}
.mh-report-select,
.mh-report-action {
    border:1px solid #dce2e9;
    background:#fff;
    color:var(--report-navy);
    border-radius:9px;
    padding:11px 13px;
    font-size:12px;
    font-weight:700;
    text-decoration:none;
    cursor:pointer;
}

.mh-report-action:hover {
    background:#f4f6fa;
}

.mh-report-header-actions {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:8px 18px;
    max-width:100%;
}
.mh-report-header-actions form { margin:0; }

.mh-report-header-actions .mh-report-export {
    display:inline-flex;
    align-items:center;
    min-height:44px;
    padding-inline:4px 16px;
    border-inline-end:1px solid #ffffff70;
    background:transparent;
    color:#fff;
    text-shadow:0 1px 3px #29394f;
    font-size:13px;
    font-weight:700;
    text-decoration:none;
    white-space:nowrap;
}

.mh-report-header-actions .mh-report-export:hover {
    text-decoration:underline;
    text-underline-offset:3px;
}

.mh-report-header .mh-report-controls > :is(input:not([type="hidden"]), button) {
    height:44px;
    min-height:44px;
    box-sizing:border-box;
    margin:0;
}

.mh-report-kpis {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:14px;
    margin-bottom:18px;
}

.mh-report-card {
    background:white;
    border:1px solid #e6e8ec;
    border-radius:14px;
    padding:21px;
    box-shadow:0 3px 12px rgba(20,35,60,.035);
}

.mh-report-kpi:first-child {
    background:#fff9ef;
}

.mh-report-kpi-label {
    font-size:12px;
    font-weight:700;
    color:#40506a;
}

.mh-report-kpi-value {
    display:block;
    margin:13px 0;
    font-size:25px;
    font-weight:800;
    color:var(--report-navy);
    overflow-wrap:anywhere;
}

.mh-report-kpi-change {
    font-size:12px;
    font-weight:700;
}

.mh-report-positive {color:#13834c}
.mh-report-negative {color:#c23843}
.mh-report-neutral {color:#78869a}

.mh-report-grid {
    display:grid;
    grid-template-columns:1.4fr 1fr;
    gap:18px;
    margin-bottom:18px;
}

.mh-report-status-card {
    align-self:start;
}

.mh-report-card-head {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:18px;
}

.mh-report-toggle {
    display:flex;
    background:#f1f3f6;
    padding:3px;
    border-radius:9px;
}

.mh-report-toggle a {
    text-decoration:none;
    color:var(--report-navy);
    padding:9px 17px;
    border-radius:7px;
    font-size:12px;
    font-weight:700;
}

.mh-report-toggle a.active {
    background:var(--report-navy);
    color:#fff;
}



.mh-report-insight {
    padding:15px;
    border-radius:10px;
    background:#edf7ef;
    color:#23533b;
    font-size:13px;
    line-height:1.7;
    margin:15px 0;
}

.mh-report-insight.down {
    background:#fff0f1;
    color:#9c2735;
}

.mh-report-insight.flat {
    background:#f2f4f7;
    color:#46556c;
}

.mh-report-insight strong {
    display:block;
    margin-bottom:5px;
}

.mh-report-summary-row {
    padding:13px 0;
    border-bottom:1px solid #edf0f3;
    font-size:13px;
    line-height:1.7;
    color:#42516a;
}

.mh-report-table-wrap {
    overflow-x:auto;
    margin-top:16px;
}

.mh-report-table {
    width:100%;
    border-collapse:collapse;
}

.mh-report-table th {
    background:#f0f3f7;
    padding:12px;
    text-align:left;
    font-size:12px;
    white-space:nowrap;
}

.mh-report-table td {
    padding:13px 12px;
    border-bottom:1px solid #edf0f3;
    font-size:12px;
}

.mh-report-status {
    display:grid;
    gap:13px;
    margin-top:20px;
}

.mh-report-status-line {
    display:flex;
    justify-content:space-between;
    gap:10px;
    font-size:13px;
}

.mh-report-progress {
    height:9px;
    background:#e8ebf0;
    border-radius:10px;
    overflow:hidden;
}

.mh-report-progress span {
    display:block;
    height:100%;
    background:#172641;
    border-radius:10px;
}

.mh-report-note {
    margin-top:16px;
    padding:13px;
    background:#f1f5fb;
    border-radius:9px;
    color:#52617a;
    font-size:12px;
    line-height:1.6;
}

@media(max-width:1100px) {
    .mh-report-kpis {
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    .mh-report-grid {
        grid-template-columns:1fr;
    }
}

@media(max-width:600px) {
    .mh-report-header-actions .mh-report-export {
        padding-inline:0;
        border-inline-end:0;
    }

    .mh-report-kpis {
        grid-template-columns:1fr 1fr;
    }

    .mh-report-card {
        padding:14px;
    }

    .mh-report-kpi-value {
        font-size:20px;
    }

    .mh-report h2 {
        font-size:23px;
    }
}
.mh-target { margin-bottom:18px; }
.mh-target-edit summary {
    display:list-item;
    width:fit-content;
    padding:10px 15px;
    border:1px solid #8193ab;
    border-radius:9px;
    background:#edf3fa;
    color:#172641;
    font-weight:700;
    cursor:pointer;
}
.mh-target-edit summary:hover { background:#dce7f2; }
.mh-target-edit summary:focus-visible { outline:2px solid #5176a0; outline-offset:2px; }
.mh-target-form button,.mh-target .mh-report-note a{background:#172641;color:white;display:inline-block}
.mh-target .mh-report-note a:hover{background:#263853}
.mh-target .mh-report-progress{height:12px}
.mh-report-kpi:first-child{background:white}
.mh-report .mh-report-trends { grid-template-columns:minmax(0,1fr); }
.mh-report-summary-grid {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(min(100%,265px),1fr));
    gap:12px;
    margin-top:15px;
}
.mh-report-summary-grid .mh-report-insight { margin:0; }
.mh-report-summary-grid .mh-report-summary-row {
    border:1px solid #e0e7ef;
    border-radius:10px;
    background:#f3f6fa;
    padding:15px;
}
.mh-target-form{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:16px 0}
.mh-target-form input{max-width:190px}
.mh-target-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:16px;margin:18px 0}
.mh-target-metrics small{display:block;color:var(--report-muted);margin-bottom:7px}
.mh-target-metrics strong{font-size:20px;color:var(--report-navy)}
.mh-target .mh-report-note{margin-top:16px}
</style>

<div class="mh-report">

    <div class="mh-report-header owner-report-heading">
        <div class="page-intro">
            <span class="section-kicker">OWNER ACCOUNT</span>
            <h1>Owner Sales Analytics Dashboard</h1>
            <p class="muted">Welcome back, <?=esc($u['full_name'])?>.</p>
            <p class="muted">Track your own accommodations, revenue and bookings.</p>
        </div>

        <div class="mh-report-header-actions">
            <a
                class="mh-report-export"
                href="?<?= esc(http_build_query([
                    'mode'=>$mode,
                    'period'=>$selected,
                    'export'=>'csv'
                ])) ?>"
            >
                ↓ Export Report
            </a>

            <form method="get" class="mh-report-controls">
                <input
                    type="hidden"
                    name="mode"
                    value="<?= esc($mode) ?>"
                >

                <?php if ($mode === 'monthly'): ?>
                    <input
                        class="mh-report-select"
                        type="month"
                        name="period"
                        value="<?= esc($selected) ?>"
                        aria-label="Select month"
                    >
                <?php else: ?>
                    <input
                        class="mh-report-select"
                        type="week"
                        name="period"
                        value="<?= esc($selected) ?>"
                        aria-label="Select week"
                    >
                <?php endif; ?>

                <button type="submit" class="mh-report-action">
                    Apply
                </button>
            </form>
        </div>
    </div>

    <?php if (!$ready): ?>

        <div class="mh-report-card">
            <h3>Booking information unavailable</h3>
            <p class="mh-report-subtitle">
                The accommodations, bookings or payments table
                is missing from the connected database.
            </p>
        </div>

    <?php else: ?>

    <!-- KPI CARDS -->

    <div class="mh-report-kpis">

        <?php
        $cards = [
            [
                'title'=>'Total Revenue',
                'value'=>reportMoney($revenue),
                'current'=>$revenue,
                'previous'=>$previousRevenue,
                'reverse'=>false
            ],
            [
                'title'=>'Total Bookings',
                'value'=>$totalBookings,
                'current'=>$totalBookings,
                'previous'=>$previousTotal,
                'reverse'=>false
            ],
            [
                'title'=>'Successful Payments',
                'value'=>$successfulPayments,
                'current'=>$successfulPayments,
                'previous'=>$previousSuccessful,
                'reverse'=>false
            ],
            [
                'title'=>'Cancellations',
                'value'=>$cancelled,
                'current'=>$cancelled,
                'previous'=>$previousCancelled,
                'reverse'=>true
            ]
        ];
        ?>

        <?php foreach ($cards as $card): ?>

            <?php
            $difference = $card['current'] - $card['previous'];

            $good = $card['reverse']
                ? $difference < 0
                : $difference > 0;

            $class = $difference == 0
                ? 'mh-report-neutral'
                : ($good
                    ? 'mh-report-positive'
                    : 'mh-report-negative');
            ?>

            <div class="mh-report-card mh-report-kpi">
                <div class="mh-report-kpi-label">
                    <?= esc($card['title']) ?>
                </div>

                <strong class="mh-report-kpi-value">
                    <?= esc($card['value']) ?>
                </strong>

                <div class="mh-report-kpi-change <?= $class ?>">
                    <?= esc(reportChange(
                        $card['current'],
                        $card['previous']
                    )) ?>

                    <span class="mh-report-neutral">
                        vs previous period
                    </span>
                </div>
            </div>

        <?php endforeach; ?>

    </div>

    <!-- MONTHLY SALES TARGET: independent add-on -->
    <section class="mh-report-card mh-target">
        <div class="mh-report-card-head"><div><h3>Monthly Sales Target</h3><p class="mh-report-subtitle"><?= esc($targetStart->format('F Y')) ?> · MYR</p></div><a class="mh-report-action mh-create-discount" href="promotions.php#create-promotion">Create Discount</a></div>
        <?php if (!$targetReady): ?>
            <p class="mh-report-subtitle">Monthly targets are unavailable. Import sql/MYHOME_MONTHLY_TARGETS.sql and refresh.</p>
        <?php else: ?>
            <?php if ($targetError): ?><p role="alert" class="mh-report-negative"><?= esc($targetError) ?></p><?php endif; ?>
            <?php if (isset($_GET['target_saved'])): ?><p role="status" class="mh-report-positive">Monthly target saved.</p><?php endif; ?>
            <details class="mh-target-edit" <?= $targetAmount <= 0 || $targetError ? 'open' : '' ?>><summary><?= $targetAmount > 0 ? 'Edit target' : 'Set monthly target' ?></summary><form method="post" class="mh-target-form">
                <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
                <input type="hidden" name="action" value="save_monthly_target">
                <label for="mhTargetAmount">Monthly target (RM)</label>
                <input class="mh-report-select" id="mhTargetAmount" name="target_amount" type="number" min="0.01" max="9999999999.99" step="0.01" required value="<?= $targetAmount > 0 ? number_format($targetAmount,2,'.','') : '' ?>" placeholder="5000.00">
                <button class="mh-report-action" type="submit"><?= $targetAmount > 0 ? 'Update Target' : 'Set Monthly Target' ?></button>
            </form></details>
            <?php if ($targetAmount > 0): ?>
                <div class="mh-target-metrics">
                    <div><small>Revenue achieved</small><strong><?= reportMoney($targetRevenue) ?></strong></div>
                    <div><small>Monthly target</small><strong><?= reportMoney($targetAmount) ?></strong></div>
                    <div><small>Remaining target</small><strong><?= reportMoney($targetRemaining) ?></strong></div>
                    <div><small>Days remaining</small><strong><?= $targetDays ?></strong></div>
                </div>
                <div class="mh-report-status-line"><span>Target progress</span><strong><?= number_format($targetProgress,1) ?>%</strong></div>
                <div class="mh-report-progress" role="progressbar" aria-label="Monthly target progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= min(100,$targetProgress) ?>"><span style="width:<?= min(100,$targetProgress) ?>%"></span></div>
                <?php if ($targetRemaining <= 0): ?>
                    <p class="mh-report-positive"><strong>Target Achieved!</strong> You have reached your monthly sales goal.</p>
                <?php elseif ($targetCurrent && $targetDays <= 7): ?>
                    <div class="mh-report-note"><strong>Boost your monthly sales</strong><p>You still need <?= reportMoney($targetRemaining) ?> to reach your goal. Create a discount to attract more bookings. You must confirm the offer before it is published.</p></div>
                <?php endif; ?>
            <?php else: ?><p class="mh-report-subtitle">Set a revenue goal to track your monthly progress.</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- CHART AND AUTOMATIC SUMMARY -->

    <div class="mh-report-grid mh-report-trends">

        <section class="mh-report-card">

            <div class="mh-report-card-head">
                <h3>Revenue Trend</h3>

                <div class="mh-report-toggle">
                    <a
                        href="?mode=weekly"
                        class="<?= $mode === 'weekly' ? 'active' : '' ?>"
                    >
                        Weekly
                    </a>

                    <a
                        href="?mode=monthly"
                        class="<?= $mode === 'monthly' ? 'active' : '' ?>"
                    >
                        Monthly
                    </a>
                </div>
            </div>

            <div class="mh-trend-scroll">
                <canvas id="myhomeRevenueChart" class="mh-trend-canvas" role="img"
                    data-trend-chart="Revenue trend"
                    data-labels="<?= esc(json_encode($chartLabels)) ?>"
                    data-values="<?= esc(json_encode($chartValues, JSON_NUMERIC_CHECK)) ?>"></canvas>
            </div>

            <div class="mh-report-subtitle">
                Confirmed successful payments (<span data-display-currency>RM</span>).
                Last six <?= $mode === 'monthly' ? 'months' : 'weeks' ?>.
            </div>

        </section>

        <section class="mh-report-card" aria-labelledby="reportPerformanceTitle">
            <h3 id="reportPerformanceTitle">Performance Summary</h3>
            <div class="mh-report-summary-grid">

            <?php
            $revenueDirection = $revenue > $previousRevenue
                ? 'up'
                : ($revenue < $previousRevenue ? 'down' : 'flat');
            ?>

            <div class="mh-report-insight
                <?= $revenueDirection === 'down' ? 'down' :
                    ($revenueDirection === 'flat' ? 'flat' : '') ?>">

                <strong>Revenue Performance</strong>

                <?= esc(reportComment(
                    'Revenue',
                    $revenue,
                    $previousRevenue,
                    true
                )) ?>
            </div>

            <div class="mh-report-summary-row">
                <strong>Booking Performance</strong>
                <div>
                    <?= esc(reportComment(
                        'Bookings',
                        $totalBookings,
                        $previousTotal
                    )) ?>
                </div>
            </div>

            <div class="mh-report-summary-row">
                <strong>Payment Activity</strong>
                <div>
                    <?= esc(reportComment(
                        'Successful payment records',
                        $successfulPayments,
                        $previousSuccessful
                    )) ?>
                </div>
            </div>

            <div class="mh-report-summary-row">
                <strong>Cancellation Analysis</strong>
                <div>
                    <?= esc(reportComment(
                        'Cancellations',
                        $cancelled,
                        $previousCancelled
                    )) ?>

                    The current cancellation rate is
                    <strong>
                        <?= number_format($cancellationRate, 2) ?>%.
                    </strong>
                </div>
            </div>

            </div>
        </section>

    </div>

    <!-- ACCOMMODATION PERFORMANCE -->

    <div class="mh-report-grid">

        <section class="mh-report-card">

            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:16px">
                <h3 style="margin:0">Accommodation Performance</h3>
                <label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600">
                    Sort by
                    <select id="mh-property-sort" style="max-width:100%;padding:9px 12px;border:1px solid #d5dde5;border-radius:10px;background:#fff;color:#263649;font:inherit">
                        <option value="revenue-desc">Revenue: High to Low</option>
                        <option value="revenue-asc">Revenue: Low to High</option>
                        <option value="bookings-desc">Bookings: High to Low</option>
                        <option value="bookings-asc">Bookings: Low to High</option>
                    </select>
                </label>
            </div>

            <div class="mh-report-table-wrap">
                <table class="mh-report-table" id="mh-property-performance">
                    <thead>
                        <tr>
                            <th>Accommodation</th>
                            <th>Bookings</th>
                            <th>Revenue (<span data-display-currency>RM</span>)</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($properties as $property): ?>
                        <tr data-revenue="<?= (float)$property['revenue'] ?>" data-bookings="<?= (int)$property['booking_count'] ?>">
                            <td>
                                <strong>
                                    <?= esc($property['accommodation_name']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= (int)$property['booking_count'] ?>
                            </td>

                            <td>
                                <?= number_format(
                                    (float)$property['revenue'],
                                    2
                                ) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <?php if (!$properties): ?>
                        <tr>
                            <td colspan="3">
                                No accommodations found for this owner.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p style="margin:14px 0 0" id="mh-property-visibility" hidden>
                <button type="button" id="mh-property-toggle" aria-controls="mh-property-performance" aria-expanded="false">See more</button>
            </p>
            <style>#mh-property-performance tr[hidden], #mh-property-visibility[hidden] {display:none}</style>
            <script>
            (function () {
                const rowLimit = 8;
                const select = document.getElementById('mh-property-sort');
                const body = document.querySelector('#mh-property-performance tbody');
                const visibility = document.getElementById('mh-property-visibility');
                const toggle = document.getElementById('mh-property-toggle');
                const rows = Array.from(body.querySelectorAll('tr[data-revenue]'));
                let expanded = false;

                function render() {
                    const [field, direction] = select.value.split('-');
                    const sign = direction === 'desc' ? -1 : 1;
                    rows.sort((a, b) => sign * (Number(a.dataset[field]) - Number(b.dataset[field])));
                    rows.forEach((row, index) => {
                        row.hidden = !expanded && index >= rowLimit;
                        body.appendChild(row);
                    });
                    visibility.hidden = rows.length <= rowLimit;
                    toggle.textContent = expanded ? 'See less' : 'See more';
                    toggle.setAttribute('aria-expanded', String(expanded));
                }

                select.addEventListener('change', render);
                toggle.addEventListener('click', () => {
                    expanded = !expanded;
                    render();
                    if (!expanded) toggle.scrollIntoView({block: 'nearest'});
                });
                render();
            })();
            </script>

        </section>

        <!-- BOOKING STATUS -->

        <section class="mh-report-card mh-report-status-card">

            <h3>Booking Status</h3>

            <div class="mh-report-status">

                <?php
                $statuses = [
                    'Confirmed'=>$currentBookings['confirmed'],
                    'Completed'=>$currentBookings['completed'],
                    'Pending'=>$currentBookings['pending'],
                    'Cancelled'=>$currentBookings['cancelled']
                ];
                ?>

                <?php foreach ($statuses as $label=>$count): ?>

                    <?php
                    $percent = $totalBookings > 0
                        ? ($count / $totalBookings) * 100
                        : 0;
                    ?>

                    <div>
                        <div class="mh-report-status-line">
                            <span><?= esc($label) ?> (<?= (int)$count ?>)</span>
                            <strong>
                                <?= number_format($percent, 2) ?>%
                            </strong>
                        </div>

                        <div class="mh-report-progress">
                            <span
                                style="width:<?= number_format($percent, 2, '.', '') ?>%"
                            ></span>
                        </div>
                    </div>

                <?php endforeach; ?>

            </div>

            <div class="mh-report-note">
                <strong>
                    <?= number_format($confirmedRate, 2) ?>%
                </strong>
                of bookings created in this period are
                currently confirmed or completed.
            </div>

        </section>

    </div>

    <div class="mh-report-note">
        Revenue is calculated from payment records with
        <strong>Successful</strong> status, using their payment dates.
        Bookings are counted using their booking creation dates.
        Security deposits are excluded. Other refunds are not deducted unless they are separately
        recorded and accounted for.
    </div>

    <?php endif; ?>

</div>

<?php if ($ready): ?>
<script src="../js/trend-chart.js?v=1" defer></script>
<?php endif; ?>

<?php end_page(); ?>
