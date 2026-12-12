<?php

require_once __DIR__ . '/../includes/stay_completion.php';
require_once __DIR__ . '/../includes/booking_search.php';

function mh_guest_booking_keyword_matches(array $search, array $booking, string $note = ''): bool
{
    return $search['keyword'] === ''
        || $search['reference'] === (string)($booking['booking_id'] ?? '')
        || mb_stripos((string)($booking['accommodation_name'] ?? ''), $search['keyword']) !== false
        || mb_stripos($note, $search['keyword']) !== false;
}

function mh_guest_booking_date_matches(array $search, array $booking): bool
{
    if ($search['date_invalid']) return false;
    $date = $search['date'];
    return $date === ''
        || substr((string)($booking['booking_date'] ?? ''), 0, 10) === $date
        || (
            $date >= substr((string)($booking['check_in'] ?? ''), 0, 10)
            && $date <= substr((string)($booking['check_out'] ?? ''), 0, 10)
        );
}

function mh_guest_booking_card_progress(array $booking, bool $monthly): array
{
    [$status, $label, $reason] = stay_guest_progress($booking, $monthly);
    return match ($status) {
        'no-show' => ['expired', 'Expired', 'The check-in window has passed.'],
        'expired' => ['expired', 'Expired', 'Payment was not completed within 15 minutes.'],
        default => [$status, $label, $reason],
    };
}

function mh_guest_booking_search_bar(array $search, string $status, string $label, string $dateLabel, array $records): void
{
    ?>
    <link rel="stylesheet" href="../css/owner-search.css?v=20261210f">
    <form class="owner-search-bar owner-record-search guest-booking-search" method="get" role="search" aria-label="<?= esc($label) ?>">
        <input type="hidden" name="status" value="<?= esc($status) ?>">
        <?php mh_booking_search_keyword_field('guestRecordSearch', 'Accommodation name or booking number',
            'e.g. Padas Courtyard Hotel or #186', $search['keyword'], $records); ?>
        <div class="owner-search-field owner-record-search-narrow">
            <label for="guestRecordDate"><?= esc($dateLabel) ?></label>
            <input id="guestRecordDate" type="date" name="date" value="<?= esc($search['date_invalid'] ? '' : $search['date']) ?>">
        </div>
        <button class="owner-search-submit" type="submit">Search</button>
        <?php if ($search['query']): ?><a class="owner-search-clear" href="?status=<?= esc($status) ?>">Clear search</a><?php endif; ?>
    </form>
    <?php
}
