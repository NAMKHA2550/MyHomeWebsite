<?php

function mh_booking_search_query(): array
{
    $keyword = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 150) : '';
    $date = is_string($_GET['date'] ?? null) ? substr(trim($_GET['date']), 0, 32) : '';
    $dateInvalid = $date !== '' && (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
        || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))
    );
    return [
        'keyword' => $keyword,
        'reference' => preg_match('/^(?:booking\s+)?#?\s*(\d+)$/iD', $keyword, $match) ? ltrim($match[1], '0') : null,
        'date' => $date,
        'date_invalid' => $dateInvalid,
        'query' => array_filter(['q' => $keyword, 'date' => $date], static fn($value) => $value !== ''),
    ];
}

function mh_booking_search_keyword_field(
    string $id,
    string $label,
    string $placeholder,
    string $value,
    array $records
): void {
    $accommodations = [];
    $bookings = [];
    foreach ($records as $record) {
        $name = trim((string)($record['accommodation_name'] ?? ''));
        if ($name !== '') {
            $accommodations[$name] = [
                'name' => $name,
                'district' => $record['district'] ?? '',
                'type' => $record['accommodation_type'] ?? '',
            ];
        }
        $bookingId = (int)($record['booking_id'] ?? 0);
        if ($bookingId > 0) {
            $bookings[$bookingId] = ['name' => 'Booking #' . $bookingId, 'details' => $name];
        }
    }
    $listId = $id . '-suggestions';
    $indexId = $id . '-index';
    $suggestions = array_merge(array_values($accommodations), array_values($bookings));
    ?>
    <div class="owner-search-field">
        <label for="<?= esc($id) ?>"><?= esc($label) ?></label>
        <div class="owner-suggestion-controls">
            <input id="<?= esc($id) ?>" type="search" name="q" maxlength="150" value="<?= esc($value) ?>"
                placeholder="<?= esc($placeholder) ?>" autocomplete="off"
                data-name-suggestions="<?= esc($listId) ?>" data-name-index="<?= esc($indexId) ?>"
                data-name-show-all="Clear text filter">
            <button type="button" class="mh-name-search-toggle" aria-label="Show booking and accommodation suggestions" hidden></button>
        </div>
        <ul class="owner-search-suggestions" id="<?= esc($listId) ?>" role="listbox"
            aria-label="Matching bookings and accommodations" hidden></ul>
    </div>
    <script type="application/json" id="<?= esc($indexId) ?>"><?= json_encode($suggestions,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
    <script src="../js/accommodation-name-search.js?v=20261210d" defer></script>
    <?php
}
