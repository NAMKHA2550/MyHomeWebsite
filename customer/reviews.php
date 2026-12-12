<?php
require_once __DIR__ . '/_portal.php';
require_once __DIR__.'/../includes/stay_completion.php';
require_once __DIR__.'/../includes/booking_search.php';
$fields=['rating'=>'Overall rating','cleanliness'=>'Cleanliness','facilities'=>'Facilities','location'=>'Location','service'=>'Service','comfort'=>'Comfort'];
$error='';
// Execute writes on the same connection as the transaction and check failures.
function myhome_review_write($conn, $sql, $types, $values) {
 $stmt=$conn->prepare($sql);
 if (!$stmt) throw new RuntimeException($conn->error);
 try {
  if (!$stmt->bind_param($types,...$values) || !$stmt->execute()) throw new RuntimeException($stmt->error);
 } finally { $stmt->close(); }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
 check_token(); $conn->begin_transaction();
 try {
  if (($_POST['action']??'')==='create') {
   $bookingId=(int)($_POST['booking_id']??0);
   $b=stay_rows("SELECT b.booking_id,b.accommodation_id FROM bookings b JOIN booking_checkout_confirmations c ON c.booking_id=b.booking_id WHERE b.booking_id=? AND b.customer_id=? AND b.booking_status IN ('Completed','Confirmed') AND c.customer_confirmed_at IS NOT NULL FOR UPDATE",'ii',[$bookingId,$uid])[0]??null;
   if (!$b || stay_review_deleted($bookingId) || stay_rows('SELECT review_id FROM reviews WHERE booking_id=?','i',[$bookingId])) throw new RuntimeException('This booking is not eligible for a review.');
   $v=[]; foreach($fields as $key=>$label){$n=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT);if($n===false||$n<1||$n>5)throw new RuntimeException('Choose all six ratings.');$v[]=$n;}
   $comment=trim((string)($_POST['comment']??''));if((function_exists('mb_strlen')?mb_strlen($comment,'UTF-8'):preg_match_all('/./us',$comment))>2000)throw new RuntimeException('Comment is too long.');
   myhome_review_write($conn,'INSERT INTO reviews (booking_id,customer_id,accommodation_id,rating,review_comment,review_date) VALUES (?,?,?,?,?,NOW())','iiiis',[$bookingId,$uid,(int)$b['accommodation_id'],$v[0],$comment]);
   $newId=(int)$conn->insert_id;
   myhome_review_write($conn,'INSERT INTO review_category_scores(review_id,cleanliness,facilities,location,service,comfort) VALUES(?,?,?,?,?,?)','iiiiii',[$newId,...array_slice($v,1)]);
  } else {
  $id=(int)($_POST['review_id']??0);
  $r=stay_rows('SELECT * FROM reviews WHERE review_id=? AND customer_id=? FOR UPDATE','ii',[$id,$uid])[0]??null;
  if (!$r) throw new RuntimeException('Review not found.');
  if (($_POST['action']??'')==='delete') {
   stay_execute('INSERT INTO deleted_booking_reviews(booking_id) VALUES(?)','i',[(int)$r['booking_id']]);
   stay_execute('DELETE FROM review_category_scores WHERE review_id=?','i',[$id]);
   stay_execute('DELETE FROM reviews WHERE review_id=? AND customer_id=?','ii',[$id,$uid]);
  } elseif (($_POST['action']??'')==='update') {
   $v=[]; foreach($fields as $key=>$label){$n=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT);if($n===false||$n<1||$n>5)throw new RuntimeException('Choose all six ratings.');$v[]=$n;}
   $comment=trim((string)($_POST['comment']??''));if((function_exists('mb_strlen')?mb_strlen($comment,'UTF-8'):preg_match_all('/./us',$comment))>2000)throw new RuntimeException('Comment is too long.');
   // Older databases may not have the optional updated_at column.
   $editedColumn=array_key_exists('updated_at',$r)?',updated_at=NOW()':'';
   myhome_review_write($conn,'UPDATE reviews SET rating=?,review_comment=?'.$editedColumn.' WHERE review_id=? AND customer_id=?','isii',[$v[0],$comment,$id,$uid]);
   myhome_review_write($conn,'INSERT INTO review_category_scores(review_id,cleanliness,facilities,location,service,comfort) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE cleanliness=VALUES(cleanliness),facilities=VALUES(facilities),location=VALUES(location),service=VALUES(service),comfort=VALUES(comfort)','iiiiii',[$id,...array_slice($v,1)]);
  } else throw new RuntimeException('Invalid action.');
  }
  $conn->commit();header('Location: /myhomewebsite/customer/reviews.php?tab=mine&saved=1',true,303);exit;
 } catch(Throwable $e){$conn->rollback();error_log('[MyHome review] '.$e->getMessage());$error='Unable to save the review. Please check the PHP error log for the exact reason.';}
}
$rows=customer_rows('SELECT r.*,a.accommodation_name,a.district,a.accommodation_type FROM reviews r JOIN accommodations a ON a.accommodation_id=r.accommodation_id WHERE r.customer_id=? ORDER BY r.review_date DESC','i',[$uid]);
$eligible=[];$scores=[];
if(stay_ready()){
 $eligible=stay_rows("SELECT b.booking_id,a.accommodation_name,a.district,a.accommodation_type,b.check_in,b.check_out FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id JOIN booking_checkout_confirmations c ON c.booking_id=b.booking_id LEFT JOIN reviews r ON r.booking_id=b.booking_id WHERE b.customer_id=? AND b.booking_status IN ('Completed','Confirmed') AND c.customer_confirmed_at IS NOT NULL AND r.review_id IS NULL ORDER BY b.check_out DESC",'i',[$uid]);
 $eligible=array_filter($eligible,fn($b)=>!stay_review_deleted((int)$b['booking_id']));
 foreach(stay_rows('SELECT cs.* FROM review_category_scores cs JOIN reviews r ON r.review_id=cs.review_id WHERE r.customer_id=?','i',[$uid]) as $score)$scores[(int)$score['review_id']]=$score;
}
$mine=($_GET['tab']??'')==='mine'||($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')!=='create');
$search = mh_booking_search_query();
$reviewRecords = $mine ? $rows : $eligible;
$matchingRecords = array_filter($reviewRecords, static fn($record) =>
    $search['keyword'] === ''
    || $search['reference'] === (string)($record['booking_id'] ?? '')
    || mb_stripos($record['accommodation_name'], $search['keyword']) !== false
);
$queueUrl = myhome_url('customer/reviews.php');
$mineUrl = $queueUrl . '?tab=mine';
$searchQuery = $search['keyword'] === '' ? '' : http_build_query(['q' => $search['keyword']]);
begin_page('My Reviews & Ratings','customer',$u);
?>
<link rel="stylesheet" href="../css/guest-page-tabs.css?v=1">
<link rel="stylesheet" href="../css/owner-search.css?v=20261210f">
<style>
.rv-search { margin-bottom: 18px; }
@media (max-width: 650px) {
    .rv-search { position: relative; }
    .rv-search .owner-search-field { position: static; }
    .rv-search .owner-search-suggestions { inset-inline: 16px; }
}
.rv-btn{display:inline-block;border:1px solid #142747;border-radius:9px;padding:10px 18px;color:#142747;background:white;text-decoration:none;cursor:pointer;font:600 13px Inter,Arial,sans-serif}.rv-primary{background:#142747;color:white}.rv-card{background:white;border:1px solid #e5e8ed;border-radius:16px;padding:24px;margin:14px 0;color:#142747}.rv-card h3{margin:0 0 10px}.rv-stars{color:#b88618;font-size:20px}.rv-reply{background:#f3f3f3;padding:14px;border-radius:10px;margin:14px 0}.rv-actions{display:flex;justify-content:flex-end;gap:10px;border-top:1px solid #eee;padding-top:14px;margin-top:16px}.rv-delete{color:#a33;border-color:#a33}.rv-dialog{border:0;border-radius:18px;padding:25px;width:min(480px,90vw);color:#142747;max-height:85vh;overflow:auto}.rv-dialog::backdrop{background:#0a0f1c99;backdrop-filter:blur(4px)}.rv-field{display:flex;justify-content:space-between;align-items:center;margin:12px 0}.rv-dialog textarea{width:100%;box-sizing:border-box;border:1px solid #ccc;border-radius:8px;padding:10px}.rv-dialog select{padding:7px;border-radius:8px}.rv-muted{color:#65748a;font-size:13px}

.rv-rating-field{border:0;padding:0;min-width:0;display:flex;align-items:center;justify-content:space-between;gap:12px;position:relative;min-height:40px;padding-left:135px;box-sizing:border-box}.rv-rating-field legend{position:absolute;left:0;top:50%;transform:translateY(-50%);padding:0;font-weight:600;font-size:14px}.rv-star-options{display:flex;flex-direction:row-reverse;justify-content:flex-start;gap:3px;margin-left:auto;position:relative}.rv-star-options input,.rv-sr-only{position:absolute;width:1px;height:1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap}.rv-star-options label{font-size:30px;line-height:1.2;color:#c8ced7;cursor:pointer;padding:2px;display:block}.rv-star-options input:checked~label{color:#b88618}.rv-star-options:hover label{color:#c8ced7}.rv-star-options label:hover,.rv-star-options label:hover~label{color:#b88618}.rv-star-options input:focus-visible+label{outline:2px solid #142747;border-radius:4px}.rv-dialog textarea{margin-top:6px}@media(max-width:420px){.rv-rating-field{padding-left:105px}.rv-star-options label{font-size:24px;padding:1px}}
.rv-review-queue-card {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 4px 16px;
}
.rv-review-queue-card h3 {
    margin: 0;
    overflow-wrap: anywhere;
}
.rv-review-queue-card .rv-write {
    justify-self: end;
    white-space: nowrap;
}
.rv-review-queue-card .rv-muted {
    grid-column: 1 / -1;
    margin: 0;
}
@media (max-width: 480px) {
    .rv-review-queue-card { gap: 8px 10px; padding: 16px; }
    .rv-review-queue-card .rv-write { padding-inline: 10px; }
}
.rv-btn.rv-write{background:#29394f;color:#fff;border-color:#29394f}.rv-btn.rv-write:hover{background:#40536b;border-color:#40536b;color:#fff}

.rv-polished{width:min(470px,calc(100vw - 32px));box-sizing:border-box;padding:26px;max-height:90vh;position:fixed;font-family:Inter,Arial,sans-serif}.rv-polished h2{font-family:Fraunces,Georgia,serif;font-size:27px;margin:8px 0;color:#142747}.rv-kicker{font-size:10px;letter-spacing:1.6px;font-weight:700;color:#65748a}.rv-close{position:absolute;right:16px;top:12px;border:0;background:transparent;color:#65748a;font-size:26px;cursor:pointer}.rv-stay{display:flex;align-items:center;gap:12px;background:#f3f4f6;border-radius:12px;padding:12px;margin:16px 0}.rv-stay-icon{display:grid;place-items:center;background:#e4e8ee;border-radius:9px;width:42px;height:42px;font-size:26px}.rv-polished .rv-overall{display:flex;flex-direction:column;align-items:center;padding:15px 0;background:#fffaf0;border:1px solid #f2e5c7;border-radius:12px;gap:5px;margin:12px 0}.rv-polished .rv-overall legend{position:static;transform:none;float:left;width:100%;text-align:center;padding:0;margin-bottom:6px}.rv-polished .rv-overall .rv-star-options{margin:auto}.rv-polished .rv-overall .rv-star-options label{font-size:37px}.rv-rating-text{color:#946b17;font-size:13px;font-weight:600}.rv-section{font-weight:700;font-size:14px;margin:18px 0 8px}.rv-polished .rv-rating-field:not(.rv-overall){margin:4px 0;min-height:34px}.rv-polished .rv-rating-field:not(.rv-overall) label{font-size:25px}.rv-comment-label{display:block;font-size:13px;font-weight:600;margin-top:15px}.rv-comment-label span{float:right;color:#65748a;font-weight:400}.rv-polished textarea{font:400 13px Inter,Arial,sans-serif;resize:vertical;min-height:72px;border-color:#d7dce4}.rv-count{text-align:right;font-size:11px;color:#65748a}.rv-polished .rv-actions{flex-direction:column-reverse;border:0;padding-top:0;margin-top:12px;gap:6px}.rv-polished .rv-actions .rv-primary{width:100%;padding:12px}.rv-polished .rv-actions button[type=button]{border:0;color:#65748a;background:transparent}.rv-polished .rv-actions button:hover{opacity:.88}
</style>
<form class="owner-search-bar owner-record-search rv-search" method="get" role="search" aria-label="Search reviews">
    <?php if ($mine): ?><input type="hidden" name="tab" value="mine"><?php endif; ?>
    <?php mh_booking_search_keyword_field('reviewSearch', 'Accommodation name or booking number',
        'e.g. Padas Courtyard Hotel or #164', $search['keyword'], $reviewRecords); ?>
    <button class="owner-search-submit" type="submit">Search</button>
    <?php if ($searchQuery !== ''): ?>
        <a class="owner-search-clear" href="<?= esc($mine ? $mineUrl : $queueUrl) ?>">Clear search</a>
    <?php endif; ?>
</form>
<nav class="guest-page-tabs" aria-label="Review categories">
    <a <?= !$mine ? 'aria-current="page"' : '' ?> href="<?= esc($queueUrl . ($searchQuery === '' ? '' : '?' . $searchQuery)) ?>">To Review (<?= count($eligible) ?>)</a>
    <a <?= $mine ? 'aria-current="page"' : '' ?> href="<?= esc($mineUrl . ($searchQuery === '' ? '' : '&' . $searchQuery)) ?>">My Reviews (<?= count($rows) ?>)</a>
</nav>
<?php if($error):?><div class="rv-card" role="alert"><?=esc($error)?></div><?php elseif(isset($_GET['saved'])):?><div class="rv-card" role="status">Review changes saved successfully.</div><?php endif;?>
<?php if (!$matchingRecords && $searchQuery !== ''): ?>
    <div class="rv-card" role="status">No results match your search.</div>
<?php endif; ?>
<?php if(!$mine):?>
<?php foreach ($matchingRecords as $b): $bid = (int)$b['booking_id']; ?>
<article class="rv-card rv-review-queue-card">
    <h3><?=esc($b['accommodation_name'])?></h3>
    <button type="button" class="rv-btn rv-write" onclick="document.getElementById('write<?=$bid?>').showModal()">Write a Review</button>
    <p class="rv-muted">Booking #<?=$bid?> · <?=esc($b['check_in'])?> – <?=esc($b['check_out'])?></p>
</article>
<dialog class="rv-dialog rv-polished" id="write<?=$bid?>"><button type="button" class="rv-close" aria-label="Close" onclick="this.closest('dialog').close()">×</button><div class="rv-kicker">SHARE YOUR EXPERIENCE</div><h2>How was your stay?</h2><p class="rv-muted">Your feedback helps future guests find their perfect stay.</p><div class="rv-stay"><span class="rv-stay-icon" aria-hidden="true">⌂</span><div><strong><?=esc($b['accommodation_name'])?></strong><div class="rv-muted"><?=esc($b['check_in'])?> – <?=esc($b['check_out'])?></div></div></div><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="create"><input type="hidden" name="booking_id" value="<?=$bid?>"><?php foreach($fields as $k=>$label):?><?php if($k==='cleanliness'):?><div class="rv-section">Tell us a little more</div><?php endif;?><fieldset class="rv-field rv-rating-field <?=$k==='rating'?'rv-overall':''?>"><legend><?=esc($k==='rating'?'Rate your overall experience':$label)?></legend><div class="rv-star-options"><?php $current=0; for($n=5;$n>=1;$n--):?><input type="radio" name="<?=$k?>" id="new-star-<?=$bid?>-<?=$k?>-<?=$n?>" value="<?=$n?>" <?=$current===$n?'checked':''?> required><label for="new-star-<?=$bid?>-<?=$k?>-<?=$n?>" title="<?=$n?> out of 5"><span aria-hidden="true">★</span><span class="rv-sr-only"><?=$n?> out of 5</span></label><?php endfor;?></div><?php if($k==='rating'):?><output class="rv-rating-text" aria-live="polite">Select your rating</output><?php endif;?></fieldset><?php endforeach;?><label class="rv-comment-label">Share your thoughts <span>Optional</span><textarea placeholder="What did you enjoy? Anything we could improve?" name="comment" maxlength="2000" rows="4"></textarea></label><div class="rv-count" aria-live="polite">0/2000 characters</div><div class="rv-actions"><button type="button" class="rv-btn" onclick="this.closest('dialog').close()">Cancel</button><button class="rv-btn rv-primary">Submit Review</button></div></form></dialog>
<?php endforeach;?>
<?php if(!$eligible && $searchQuery === ''):?><div class="rv-card">No stays waiting for a review.</div><?php endif;?>
<?php else: foreach($matchingRecords as $r): $id=(int)$r['review_id'];$score=$scores[$id]??[];?>
<article class="rv-card"><h3><?=esc($r['accommodation_name'])?></h3><p class="rv-muted"><?php if (!empty($r['booking_id'])): ?>Booking #<?= (int)$r['booking_id'] ?> · <?php endif; ?><?=esc($r['review_date'])?><?=!empty($r['updated_at'])?' · Edited':''?></p><div class="rv-stars"><?=str_repeat('★',(int)$r['rating']).str_repeat('☆',5-(int)$r['rating'])?> <small><?=(int)$r['rating']?>/5</small></div><p><?=nl2br(esc($r['review_comment']??''))?></p><p class="rv-muted"><?php foreach($fields as $k=>$label):if($k!=='rating'&&isset($score[$k])):?><?=esc($label)?>: <?=(int)$score[$k]?>/5 · <?php endif;endforeach;?></p>
<?php if(!empty($r['owner_reply'])):?><div class="rv-reply"><strong>Property Owner Reply</strong><p><?=nl2br(esc($r['owner_reply']))?></p></div><?php endif;?>
<div class="rv-actions"><button class="rv-btn" onclick="document.getElementById('edit<?=$id?>').showModal()">Update Review</button><button class="rv-btn rv-delete" onclick="document.getElementById('delete<?=$id?>').showModal()">Delete Review</button></div></article>
<dialog class="rv-dialog rv-polished" id="edit<?=$id?>"><button type="button" class="rv-close" aria-label="Close" onclick="this.closest('dialog').close()">×</button><div class="rv-kicker">YOUR EXPERIENCE</div><h2>Update your review</h2><p class="rv-muted">You can change your ratings and share more about your stay.</p><div class="rv-stay"><span class="rv-stay-icon" aria-hidden="true">⌂</span><strong><?=esc($r['accommodation_name'])?></strong></div><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="update"><input type="hidden" name="review_id" value="<?=$id?>"><?php foreach($fields as $k=>$label):?><?php if($k==='cleanliness'):?><div class="rv-section">Tell us a little more</div><?php endif;?><fieldset class="rv-field rv-rating-field <?=$k==='rating'?'rv-overall':''?>"><legend><?=esc($k==='rating'?'Rate your overall experience':$label)?></legend><div class="rv-star-options"><?php $current=(int)($k==='rating'?$r['rating']:($score[$k]??0)); for($n=5;$n>=1;$n--):?><input type="radio" name="<?=$k?>" id="star-<?=$id?>-<?=$k?>-<?=$n?>" value="<?=$n?>" <?=$current===$n?'checked':''?> required><label for="star-<?=$id?>-<?=$k?>-<?=$n?>" title="<?=$n?> out of 5"><span aria-hidden="true">★</span><span class="rv-sr-only"><?=$n?> out of 5</span></label><?php endfor;?></div><?php if($k==='rating'):?><output class="rv-rating-text" aria-live="polite">Select your rating</output><?php endif;?></fieldset><?php endforeach;?><label class="rv-comment-label">Share your thoughts <span>Optional</span><textarea placeholder="What did you enjoy? Anything we could improve?" name="comment" maxlength="2000" rows="4"><?=esc($r['review_comment']??'')?></textarea></label><div class="rv-count" aria-live="polite">0/2000 characters</div><div class="rv-actions"><button type="button" class="rv-btn" onclick="this.closest('dialog').close()">Cancel</button><button class="rv-btn rv-primary">Save Changes</button></div></form></dialog>
<dialog class="rv-dialog" id="delete<?=$id?>"><h3>Delete this review?</h3><p>This review will be removed permanently. You cannot review this booking again.</p><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="review_id" value="<?=$id?>"><div class="rv-actions"><button type="button" class="rv-btn" onclick="this.closest('dialog').close()">Cancel</button><button class="rv-btn rv-delete">Delete Review</button></div></form></dialog>
<?php endforeach;if(!$rows && $searchQuery === ''):?><div class="rv-card">No reviews yet.</div><?php endif;endif;?>
<script>
document.querySelectorAll('.rv-polished').forEach(dialog=>{
 const form=dialog.querySelector('form'), comment=form.querySelector('textarea'), count=form.querySelector('.rv-count'), output=form.querySelector('.rv-rating-text');
 const refresh=()=>{const selected=form.querySelector('input[name="rating"]:checked');output.textContent=['Select your rating','Very poor','Poor','Average','Very good','Excellent!'][selected?Number(selected.value):0];count.textContent=comment.value.length+'/2000 characters';};
 form.addEventListener('change',refresh);comment.addEventListener('input',refresh);refresh();
});
</script>
<?php end_page(); ?>
