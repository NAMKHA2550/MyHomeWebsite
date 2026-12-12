<?php
require_once '../includes/customer_notifications.php';
require_once '../includes/layout.php';

$u = user('customer');
$id = (int)$u['user_id'];
$categories = [
    'all' => 'All',
    'unread' => 'Unread',
    'booking' => 'Reservations',
    'message' => 'Messages',
    'review' => 'Reviews',
    'payment' => 'Payments',
];
$category = $_GET['category'] ?? 'all';
if (!is_string($category) || !isset($categories[$category])) $category = 'all';
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 120) : '';
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$dateInvalid = $date !== '' && (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
    || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))
);
customer_notification_sync($id);
$items = $dateInvalid ? [] : customer_notification_items($id, 50, $category, $date, $search);
$nameSuggestions = customer_notification_name_suggestions($id);
$searchParams = array_filter(['q' => $search, 'date' => $date], static fn($value) => $value !== '');
begin_page('Notification Centre', 'customer', $u);
?>
<link rel="stylesheet" href="../css/owner-search.css?v=20261210d">
<section class="panel owner-notification-centre">
<form class="owner-search-bar owner-notification-search" method="get" role="search" aria-label="Search notifications">
    <input type="hidden" name="category" value="<?=esc($category)?>">
    <div class="owner-search-field notification-name-field">
        <label for="noticeSearch">Accommodation or property owner name</label>
        <div class="owner-suggestion-controls">
            <input id="noticeSearch" type="search" name="q" maxlength="120" value="<?=esc($search)?>"
                placeholder="e.g. Padas Courtyard Hotel or sion" autocomplete="off"
                data-name-suggestions="guest-notification-suggestions" data-name-index="guest-notification-names"
                data-name-show-all="Clear name filter">
            <button type="button" class="mh-name-search-toggle" aria-label="Show name suggestions" hidden></button>
        </div>
        <ul class="owner-search-suggestions" id="guest-notification-suggestions" role="listbox"
            aria-label="Matching accommodation and property owner names" hidden></ul>
    </div>
    <div class="owner-search-field">
        <label for="noticeDate">Notification date</label>
        <input id="noticeDate" type="date" name="date" value="<?=esc($dateInvalid ? '' : $date)?>">
    </div>
    <button type="submit" class="owner-search-submit">Search</button>
</form>
<script type="application/json" id="guest-notification-names"><?= json_encode($nameSuggestions,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="../js/accommodation-name-search.js?v=20261210d" defer></script>
<div class="owner-notification-heading">
    <nav class="owner-notification-filters" aria-label="Filter notifications">
        <?php foreach($categories as $key => $label): ?>
            <a href="notifications.php?<?=esc(http_build_query(['category' => $key] + $searchParams))?>"
                <?= $key === $category ? 'aria-current="true"' : '' ?>><?=esc($label)?></a>
        <?php endforeach; ?>
    </nav>
    <div class="owner-notification-search-actions">
        <?php if ($searchParams): ?>
            <a href="notifications.php?category=<?=esc($category)?>">Clear search</a>
        <?php endif; ?>
        <button type="button" class="owner-mark-read" id="centreMarkAll">Mark all read</button>
    </div>
</div>
<div id="centreList">
    <?php foreach ($items as $notice): ?>
        <?php
        $icon = match ($notice['event_type']) {
            'booking', 'checkin' => '🗓️',
            'message' => '💬',
            'payment' => '💳',
            default => '⭐',
        };
        ?>
        <a class="owner-centre-item <?= empty($notice['is_read']) ? 'is-unread' : '' ?>"
            href="<?= esc($notice['link']) ?>" data-notification-id="<?= (int)$notice['notification_id'] ?>">
            <span class="owner-centre-icon" aria-hidden="true"><?= $icon ?></span>
            <span class="owner-centre-text">
                <strong><?= esc($notice['title']) ?></strong>
                <small><?= esc(mh_guest_date($notice['created_at']) . ' · ' . mh_guest_time($notice['created_at'])) ?></small>
            </span>
            <span class="owner-centre-dot" aria-hidden="true"></span>
        </a>
    <?php endforeach; ?>
    <p id="centreEmpty" class="muted" role="status" <?= $items ? 'hidden' : '' ?>>
        <?= $dateInvalid ? 'Enter a valid notification date.' : ($searchParams ? 'No notifications match your search.' : 'No notifications in this category.') ?>
    </p>
</div>
</section>
<script>
(() => {
    const csrf = <?= json_encode(token()) ?>;
    const unreadTab = <?= json_encode($category === 'unread') ?>;
    const items = document.querySelectorAll('#centreList .owner-centre-item');

    async function mark(action, id) {
        const body = new URLSearchParams({csrf, action});
        if (id) body.set('notification_id', id);
        const response = await fetch('notification_action.php', {method: 'POST', body, credentials: 'same-origin'});
        if (!response.ok) throw new Error('Unable to update notifications');
        const {unread} = await response.json();
        document.getElementById('ownerUnreadCount').textContent = unread;
    }

    document.getElementById('centreMarkAll').addEventListener('click', async () => {
        try {
            await mark('all');
            items.forEach(item => {
                item.classList.remove('is-unread');
                item.hidden = unreadTab;
            });
            document.querySelectorAll('#ownerNoticePanel .owner-notice-row').forEach(item => item.classList.remove('is-unread'));
            if (unreadTab) document.getElementById('centreEmpty').hidden = false;
        } catch (error) {
            alert(error.message);
        }
    });

    items.forEach(item => item.addEventListener('click', async event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        try {
            await mark('one', item.dataset.notificationId);
        } catch (error) {
            console.error(error);
        }
        window.location.href = item.href;
    }));
})();
</script>
<?php end_page(); ?>
