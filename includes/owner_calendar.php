<?php

require_once __DIR__ . '/owner_data.php';

function owner_calendar_properties(int $ownerId): array
{
    return owner_rows(
        'SELECT accommodation_id, accommodation_name FROM accommodations WHERE owner_id=? ORDER BY accommodation_name',
        'i',
        [$ownerId]
    );
}

function owner_calendar_grid(int $ownerId, DateTimeImmutable $start, array $properties, int $selected = 0): void
{
    $params = [$ownerId, $start->modify('+1 month')->format('Y-m-d'), $start->format('Y-m-d')];
    if ($selected) $params[] = $selected;
    $bookings = owner_rows(
        "SELECT b.check_in, b.check_out, b.booking_status, a.accommodation_name, a.accommodation_id
         FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id
         WHERE a.owner_id=? AND b.booking_status IN ('Pending','Confirmed') AND b.check_in<? AND b.check_out>?"
         . ($selected ? ' AND a.accommodation_id=?' : '')
         . ' ORDER BY b.check_in, b.booking_id',
        $selected ? 'issi' : 'iss',
        $params
    );

    // Use the full property list to keep colors consistent in both views and under filtering.
    $propertyIds = array_map('intval', array_column($properties, 'accommodation_id'));
    sort($propertyIds, SORT_NUMERIC);
    $calendarColors = [];
    foreach ($propertyIds as $index => $propertyId) {
        $hue = ($index * 137 + 210) % 360;
        $lightness = 92 - 4 * (intdiv($index, 12) % 3);
        $calendarColors[$propertyId] = "--calendar-hue: $hue; --calendar-lightness: $lightness%";
    }
    $offset = (int)$start->format('N') - 1;
    $days = (int)$start->format('t');
    ?>
    <style>
    .owner-calendar .owner-calendar-event.property-event {
        background: hsl(var(--calendar-hue) 58% var(--calendar-lightness));
        color: #182a3e;
        border-inline-start: 3px solid hsl(var(--calendar-hue) 55% 38%);
    }
    </style>
    <div class="owner-calendar">
        <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $weekday): ?>
            <div class="owner-calendar-weekday"><?=$weekday?></div>
        <?php endforeach; ?>
        <?php for ($i = 0; $i < $offset; $i++): ?>
            <div class="owner-calendar-blank"></div>
        <?php endfor; ?>
        <?php for ($day = 1; $day <= $days; $day++):
            $date = sprintf('%s-%02d', $start->format('Y-m'), $day);
            $matches = array_filter($bookings, fn($booking) => $booking['check_in'] <= $date && $booking['check_out'] > $date);
            ?>
            <div class="owner-calendar-day">
                <strong><?=$day?></strong>
                <?php foreach ($matches as $booking):
                    $property = (int)$booking['accommodation_id'];
                    $label = esc($booking['accommodation_name'] . ' · ' . $booking['booking_status']);
                    ?>
                    <div class="owner-calendar-event property-event" data-property="<?=$property?>"
                         style="<?=esc($calendarColors[$property])?>" title="<?=$label?>"><?=$label?></div>
                <?php endforeach; ?>
            </div>
        <?php endfor; ?>
    </div>
    <?php
}
