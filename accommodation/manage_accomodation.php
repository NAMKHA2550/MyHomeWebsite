<?php

ob_start(static function($html){return preg_replace('~(<head\b[^>]*>)~i', '$1<base href="../owner/">', $html, 1);});
require_once '../includes/accommodation_helpers.php';
require_once '../includes/layout.php';
require_once '../includes/property_evidence_display.php';
require_once '../includes/property_publication.php';

$u = user('owner');
$uid = (int)$u['user_id'];
$message = '';
$removalNotice = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    check_token();
    $id = (int)($_POST['id'] ?? 0);
    if (!property_row($id, $uid)) {
        http_response_code(404);
        exit('Property not found');
    }

    try {
        if (!mh_accommodation_enable_deletion($conn)) {
            throw new RuntimeException('Import sql/ACCOMMODATION_SOFT_DELETE.sql to enable accommodation deletion.');
        }
        $conn->begin_transaction();
        if (!mh_lock_verification_account($conn, $uid)) {
            $conn->rollback();
            header('Location: ../auth/login.php', true, 303);
            exit;
        }
        $delete = $conn->prepare(
            "UPDATE accommodations SET status='Unavailable', deleted_at=CURRENT_TIMESTAMP
             WHERE accommodation_id=? AND owner_id=? AND deleted_at IS NULL"
        );
        $delete->bind_param('ii', $id, $uid);
        $delete->execute();
        $deletedNow = $delete->affected_rows === 1;
        $delete->close();
        if ($deletedNow) {
            mh_cancel_publication($conn, $id);
        }
        $conn->commit();
        $message = 'Accommodation deleted. It is now unavailable.';
        $removalNotice = true;
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $message = 'Could not delete this accommodation. Please try again.';
    } catch (RuntimeException $e) {
        $message = $e->getMessage();
    }
}

$order = mh_accommodation_has_deleted_at($conn) ? '(a.deleted_at IS NOT NULL), a.deleted_at ASC, ' : '';
$hasPropertyEvidence = $conn->query("SHOW TABLES LIKE 'mh_property_verification'")->num_rows > 0;
$evidenceColumns = $hasPropertyEvidence ? ',pv.review_status,pv.submitted_address' : '';
$evidenceJoin = $hasPropertyEvidence ? ' LEFT JOIN mh_property_verification pv ON pv.accommodation_id=a.accommodation_id' : '';
if (mh_publication_ready($conn)) {
    $evidenceColumns .= ',pub.request_id AS pending_publication';
    $evidenceJoin .= ' LEFT JOIN mh_accommodation_publish_requests pub ON pub.accommodation_id=a.accommodation_id AND pub.ready_for_review=1';
}
$s=$conn->prepare('SELECT a.*'.$evidenceColumns.',(SELECT image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY is_cover DESC,image_id LIMIT 1) photo,(SELECT ROUND(AVG(rating),1) FROM reviews r WHERE r.accommodation_id=a.accommodation_id) avg_rating FROM accommodations a'.$evidenceJoin.' WHERE a.owner_id=? ORDER BY '.$order.'a.created_at DESC, a.accommodation_id DESC');$s->bind_param('i',$uid);$s->execute();$rows=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();

if (strcasecmp(trim((string)($u['email'] ?? '')), 'sion52120@gmail.com') === 0) {
    // Group the presentation copies on this page while retaining each listing ID in the database.
    $presentationProperties = [
        'padas courtyard hotel',
        'riverside haven residence',
        'dataran hijau homestay',
        'seri padas homestay',
    ];
    $groups = [];
    foreach ($rows as $index => $listing) {
        $name = strtolower(trim($listing['accommodation_name']));
        $address = strtolower(trim($listing['address']));
        if ($address === '' || !in_array($name, $presentationProperties, true)) {
            continue;
        }
        $key = serialize([$name, $address, strtolower(trim($listing['district'])), $listing['accommodation_type']]);
        $groups[$key][$index] = str_starts_with(ltrim((string)$listing['description']), 'Presentation listing.');
    }

    foreach ($groups as $members) {
        $copies = array_filter($members);
        if (!$copies || count($members) < 2 || count($members) - count($copies) > 1) {
            continue;
        }

        $selected = null;
        $selectedPriority = [];
        foreach ($members as $index => $isPresentationCopy) {
            $listing = $rows[$index];
            $current = empty($listing['deleted_at']);
            $approved = ($listing['review_status'] ?? '') === 'approved';
            $available = $listing['status'] === 'Available' && empty($listing['pending_publication']);
            $priority = [
                $current,
                $approved && $available,
                $available,
                $approved,
                $current && (bool)mh_owner_visible_campaign((int)$listing['accommodation_id']),
                !$isPresentationCopy,
            ];
            if ($selected === null || $priority > $selectedPriority) {
                $selected = $index;
                $selectedPriority = $priority;
            }
        }

        foreach ($members as $index => $_) {
            if ($index !== $selected) {
                unset($rows[$index]);
            }
        }
    }
    $rows = array_values($rows);
}

$published = count(array_filter($rows, fn($r) => $r['status'] === 'Available'));
begin_page('Your accommodations', 'owner', $u);
?>
<link rel="stylesheet" href="../css/owner-property-verification.css?v=20261212">
<link rel="stylesheet" href="../css/myhome-approved-discount.css?v=finalpink">
<link rel="stylesheet" href="../css/summary-cards.css?v=1">
<?php if($message):?><div class="<?= $removalNotice ? 'mh-accommodation-removal-notice' : 'error' ?>" role="<?= $removalNotice ? 'status' : 'alert' ?>"><?=esc($message)?></div><?php endif;?>
<div class="summary-card-grid" role="group" aria-label="Property totals">
    <div class="summary-card">Total properties<strong><?= count($rows) ?></strong></div>
    <div class="summary-card">Available<strong><?= $published ?></strong></div>
    <div class="summary-card">Unavailable<strong><?= count($rows) - $published ?></strong></div>
</div>
<?php
require_once __DIR__ . '/../customer/_saved_stay_search.php';
if ($rows) mh_saved_stay_search('propertyGrid', $rows, 'Search accommodations');
?>
<div class="ac-heading">
    <button type="button" id="arrangeToggle" class="arrange-toggle" aria-label="Rearrange accommodations" aria-pressed="false" title="Rearrange accommodations"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 7h20M2 17h20"/><circle cx="15" cy="7" r="3" fill="currentColor"/><circle cx="8" cy="17" r="3" fill="currentColor"/></svg></button><a class="button circle-add" href="../accommodation/add_accommodation.php" aria-label="Add accommodation" title="Add accommodation">+</a></div>
<p id="arrangeHelp" class="muted" hidden>Drag cards to rearrange, or use the Left and Right arrow keys on a focused card. Select Done to finish.</p><div class="ac-grid" id="propertyGrid" data-owner="<?=$uid?>"><?php foreach($rows as $a): $deleted = !empty($a['deleted_at']);?><article class="ac-card" data-saved-stay="<?=esc(mh_saved_stay_search_text($a))?>" data-stay-location="<?=esc($a['district'])?>" data-stay-type="<?=esc($a['accommodation_type'])?>" data-deleted="<?=$deleted ? '1' : '0'?>" data-id="<?=(int)$a['accommodation_id']?>"><a class="owner-card-link" href="../accommodation/accommodation.php?id=<?=(int)$a['accommodation_id']?>"><div class="ac-photo"><img src="<?=esc($a['photo']?'../'.$a['photo']:'../assets/images/stay-1.jpg')?>" alt=""><span class="ac-type"><?=esc($a['accommodation_type'])?></span><span class="ac-status" data-status="<?= !$deleted && !empty($a['pending_publication']) ? 'awaiting-approval' : esc(strtolower((string)$a['status'])) ?>"><?= !$deleted && !empty($a['pending_publication']) ? 'Awaiting approval' : esc($a['status']) ?></span><?php $ownerSale = $deleted ? null : mh_owner_visible_campaign((int)$a['accommodation_id']);if($ownerSale):?><span class="owner-sale-badge">
    On Sale – <?=esc((float)$ownerSale['discount_percent'])?>% OFF
</span><?php endif;?><div class="owner-proto-photo-title"><h3><?=esc($a['accommodation_name'])?></h3><small>⌖ <?=esc($a['district'])?></small></div></div><div class="ac-card-body">
<div class="ac-info">
<?php
$ownerOriginal = display_price($a);

if ($ownerSale):
    $percent = (float)$ownerSale['discount_percent'];
    $discounted = $ownerOriginal * (1 - $percent / 100);

    $tz = new DateTimeZone('Asia/Kuala_Lumpur');
    $today = new DateTimeImmutable('today', $tz);
    $expiry = new DateTimeImmutable(
        $ownerSale['valid_to'], $tz
    );

    $daysLeft = (int)$today->diff($expiry)->days + 1;
?>

<div class="owner-sale-details">

    <div class="owner-sale-prices">
        <del>
            <?=property_price_label($a)?>RM
            <?=number_format($ownerOriginal, 2)?>
        </del>

        <strong>
            <?=property_price_label($a)?>RM
            <?=number_format($discounted, 2)?>
        </strong>
    </div>

    <div class="owner-sale-expiry">
        <b>
            ◷ <?= $daysLeft === 1
                ? 'Ends today'
                : 'Ends in '.$daysLeft.' days' ?>
        </b>

        <small>
            Until <?=esc($ownerSale['valid_to'])?>
        </small>

        <?php if (!empty($ownerSale['weekends_only'])): ?>
            <small>Weekends only</small>
        <?php endif; ?>
    </div>

</div>

<?php else: ?>

<strong>
    <?=property_price_label($a)?>RM
    <?=number_format($ownerOriginal, 2)?>
</strong>

<span><?=$a['max_guests']?> guests</span>

<?php endif; ?>
</div>
</div>
</a>
<?php if (!$deleted && $hasPropertyEvidence): ?>
    <div class="mh-evidence-card-status">
        <a href="<?= esc(myhome_url('owner/business.php?property_id=' . (int)$a['accommodation_id'] . '#property-evidence')) ?>"
           aria-label="<?= esc('Property verification for ' . $a['accommodation_name']) ?>"><?php mh_evidence_badge(mh_evidence_status($a)); ?></a>
    </div>
<?php endif; ?>
<div class="card-actions"><?php if (!$deleted && ($a['review_status'] ?? null) !== 'pending'): ?><a href="../accommodation/edit_accommodation.php?id=<?=(int)$a['accommodation_id']?>" title="Edit accommodation" aria-label="Edit accommodation"><?=ui_icon('edit')?></a><?php endif; ?><a href="../reviews/owner.php?id=<?=(int)$a['accommodation_id']?>" title="Reviews and replies" aria-label="Reviews and replies"><?=ui_icon('reviews')?></a><?php if (!$deleted): ?><?php endif; ?></div><?php if (!$deleted): ?><form method="post" class="card-delete" data-property-name="<?=esc($a['accommodation_name'])?>"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="id" value="<?=(int)$a['accommodation_id']?>"><input type="hidden" name="action" value="delete"><button type="button" title="Delete accommodation" aria-label="Delete accommodation">×</button></form><?php endif; ?></article><?php endforeach;?></div><?php if(!$rows):?><div class="panel"><h2>Your first accommodation starts here</h2><p>Add property details and photos, then publish when ready.</p><a class="button circle-add" href="../accommodation/add_accommodation.php" aria-label="Add accommodation" title="Add accommodation">+</a></div><?php endif;?><style>

/* Active promotion badge */
html body .ac-grid .ac-photo .owner-sale-badge {
    position: absolute !important;
    left: 12px !important;
    bottom: 52px !important;
    z-index: 5 !important;
    background: #dceafe !important;
    color: #194b83 !important;
    border-radius: 20px !important;
    padding: 5px 10px !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    box-shadow: none !important;
}

/* Price and expiry information */
html body .ac-grid .owner-sale-details {
    display: flex !important;
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 10px !important;
}

html body .ac-grid .owner-sale-prices {
    display: flex !important;
    flex-direction: column !important;
    gap: 3px !important;
}

html body .ac-grid .owner-sale-prices del {
    color: #7A8190 !important;
    font-size: 11px !important;
}

html body .ac-grid .owner-sale-prices strong {
    color: #263649 !important;
    font-family: Inter, Arial, sans-serif !important;
    font-size: 15px !important;
    font-weight: 700 !important;
}

/* Promotion countdown */
html body .ac-grid .owner-sale-expiry {
    display: flex !important;
    flex-direction: column !important;
    border-left: 1px solid #DDE2E8 !important;
    padding-left: 10px !important;
    gap: 3px !important;
}

html body .ac-grid .owner-sale-expiry b {
    color: #C83D4B !important;
    font-size: 11px !important;
}

html body .ac-grid .owner-sale-expiry small {
    color: #64748B !important;
    font-size: 10px !important;
}

.delete-accommodation-dialog {
    width: min(440px, calc(100% - 32px));
    box-sizing: border-box;
    margin: auto;
    padding: 28px;
    border: 0;
    border-radius: 20px;
    background: #fff;
    color: #0a0f1c;
    text-align: center;
}
.delete-accommodation-dialog::backdrop { background: rgb(10 15 28 / 58%); }
.delete-accommodation-dialog .delete-brand { font-size: 1.3rem; font-weight: 800; }
.delete-accommodation-dialog .delete-brand span { color: #e88a42; }
.delete-accommodation-dialog h2 { margin: 16px 0 8px; }
.delete-accommodation-dialog p { overflow-wrap: anywhere; }
.delete-accommodation-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 20px; }
.delete-accommodation-dialog .delete-accommodation-cancel { background: #f1f4f8; color: #0a0f1c; }
.delete-accommodation-dialog .delete-accommodation-confirm { background: #b91c1c; color: #fff; }
</style>

<dialog id="deleteAccommodationDialog" class="delete-accommodation-dialog"
        aria-labelledby="deleteAccommodationTitle" aria-describedby="deleteAccommodationDescription">
    <div class="delete-brand">MyHome<span aria-hidden="true">●</span></div>
    <h2 id="deleteAccommodationTitle">Delete accommodation?</h2>
    <p id="deleteAccommodationDescription">
        Are you sure you want to delete <strong id="deleteAccommodationName"></strong>?
        It will become unavailable and you cannot publish it again.
    </p>
    <form method="dialog" class="delete-accommodation-actions">
        <button class="delete-accommodation-cancel" value="cancel" autofocus>Cancel</button>
        <button class="delete-accommodation-confirm" value="delete">Confirm delete</button>
    </form>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('deleteAccommodationDialog');
    const name = document.getElementById('deleteAccommodationName');
    let pendingForm = null;

    document.getElementById('propertyGrid').addEventListener('click', event => {
        const button = event.target.closest('.card-delete button');
        if (!button) return;
        const form = button.form;

        if (typeof dialog.showModal !== 'function') {
            if (window.confirm('Delete this accommodation? You cannot publish it again.')) {
                form.submit();
            }
            return;
        }

        pendingForm = form;
        name.textContent = form.dataset.propertyName;
        dialog.returnValue = 'cancel';
        dialog.showModal();
    });

    dialog.addEventListener('close', () => {
        const form = pendingForm;
        pendingForm = null;
        if (dialog.returnValue === 'delete' && form) form.submit();
    });
})();
</script>

<script src="../js/accommodation-arrange.js?v=20261211"></script>

<?php end_page();
