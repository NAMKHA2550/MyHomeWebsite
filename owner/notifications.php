<?php
require_once '../includes/owner_notifications.php';
require_once '../includes/layout.php';
$u=user('owner');
$id=(int)$u['user_id'];
$categories = [
    'all' => 'All',
    'unread' => 'Unread',
    'booking' => 'Reservations',
    'message' => 'Messages',
    'review' => 'Reviews',
    'promotion' => 'Promotions',
    'property_verification' => 'Property verification',
];
$category = $_GET['category'] ?? 'all';
if (!is_string($category) || !isset($categories[$category])) $category = 'all';
$search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 120) : '';
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$dateInvalid = $date !== '' && (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
    || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))
);
owner_notification_sync($id);
$items = $dateInvalid ? [] : owner_notification_items($id, 50, $category, $date, $search);
$nameSuggestions = owner_notification_name_suggestions($id);
$searchParams = array_filter(['q' => $search, 'date' => $date], static fn($value) => $value !== '');
begin_page('Notification Centre','owner',$u);
?>
<link rel="stylesheet" href="../css/owner-search.css?v=20261210d">
<section class="panel owner-notification-centre">
<form class="owner-search-bar owner-notification-search" method="get" role="search" aria-label="Search notifications">
    <input type="hidden" name="category" value="<?=esc($category)?>">
    <div class="owner-search-field notification-name-field">
        <label for="noticeSearch">Accommodation or guest name</label>
        <div class="owner-suggestion-controls">
            <input id="noticeSearch" type="search" name="q" maxlength="120" value="<?=esc($search)?>"
                placeholder="e.g. Padas Courtyard Hotel or Sakuya" autocomplete="off"
                data-name-suggestions="owner-notification-suggestions" data-name-index="owner-notification-names"
                data-name-show-all="Clear name filter">
            <button type="button" class="mh-name-search-toggle" aria-label="Show name suggestions" hidden></button>
        </div>
        <ul class="owner-search-suggestions" id="owner-notification-suggestions" role="listbox"
            aria-label="Matching accommodation and guest names" hidden></ul>
    </div>
    <div class="owner-search-field">
        <label for="noticeDate">Notification date</label>
        <input id="noticeDate" type="date" name="date" value="<?=esc($dateInvalid ? '' : $date)?>">
    </div>
    <button type="submit" class="owner-search-submit">Search</button>
</form>
<script type="application/json" id="owner-notification-names"><?= json_encode($nameSuggestions,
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
<?php foreach($items as $notice): ?>
<a class="owner-centre-item <?=empty($notice['is_read'])?'is-unread':''?>" href="<?=esc($notice['link'])?>" data-notification-id="<?=(int)$notice['notification_id']?>">
<span class="owner-centre-icon"><?= $notice['event_type'] === 'promotion' ? '🎟️' : myhome_notice_icon($notice['event_type']) ?></span><span class="owner-centre-text"><strong><?=esc($notice['title'])?></strong><small><?=esc($notice['created_at'])?><?php if ($notice['guest_name']): ?> · <?=esc($notice['guest_name'])?><?php endif; ?></small></span><span class="owner-centre-dot" aria-hidden="true"></span></a>
<?php endforeach; ?>
<p id="centreEmpty" class="muted" role="status" <?=$items?'hidden':''?>><?= $dateInvalid ? 'Enter a valid notification date.' : ($searchParams ? 'No notifications match your search.' : 'No notifications in this category.') ?></p>
</div>
</section>
<script>
(()=>{
const csrf=<?=json_encode(token())?>,endpoint='notification_action.php';
const items = [...document.querySelectorAll('#centreList .owner-centre-item')];
const unreadTab = <?=json_encode($category === 'unread')?>;
async function mark(action,id){const body=new URLSearchParams({csrf,action});if(id)body.set('notification_id',id);const response=await fetch(endpoint,{method:'POST',body,credentials:'same-origin'});if(!response.ok)throw Error('Unable to update notifications');return response.json()}
document.getElementById('centreMarkAll').addEventListener('click', async () => {
    try {
        await mark('all');
        for (const item of items) {
            item.classList.remove('is-unread');
            item.hidden = unreadTab;
        }
        if (unreadTab) document.getElementById('centreEmpty').hidden = false;
    } catch (error) {
        alert(error.message);
    }
});
items.forEach(a=>a.addEventListener('click',async e=>{e.preventDefault();try{await mark('one',a.dataset.notificationId)}catch(err){console.error(err)}window.location.href=a.href}));
})();
</script>
<?php end_page(); ?>
