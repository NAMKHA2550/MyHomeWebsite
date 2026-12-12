<?php

function mh_saved_stay_search(string $gridId, array $rows, string $label = 'Search saved accommodations'): void
{
    $suggestions = array_map(static fn(array $stay) => [
        'name' => $stay['accommodation_name'],
        'district' => $stay['district'],
        'type' => $stay['accommodation_type'],
    ], $rows);
    $locations = array_unique(array_filter(array_column($suggestions, 'district')));
    $types = array_unique(array_filter(array_column($suggestions, 'type')));
    natcasesort($locations);
    natcasesort($types);
    ?>
    <link rel="stylesheet" href="../css/owner-search.css?v=20261210f">
    <style>
        .saved-stay-search { position: relative; margin-bottom: 16px; }
        html body.account-body .account-page form.owner-record-search.saved-stay-search select {
            color-scheme: light;
            background: #fff !important;
            color: #171717 !important;
        }
        html body.account-body .account-page form.owner-record-search.saved-stay-search select option {
            background: #fff !important;
            color: #171717 !important;
        }
        [data-saved-stay-search][hidden], [data-saved-stay][hidden] { display: none !important; }
        @media (max-width: 950px) {
            .saved-stay-search .saved-stay-keyword { flex-basis: 100%; position: static; }
            .saved-stay-search .owner-search-suggestions { inset-inline: 16px; }
        }
    </style>
    <form class="owner-search-bar owner-record-search saved-stay-search" role="search"
        aria-label="<?= esc($label) ?>" data-saved-stay-search="<?= esc($gridId) ?>" hidden>
        <div class="owner-search-field saved-stay-keyword">
            <label for="savedStaySearch">Accommodation name</label>
            <div class="owner-suggestion-controls">
                <input type="search" id="savedStaySearch" maxlength="150"
                    placeholder="e.g. Padas Courtyard Hotel" autocomplete="off"
                    data-name-suggestions="savedStaySuggestions" data-name-index="savedStayIndex"
                    data-name-location-filter="savedStayLocation" data-name-type-filter="savedStayType"
                    data-name-show-all="Clear name search">
                <button type="button" class="mh-name-search-toggle" aria-label="Show accommodation suggestions" hidden></button>
            </div>
            <ul class="owner-search-suggestions" id="savedStaySuggestions" role="listbox"
                aria-label="Matching saved accommodations" hidden></ul>
        </div>
        <div class="owner-search-field owner-record-search-narrow">
            <label for="savedStayLocation">Location</label>
            <select id="savedStayLocation" name="location">
                <option value="">All locations</option>
                <?php foreach ($locations as $location): ?>
                    <option value="<?= esc($location) ?>"><?= esc($location) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="owner-search-field owner-record-search-narrow">
            <label for="savedStayType">Accommodation type</label>
            <select id="savedStayType" name="type">
                <option value="">All types</option>
                <?php foreach ($types as $type): ?>
                    <option value="<?= esc($type) ?>"><?= esc($type) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="owner-search-submit">Search</button>
    </form>
    <p class="panel" id="savedStaySearchStatus" role="status" hidden><?= $gridId === 'propertyGrid'
        ? 'No accommodations match your search.' : 'No saved accommodations match your search.' ?></p>
    <script type="application/json" id="savedStayIndex"><?= json_encode($suggestions,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
    <script src="../js/saved-stay-search.js?v=3" defer></script>
    <script src="../js/accommodation-name-search.js?v=20261210e" defer></script>
    <?php
}

function mh_saved_stay_search_text(array $stay): string
{
    return implode(' ', [$stay['accommodation_name'], $stay['district'], $stay['address'], $stay['accommodation_type']]);
}
