<?php
require_once '../includes/accommodation_helpers.php';
require_once '../includes/layout.php';
require_once '../includes/feedback_analysis.php';
$u=user('owner');$uid=(int)$u['user_id'];$errors=[];$categories=feedback_categories();$catalog=feedback_issue_catalog();
$s=$conn->prepare('SELECT accommodation_id,accommodation_name FROM accommodations WHERE owner_id=? ORDER BY accommodation_name');$s->bind_param('i',$uid);$s->execute();$properties=$s->get_result()->fetch_all(MYSQLI_ASSOC);$propertyIds=array_map('intval',array_column($properties,'accommodation_id'));
$ready=feedback_improvement_ready();
if($_SERVER['REQUEST_METHOD']==='POST'){
 check_token();$mode=$_POST['action']??'';
 if(!$ready)$errors[]='Import FEEDBACK_AND_PROPERTY_UPDATE.sql first.';
 elseif($mode==='create'){
  $pid=(int)($_POST['accommodation_id']??0);$category=(string)($_POST['category']??'');$issue=(string)($_POST['issue_key']??'category');
  $title=trim((string)($_POST['title']??''));$assignee=trim((string)($_POST['assignee']??''));$target=(string)($_POST['target_date']??'');$notes=trim((string)($_POST['notes']??''));
  $date=DateTimeImmutable::createFromFormat('!Y-m-d',$target);
  if(!in_array($pid,$propertyIds,true)||!isset($categories[$category])||($issue!=='category'&&(!isset($catalog[$issue])||$catalog[$issue][0]!==$category))||mb_strlen($title)<3||mb_strlen($title)>200||mb_strlen($assignee)>120||mb_strlen($notes)>2000||!$date||$date->format('Y-m-d')!==$target||$target<date('Y-m-d'))$errors[]='Check the property, category, issue, action title and future target date.';
  if(!$errors){$s=$conn->prepare('INSERT INTO feedback_improvements(owner_id,accommodation_id,category,issue_key,title,assignee,target_date,notes) VALUES(?,?,?,?,?,?,?,?)');$s->bind_param('iissssss',$uid,$pid,$category,$issue,$title,$assignee,$target,$notes);$s->execute();}
 }elseif($mode==='update'){
  $iid=(int)($_POST['improvement_id']??0);$status=(string)($_POST['status']??'');$notes=trim((string)($_POST['notes']??''));
  if(!in_array($status,['Pending','In Progress','Completed'],true)||mb_strlen($notes)>2000)$errors[]='Choose a valid status and notes up to 2,000 characters.';
  if(!$errors){$s=$conn->prepare("UPDATE feedback_improvements f JOIN accommodations a ON a.accommodation_id=f.accommodation_id SET f.completed_at=CASE WHEN ?='Completed' THEN COALESCE(f.completed_at,NOW()) ELSE NULL END,f.status=?,f.notes=? WHERE f.improvement_id=? AND f.owner_id=? AND a.owner_id=?");$s->bind_param('sssiii',$status,$status,$notes,$iid,$uid,$uid);$s->execute();if(!$s->affected_rows){/* unchanged or unavailable action: do not disclose another owner's record */}}
 }else{$errors[]='Unknown action.';}
 if(!$errors){header('Location: feedback_analytics.php'.($_GET?'?'.http_build_query($_GET):''));exit;}
}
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
$actions=[];if($ready){$s=$conn->prepare('SELECT f.*,a.accommodation_name FROM feedback_improvements f JOIN accommodations a ON a.accommodation_id=f.accommodation_id WHERE f.owner_id=? AND a.owner_id=? ORDER BY f.created_at DESC');$s->bind_param('ii',$uid,$uid);$s->execute();$actions=array_values(array_filter($s->get_result()->fetch_all(MYSQLI_ASSOC),fn($r)=>!$pid||(int)$r['accommodation_id']===$pid));}
$open=count(array_filter($actions,fn($a)=>$a['status']!=='Completed'));
$reportMode=($_GET['report_mode']??'monthly')==='yearly'?'yearly':'monthly';
$reportMonth=(string)($_GET['report_month']??$today->format('Y-m'));
$reportYear=(string)($_GET['report_year']??date('Y'));
if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$reportMonth)||!preg_match('/^\d{4}$/D',$reportYear)){http_response_code(400);exit('Invalid report period');}
$reportPrefix=$reportMode==='yearly'?$reportYear:$reportMonth;
$reportReviews=array_values(array_filter($all,fn($r)=>(!$pid||(int)$r['accommodation_id']===$pid)&&str_starts_with($r['review_date'],$reportPrefix)));
$reportStats=feedback_stats($reportReviews);
begin_page('Feedback analytics & improvement tracker','owner',$u);
?>
<link rel="stylesheet" href="../css/feature-update.css?v=20261115">
<link rel="stylesheet" href="../css/owner-feedback-update.css">
<p class="muted">Find recurring complaints, record improvements and monitor later feedback.</p>
<?php foreach($errors as $error):?><p class="error" role="alert"><?=esc($error)?></p><?php endforeach;?>
<?php if(!$ready):?><p class="error">Import sql/FEEDBACK_AND_PROPERTY_UPDATE.sql into your existing MyHome database to enable the tracker.</p><?php endif;?>
<form class="panel feedback-filter" method="get">
<div class="field"><label>Accommodation<select name="property"><option value="0">All my accommodation</option><?php foreach($properties as $pr):?><option value="<?=$pr['accommodation_id']?>" <?=$pid===(int)$pr['accommodation_id']?'selected':''?>><?=esc($pr['accommodation_name'])?></option><?php endforeach;?></select></label></div>
<div class="field"><label>Time period<select name="period"><option value="current_month" <?=$period==='current_month'?'selected':''?>>This month</option><option value="month" <?=$period==='month'?'selected':''?>>Last month</option><option value="week" <?=$period==='week'?'selected':''?>>Last week</option><option value="year" <?=$period==='year'?'selected':''?>>Last year</option><option value="custom" <?=$period==='custom'?'selected':''?>>Custom dates</option></select></label></div>
<div class="field"><label>From<input type="date" name="from" value="<?=esc($from)?>" required></label></div><div class="field"><label>To<input type="date" name="to" value="<?=esc($to)?>" required></label></div><button>Apply filters</button></form>
<div class="feedback-metrics">
<?php $average=$reviews?number_format(array_sum(array_column($reviews,'rating'))/count($reviews),1).' / 5':'No ratings';foreach(['Reviews in period'=>$stats['total'],'Average overall rating'=>$average,'Reviews with complaints'=>$stats['complaints'],'Open actions (all dates)'=>$open] as $label=>$value):?><div class="panel"><span><?=esc($label)?></span><strong><?=esc($value)?></strong></div><?php endforeach;?></div>
<section class="panel"><h2>Feedback by category</h2><p class="muted">Click a circle to see the reviews. Category scores of 4–5 are positive, 3 is neutral, and 1–2 count as complaints. Older reviews without category scores are grouped by their written comments.</p>
<?php if(!$reviews):?><p>No reviews for this selection. Try This month and check that the selected accommodation belongs to this owner account.</p><?php endif;?>
<div class="mh-category-circles">
<?php foreach($stats['categories'] as $key=>$values):$total=$values['mentions'];$positive=$total?100*$values['positive']/$total:0;$negative=$total?100*($values['positive']+$values['negative'])/$total:0;?>
<div class="mh-category"><strong><?=esc($categories[$key])?></strong><button type="button" class="mh-category-circle <?=$total?'':'mh-no-data'?>" data-category-open="<?=esc($key)?>" aria-expanded="false" aria-controls="category-<?=esc($key)?>" aria-label="Show <?=esc($categories[$key])?> reviews" style="--positive:<?=$positive?>%;--negative:<?=$negative?>%;<?=$total?'':'background:#d1d5db;'?>"><span><b><?=$total?></b><small>reviews</small></span></button><p><span class="mh-positive"><?=$values['positive']?> positive</span><br><span class="mh-negative"><?=$values['negative']?> complaints</span><br><span class="muted"><?=$values['neutral']?> neutral</span></p></div>
<?php endforeach;?></div>
<?php foreach($categories as $key=>$label):?><div id="category-<?=esc($key)?>" class="mh-category-reviews" hidden><h3><?=esc($label)?> reviews</h3>
<?php $found=false;foreach($reviews as $r):$classified=feedback_classify_review($r);if(!isset($classified['categories'][$key]))continue;$found=true;$sent=$classified['categories'][$key];?>
<article class="detail-review"><strong><?=esc($r['accommodation_name'])?></strong> · <?=esc(substr($r['review_date'],0,10))?> · <?php if (!empty($r[$key])): ?><?=(int)$r[$key]?> / 5 · <?php endif; ?> <?=!empty($sent['negative'])?'Complaint':(!empty($sent['positive'])?'Positive':'Neutral')?><p><?=nl2br(esc($r['review_comment']))?></p><a href="reviews.php?id=<?=(int)$r['accommodation_id']?>">Open reviews &amp; reply</a></article>
<?php endforeach;if(!$found):?><p>No reviews match this category in the selected period.</p><?php endif;?></div><?php endforeach;?>
</section>
<section class="panel"><h2>Frequently reported issues</h2>
<form method="get" class="feedback-filter"><input type="hidden" name="property" value="<?=$pid?>"><input type="hidden" name="period" value="<?=esc($period)?>"><input type="hidden" name="from" value="<?=esc($from)?>"><input type="hidden" name="to" value="<?=esc($to)?>">
<div class="field"><label>Report by<select name="report_mode"><option value="monthly" <?=$reportMode==='monthly'?'selected':''?>>Every month</option><option value="yearly" <?=$reportMode==='yearly'?'selected':''?>>Every year</option></select></label></div><div class="field"><label>Month<input type="month" name="report_month" value="<?=esc($reportMonth)?>"></label></div><div class="field"><label>Year<input type="number" name="report_year" min="1000" max="9999" value="<?=esc($reportYear)?>"></label></div><button>View report</button></form>
<p class="muted">Report: <?=esc($reportPrefix)?> · <?=$reportStats['total']?> reviews · Selected accommodation filter applies.</p>
<?php if(!$reportStats['issues']):?><p>No matching complaints found in this report.</p><?php endif;?>
<?php foreach($reportStats['issues'] as $key=>$rows):?><details class="feedback-category"><summary><strong><?=esc($catalog[$key][1])?></strong> · <?=count($rows)?> reports</summary><p><strong>Suggested improvement:</strong> <?=esc(feedback_suggestion($key))?></p>
<?php foreach($rows as $r):?><article class="detail-review"><strong><?=esc($r['accommodation_name'])?></strong> · <?=esc(substr($r['review_date'],0,10))?><p><?=nl2br(esc($r['review_comment']))?></p><a href="#createAction" data-issue="<?=esc($key)?>" data-category="<?=esc($catalog[$key][0])?>" data-property="<?=(int)$r['accommodation_id']?>" data-suggestion="<?=esc(feedback_suggestion($key))?>">Use suggested improvement</a></article><?php endforeach;?></details><?php endforeach;?></section>
<section class="panel" id="createAction" <?=$errors?'':'hidden'?>><h2>Suggested improvement action</h2>
<?php if($ready&&$properties):?>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="create">
<div class="grid"><div class="field"><label>Accommodation<select name="accommodation_id" required><?php foreach($properties as $pr):?><option value="<?=$pr['accommodation_id']?>" <?=$pid===(int)$pr['accommodation_id']?'selected':''?>><?=esc($pr['accommodation_name'])?></option><?php endforeach;?></select></label></div>
<div class="field"><label>Category<select name="category" id="actionCategory"><?php foreach($categories as $key=>$label):?><option value="<?=$key?>"><?=$label?></option><?php endforeach;?></select></label></div>
<div class="field"><label>Issue to monitor<select name="issue_key" id="actionIssue"><option value="category">All complaints in this category</option><?php foreach($catalog as $key=>$issue):?><option value="<?=$key?>" data-category="<?=$issue[0]?>"><?=esc($issue[1])?></option><?php endforeach;?></select></label></div>
<div class="field"><label>Action title<input name="title" maxlength="200" minlength="3" required placeholder="For example: service the bedroom air conditioner"></label></div>
<div class="field"><label>Responsible person<input name="assignee" maxlength="120" placeholder="Owner or staff name"></label></div>
<div class="field"><label>Target date<input type="date" name="target_date" min="<?=date('Y-m-d')?>" required></label></div></div>
<div class="field"><label>Action notes<textarea name="notes" maxlength="2000" rows="3"></textarea></label></div><button>Create action</button></form>
<?php else:?><p><?=$properties?'Import the database update to create actions.':'Add an accommodation before creating actions.'?></p><?php endif;?></section>
<section class="panel"><h2>Improvement tracker</h2><p><?=count($actions)-$open?> / <?=count($actions)?> finished</p><p class="muted">All action dates for the selected property. Saving a completed action preserves its original completion date. Reopening an action resets monitoring.</p>
<?php if(!$actions):?><p>No improvement actions yet.</p><?php endif;?>
<?php foreach($actions as $action):?>
<article class="panel"><h3><?=esc($action['title'])?></h3><p><?=esc($action['accommodation_name'])?> · <?=esc($categories[$action['category']]??$action['category'])?> · <?=esc($action['assignee']?:'Unassigned')?></p><p>Target: <?=esc($action['target_date'])?><?php if($action['status']!=='Completed'&&$action['target_date']<date('Y-m-d')):?> · <strong>Overdue</strong><?php endif;?></p>
<form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="update"><input type="hidden" name="improvement_id" value="<?=$action['improvement_id']?>">
<div class="field"><label>Status<select name="status"><?php foreach(['Pending','In Progress','Completed'] as $status):?><option value="<?=esc($status)?>" <?=$action['status']===$status?'selected':''?>><?=$status==='Completed'?'Finished':$status?></option><?php endforeach;?></select></label></div>
<div class="field"><label>Progress notes<textarea name="notes" maxlength="2000"><?=esc($action['notes'])?></textarea></label></div><button>Save progress</button></form>
<?php $comparison=feedback_compare($all,$action);if(isset($comparison['message'])):?><p class="muted"><?=esc($comparison['message'])?></p><?php else:$c=$comparison['counts'];?><h4>Feedback after improvement</h4><p class="muted">Equal <?=$comparison['days']?>-day windows · Before: <?=esc($comparison['before_start'])?> to <?=esc($comparison['before_end'])?> · After: <?=esc($comparison['after_start'])?> to <?=esc($comparison['after_end'])?>. Monitors <?=esc($action['issue_key']==='category'?$categories[$action['category']]:($catalog[$action['issue_key']][1]??'selected issue'))?>.</p>
<p>Before: <?=$c['before']['bad']?> / <?=$c['before']['total']?> reviews<?=$c['before']['rate']!==null?' ('.$c['before']['rate'].'%)':''?> · After: <?=$c['after']['bad']?> / <?=$c['after']['total']?> reviews<?=$c['after']['rate']!==null?' ('.$c['after']['rate'].'%)':''?></p>
<?php if(min($c['before']['total'],$c['after']['total'])<5):?><p>Not enough feedback to assess improvement. At least 5 reviews in each window are required.</p>
<?php else:$change=round($c['after']['rate']-$c['before']['rate'],1);?><p><strong>Complaint rate <?=$change<0?'decreased':($change>0?'increased':'was unchanged')?><?=$change?' by '.abs($change).' percentage points':''?>.</strong> This comparison shows a trend; it does not establish what caused the change.</p><?php endif;endif;?></article><?php endforeach;?></section>
<script>
document.querySelector('select[name="period"]').addEventListener('change',function(){for(const el of document.querySelectorAll('input[name="from"],input[name="to"]')){if(el.type==='date')el.closest('.field').hidden=this.value!=='custom';}});document.querySelector('select[name="period"]').dispatchEvent(new Event('change'));
const category=document.getElementById('actionCategory'),issue=document.getElementById('actionIssue');
function filterIssues(){if(!category)return;for(const o of issue.options){o.disabled=!!o.dataset.category&&o.dataset.category!==category.value;o.hidden=o.disabled;}if(issue.selectedOptions[0].disabled)issue.value='category';}
if(category){category.addEventListener('change',filterIssues);filterIssues();}
document.querySelectorAll('[data-issue]').forEach(a=>a.addEventListener('click',()=>{if(!category)return;document.getElementById('createAction').hidden=false;document.querySelector('[name="accommodation_id"]').value=a.dataset.property;category.value=a.dataset.category;filterIssues();issue.value=a.dataset.issue;document.querySelector('[name="title"]').value=a.dataset.suggestion.slice(0,200);document.querySelector('[name="notes"]').value=a.dataset.suggestion;document.querySelector('[name="title"]').focus();}));
document.querySelectorAll('[data-category-open]').forEach(button=>button.addEventListener('click',()=>{const target=document.getElementById('category-'+button.dataset.categoryOpen);const opening=target.hidden;document.querySelectorAll('.mh-category-reviews').forEach(el=>el.hidden=true);document.querySelectorAll('[data-category-open]').forEach(el=>el.setAttribute('aria-expanded','false'));target.hidden=!opening;button.setAttribute('aria-expanded',String(opening));if(opening)target.scrollIntoView({behavior:'smooth',block:'nearest'});}));
</script>
<?php end_page(); ?>
