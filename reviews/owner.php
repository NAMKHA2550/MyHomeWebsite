<?php

ob_start(static function ($html) {
    return preg_replace('~(<head\b[^>]*>)~i', '$1<base href="../owner/">', $html, 1);
});
require_once '../includes/accommodation_helpers.php';
require_once '../includes/layout.php';
require_once '../includes/status_filters.php';

$u = user('owner');
$uid = (int)$u['user_id'];
$id = (int)($_GET['id'] ?? 0);
$sort = ($_GET['sort'] ?? '') === 'oldest' ? 'oldest' : 'newest';
$order = $sort === 'oldest' ? 'ASC' : 'DESC';
$statuses = ['all' => 'All Reviews', 'awaiting-reply' => 'Awaiting Reply', 'replied' => 'Replied'];
$selectedStatus = mh_selected_status($statuses);
$filters = ['id' => $id, 'sort' => $sort];
$reviewQuery = http_build_query($filters + ['status' => $selectedStatus]);

if ($id && !property_row($id, $uid)) {
    http_response_code(404);
    exit('Property not found');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $reviewId = (int)($_POST['review_id'] ?? 0);
    if (!is_string($_POST['reply'] ?? null)) {
        http_response_code(400);
        exit('Invalid reply');
    }

    $reply = trim($_POST['reply']);
    if ($reply === '' || mb_strlen($reply) > 2000) {
        http_response_code(400);
        exit('Reply must contain 1 to 2000 characters');
    }

    $statement = $conn->prepare('UPDATE reviews r JOIN accommodations a ON a.accommodation_id=r.accommodation_id
        SET r.owner_reply=?, r.owner_reply_date=NOW() WHERE r.review_id=? AND a.owner_id=?');
    $statement->bind_param('sii', $reply, $reviewId, $uid);
    $statement->execute();
    $statement->close();

    // After replying from Awaiting Reply, show the saved reply under Replied.
    $redirectStatus = $selectedStatus === 'awaiting-reply' ? 'replied' : $selectedStatus;
    $redirectQuery = http_build_query($filters + ['status' => $redirectStatus]);
    header('Location: ../reviews/owner.php?' . $redirectQuery . '#review-' . $reviewId, true, 303);
    exit;
}

$reviewsSql = 'SELECT r.*, a.accommodation_name, u.full_name FROM reviews r
    JOIN accommodations a ON a.accommodation_id=r.accommodation_id
    JOIN users u ON u.user_id=r.customer_id WHERE a.owner_id=?'
    . ($id ? ' AND a.accommodation_id=?' : '')
    . " ORDER BY r.review_date $order, r.review_id $order";
$statement = $conn->prepare($reviewsSql);
if ($id) {
    $statement->bind_param('ii', $uid, $id);
} else {
    $statement->bind_param('i', $uid);
}
$statement->execute();
$reviews = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();
foreach ($reviews as &$review) {
    $review['has_reply'] = trim((string)($review['owner_reply'] ?? '')) !== '';
}
unset($review);
if ($selectedStatus !== 'all') {
    $reviews = array_filter($reviews, static fn(array $review): bool => $review['has_reply'] === ($selectedStatus === 'replied'));
}

require_once __DIR__ . '/../includes/stay_completion.php';
$categoryScores = [];
if (stay_ready()) {
    foreach (stay_rows('SELECT cs.* FROM review_category_scores cs JOIN reviews r ON r.review_id=cs.review_id
        JOIN accommodations a ON a.accommodation_id=r.accommodation_id WHERE a.owner_id=?', 'i', [$uid]) as $score) {
        $categoryScores[(int)$score['review_id']] = $score;
    }
}
$statement = $conn->prepare('SELECT accommodation_id, accommodation_name FROM accommodations
    WHERE owner_id=? ORDER BY accommodation_name');
$statement->bind_param('i', $uid);
$statement->execute();
$filterProperties = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$statement->close();

begin_page('Reviews & ratings', 'owner', $u);
?>
<link rel="stylesheet" href="../css/status-filters.css?v=1">
<section class="panel owner-review-filter-panel" aria-label="Accommodation and review date">
    <form method="get" action="../reviews/owner.php" id="reviewFilters">
        <input type="hidden" name="status" value="<?= esc($selectedStatus) ?>">
        <div class="grid owner-review-filter-fields">
            <div class="field">
                <label>Accommodation
                    <select name="id">
                        <option value="0">All my accommodations</option>
                        <?php foreach ($filterProperties as $property): ?>
                            <option value="<?= (int)$property['accommodation_id'] ?>"
                                <?= $id === (int)$property['accommodation_id'] ? 'selected' : '' ?>>
                                <?= esc($property['accommodation_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="field">
                <label>Review date
                    <select name="sort">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
                        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
                    </select>
                </label>
            </div>
        </div>
        <noscript><button type="submit">Filter reviews</button></noscript>
    </form>
</section>
<section class="panel owner-review-results" aria-label="Review results">
<?php mh_status_filter_bar($statuses, $selectedStatus, 'Filter reviews by reply status', $filters, '../reviews/owner.php'); ?>
<?php foreach ($reviews as $review): ?>
    <?php $reviewId = (int)$review['review_id']; $hasReply = $review['has_reply']; ?>
    <article class="owner-review-item" id="review-<?= $reviewId ?>">
        <h2><?= esc($review['accommodation_name']) ?></h2>
        <p class="muted"><?= esc($review['review_date']) ?></p>
        <strong><?= esc($review['full_name']) ?> · <?= str_repeat('★', (int)$review['rating']) ?></strong>
        <p><?= nl2br(esc($review['review_comment'])) ?></p>
        <?php if (isset($categoryScores[$reviewId])): ?>
            <p class="muted">
                <?php foreach (['cleanliness', 'facilities', 'location', 'service', 'comfort'] as $category): ?>
                    <?= esc(ucfirst($category)) ?>: <?= (int)$categoryScores[$reviewId][$category] ?>/5 ·
                <?php endforeach; ?>
            </p>
        <?php endif; ?>
        <div class="mh-reply" data-reply>
            <?php if ($hasReply): ?>
                <div data-published>
                    <strong>Property Owner's Response</strong>
                    <p><?= nl2br(esc($review['owner_reply'])) ?></p>
                    <div class="mh-reply-meta">
                        <small class="muted">Replied / updated: <?= esc($review['owner_reply_date'] ?? '') ?></small>
                        <button type="button" data-edit>Edit reply</button>
                    </div>
                </div>
            <?php endif; ?>
            <div data-editor <?= $hasReply ? 'hidden' : '' ?>>
                <form method="post" action="../reviews/owner.php?<?= esc($reviewQuery) ?>">
                    <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
                    <input type="hidden" name="review_id" value="<?= $reviewId ?>">
                    <div class="field">
                        <label for="review-reply-<?= $reviewId ?>">Your reply</label>
                        <textarea id="review-reply-<?= $reviewId ?>" name="reply" required maxlength="2000" rows="3"><?= esc($review['owner_reply'] ?? '') ?></textarea>
                    </div>
                    <button type="submit">Save reply</button>
                    <?php if ($hasReply): ?><button type="button" data-cancel>Cancel</button><?php endif; ?>
                </form>
            </div>
        </div>
    </article>
<?php endforeach; ?>
<?php if (!$reviews): ?>
    <p class="muted" role="status"><?= $selectedStatus === 'all' ? 'No guest reviews yet.' : 'No reviews match these filters.' ?></p>
<?php endif; ?>
</section>
<style>
html body.account-body .account-page .owner-review-filter-panel {
    padding: 14px clamp(14px, 2vw, 24px) !important;
}
.owner-review-filter-fields {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    gap: 12px;
}
html body.account-body .account-page .owner-review-filter-fields .field {
    min-width: 0;
    margin: 0;
}
.owner-review-filter-fields label,
.owner-review-filter-fields select {
    display: block;
    margin: 0;
}
html body.account-body .account-page .owner-review-filter-fields select {
    margin-top: 4px;
    min-height: 38px;
    padding-block: 7px;
}
.owner-review-results .owner-review-item {
    min-width: 0;
    overflow-wrap: anywhere;
    scroll-margin-top: 16px;
}
.owner-review-results .owner-review-item h2 {
    margin-top: 0;
}
.owner-review-results .owner-review-item + .owner-review-item {
    border-top: 1px solid #d6e0ea;
    padding-top: 20px;
    margin-top: 22px;
}
@media (max-width: 650px) {
    .owner-review-filter-fields {
        grid-template-columns: minmax(0, 1fr);
    }
}
.mh-reply{background:#e9edf2;border-left:3px solid #263649;border-radius:10px;padding:16px;margin-top:16px;overflow-wrap:anywhere}
.mh-reply-meta{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.mh-reply [hidden]{display:none!important}
.mh-reply button[data-cancel]{margin-left:8px}
</style>
<script>
const reviewFilters = document.getElementById('reviewFilters');
reviewFilters.addEventListener('change', () => reviewFilters.requestSubmit());

document.querySelectorAll('[data-reply]').forEach(box => {
    const edit = box.querySelector('[data-edit]');
    const cancel = box.querySelector('[data-cancel]');
    const published = box.querySelector('[data-published]');
    const editor = box.querySelector('[data-editor]');
    const form = editor.querySelector('form');
    edit?.addEventListener('click', () => {
        published.hidden = true;
        editor.hidden = false;
        form.querySelector('textarea').focus();
    });
    cancel?.addEventListener('click', () => {
        form.reset();
        editor.hidden = true;
        published.hidden = false;
        edit.focus();
    });
});
</script>
<?php end_page(); ?>
