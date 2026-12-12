<?php

require_once __DIR__ . '/../includes/owner_calendar.php';
require_once __DIR__ . '/../includes/layout.php';

$u = user('owner');
$id = (int)$u['user_id'];
$properties = owner_calendar_properties($id);
$selected = (int)($_GET['property'] ?? 0);
if (!in_array($selected, array_map('intval', array_column($properties, 'accommodation_id')), true)) {
    $selected = 0;
}
$month = $_GET['month'] ?? '';
if (!is_string($month) || !preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $month)) {
    $month = date('Y-m');
}
$start = new DateTimeImmutable($month . '-01');
$prev = $start->modify('-1 month')->format('Y-m');
$next = $start->modify('+1 month')->format('Y-m');
begin_page('Availability Calendar', 'owner', $u);
?>
<div class="panel owner-calendar-panel">
    <form method="get" class="owner-filter" id="ownerCalendarFilter" aria-label="Filter calendar">
        <label>Accommodation
            <select name="property">
                <option value="0">All properties</option>
                <?php foreach ($properties as $property): ?>
                    <option value="<?=(int)$property['accommodation_id']?>" <?=$selected === (int)$property['accommodation_id'] ? 'selected' : ''?>><?=esc($property['accommodation_name'])?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Month <input type="month" name="month" value="<?=esc($month)?>" required></label>
        <noscript><button type="submit">Apply</button></noscript>
    </form>
    <nav class="owner-calendar-navigation" aria-label="Calendar months">
        <a href="?month=<?=$prev?>&amp;property=<?=$selected?>">← Previous</a>
        <h2><?=esc($start->format('F Y'))?></h2>
        <a href="?month=<?=$next?>&amp;property=<?=$selected?>">Next →</a>
    </nav>
    <div class="owner-calendar-scroll" role="region" aria-label="Monthly booking calendar" tabindex="0">
        <?php owner_calendar_grid($id, $start, $properties, $selected); ?>
    </div>
    <p class="muted">A calendar cell shows booking dates, not guaranteed availability. Hotel room-type inventory and owner-blocked dates require additional inventory records; do not use this view alone to accept bookings.</p>
</div>
<script>
document.getElementById('ownerCalendarFilter').addEventListener('change', event => {
    const form = event.currentTarget;
    if (form.elements.month.value) form.requestSubmit();
});
</script>
<?php end_page(); ?>
