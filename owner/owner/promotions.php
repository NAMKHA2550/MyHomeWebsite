<?php
require_once '../includes/owner_smart.php';
require_once '../includes/layout.php';
require_once '../includes/promotion_rules.php';
require_once __DIR__ . '/../../includes/verification.php';
$u=user('owner'); $uid=(int)$u['user_id'];
$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
$tz=new DateTimeZone('Asia/Kuala_Lumpur');
if(session_status()!==PHP_SESSION_ACTIVE) session_start();
$_SESSION['mhp_token']??=bin2hex(random_bytes(32));
function mhp_query($sql,$types='',...$args){global $conn;$q=$conn->prepare($sql);if($types)$q->bind_param($types,...$args);$q->execute();return $q;}
$eventOpen = mh_event_window();
$eventYear = mh_event_year();
$eventReady = false;
if ($eventOpen) {
    try {
        $eventReady = (bool)$conn->query("SHOW TABLES LIKE 'mh_event_participation'")->num_rows;
    } catch (Throwable $e) {
        error_log('Campaign availability: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['event_action'] ?? '') === 'save') {
    check_token();
    if (!$eventOpen || !$eventReady) {
        $_SESSION['mhp_event_error'] = 'Campaign participation is currently unavailable.';
    } else {
        $submitted = $_POST['event_properties'] ?? [];
        if (!is_array($submitted) || array_filter($submitted, static fn($id) => !is_string($id) || !ctype_digit($id))) {
            $_SESSION['mhp_event_error'] = 'Please select valid accommodations.';
        } else {
            try {
                $conn->begin_transaction();
                if (!mh_lock_verification_account($conn, $uid) || !mh_owner_approved($conn, $uid)) {
                    throw new InvalidArgumentException('Your IC and Business Profile need admin approval before joining a promotion.');
                }
                // Serialize saves for the owner so concurrent submissions cannot mix selections.
                $ownerLock = mhp_query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE', 'i', $uid);
                $ownerLock->close();
                $owned = mhp_query('SELECT accommodation_id FROM accommodations WHERE owner_id=? FOR UPDATE', 'i', $uid);
                $allowed = array_map('intval', array_column($owned->get_result()->fetch_all(MYSQLI_ASSOC), 'accommodation_id'));
                $owned->close();
                $chosen = array_values(array_intersect($allowed, array_map('intval', $submitted)));
                if (array_diff(array_map('intval', $submitted), $allowed)) {
                    throw new InvalidArgumentException('Please select accommodations that belong to your account.');
                }
                mhp_query(
                    'DELETE e FROM mh_event_participation e JOIN accommodations a ON a.accommodation_id=e.accommodation_id WHERE a.owner_id=? AND e.event_year=?',
                    'ii', $uid, $eventYear
                )->close();
                foreach ($chosen as $propertyId) {
                    mhp_query('INSERT INTO mh_event_participation(accommodation_id,event_year) VALUES (?,?)', 'ii', $propertyId, $eventYear)->close();
                }
                $conn->commit();
                $_SESSION['mhp_event_notice'] = 'Campaign participation saved.';
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['mhp_event_error'] = $e instanceof InvalidArgumentException
                    ? $e->getMessage()
                    : 'Unable to save campaign participation. Please try again.';
                error_log('Campaign participation: ' . $e->getMessage());
            }
        }
    }
    header('Location: promotions.php#event-campaign', true, 303);
    exit;
}
$eventNotice = $_SESSION['mhp_event_notice'] ?? '';
$eventError = $_SESSION['mhp_event_error'] ?? '';
unset($_SESSION['mhp_event_notice'], $_SESSION['mhp_event_error']);

if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!hash_equals($_SESSION['mhp_token'],(string)($_POST['token']??'')))throw new RuntimeException('Invalid request. Reload the page.');
  $action=$_POST['action']??'';if(!in_array($action,['create','update','end'],true))throw new RuntimeException('Invalid action.');
  $now=(new DateTimeImmutable('now',$tz))->format('Y-m-d H:i:s');
  if($action!=='end'){
   $pct=filter_var($_POST['percent']??null,FILTER_VALIDATE_INT);$start=(string)($_POST['start']??'');$finish=(string)($_POST['finish']??'');
   foreach([$start,$finish] as $date){$dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date,$tz);if(!$dt||$dt->format('Y-m-d')!==$date)throw new RuntimeException('Invalid dates.');}
   if($pct<5||$pct>50||$finish<$start||$finish<$today||($action==='create'&&$start<$today))throw new RuntimeException('Check discount and dates.');
  }
  $conn->begin_transaction();
  if($action==='create'){
   if (!mh_lock_verification_account($conn, $uid) || !mh_owner_approved($conn, $uid)) {
    throw new RuntimeException('Your IC and Business Profile need admin approval before creating a promotion.');
   }
   $ids=array_values(array_unique(array_map('intval',explode(',',(string)($_POST['ids']??'')))));sort($ids);
   foreach($ids as $id){
    $p=mhp_query('SELECT status FROM accommodations WHERE accommodation_id=? AND owner_id=? FOR UPDATE','ii',$id,$uid)->get_result()->fetch_assoc();
    if(!$p||$p['status']!=='Available')throw new RuntimeException('Accommodation unavailable.');
    $existing=mhp_query('SELECT campaign_id FROM mh_discount_campaigns WHERE accommodation_id=? AND active=1 AND valid_to>=? FOR UPDATE','is',$id,$today)->get_result()->num_rows;
    $legacy=mhp_query("SELECT accommodation_id FROM accommodation_options WHERE accommodation_id=? AND discount_type<>'none' AND discount_value>0",'i',$id)->get_result()->num_rows;
    if($existing||$legacy||mh_event_approved($id))throw new RuntimeException('An accommodation already has an offer.');
    mhp_query('INSERT INTO mh_discount_campaigns(accommodation_id,discount_percent,valid_from,valid_to,active,weekends_only,created_at,last_updated_at) VALUES(?,?,?,?,1,0,?,?)','iissss',$id,$pct,$start,$finish,$now,$now)->close();
   }
  }else{
   $cid=(int)($_POST['campaign']??0);
   $c=mhp_query('SELECT c.* FROM mh_discount_campaigns c JOIN accommodations a ON a.accommodation_id=c.accommodation_id WHERE c.campaign_id=? AND a.owner_id=? FOR UPDATE','ii',$cid,$uid)->get_result()->fetch_assoc();
   if(!$c||!$c['active']||$c['valid_to']<$today)throw new RuntimeException('Offer no longer available.');
   if($action==='end')mhp_query('UPDATE mh_discount_campaigns SET active=0,ended_at=? WHERE campaign_id=?','si',$now,$cid)->close();
   else{
    if(!empty($c['last_updated_at'])&&(new DateTimeImmutable($c['last_updated_at'],$tz))->modify('+24 hours')>new DateTimeImmutable($now,$tz))throw new RuntimeException('Updates are allowed once every 24 hours.');
    if($c['valid_from']<=$today&&$start!==$c['valid_from'])throw new RuntimeException('An active offer must retain its original start date.');
    if($c['valid_from']>$today&&$start<$today)throw new RuntimeException('Invalid start date.');
    mhp_query('UPDATE mh_discount_campaigns SET discount_percent=?,valid_from=?,valid_to=?,last_updated_at=? WHERE campaign_id=?','isssi',$pct,$start,$finish,$now,$cid)->close();
   }
  }
  $conn->commit();$_SESSION['mhp_notice']='Promotion saved successfully.';
 }catch(Throwable $e){$conn->rollback();$_SESSION['mhp_notice']=$e instanceof RuntimeException?$e->getMessage():'Unable to save promotion. Check the database migration.';error_log($e->getMessage());}
 header('Location: promotions.php');exit;
}
$notice=$_SESSION['mhp_notice']??'';unset($_SESSION['mhp_notice']);
$end=date('Y-m-d',strtotime($today.' +30 days'));
$properties=owner_rows('SELECT accommodation_id,accommodation_name,accommodation_type,district,rental_price,rental_period,status,created_at FROM accommodations WHERE owner_id=? ORDER BY accommodation_name','i',[$uid]);
$photos=owner_rows('SELECT ai.accommodation_id,ai.image_path FROM accommodation_images ai JOIN accommodations a ON a.accommodation_id=ai.accommodation_id WHERE a.owner_id=? ORDER BY ai.is_cover DESC,ai.image_id ASC','i',[$uid]);
$photoById=[];foreach($photos as $ph){$photoById[$ph['accommodation_id']]??='../'.ltrim($ph['image_path'],'/');}
$campaigns=mh_promotion_table_ready()?owner_rows('SELECT c.*,a.accommodation_name,a.rental_price FROM mh_discount_campaigns c JOIN accommodations a ON a.accommodation_id=c.accommodation_id WHERE a.owner_id=? ORDER BY c.valid_from DESC','i',[$uid]):[];
$bookings=owner_rows("SELECT b.accommodation_id,b.check_in,b.check_out FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed') AND b.check_in<? AND b.check_out>?",'iss',[$uid,$end,$today]);
$covered=[];foreach($bookings as $b){for($d=max($today,$b['check_in']);$d<min($end,$b['check_out']);$d=date('Y-m-d',strtotime($d.' +1 day'))) $covered[$b['accommodation_id']][$d]=true;}
$blocked=[];$counts=['Active'=>0,'Upcoming'=>0,'Ended'=>0];foreach($campaigns as &$c){$c['state']=!$c['active']||$c['valid_to']<$today?'Ended':($c['valid_from']>$today?'Upcoming':'Active');$counts[$c['state']]++;if($c['state']!=='Ended')$blocked[$c['accommodation_id']]=true;}unset($c);
$legacy=owner_rows("SELECT o.accommodation_id FROM accommodation_options o JOIN accommodations a ON a.accommodation_id=o.accommodation_id WHERE a.owner_id=? AND o.discount_type<>'none' AND o.discount_value>0",'i',[$uid]);foreach($legacy as $r)$blocked[$r['accommodation_id']]=true;
$lastBookings=owner_rows("SELECT b.accommodation_id,MAX(DATE(b.booking_date)) AS last_checkin FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed') AND DATE(b.booking_date)<=? GROUP BY b.accommodation_id",'is',[$uid,$today]);$lastById=array_column($lastBookings,'last_checkin','accommodation_id');
// Include enrolled seasonal offers in the owner's promotion register.
$eventSelected = [];
if ($eventReady) {
    $eventRows = owner_rows(
        'SELECT e.accommodation_id FROM mh_event_participation e JOIN accommodations a ON a.accommodation_id=e.accommodation_id WHERE a.owner_id=? AND e.event_year=?',
        'ii', [$uid, $eventYear]
    );
    $eventSelected = array_map('intval', array_column($eventRows, 'accommodation_id'));
}
$eventState = $today < $eventYear . '-12-01' ? 'Upcoming' : 'Active';
foreach ($properties as $property) {
    $propertyId = (int)$property['accommodation_id'];
    if (!in_array($propertyId, $eventSelected, true)) continue;
    $campaigns[] = [
        'accommodation_id' => $propertyId,
        'accommodation_name' => $property['accommodation_name'],
        'discount_percent' => 12,
        'valid_from' => $eventYear . '-12-01',
        'valid_to' => $eventYear . '-12-12',
        'state' => $eventState,
        'seasonal' => true,
    ];
    $counts[$eventState]++;
    if ($eventState === 'Active') $blocked[$propertyId] = true;
}

$cutoff=date('Y-m-d',strtotime($today.' -7 days'));
$districts=array_unique(array_column($properties,'district'));sort($districts);
begin_page('Promotions','owner',$u);
?>
<style>
.mhp{display:grid;gap:20px;color:#263649}.mhp .panel{background:rgba(255,255,255,.95);border-radius:18px;padding:24px;margin:0}.mhp h2,.mhp h3{font-family:Fraunces,Georgia,serif;margin:0 0 12px}.mhp-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.mhp-stat,.mhp-item{background:#f0f3f8;border:1px solid #e3e8ef;border-radius:12px;padding:16px}.mhp-stat strong{display:block;font-size:28px;margin-top:8px}.mhp-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin:16px 0}.mhp label{display:block}.mhp input:not([type=checkbox]),.mhp select{width:100%;box-sizing:border-box;padding:10px;border:1px solid #ccd5df;border-radius:9px;background:white;color:#263649}.mhp-list{max-height:260px;overflow:auto;display:grid;gap:8px;margin:12px 0}.mhp-item{display:flex;align-items:center;gap:12px}.mhp-item[hidden]{display:none}.mhp-item input{width:auto}.mhp-item small{display:block;color:#65758a}.mhp button{border:0;border-radius:30px;padding:11px 20px;background:#263649;color:white;cursor:pointer}.mhp button:disabled{opacity:.5;cursor:not-allowed}.mhp-row{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.mhp-card{border:1px solid #dce3eb;border-radius:14px;padding:18px;margin:12px 0}.mhp-note{color:#64748b;font-size:13px}.mhp-price{color:#a52222;font-weight:bold}.mhp-preview{white-space:pre-line;background:#f0f3f8;padding:14px;border-radius:10px}.mhp dialog{border:0;border-radius:18px;padding:24px;max-width:480px;width:90%;color:#263649}.mhp dialog::backdrop{background:#15243788}@media(max-width:700px){.mhp-grid,.mhp-fields{grid-template-columns:1fr}.mhp .panel{padding:16px}}
.mhp .mhp-overview>p{margin:0 0 18px;font:400 13px Inter,Arial,sans-serif;color:#43566b}.mhp .mhp-overview .mhp-grid{gap:0;background:rgba(255,255,255,.95);border-radius:18px;overflow:hidden;grid-template-columns:repeat(3,minmax(0,1fr))}.mhp .mhp-overview .mhp-stat{background:transparent;border:0;border-radius:0;padding:14px 20px;font:400 12px Inter,Arial,sans-serif}.mhp .mhp-overview .mhp-stat+.mhp-stat{border-left:1px solid #dce1e8}.mhp .mhp-overview .mhp-stat strong{font:700 32px/1.15 Fraunces,Georgia,serif;margin-top:6px;color:#263649}@media(max-width:600px){.mhp .mhp-overview .mhp-stat{padding:12px 8px;font-size:10px}.mhp .mhp-overview .mhp-stat strong{font-size:26px}}

.mhp .mhp-list{display:flex;overflow-x:auto;overflow-y:hidden;max-height:none;scroll-snap-type:x proximity;padding:4px 2px 12px;gap:14px}.mhp .mhp-item{display:block;position:relative;flex:0 0 245px;padding:0;overflow:hidden;scroll-snap-align:start;cursor:pointer}.mhp .mhp-item[hidden]{display:none}.mhp-item:has(input:checked){outline:2px solid #263649}.mhp-item input{position:absolute;top:12px;right:12px;z-index:2;accent-color:#263649;width:20px!important;height:20px}.mhp-item img,.mhp-no-photo{width:100%;height:145px;object-fit:cover;display:block;background:#dce3eb}.mhp-item span{display:block;padding:12px}.mhp-item:has(input:disabled){opacity:.65;cursor:not-allowed}.mhp-gallery-nav{display:flex;justify-content:flex-end;gap:8px}.mhp .mhp-gallery-nav button{padding:6px 14px}.mhp #mhpDialog{width:min(680px,90vw);max-width:680px;max-height:88vh;overflow:auto}.mhp-dialog-head{display:flex;justify-content:space-between;align-items:start}.mhp .mhp-dialog-head button{background:transparent;color:#263649;font-size:24px;padding:0 8px}.mhp-art{position:relative;overflow:hidden;border-radius:14px;min-height:210px;background:#263649;color:white;margin:12px 0}.mhp-art img{position:absolute;width:100%;height:100%;object-fit:cover;inset:0}.mhp-art-copy{position:relative;background:linear-gradient(90deg,#102a2de8,#102a2d44);padding:32px 24px;min-height:210px;box-sizing:border-box;display:flex;flex-direction:column;justify-content:center;gap:8px}.mhp-art-copy strong{font-size:40px;color:white}.mhp-dialog-prices{display:grid;grid-template-columns:1fr 1fr;gap:10px}.mhp-dialog-prices>div{background:#f0f3f8;padding:14px;border-radius:10px}.mhp-dialog-prices strong{display:block;font-size:20px;margin-top:5px}.mhp #mhpModalPercent{accent-color:#263649}.mhp #mhpDialog .mhp-fields{grid-template-columns:repeat(2,minmax(0,1fr))}

body:has(.mhp) .account-content,body:has(.mhp) .account-page{min-width:0!important;max-width:100%;box-sizing:border-box}.mhp{width:100%;min-width:0;max-width:100%;grid-template-columns:minmax(0,1fr);box-sizing:border-box}.mhp>*{min-width:0;max-width:100%;box-sizing:border-box}.mhp .mhp-list{width:100%;min-width:0;max-width:100%;box-sizing:border-box;overflow-x:scroll!important;overflow-y:hidden;scrollbar-width:auto;scrollbar-color:#92979d #e8ebef;touch-action:pan-x; padding-bottom:15px}.mhp .mhp-list::-webkit-scrollbar{height:10px}.mhp .mhp-list::-webkit-scrollbar-thumb{background:#92979d;border-radius:8px}.mhp .mhp-item{flex:0 0 220px;min-width:0;box-sizing:border-box}.mhp .mhp-item strong{font:400 13px Inter,Arial,sans-serif}.mhp .mhp-item small{font:400 11px/1.5 Inter,Arial,sans-serif}.mhp .mhp-rec{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(100px,.45fr) minmax(0,1.5fr);align-items:center;gap:16px;background:#f4f6f9}.mhp-rec p{margin:5px 0 10px}.mhp-rec-rate{text-align:center}.mhp-rec-rate strong{display:block;font-size:23px}.mhp-rec-rate small{display:block}.mhp-rec details{grid-column:1/-1;border-top:1px solid #dce3eb;padding-top:10px}.mhp-rec details:not([open]){display:none}.mhp .mhp-details{background:white;color:#263649;border:1px solid #ccd5df}.mhp .mhp-rec button{border-radius:9px;padding:9px 15px}@media(max-width:800px){.mhp .mhp-rec{grid-template-columns:minmax(0,1fr) minmax(80px,.5fr)}.mhp-rec>div:nth-child(3){grid-column:1/-1}}

.mhp #mhpDialog #mhpArtRate,.mhp #mhpDialog .mhp-art-copy small,.mhp #mhpDialog .mhp-art-copy b,.mhp #mhpDialog .mhp-art-copy span{color:#fff!important;text-shadow:0 1px 4px #0009!important}.mhp [data-state][hidden]{display:none!important}
.mhp #mhpUpdateDialog,.mhp #mhpEndDialog{box-sizing:border-box;max-height:88vh;overflow:auto}.mhp #mhpUpdatePercent{accent-color:#263649;padding:0;margin:12px 0}.mhp .mhp-dialog-prices{margin:12px 0}.mhp dialog .mhp-details{background:white;color:#263649;border:1px solid #ccd5df}.mhp #event-campaign { scroll-margin-top: 24px; }
.mhp-event-properties {
    min-width: 0;
    margin: 16px 0 0;
    padding: 0;
    border: 0;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(235px, 100%), 1fr));
    gap: 8px;
}
.mhp-event-properties legend { padding: 0; margin-bottom: 8px; font-weight: 700; }
.mhp .mhp-event-property {
    display: grid;
    grid-template-columns: 18px minmax(0, 1fr);
    align-items: center;
    gap: 12px;
    padding: 12px;
    margin: 0;
    border: 1px solid #d6e0eb;
    border-radius: 10px;
    background: #edf2f8;
    cursor: pointer;
}
.mhp .mhp-event-property input[type="checkbox"] {
    width: 18px !important;
    height: 18px !important;
    min-height: 0 !important;
    margin: 0;
    accent-color: #29394f;
}
.mhp-event-property span { overflow-wrap: anywhere; }
</style>
<section class="mhp"><?php if($notice):?><div class="panel" role="status"><?=esc($notice)?></div><?php endif;?><form id="mhpSubmit" method="post" hidden><?php foreach(["token","action","ids","campaign","percent","start","finish"] as $field):?><input name="<?=$field?>" value="<?=$field==='token'?esc($_SESSION['mhp_token']):''?>"><?php endforeach;?></form><div class="mhp-overview"><p>Manage exclusive offers and attract more guests.</p><div class="mhp-grid"><?php foreach($counts as $label=>$count):?><div class="mhp-stat"><?=esc($label)?> promotions<strong><?=$count?></strong></div><?php endforeach;?></div></div>
<div class="panel" id="create-promotion"><h3>Create promotion</h3><p class="mhp-note">Select one or more accommodations. Offers apply to all room types.</p><div class="mhp-fields"><select id="mhpSearch"><option value="">All districts</option><?php foreach($districts as $district):?><option value="<?=esc($district)?>"><?=esc($district)?></option><?php endforeach;?></select><select id="mhpType"><option value="">All accommodation types</option><option>Hotel</option><option>Homestay</option><option>Apartment</option></select></div><div class="mhp-gallery-nav"><button type="button" aria-label="Previous accommodations" onclick="document.querySelector('.mhp-list').scrollBy({left:-260,behavior:'smooth'})">‹</button><button type="button" aria-label="Next accommodations" onclick="document.querySelector('.mhp-list').scrollBy({left:260,behavior:'smooth'})">›</button></div><div class="mhp-list"><?php foreach($properties as $p):if(isset($blocked[$p['accommodation_id']])||$p['status']!=='Available')continue;?><label class="mhp-item" data-search="<?=esc($p['district'])?>" data-type="<?=esc($p['accommodation_type'])?>"><input type="checkbox" class="mhp-choice" value="<?=$p['accommodation_id']?>" data-name="<?=esc($p['accommodation_name'])?>" data-price="<?=esc($p['rental_price'])?>" data-photo="<?=esc($photoById[$p['accommodation_id']]??'')?>" <?=isset($blocked[$p['accommodation_id']])||$p['status']!=='Available'?'disabled':''?>><?php if(isset($photoById[$p['accommodation_id']])):?><img loading="lazy" src="<?=esc($photoById[$p['accommodation_id']])?>" alt="<?=esc($p['accommodation_name'])?>"><?php else:?><div class="mhp-no-photo"></div><?php endif;?><span><strong><?=esc($p['accommodation_name'])?></strong><small><?=esc($p['accommodation_type'].' · '.$p['district'])?> · RM <?=number_format($p['rental_price'],2)?> / <?=esc(strtolower($p['rental_period']))?> <?=isset($blocked[$p['accommodation_id']])?' · Existing offer':''?></small></span></label><?php endforeach;?></div><div class="mhp-fields"><label>Discount (%)<input id="mhpPercent" type="number" min="5" max="50" step="1" value="15"></label><label>Starting date<input id="mhpStart" type="date" min="<?=$today?>" value="<?=$today?>"></label><label>Duration<input id="mhpDuration" type="number" min="1" step="1" value="7"></label><label>Duration unit<select id="mhpUnit"><option value="1">Days</option><option value="7">Weeks</option></select></label></div><p id="mhpSelection" class="mhp-note" aria-live="polite"></p><p><button type="button" id="mhpReview">Review promotion</button></p><dialog id="mhpDialog"><div class="mhp-dialog-head"><div><h3>Review Promotion</h3><p class="mhp-note">Preview your offer before publishing.</p></div><button type="button" aria-label="Close" onclick="this.closest('dialog').close()">×</button></div><label>Accommodation preview<select id="mhpModalProperty"></select></label><p><strong>Discount percentage <span id="mhpModalRate" style="float:right"></span></strong></p><input type="range" id="mhpModalPercent" min="5" max="50" step="1"><div class="mhp-fields"><label>Duration<input type="number" id="mhpModalDuration" min="1" step="1"></label><label>Duration unit<select id="mhpModalUnit"><option value="1">Days</option><option value="7">Weeks</option></select></label><label>Start date<input type="date" id="mhpModalStart" min="<?=$today?>"></label><label>End date<input id="mhpModalEnd" readonly></label></div><div class="mhp-dialog-prices"><div>Original price<strong id="mhpOriginal"></strong></div><div>Promotional price<strong id="mhpDiscounted"></strong></div></div><div class="mhp-art"><img id="mhpArtImage" alt="" hidden><div class="mhp-art-copy"><small>ACCOMMODATION SALE</small><strong id="mhpArtRate"></strong><b id="mhpArtName"></b><span id="mhpArtDates"></span></div></div><p id="mhpConfirmText" style="white-space:pre-line"></p><div class="mhp-row"><button type="button" onclick="this.closest('dialog').close()">Cancel</button><button type="button" id="mhpConfirm">Confirm promotion</button></div></dialog></div>
<div class="panel"><h3>Manage promotions</h3><select id="mhpFilter"><option>Active</option><option>Upcoming</option><option>Ended</option></select><?php foreach($campaigns as $c):?><article class="mhp-card" data-state="<?=esc($c['state'])?>" <?= $c['state']!=='Active'?'hidden':'' ?>><div class="mhp-row"><strong><?=esc($c['accommodation_name'])?></strong><span><?=esc($c['state'])?></span></div><h3><?=esc((float)$c['discount_percent'])?>% OFF</h3><p><?=esc($c['valid_from'].' — '.$c['valid_to'])?></p><?php if(!empty($c['seasonal'])):?><p class="mhp-note">12.12 Special Event · Fixed MyHome seasonal promotion</p><?php elseif($c['state']!=='Ended'):?><?php $locked=!empty($c['last_updated_at'])&&(new DateTimeImmutable($c['last_updated_at'],$tz))->modify('+24 hours')>new DateTimeImmutable('now',$tz);?><button type="button" class="mhp-update" data-name="<?=esc($c['accommodation_name'])?>" data-price="<?=esc($c['rental_price'])?>" data-id="<?= (int)($c['campaign_id']??0)?>" data-pct="<?=esc($c['discount_percent'])?>" data-start="<?=esc($c['valid_from'])?>" data-end="<?=esc($c['valid_to'])?>" <?=$locked?'disabled':''?>>Update offer</button> <button type="button" class="mhp-end" data-name="<?=esc($c['accommodation_name'])?>" data-price="<?=esc($c['rental_price'])?>" data-pct="<?=esc($c['discount_percent'])?>" data-id="<?= (int)($c['campaign_id']??0)?>">End promotion</button><?php if($locked):?><p class="mhp-note">Updates available after <?=esc((new DateTimeImmutable($c['last_updated_at'],$tz))->modify('+24 hours')->format('d M Y H:i'))?>.</p><?php endif;?><?php endif;?></article><?php endforeach;?><?php if(!$campaigns):?><p>No existing promotions.</p><?php endif;?>
<div id="mhpSeasonal" data-state="Upcoming" hidden style="display:none;margin-top:16px"><h3>Seasonal promotions</h3><?php if($today<mh_event_year().'-12-01'):?><article class="mhp-card"><strong>12.12 Special Event · 12% OFF</strong><p>1–12 December · Upcoming</p></article><?php endif;?><article class="mhp-card"><strong>1.1 New Year Promotion</strong><p>1 January · Proposed campaign — dates and discount not yet configured.</p></article></div></div>
<?php if ($eventOpen || $eventNotice !== '' || $eventError !== ''): ?>
<section class="panel" id="event-campaign" aria-labelledby="event-campaign-title">
    <h3 id="event-campaign-title">12.12 Special Event</h3>
    <p>Offer 12% off all room types in selected accommodations for bookings made 1–12 December <?= $eventYear ?>.</p>
    <?php if ($eventNotice !== ''): ?><p role="status"><?= esc($eventNotice) ?></p><?php endif; ?>
    <?php if ($eventError !== ''): ?><p role="alert"><?= esc($eventError) ?></p><?php endif; ?>
    <?php if ($eventOpen && $eventReady && $properties): ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
            <input type="hidden" name="event_action" value="save">
            <fieldset class="mhp-event-properties">
                <legend>Select accommodations</legend>
                <?php foreach ($properties as $property): $propertyId = (int)$property['accommodation_id']; ?>
                    <label class="mhp-event-property">
                        <input type="checkbox" name="event_properties[]" value="<?= $propertyId ?>" <?= in_array($propertyId, $eventSelected, true) ? 'checked' : '' ?>>
                        <span><?= esc($property['accommodation_name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <p class="mhp-note">Leave all accommodations unchecked to decline.</p>
            <button type="submit">Save participation</button>
        </form>
    <?php elseif ($eventOpen && !$eventReady): ?>
        <p>Import MYHOME_1212_PARTICIPATION.sql to enable participation.</p>
    <?php elseif ($eventOpen): ?>
        <p>Add an accommodation before joining the campaign.</p>
    <?php endif; ?>
</section>
<?php endif; ?>
<div class="panel"><h3>Smart Discount Recommendations</h3><?php $n=0;foreach($properties as $p):$id=$p['accommodation_id'];$coverage=round(count($covered[$id]??[])/30*100);$last=$lastById[$id]??substr($p['created_at']??$today,0,10);$pct=($last<=$cutoff && $coverage==0)?20:0;if(!$pct||isset($blocked[$id])||$p['status']!=='Available'||(mh_event_active() && mh_event_participates($id)))continue;$n++;?><article class="mhp-card mhp-rec"><div><strong><?=esc($p['accommodation_name'])?></strong><p><?=esc($p['accommodation_type'])?> · Low booking demand</p><small>Next 30 days · Date coverage <?=$coverage?>%</small></div><div class="mhp-rec-rate"><strong><?=$pct?>% OFF</strong><small>Suggested</small></div><div><p>Consider a limited promotion to improve demand.</p><button type="button" class="mhp-use" data-id="<?=$id?>" data-pct="<?=$pct?>">Review offer</button> <button type="button" class="mhp-details" onclick="this.closest('article').querySelector('details').open=!this.closest('article').querySelector('details').open">See details</button></div><details><summary>Recommendation details</summary><p><?php if(isset($lastById[$id])):?>Most recent confirmed or completed booking made: <?=esc($lastById[$id])?> (<?=max(0,(int)(new DateTimeImmutable($lastById[$id]))->diff(new DateTimeImmutable($today))->days)?> days ago).<?php else:?>No confirmed or completed booking was found since the accommodation was listed.<?php endif;?> Only <?=$coverage?>% of the next 30 days are covered by confirmed or completed stays.</p><p><?= $pct===20?'No confirmed booking was made in the past seven days and there are no booked dates in the next 30 days. Try a 20% offer for seven days to stimulate demand.':($pct===15?'With less than 25% of upcoming dates covered, try a 15% offer for seven days to attract additional bookings.':'With 25–44% of upcoming dates covered, try a smaller 10% offer for seven days to fill remaining gaps.')?> Monitor confirmed bookings after publishing. Historical discount effectiveness has not been established.</p></details></article><?php endforeach;if(!$n):?><p>No eligible recommendations currently.</p><?php endif;?></div><dialog id="mhpUpdateDialog"><form id="mhpUpdateForm"><div class="mhp-dialog-head"><h3>Update Promotion</h3><button type="button" aria-label="Close" onclick="this.closest('dialog').close()">×</button></div><p id="mhpUpdateName"></p><p class="mhp-note" id="mhpCurrentRate"></p><label>Discount percentage <strong id="mhpUpdateRate" style="float:right"></strong><input type="range" id="mhpUpdatePercent" min="5" max="50" step="1"></label><div class="mhp-dialog-prices"><div>Original price<strong id="mhpUpdateOriginal"></strong></div><div>Promotional price<strong id="mhpUpdatePrice"></strong></div></div><div class="mhp-fields"><label>Start date<input type="date" id="mhpUpdateStart" required></label><label>End date<input type="date" id="mhpUpdateEnd" required></label></div><p class="mhp-note">You can update this promotion once every 24 hours.</p><div class="mhp-row"><button type="button" class="mhp-details" onclick="this.closest('dialog').close()">Cancel</button><button type="submit">Save changes</button></div></form></dialog>
<dialog id="mhpEndDialog"><div class="mhp-dialog-head"><h3>End Promotion?</h3><button type="button" aria-label="Close" onclick="this.closest('dialog').close()">×</button></div><p>Are you sure you want to end this promotion?</p><div class="mhp-card"><strong id="mhpEndName"></strong><p class="mhp-note" id="mhpEndRate"></p><p>Price after ending this offer</p><div class="mhp-row"><del id="mhpEndOld"></del><strong id="mhpEndPrice"></strong></div><small class="mhp-note">Before any other eligible discounts.</small></div><p class="mhp-note">This offer will be removed immediately. Your promotion history will be retained.</p><div class="mhp-row"><button type="button" class="mhp-details" onclick="this.closest('dialog').close()">Keep promotion</button><button type="button" id="mhpEndConfirm" style="background:#a52c2c">End promotion</button></div></dialog></section>
<script>
(()=>{const $=id=>document.getElementById(id),choices=[...document.querySelectorAll('.mhp-choice')],fields=['mhpPercent','mhpStart','mhpDuration','mhpUnit'];function filter(){document.querySelectorAll('.mhp-item').forEach(e=>e.hidden=($('mhpSearch').value&&e.dataset.search!==$('mhpSearch').value)||($('mhpType').value&&e.dataset.type.toLowerCase()!==$('mhpType').value.toLowerCase()));}function preview(){let p=Number($('mhpPercent').value),n=Number($('mhpDuration').value),s=$('mhpStart').value,d=new Date(s+'T00:00:00Z');d.setUTCDate(d.getUTCDate()+n*Number($('mhpUnit').value)-1);let selected=choices.filter(e=>e.checked),valid=selected.length&&Number.isInteger(p)&&p>=5&&p<=50&&Number.isInteger(n)&&n>0&&s>=$('mhpStart').min&&Number.isFinite(d.getTime())&&d.getUTCFullYear()<=9999;$('mhpReview').disabled=!valid;$('mhpSelection').textContent=selected.length+' accommodation(s) selected.';}$('mhpSearch').oninput=filter;$('mhpType').onchange=filter;fields.forEach(id=>$(id).oninput=preview);choices.forEach(e=>e.onchange=preview);let modalChoices=[];function modalPreview(){const e=modalChoices[Number($('mhpModalProperty').value)];if(!e)return;const p=Number($('mhpModalPercent').value),n=Number($('mhpModalDuration').value),start=$('mhpModalStart').value,d=new Date(start+'T00:00:00Z');d.setUTCDate(d.getUTCDate()+n*Number($('mhpModalUnit').value)-1);const valid=Number.isInteger(n)&&n>0&&start>=$('mhpModalStart').min&&Number.isFinite(d.getTime())&&d.getUTCFullYear()<=9999;const end=valid?d.toISOString().slice(0,10):'Invalid date';const rm=v=>'RM '+Number(v).toFixed(2);$('mhpModalRate').textContent=p+'%';$('mhpModalEnd').value=end;$('mhpOriginal').textContent=rm(e.dataset.price);$('mhpDiscounted').textContent=rm(e.dataset.price*(1-p/100));$('mhpArtRate').textContent='Save '+p+'%';$('mhpArtName').textContent=e.dataset.name;$('mhpArtDates').textContent=start+' – '+end;const img=$('mhpArtImage');img.hidden=!e.dataset.photo;if(e.dataset.photo)img.src=e.dataset.photo;else img.removeAttribute('src');$('mhpConfirmText').textContent=modalChoices.length+' accommodation(s) selected. Settings apply to all selected accommodations.\n'+modalChoices.map(c=>c.dataset.name+': '+rm(c.dataset.price*(1-p/100))).join('\n');}function openReview(items,p,start,n,unit){if(!items.length)return;modalChoices=items;$('mhpModalProperty').replaceChildren(...items.map((e,i)=>new Option(e.dataset.name,i)));$('mhpModalPercent').value=p;$('mhpModalStart').value=start;$('mhpModalDuration').value=n;$('mhpModalUnit').value=unit;modalPreview();$('mhpDialog').showModal();}['mhpModalProperty','mhpModalPercent','mhpModalStart','mhpModalDuration','mhpModalUnit'].forEach(id=>$(id).oninput=modalPreview);$('mhpReview').onclick=()=>openReview(choices.filter(e=>e.checked),$('mhpPercent').value,$('mhpStart').value,$('mhpDuration').value,$('mhpUnit').value);$('mhpFilter').onchange=()=>{document.querySelectorAll('[data-state]').forEach(e=>e.hidden=e.dataset.state!==$('mhpFilter').value);$('mhpSeasonal').style.display=$('mhpFilter').value==='Upcoming'?'':'none';};document.querySelectorAll('.mhp-use').forEach(b=>b.onclick=()=>openReview(choices.filter(e=>e.value===b.dataset.id&&!e.disabled),b.dataset.pct,$('mhpStart').min,7,1));function submit(action,values){const f=$('mhpSubmit');f.elements.namedItem("action").value=action;Object.entries(values).forEach(([k,v])=>f.elements[k].value=v);f.submit();} $('mhpConfirm').onclick=()=>{modalPreview();if($('mhpModalEnd').value==='Invalid date')return;submit('create',{ids:modalChoices.map(e=>e.value).join(','),percent:$('mhpModalPercent').value,start:$('mhpModalStart').value,finish:$('mhpModalEnd').value});};let updateButton,endButton;const money=v=>'RM '+Number(v).toFixed(2);function updatePreview(){if(!updateButton)return;const p=Number($('mhpUpdatePercent').value);$('mhpUpdateRate').textContent=p+'%';$('mhpUpdateOriginal').textContent=money(updateButton.dataset.price);$('mhpUpdatePrice').textContent=money(updateButton.dataset.price*(1-p/100));$('mhpUpdateEnd').min=[ $('mhpUpdateStart').value,$('mhpStart').min ].sort().pop();}document.querySelectorAll('.mhp-update').forEach(b=>b.onclick=()=>{updateButton=b;$('mhpUpdateName').textContent=b.dataset.name;$('mhpCurrentRate').textContent='Current promotion: '+b.dataset.pct+'% OFF';$('mhpUpdatePercent').value=b.dataset.pct;const start=$('mhpUpdateStart');start.value=b.dataset.start;start.readOnly=b.dataset.start<=$('mhpStart').min;start.min=start.readOnly?b.dataset.start:$('mhpStart').min;$('mhpUpdateEnd').value=b.dataset.end;updatePreview();$('mhpUpdateDialog').showModal();});$('mhpUpdatePercent').oninput=updatePreview;$('mhpUpdateStart').oninput=updatePreview;$('mhpUpdateForm').onsubmit=e=>{e.preventDefault();if(!updateButton||!e.currentTarget.reportValidity())return;submit('update',{campaign:updateButton.dataset.id,percent:$('mhpUpdatePercent').value,start:$('mhpUpdateStart').value,finish:$('mhpUpdateEnd').value});};document.querySelectorAll('.mhp-end').forEach(b=>b.onclick=()=>{endButton=b;$('mhpEndName').textContent=b.dataset.name;$('mhpEndRate').textContent='Current promotion: '+b.dataset.pct+'% OFF';$('mhpEndOld').textContent=money(b.dataset.price*(1-Number(b.dataset.pct)/100));$('mhpEndPrice').textContent=money(b.dataset.price);$('mhpEndDialog').showModal();});$('mhpEndConfirm').onclick=()=>{if(endButton)submit('end',{campaign:endButton.dataset.id});};preview();})();
</script>
<?php end_page(); ?>
