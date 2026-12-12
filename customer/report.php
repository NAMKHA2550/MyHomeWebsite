<?php
require_once '_insights.php';

$bookings = mh_customer_bookings();
$paid = array_filter(mh_customer_payments(), 'mh_paid');
$spent = array_sum(array_map('mh_amt', $paid));
$period = ($_GET['period'] ?? 'monthly') === 'weekly' ? 'weekly' : 'monthly';

$groups = [];
foreach ($paid as $payment) {
    $timestamp = strtotime($payment['payment_date'] ?? $payment['created_at'] ?? '');
    if (!$timestamp) continue;
    $date = new DateTimeImmutable(date('Y-m-d', $timestamp));
    $bucket = $date->modify($period === 'weekly' ? 'monday this week' : 'first day of this month')->format('Y-m-d');
    $groups[$bucket] = ($groups[$bucket] ?? 0) + mh_amt($payment);
}

$chartLabels = [];
$chartValues = [];
if ($groups) {
    ksort($groups);
    $latest = new DateTimeImmutable(array_key_last($groups));
    $unit = $period === 'weekly' ? 'week' : 'month';
    $start = max(new DateTimeImmutable(array_key_first($groups)), $latest->modify('-7 ' . $unit . 's'));
    for ($date = $start; $date <= $latest; $date = $date->modify('+1 ' . $unit)) {
        $chartLabels[] = $date->format($period === 'weekly' ? 'd M Y' : 'M Y');
        $chartValues[] = $groups[$date->format('Y-m-d')] ?? 0;
    }
}

$statuses = [];
$properties = [];
$party = [];
$nonCancelled = 0;
$upcoming = 0;
$today = strtotime('today');
foreach ($bookings as $booking) {
    $status = ucfirst(strtolower(trim((string)($booking['booking_status'] ?? ''))));
    $status = $status ?: 'Unknown';
    $statuses[$status] = ($statuses[$status] ?? 0) + 1;
    $name = $booking['accommodation_name'] ?? 'Accommodation';
    $properties[$name] = ($properties[$name] ?? 0) + 1;
    $group = match ((int)($booking['number_of_guests'] ?? 0)) {
        1 => 'Solo guest',
        2 => 'Couple / two guests',
        default => 'Group / family',
    };
    $party[$group] = ($party[$group] ?? 0) + 1;
    if (!in_array($status, ['Cancelled', 'Expired'], true)) {
        $nonCancelled += (float)$booking['total_price'];
    }
    if ($status === 'Confirmed' && strtotime($booking['check_in'] ?? '') >= $today) {
        $upcoming++;
    }
}
arsort($properties);
begin_page('My Travel Summary', 'customer', $u);
?>
<link rel="stylesheet" href="../css/trend-chart.css?v=1">
<link rel="stylesheet" href="../css/summary-cards.css?v=1">
<style>
.rs-card{background:white;border:1px solid #e5e9f1;border-radius:16px;padding:22px;margin:14px 0}
.rs-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.rs-insights > h2{margin:0 0 16px}
.rs-grid > .rs-card{margin:0}
.rs-muted{color:#71839e;font-size:13px}
.rs-row{display:flex;justify-content:space-between;gap:10px;border-bottom:1px solid #e8edf3;padding:10px 0}
.rs-trend-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.rs-trend-heading h2{margin:0}
.rs-btn{display:inline-block;padding:10px 14px;border-radius:7px;text-decoration:none;background:#edf3fc;color:#122849;margin:0 5px 0 0}
.rs-card .rs-btn[aria-current="true"]{background:#112849;color:#fff!important}
.rs-card,.rs-card h2,.rs-card h3,.rs-card p,.rs-row,.rs-row span,.rs-row strong{color:#29394f!important}
@media(max-width:800px){.rs-grid{grid-template-columns:1fr}}
</style>
<div class="summary-card-grid summary-card-grid--four" role="group" aria-label="Travel summary totals">
    <div class="summary-card">Total reservations<strong><?= count($bookings) ?></strong></div>
    <div class="summary-card">Total spent<strong>RM <?= number_format($spent, 2) ?></strong></div>
    <div class="summary-card">Completed stays<strong><?= $statuses['Completed'] ?? 0 ?></strong></div>
    <div class="summary-card">Upcoming stays<strong><?= $upcoming ?></strong></div>
</div>
<section class="rs-card" id="payment-trend" aria-labelledby="payment-trend-title">
    <div class="rs-trend-heading">
        <h2 id="payment-trend-title">Payment trend</h2>
        <nav aria-label="Payment trend period">
            <a class="rs-btn" href="?period=monthly#payment-trend" <?= $period === 'monthly' ? 'aria-current="true"' : '' ?>>Monthly</a>
            <a class="rs-btn" href="?period=weekly#payment-trend" <?= $period === 'weekly' ? 'aria-current="true"' : '' ?>>Weekly</a>
        </nav>
    </div>
    <p class="rs-muted">Successful payments grouped by payment date.</p>
    <?php if ($chartLabels): ?>
        <div class="mh-trend-scroll">
            <canvas class="mh-trend-canvas" role="img" data-trend-chart="<?= ucfirst($period) ?> payment trend"
                data-labels="<?= esc(json_encode($chartLabels)) ?>"
                data-values="<?= esc(json_encode($chartValues)) ?>"></canvas>
        </div>
        <script src="../js/trend-chart.js?v=1" defer></script>
    <?php else: ?>
        <p>No successful payments to chart yet.</p>
    <?php endif; ?>
</section>
<section class="rs-card rs-insights" aria-labelledby="travel-insights-title">
    <h2 id="travel-insights-title">Travel Insights</h2>
    <div class="rs-grid">
        <section class="rs-card">
            <h3>Your travel spending</h3>
            <p class="rs-muted">Based on confirmed payments, where available.</p>
            <div class="rs-row"><span>Confirmed spending</span><strong>RM <?= number_format($spent, 2) ?></strong></div>
            <div class="rs-row"><span>Non-cancelled booking value</span><strong>RM <?= number_format($nonCancelled, 2) ?></strong></div>
        </section>
        <section class="rs-card">
            <h3>Your favourite accommodations</h3>
            <p class="rs-muted">Ranked by booking frequency, not saved favourites.</p>
            <?php foreach (array_slice($properties, 0, 5, true) as $name => $count): ?>
                <div class="rs-row"><strong><?= esc($name) ?></strong><span><?= $count ?> booking(s)</span></div>
            <?php endforeach; ?>
            <?php if (!$properties): ?><p>No bookings yet.</p><?php endif; ?>
        </section>
        <section class="rs-card">
            <h3>Booking status breakdown</h3>
            <?php foreach ($statuses as $status => $count): ?>
                <div class="rs-row"><span><?= esc($status) ?></span><strong><?= $count ?></strong></div>
            <?php endforeach; ?>
        </section>
        <section class="rs-card">
            <h3>How you like to travel</h3>
            <p class="rs-muted">Group sizes inferred from reservation guest counts.</p>
            <?php foreach ($party as $name => $count): ?>
                <div class="rs-row"><span><?= esc($name) ?></span><strong><?= $count ?> booking(s)</strong></div>
            <?php endforeach; ?>
        </section>
    </div>
</section>
<?php end_page(); ?>
