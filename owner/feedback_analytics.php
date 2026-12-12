<?php
require_once '../includes/accommodation_helpers.php';
require_once '../includes/layout.php';
require_once '../includes/feedback_analysis.php';
$u=user('owner');$uid=(int)$u['user_id'];$errors=[];$categories=feedback_categories();$catalog=feedback_issue_catalog();
$s=$conn->prepare('SELECT accommodation_id,accommodation_name FROM accommodations WHERE owner_id=? ORDER BY accommodation_name');$s->bind_param('i',$uid);$s->execute();$properties=$s->get_result()->fetch_all(MYSQLI_ASSOC);$propertyIds=array_map('intval',array_column($properties,'accommodation_id'));
$pid=(int)($_GET['property']??0);if($pid&&!in_array($pid,$propertyIds,true)){http_response_code(404);exit('Property not found');}
$period = (string)($_GET['period'] ?? 'current_month');
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur'));
$ranges = [
    'current_month' => [$today->format('Y-m-01'), $today->format('Y-m-d')],
    'month' => [$today->modify('first day of last month')->format('Y-m-d'), $today->modify('last day of last month')->format('Y-m-d')],
    'week' => [$today->modify('monday last week')->format('Y-m-d'), $today->modify('sunday last week')->format('Y-m-d')],
    'year' => [($today->format('Y')-1).'-01-01', ($today->format('Y')-1).'-12-31'],
];
if (!isset($ranges[$period]) && $period !== 'custom') $period = 'current_month';
if(isset($ranges[$period])){$_GET['from']=$ranges[$period][0];$_GET['to']=$ranges[$period][1];}
$from=(string)($_GET['from']??date('Y-m-01'));$to=(string)($_GET['to']??date('Y-m-d'));
foreach([$from,$to] as $value){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$d||$d->format('Y-m-d')!==$value){http_response_code(400);exit('Invalid date filter');}}
if($from>$to){http_response_code(400);exit('Start date must be before end date');}
$hasScores = $conn->query("SHOW TABLES LIKE 'review_category_scores'")->num_rows > 0;
$scoreColumns = $hasScores ? ', cs.cleanliness, cs.facilities, cs.location, cs.service, cs.comfort' : '';
$scoreJoin = $hasScores ? ' LEFT JOIN review_category_scores cs ON cs.review_id=r.review_id' : '';
$s = $conn->prepare("SELECT r.*, a.accommodation_name$scoreColumns
    FROM reviews r JOIN accommodations a ON a.accommodation_id=r.accommodation_id
    $scoreJoin WHERE a.owner_id=? ORDER BY r.review_date DESC");
$s->bind_param('i', $uid);
$s->execute();
$all = $s->get_result()->fetch_all(MYSQLI_ASSOC);
$s->close();
$reviews=array_values(array_filter($all,fn($r)=>(!$pid||(int)$r['accommodation_id']===$pid)&&substr($r['review_date'],0,10)>=$from&&substr($r['review_date'],0,10)<=$to));$stats=feedback_stats($reviews);
$recommendations=feedback_recommendations($all,$today,$pid);
begin_page('Feedback Analytics & Improvement Recommendations','owner',$u);
?>
<link rel="stylesheet" href="../css/feature-update.css?v=20261115">
<link rel="stylesheet" href="../css/owner-feedback-update.css?v=20261210c">
<p class="muted">Analyse guest feedback and discover recurring issues automatically.</p>
<form class="panel feedback-filter" method="get">
<div class="field"><label>Accommodation<select name="property"><option value="0">All my accommodation</option><?php foreach($properties as $pr):?><option value="<?=$pr['accommodation_id']?>" <?=$pid===(int)$pr['accommodation_id']?'selected':''?>><?=esc($pr['accommodation_name'])?></option><?php endforeach;?></select></label></div>
<div class="field"><label>Time period<select name="period"><option value="current_month" <?=$period==='current_month'?'selected':''?>>This month</option><option value="month" <?=$period==='month'?'selected':''?>>Last month</option><option value="week" <?=$period==='week'?'selected':''?>>Last week</option><option value="year" <?=$period==='year'?'selected':''?>>Last year</option><option value="custom" <?=$period==='custom'?'selected':''?>>Custom dates</option></select></label></div>
<div class="field"><label>From<input type="date" name="from" value="<?=esc($from)?>" required></label></div><div class="field"><label>To<input type="date" name="to" value="<?=esc($to)?>" required></label></div><button>Apply filters</button></form>
<div class="feedback-metrics">
<?php $average=$reviews?number_format(array_sum(array_column($reviews,'rating'))/count($reviews),1).' / 5':'No ratings';foreach(['Reviews in period'=>$stats['total'],'Average overall rating'=>$average,'Reviews with complaints'=>$stats['complaints'],'Smart recommendations (30 days)'=>count($recommendations)] as $label=>$value):?><div class="panel"><span><?=esc($label)?></span><strong><?=esc($value)?></strong></div><?php endforeach;?></div>
<section class="panel"><h2>Feedback by category</h2><p class="muted">Click a circle to see the reviews. Category scores of 4–5 are positive, 3 is neutral, and 1–2 count as complaints. Older reviews without category scores are grouped by their written comments.</p>
<?php if(!$reviews):?><p>No reviews for this selection. Try This month and check that the selected accommodation belongs to this owner account.</p><?php endif;?>
<div class="mh-category-circles">
<?php foreach($stats['categories'] as $key=>$values):$total=$values['mentions'];$positive=$total?100*$values['positive']/$total:0;$negative=$total?100*($values['positive']+$values['negative'])/$total:0;?>
<div class="mh-category"><strong><?=esc($categories[$key])?></strong><button type="button" class="mh-category-circle <?=$total?'':'mh-no-data'?>" data-category-open="<?=esc($key)?>" aria-expanded="false" aria-controls="category-<?=esc($key)?>" aria-label="Show <?=esc($categories[$key])?> reviews" style="--positive:<?=$positive?>%;--negative:<?=$negative?>%;<?=$total?'':'background:#d1d5db;'?>"><span><b><?=$total?></b><small>reviews</small></span></button><p><span class="mh-positive"><?=$values['positive']?> positive</span><br><span class="mh-negative"><?=$values['negative']?> complaints</span><br><span class="muted"><?=$values['neutral']?> neutral</span></p></div>
<?php endforeach;?></div>
<?php foreach($categories as $key=>$label):?><div id="category-<?=esc($key)?>" class="mh-category-reviews" hidden><h3><?=esc($label)?> reviews</h3>
<?php $found=false;foreach($reviews as $r):$classified=feedback_classify_review($r);if(!isset($classified['categories'][$key]))continue;$found=true;$sent=$classified['categories'][$key];?>
<article class="detail-review feedback-review">
    <div class="feedback-review-heading">
        <span><strong><?=esc($r['accommodation_name'])?></strong> · <?=esc(substr($r['review_date'],0,10))?> · <?php if (!empty($r[$key])): ?><?=(int)$r[$key]?> / 5 · <?php endif; ?> <?=!empty($sent['negative'])?'Complaint':(!empty($sent['positive'])?'Positive':'Neutral')?></span>
        <a class="feedback-reply-link" href="../reviews/owner.php?id=<?=(int)$r['accommodation_id']?>">Open reviews &amp; reply</a>
    </div>
    <p><?=nl2br(esc($r['review_comment']))?></p>
</article>
<?php endforeach;if(!$found):?><p>No reviews match this category in the selected period.</p><?php endif;?></div><?php endforeach;?>
</section>
<section class="panel"><h2>Improvement Recommendations</h2>
<?php if(!$recommendations):?><p>No recurring issues detected in the latest 30 days.</p><?php endif;?>
<?php foreach($recommendations as $rec):?>
<article class="mh-smart-recommendation">
<div class="mh-rec-heading"><h3><?=esc($catalog[$rec['issue']][1])?></h3><span class="mh-rec-priority <?=strtolower($rec['priority'])==='high'?'mh-rec-high':'mh-rec-medium'?>"><?=esc($rec['priority'])?> priority</span></div>
<p class="mh-rec-property"><?=esc($rec['property'])?> · <?=esc($categories[$catalog[$rec['issue']][0]])?></p>
<p class="mh-rec-count"><?=(int)$rec['count']?> complaints in the latest 30 days</p>
<div class="mh-rec-action"><strong>Recommended improvement</strong><p><?=esc(feedback_suggestion($rec['issue']))?></p></div>
<details><summary>View related guest reviews (<?=$rec['count']?>)</summary>
<?php foreach($rec['reviews'] as $r):?><article class="detail-review feedback-review">
    <div class="feedback-review-heading">
        <span><strong><?=esc(substr($r['review_date'],0,10))?></strong> · <?=(int)$r['rating']?> / 5</span>
        <a class="feedback-reply-link" href="../reviews/owner.php?id=<?=(int)$r['accommodation_id']?>">Open reviews &amp; reply</a>
    </div>
    <p><?=nl2br(esc($r['review_comment']))?></p>
</article><?php endforeach;?>
</details></article><?php endforeach;?></section>
<script>
document.querySelector('select[name="period"]').addEventListener('change',function(){for(const el of document.querySelectorAll('input[name="from"],input[name="to"]')){if(el.type==='date')el.closest('.field').hidden=this.value!=='custom';}});document.querySelector('select[name="period"]').dispatchEvent(new Event('change'));
document.querySelectorAll('[data-category-open]').forEach(button=>button.addEventListener('click',()=>{const target=document.getElementById('category-'+button.dataset.categoryOpen);const opening=target.hidden;document.querySelectorAll('.mh-category-reviews').forEach(el=>el.hidden=true);document.querySelectorAll('[data-category-open]').forEach(el=>el.setAttribute('aria-expanded','false'));target.hidden=!opening;button.setAttribute('aria-expanded',String(opening));if(opening)target.scrollIntoView({behavior:'smooth',block:'nearest'});}));
</script>
<style>
html body .account-page .mh-smart-recommendation{background:#fff!important;border:1px solid #dce4ec!important;border-radius:16px!important;padding:20px!important;margin:14px 0!important;color:#263649!important;box-shadow:none!important}
.mh-rec-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
html body .account-page .mh-rec-heading h3{font-family:Inter,Arial,sans-serif!important;font-size:16px!important;font-weight:650!important;margin:0!important;color:#263649!important}
html body .account-page .mh-rec-priority{font-size:12px!important;font-weight:600!important;padding:4px 10px;border-radius:999px;white-space:nowrap}
html body .account-page .mh-rec-high{color:#b4232c!important;background:#fee4e2!important}
html body .account-page .mh-rec-medium{color:#94620b!important;background:#fff1d6!important}
html body .account-page .mh-rec-property{color:#64748b!important;margin:10px 0!important}
html body .account-page .mh-rec-count{color:#c43d4b!important;margin:10px 0 16px!important}
.mh-rec-action{border-top:1px solid #e1e6ec;padding-top:16px;margin-bottom:12px}
.mh-rec-action p{margin:8px 0 0!important}
.mh-smart-recommendation summary{cursor:pointer;font-size:13px}

.account-body form.feedback-filter{display:flex!important;align-items:flex-end!important;gap:12px!important;flex-wrap:nowrap!important}
.account-body form.feedback-filter>.field{flex:1 1 0!important;min-width:0!important;margin:0!important;padding:0!important}
.account-body form.feedback-filter>.field[hidden]{display:none!important}
.account-body form.feedback-filter>.field>label{display:flex!important;flex-direction:column!important;gap:6px!important;margin:0!important}
.account-body form.feedback-filter input:not([type=hidden]),.account-body form.feedback-filter select{width:100%!important;height:44px!important;box-sizing:border-box!important;margin:0!important}
.account-body form.feedback-filter>button{flex:0 0 auto!important;height:44px!important;box-sizing:border-box!important;margin:0!important;align-self:flex-end!important;white-space:nowrap!important;transform:none!important}
@media(max-width:700px){.account-body form.feedback-filter{flex-wrap:wrap!important}.account-body form.feedback-filter>.field{flex:1 1 140px!important}}
</style>
<?php end_page(); ?>
