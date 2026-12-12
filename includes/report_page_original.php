<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/booking_summary.php';
require_once __DIR__ . '/payment_status.php';
require_once __DIR__ . '/booking_search.php';
require_once __DIR__ . '/status_filters.php';

$role = basename(dirname($_SERVER['SCRIPT_FILENAME']));
$u = user($role);
$page = basename($_SERVER['SCRIPT_NAME']);
$report = $page === 'report.php';
$ownerHistory = $role === 'owner' && $page === 'history.php';
$search = $ownerHistory ? mh_booking_search_query() : [];
if ($ownerHistory) {
    mh_expire_pending_payments($conn, 'owner', (int)$u['user_id']);
}
$d = myhome_report($conn, $u, $role, $search);
$title = $report
    ? ($role === 'owner' ? 'Business performance report' : 'My travel insights')
    : ($role === 'owner' ? 'Reservation records' : 'My booking history');
$rows = $d['rows'];
if ($ownerHistory) {
    $categories = [
        'all' => 'All Bookings',
        'confirmed' => 'Confirmed',
        'pending' => 'Pending',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];
    $category = ($_GET['status'] ?? '') === 'expired' ? 'cancelled' : mh_selected_status($categories);
    if ($category !== 'all') {
        $rows = array_filter($rows, static function (array $row) use ($category): bool {
            return $category === match ($row['stay_state']) {
                'awaiting payment' => 'pending',
                default => $row['stay_state'],
            };
        });
    }
}
begin_page($title,$role,$u);
?>
<?php if ($ownerHistory): ?>
<link rel="stylesheet" href="../css/owner-record-status.css?v=20261210f">
<link rel="stylesheet" href="../css/owner-search.css?v=20261210f">
<?php endif; ?>
<div class="panel insights-panel<?= $ownerHistory ? ' owner-reservation-panel' : '' ?>">
<?php if (!$ownerHistory): ?>
    <div class="card-heading">
        <div>
            <span class="section-kicker"><?= $role==='owner'?'OWNER WORKSPACE · SABAH':'YOUR STAYS · SABAH' ?></span>
            <h2><?=esc($title)?></h2>
            <p class="muted"><?= $role==='owner'?'Understand reservations, guests and income for your own properties.':'Explore your stays, favourite places and booking activity.' ?></p>
        </div>
        <a class="button secondary" href="<?= $report?'history.php':'report.php' ?>"><?= $report?'Reservation / booking details':'View summary report' ?> →</a>
    </div>
<?php endif; ?>
<?php if(!$d['available']):?><div class="note"><?=esc($d['reason'])?> Please connect the Booking module.</div><?php else:?>
<?php if (!$ownerHistory): ?>
<div class="report-metrics" role="group" aria-label="Reservation totals">
    <div class="report-stat">Total reservations<strong><?= esc($d['total']) ?></strong></div>
    <div class="report-stat">Completed<strong><?= esc($d['completed']) ?></strong></div>
    <div class="report-stat">Cancelled<strong><?= esc($d['cancelled']) ?></strong></div>
    <div class="report-stat">Upcoming<strong><?= esc($d['upcoming']) ?></strong></div>
</div>
    <div class="report-total"><span><?= $role === 'owner' ? 'Confirmed payments received' : 'Confirmed payments made' ?></span><strong><?= mh_money($d['paid_amount']) ?></strong></div>
    <p class="muted" style="font-size:12px"><?= esc($d['note']) ?></p>
<?php endif; ?>
<?php if(!$report):?>
<?php if ($ownerHistory): ?>
    <form class="owner-search-bar owner-record-search owner-reservation-search" method="get" role="search" aria-label="Search reservations">
        <input type="hidden" name="status" value="<?= esc($category) ?>">
        <?php mh_booking_search_keyword_field('reservationKeyword', 'Booking number or accommodation name',
            'e.g. #188 or Padas Courtyard Hotel', $search['keyword'], $d['booking_search_records'] ?? []); ?>
        <div class="owner-search-field owner-record-search-narrow">
            <label for="reservationDate">Booking or stay date</label>
            <input id="reservationDate" type="date" name="date" value="<?= esc($search['date_invalid'] ? '' : $search['date']) ?>">
        </div>
        <button class="owner-search-submit" type="submit">Search</button>
        <?php if ($search['query']): ?>
            <a class="owner-search-clear" href="history.php?status=<?= esc($category) ?>">Clear search</a>
        <?php endif; ?>
    </form>
    <nav class="owner-reservation-filters" aria-label="Filter bookings">
        <?php foreach ($categories as $key => $label): ?>
            <a href="history.php?<?= esc(http_build_query(['status' => $key] + $search['query'])) ?>"
                <?= $key === $category ? 'aria-current="page"' : '' ?>><?= esc($label) ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
<h3><?= $role==='owner'?'Booking list':'Your accommodation bookings' ?></h3>
<?php if (!$rows): ?>
    <div class="note" role="status"><?php
        if (!empty($search['date_invalid'])) {
            echo 'Enter a valid booking or stay date.';
        } elseif (!empty($search['query']) || $d['rows']) {
            echo 'No reservations match these filters.';
        } else {
            echo 'No reservations yet. Your bookings will appear here once created.';
        }
    ?></div>
<?php else: ?>
<div class="table-scroll">
<table class="history-table<?= $role === 'owner' ? ' owner-reservation-table' : '' ?>">
    <thead><tr>
        <th scope="col"><?= $role === 'owner' ? 'Guest' : 'Accommodation' ?></th>
        <th scope="col"><?= $role === 'owner' ? 'Property / location' : 'Location / type' ?></th>
        <th scope="col" class="reservation-date">Check-in</th>
        <th scope="col" class="reservation-date">Check-out</th>
        <th scope="col">Guests</th>
        <th scope="col">Status</th>
        <?php if ($role !== 'owner'): ?>
            <th scope="col" class="reservation-amount">Booking value</th>
        <?php endif; ?>
        <th scope="col" class="reservation-amount"><?= $role === 'owner' ? 'Total paid' : 'Paid' ?></th>
        <?php if ($role === 'owner'): ?><th scope="col">Details</th><?php endif; ?>
    </tr></thead>
    <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><strong><?= esc($role === 'owner' ? $r['customer'] : $r['name']) ?></strong><br><small>#<?= esc($r['id']) ?></small></td>
            <td><?= esc($role === 'owner' ? $r['name'] : $r['location']) ?><br><small><?= esc($role === 'owner' ? $r['location'] : $r['type']) ?></small></td>
            <td class="reservation-date"><?= esc(mh_date($r['checkin'])) ?></td>
            <td class="reservation-date"><?= esc(mh_date($r['checkout'])) ?></td>
            <td><?= esc($r['guests'] ?? '—') ?></td>
            <td>
                <?php if ($role === 'owner'): ?>
                    <span class="status-pill owner-record-status" data-status="<?= esc($r['stay_state']) ?>"><?= esc($r['stay_label']) ?></span>
                    <?php if ($r['stay_note'] !== ''): ?>
                        <div class="owner-record-note"><?= esc($r['stay_note']) ?></div>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="status-pill"><?= esc(ucwords(str_replace('_', ' ', $r['status']))) ?></span>
                <?php endif; ?>
            </td>
            <?php if ($role !== 'owner'): ?>
                <td class="reservation-amount"><?= mh_money($r['amount']) ?></td>
            <?php endif; ?>
            <td class="reservation-amount">
                <?= mh_money($r['paid']) ?>
                <?php if ($role === 'owner' && $r['paid'] !== null): ?>
                    <div class="owner-record-note"><?= $r['paid_deposit'] > 0
                        ? 'Includes ' . mh_money($r['paid_deposit']) . ' deposit'
                        : 'No deposit charged' ?></div>
                <?php endif; ?>
            </td>
            <?php if ($role === 'owner'): ?>
                <td><a class="button reservation-details" href="booking_details.php?booking_id=<?= (int)$r['id'] ?>">View Details</a></td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php if ($ownerHistory): ?><p class="muted" style="font-size:12px"><?=esc($d['note'])?></p><?php endif; ?>

<?php endif;?>
<?php else:?>
<div class="insight-grid">
<section class="insight-card"><h3><?= $role==='owner'?'Financial overview':'Your travel spending' ?></h3><p class="muted">Based on confirmed payments, where available.</p><div class="insight-rows"><?php if($role==='owner'):?><?php foreach(['today'=>'Today','week'=>'This week','month'=>'This month','year'=>'This year'] as $k=>$label):?><div><span><?=esc($label)?></span><strong><?= $d['paid_available']?mh_money($d['periods'][$k]):'Not available' ?></strong></div><?php endforeach;?><?php else:?><div><span>Confirmed spending</span><strong><?=mh_money($d['paid_amount'])?></strong></div><div><span>Non-cancelled booking value</span><strong><?=mh_money($d['amount'])?></strong></div><?php endif;?></div></section>
<section class="insight-card"><h3><?= $role==='owner'?'Most booked properties':'Your favourite accommodations' ?></h3><p class="muted">Ranked by booking frequency, not saved favourites.</p><?php if(!$d['top']):?><p class="note">No booking activity yet.</p><?php else:?><?php foreach($d['top'] as $i=>$t):?><div class="rank-row"><span class="rank-number"><?=($i+1)?></span><div><strong><?=esc($t['name'])?></strong><small><?=esc($t['count'])?> booking(s)</small></div></div><?php endforeach;?><?php endif;?></section>
<section class="insight-card"><h3>Booking status breakdown</h3><?php if(!$d['status']):?><p class="note">No data yet.</p><?php else:?><?php foreach($d['status'] as $k=>$n):?><div class="insight-rows"><div><span><?=esc(ucwords(str_replace('_',' ',$k)))?></span><strong><?=esc($n)?></strong></div></div><?php endforeach;?><?php endif;?></section>
<section class="insight-card"><h3><?= $role==='owner'?'Guest group insights':'How you like to travel' ?></h3><p class="muted">Group sizes inferred from reservation guest counts, not sensitive guest demographics.</p><?php if(!$d['guest_counts']):?><p class="note">Guest-count data is not available yet.</p><?php else:?><?php arsort($d['guest_counts']);foreach($d['guest_counts'] as $label=>$n):?><div class="insight-rows"><div><span><?=esc($label)?></span><strong><?=esc($n)?> booking(s)</strong></div></div><?php endforeach;?><?php endif;?></section>
</div>
<?php if($role==='owner'):?><section class="insight-card" style="margin-top:18px"><h3>Monthly confirmed income</h3><p class="muted">Only successful payments are counted. Refunds are not yet deducted.</p><?php if(!$d['monthly']):?><div class="note">No dated successful payment records available yet.</div><?php else:?><div class="insight-rows"><?php foreach(array_slice($d['monthly'],-12,12,true) as $month=>$value):?><div><span><?=esc(date('M Y',strtotime($month.'-01')))?></span><strong><?=mh_money($value)?></strong></div><?php endforeach;?></div><?php endif;?></section><div class="note" style="margin-top:18px">Guest feedback and comments will appear here when the Review &amp; Rating module is connected. Avoid showing IC details or other sensitive identity information in reservation reports.</div><?php else:?><div class="note" style="margin-top:18px">Travel preferences can be edited under Stay Preferences. Recommendations will become available once linked with Accommodation Management.</div><?php endif;?>
<?php endif;?>
<?php endif;?></div>
<?php end_page(); ?>
