<?php
$statuses = mh_evidence_statuses();
unset($statuses['address_changed']);
$counts = array_fill_keys(array_keys($statuses), 0);
$search = is_string($_GET['evidence_q'] ?? null) ? mb_substr(trim($_GET['evidence_q']), 0, 120) : '';
$filter = $_GET['evidence_status'] ?? 'all';
if (!is_string($filter) || !isset($statuses[$filter])) {
    $filter = 'all';
}
$matching = [];
$suggestions = [];
foreach ($properties as $property) {
    $status = mh_evidence_status($property);
    $group = $status === 'address_changed' ? 'not_submitted' : $status;
    $counts[$group]++;
    if ($filter !== 'all' && $group !== $filter) {
        continue;
    }
    $suggestions[] = [
        'name' => $property['accommodation_name'],
        'district' => $property['district'],
        'type' => $property['accommodation_type'],
    ];
    $searchText = $property['accommodation_name'] . ' ' . $property['district'];
    if ($search === '' || mb_stripos($searchText, $search) !== false) {
        $matching[] = $property;
    }
}
$pages = max(1, (int)ceil(count($matching) / 10));
$page = filter_input(INPUT_GET, 'evidence_page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$page = min($page, $pages);
$params = array_filter([
    'property_id' => $propertyId ?: null,
    'evidence_q' => $search,
    'evidence_status' => $filter === 'all' ? '' : $filter,
], static fn($value) => $value !== null && $value !== '');
$filterParams = $params;
unset($filterParams['evidence_status']);
$pageUrl = static fn(int $number): string => 'business.php?' . http_build_query($params + ['evidence_page' => $number]) . '#property-verification-overview';
?>
<section class="unified-profile-card mh-evidence-overview" id="property-verification-overview" aria-labelledby="property-verification-title">
    <h2 id="property-verification-title">Property Verification Overview</h2>
    <dl class="mh-evidence-counts">
        <div><dt>Total accommodations</dt><dd><?= count($properties) ?></dd></div>
        <?php foreach ($statuses as $key => $label): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= $counts[$key] ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if ($properties): ?>
        <form method="get" action="business.php#property-verification-overview" class="owner-search-bar mh-evidence-search"
              role="search" aria-label="Search property verification">
            <?php if ($propertyId): ?><input type="hidden" name="property_id" value="<?= $propertyId ?>"><?php endif; ?>
            <?php if ($filter !== 'all'): ?><input type="hidden" name="evidence_status" value="<?= esc($filter) ?>"><?php endif; ?>
            <div class="owner-search-field">
                <label for="evidence-search">Accommodation name or district</label>
                <div class="owner-suggestion-controls">
                    <input type="search" id="evidence-search" name="evidence_q" maxlength="120"
                           placeholder="e.g. Coffee Valley Inn or Tenom" value="<?= esc($search) ?>" autocomplete="off"
                           data-name-suggestions="evidence-suggestions" data-name-index="evidence-suggestion-index"
                           data-name-show-all="Show all accommodations">
                    <button type="button" class="mh-name-search-toggle" aria-label="Show accommodation suggestions" hidden></button>
                </div>
                <ul class="owner-search-suggestions" id="evidence-suggestions" role="listbox"
                    aria-label="Matching accommodations" hidden></ul>
            </div>
            <button type="submit" class="owner-search-submit">Search</button>
        </form>
        <script type="application/json" id="evidence-suggestion-index"><?= json_encode($suggestions,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
        <script src="../js/accommodation-name-search.js?v=20261210d" defer></script>
        <nav class="mh-evidence-tabs" aria-label="Filter by verification status">
            <?php foreach (['all' => 'All properties'] + $statuses as $key => $label): ?>
                <?php $tabQuery = $key === 'all' ? $filterParams : $filterParams + ['evidence_status' => $key]; ?>
                <a href="business.php<?= $tabQuery ? '?' . esc(http_build_query($tabQuery)) : '' ?>#property-verification-overview"
                   <?= $filter === $key ? 'aria-current="page"' : '' ?>><?= esc($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!$matching): ?>
            <p role="status">No accommodations match this search and status.</p>
        <?php else: ?>
            <div class="mh-evidence-headings" aria-hidden="true">
                <span>Accommodation</span><span>Verification status</span><span>Action</span>
            </div>
            <ul class="mh-evidence-list" aria-label="Accommodation verification results">
                <?php foreach (array_slice($matching, ($page - 1) * 10, 10) as $property): ?>
                    <?php
                    $id = (int)$property['accommodation_id'];
                    $status = mh_evidence_status($property);
                    $action = match ($status) {
                        'rejected' => 'Resubmit',
                        'not_submitted' => 'Submit evidence',
                        default => 'View details',
                    };
                    $query = ['property_id' => $id, 'evidence_page' => $page] + $params;
                    ?>
                    <li>
                        <div>
                            <strong><?= esc($property['accommodation_name']) ?></strong>
                            <small><?= esc($property['district'] . ' · ' . $property['accommodation_type']) ?></small>
                            <?php if ($status === 'rejected' && $property['review_note']): ?>
                                <p class="mh-evidence-feedback"><strong>Admin feedback</strong> <?= esc($property['review_note']) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php mh_evidence_badge($status); ?>
                        <a class="mh-evidence-action" href="business.php?<?= esc(http_build_query($query)) ?>#property-evidence"
                           aria-label="<?= esc($action . ' for ' . $property['accommodation_name']) ?>"><?= esc($action) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($pages > 1): ?>
                <nav class="mh-evidence-pages" aria-label="Accommodation results pages">
                    <?php if ($page > 1): ?><a href="<?= esc($pageUrl($page - 1)) ?>">Previous</a><?php endif; ?>
                    <span>Page <?= $page ?> of <?= $pages ?></span>
                    <?php if ($page < $pages): ?><a href="<?= esc($pageUrl($page + 1)) ?>">Next</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
