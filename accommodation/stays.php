<?php
require_once __DIR__.'/../includes/accommodation_helpers.php';
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='favourite'){
 if(($_SESSION['role']??'')!=='customer'){header('Location: ../auth/login.php');exit;}check_token();toggle_favourite((int)$_SESSION['user_id'],(int)($_POST['accommodation_id']??0));header('Location: stays.php'.($_GET?'?'.http_build_query($_GET):''));exit;
}
$mhHeaderUser=null;
if (!empty($_SESSION['user_id'])) {
    $mhHeaderQuery=$conn->prepare('SELECT full_name,profile_image FROM users WHERE user_id=? LIMIT 1');
    $mhHeaderId=(int)$_SESSION['user_id'];
    $mhHeaderQuery->bind_param('i',$mhHeaderId);
    $mhHeaderQuery->execute();
    $mhHeaderUser=$mhHeaderQuery->get_result()->fetch_assoc();
    $mhHeaderQuery->close();
}
require_once __DIR__.'/../includes/avatar.php';
$savedIds=[];if(($_SESSION['role']??'')==='customer'){$f=$conn->prepare('SELECT accommodation_id FROM favourites WHERE customer_id=?');$f->bind_param('i',$_SESSION['user_id']);$f->execute();$savedIds=array_map('intval',array_column($f->get_result()->fetch_all(MYSQLI_ASSOC),'accommodation_id'));$f->close();}

$typeMap=['hotel'=>'Hotel','homestay'=>'Homestay','apartment'=>'Apartment'];
$requestedTypes=$_GET['types']??[];
if(!is_array($requestedTypes))$requestedTypes=[];
if(!$requestedTypes && isset($_GET['type']) && is_string($_GET['type']))$requestedTypes=[$_GET['type']];
$selectedTypes=[];
foreach($requestedTypes as $requestedType){if(!is_string($requestedType))continue;$key=strtolower(trim($requestedType));if(isset($typeMap[$key]))$selectedTypes[$key]=$typeMap[$key];}
$type=count($selectedTypes)===1?reset($selectedTypes):'';
$guestValue=filter_var($_GET['guests']??1,FILTER_VALIDATE_INT);$guests=$guestValue!==false&&$guestValue>=1&&$guestValue<=100?$guestValue:1;
$location=trim((string)($_GET['location']??''));$areas=require __DIR__.'/../includes/sabah_areas.php';
$nameQuery = $_GET['accommodation_name'] ?? '';
$nameQuery = is_string($nameQuery) ? trim(mb_substr($nameQuery, 0, 150)) : '';
$nameSearchFilters = array_intersect_key($_GET, array_flip([
    'location', 'type', 'types', 'stay_term', 'checkin', 'checkout', 'guests',
    'breakfast', 'wifi', 'parking', 'cancellation', 'discount_now', 'offers',
    'min_price', 'max_price', 'sort', 'event',
]));
$nameSuggestions = $conn->query(
    "SELECT DISTINCT accommodation_name AS name, district, accommodation_type AS type
     FROM accommodations
     WHERE status = 'Available' AND accommodation_name <> ''
     ORDER BY name, district, type"
)->fetch_all(MYSQLI_ASSOC);
$cin=(string)($_GET['checkin']??'');$cout=(string)($_GET['checkout']??'');
$minPrice=max(0,(float)($_GET['min_price']??0));$maxPrice=max(0,(float)($_GET['max_price']??0));
$searchDateError='';$datesSelected=$cin!==''||$cout!=='';if($datesSelected&&(!mh_date_object($cin)||!mh_date_object($cout)||$cout<=$cin))$searchDateError='Choose valid check-in and check-out dates to see date-based prices.';
$sort=in_array($_GET['sort']??'',['price_low','price_high','rating','newest'],true)?$_GET['sort']:'newest';
$roomsReady=room_schema_ready();$optionsReady=options_schema_ready();$mediaReady=room_media_schema_ready();
$sql="SELECT a.*,(SELECT image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY is_cover DESC,image_id LIMIT 1) photo,(SELECT ROUND(AVG(rating),2) FROM reviews r WHERE r.accommodation_id=a.accommodation_id) rating,(SELECT COUNT(*) FROM reviews r WHERE r.accommodation_id=a.accommodation_id) review_count FROM accommodations a WHERE a.status='Available'";
$params=[];$types='';if($selectedTypes){$sql.=' AND a.accommodation_type IN ('.implode(',',array_fill(0,count($selectedTypes),'?')).')';foreach($selectedTypes as $selectedType){$params[]=$selectedType;$types.='s';}}if($location!==''){$sql.=' AND (a.district LIKE ? OR a.address LIKE ?)';$params[]='%'.$location.'%';$params[]='%'.$location.'%';$types.='ss';}
if ($nameQuery !== '') {
    $sql .= " AND a.accommodation_name LIKE ? ESCAPE '!'";
    $params[] = '%' . strtr($nameQuery, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $types .= 's';
}
if($roomsReady){$sql.=" AND ((a.accommodation_type='Hotel' AND (EXISTS(SELECT 1 FROM accommodation_room_types rt WHERE rt.accommodation_id=a.accommodation_id AND rt.max_guests>=? AND rt.room_count>0) OR (NOT EXISTS(SELECT 1 FROM accommodation_room_types rt WHERE rt.accommodation_id=a.accommodation_id) AND a.max_guests>=?))) OR (a.accommodation_type<>'Hotel' AND a.max_guests>=?))";$params[]=$guests;$params[]=$guests;$params[]=$guests;$types.='iii';}else{$sql.=' AND a.max_guests>=?';$params[]=$guests;$types.='i';}
$sql.=' ORDER BY a.created_at DESC';$q=$conn->prepare($sql);if($params)$q->bind_param($types,...$params);$q->execute();$rows=$q->get_result()->fetch_all(MYSQLI_ASSOC);$q->close();
$stayTerm=in_array($_GET['stay_term']??'',['short','long'],true)?$_GET['stay_term']:'';
$eventOnly=($_GET['event']??'')==='1212';
$results=[];
foreach($rows as $a){if($eventOnly&&!mh_event_participates((int)$a['accommodation_id']))continue;$rentalTerms=rental_terms((int)$a['accommodation_id']);if($stayTerm&&$rentalTerms['stay_term']!=='both'&&$rentalTerms['stay_term']!==$stayTerm)continue;$a=array_merge($a,property_options((int)$a['accommodation_id']));$a=mh_apply_rate($a,$stayTerm==='long'?'monthly':'nightly');$rentalTerms=mh_booking_terms($rentalTerms,$a);if($a['accommodation_type']==='Apartment')$a['breakfast']=0;$a['facilities']=property_facilities((int)$a['accommodation_id']);
 if(isset($_GET['wifi'])&&empty($a['wifi']))continue;if(isset($_GET['breakfast'])&&empty($a['breakfast']))continue;if(isset($_GET['cancellation'])&&(int)$a['cancellation_hours']===0)continue;if(isset($_GET['parking'])&&!in_array('parking',$a['facilities'],true))continue;
 $rooms=has_room_types($a['accommodation_type'])?property_rooms((int)$a['accommodation_id']):[];
 $eligible=array_values(array_filter($rooms,fn($r)=>(int)$r['max_guests']>=$guests&&(int)$r['room_count']>0));
 usort($eligible,fn($x,$y)=>(float)$x['price']<=>(float)$y['price']);$a['sample_room']=$eligible[0]??null;
 $sampleRate=(float)($a['sample_room']['price']??$a['rental_price']);$sampleRoomId=(int)($a['sample_room']['room_type_id']??0);
 $previewDate=($datesSelected&&!$searchDateError)?$cin:date('Y-m-d');
 $a['mh_original_price']=$sampleRate;$a['display_price']=$sampleRate;$a['mh_sale']=null;$a['quote_error']='';$a['dated_price']=false;
 if($datesSelected&&!$searchDateError){try{if($a['rental_period']==='Monthly'){$monthlyQuote=mh_monthly_quote($a,$sampleRate,$cin,$cout,$sampleRoomId,(($_SESSION['role']??'')==='customer'?(int)($_SESSION['user_id']??0):0));rental_check_duration($rentalTerms,$monthlyQuote['months']);$a['display_price']=round($monthlyQuote['total']/$monthlyQuote['months'],2);$a['mh_original_price']=round($monthlyQuote['original_subtotal']/$monthlyQuote['months'],2);}else{$nights=(int)mh_date_object($cin)->diff(mh_date_object($cout))->days;rental_check_duration($rentalTerms,$nights);$quote=mh_nightly_quote($a,$sampleRate,$cin,$cout,$sampleRoomId,(($_SESSION['role']??'')==='customer'?(int)($_SESSION['user_id']??0):0));$a['display_price']=round($quote['total']/$quote['nights'],2);$a['mh_original_price']=round(($quote['original_subtotal']+$quote['surcharges'])/$quote['nights'],2);$a['dated_price']=true;}$a['mh_sale']=($a['display_price']<$a['mh_original_price'])?['discount_percent'=>round(100*($a['mh_original_price']-$a['display_price'])/max(.01,$a['mh_original_price']),1),'valid_to'=>$cout]:null;}catch(Throwable $e){$a['quote_error']=$e->getMessage();}}
 else {[$cut,$offer]=mh_quote_discount($a,$sampleRoomId,(($_SESSION['role']??'')==='customer'?(int)($_SESSION['user_id']??0):0),$sampleRate,$previewDate);$a['display_price']=round($sampleRate-$cut,2);$a['mh_sale']=$cut>0?['discount_percent'=>$offer['percent'],'valid_to'=>$previewDate]:null;}
 if((isset($_GET['discount_now'])||isset($_GET['offers']))&&!$a['mh_sale'])continue;
 if($a['display_price']<$minPrice||($maxPrice>0&&$a['display_price']>$maxPrice))continue;
 $results[]=$a;
}
if($sort==='price_low')usort($results,fn($x,$y)=>$x['display_price']<=>$y['display_price']);if($sort==='price_high')usort($results,fn($x,$y)=>$y['display_price']<=>$x['display_price']);if($sort==='rating')usort($results,fn($x,$y)=>(float)$y['rating']<=>(float)$x['rating']);
?><!doctype html><html lang="en"><head><base href="../"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Search Result | MyHome</title><link rel="stylesheet" href="css/myhome-search-prototype.css?v=approved2"><link rel="stylesheet" href="css/currency.css?v=20261114f"><link rel="stylesheet" href="css/myhome-search-small-fixes.css?v=1"><link rel="stylesheet" href="css/myhome-small-adjustments.css?v=20261122"><link rel="stylesheet" href="css/approved-ui.css?v=20261123currency"><link rel="stylesheet" href="css/myhome-approved-discount.css?v=finalpink"><style>.mh-sale-tag{position:absolute;right:14px;top:14px;background:#FFE4E8;color:#0A0F1C;border-radius:10px;padding:9px 12px;font-size:17px;font-family:Fraunces,Georgia,serif;font-weight:700;z-index:3}.stay{position:relative}</style><link rel="stylesheet" href="css/mh-final-approved.css?v=20261125d"><link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="css/module-three-layer.css?v=1">
<link rel="stylesheet" href="css/search-detail-refined.css?v=20261206d">
<style id="mh-action-polish">
/* Midnight Slate action contrast; preserve semantic and icon controls. */
@media screen {
html body.mh-module-theme.property-body .mh-package-row .mh-package-offer {border-radius:22px!important;background:#f5f8fc!important;border:1px solid #d6e2ee!important;min-width:0;box-sizing:border-box;}
html body.mh-module-theme.property-body .mh-package-offer .mh-package-bottom {min-width:0;}
html body.mh-module-theme.property-body .mh-package-offer .mh-room-price-stack {overflow-wrap:anywhere;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.dark-button,.select-room,.search-button,.find-btn,.checkout-btn,.receipt-btn-primary,.mh-confirm-btn,.mh-success-button,.stay-modal-confirm,.bh-stay-btn,.full-button) {background:#29394F!important;color:#fff!important;border-color:#29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a):is(.btn-secondary,.secondary,.summary-contact,.mh-cancel-btn,.stay-modal-cancel,.checkout-cancel,.mh-keep-btn) {background:#fff!important;color:#29394F!important;border:1px solid #29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.select-room,.search-button,.find-btn,.checkout-btn):not(:disabled):not([aria-disabled=true]):hover {background:#40536B!important;color:#fff!important;}
html body :is(button,a,input[type=submit]):is(:disabled,[aria-disabled=true]):not(.heart):not(.detail-heart) {background:#dce2e9!important;color:#435269!important;border-color:#c5ced9!important;opacity:1!important;text-shadow:none!important;}
html body.mh-module-theme.property-body .mh-package-offer .select-room:is(.selected,.active,[aria-pressed=true]) {outline:2px solid #71859D!important;outline-offset:2px;}
html body :is(button,a,input[type=submit]):focus-visible {outline:2px solid #71859D;outline-offset:3px;}
}
</style><link rel="stylesheet" href="css/mh-requested-update.css?v=1"></head><body class="mh-module-theme mh-stay-search"><header class="hero"><nav class="nav"><a class="logo" href="index.php" style="color:#fff;text-decoration:none"><img src="assets/images/myhome-mark.svg" alt="" aria-hidden="true">MyHome</a><div class="nav-links"><a href="index.php">Home</a><a href="accommodation/stays.php" class="active">Stays</a><?php if(($_SESSION['role']??'')==='customer'):?><a href="booking/view_booking.php">My Bookings</a><?php endif;?><a href="contact.php">Contact</a><a href="help.php">Help</a></div><div class="nav-right"><button type="button" data-currency-open style="border:0;background:none;color:white">MYR ▾</button><?php if(($_SESSION['role']??'')==='customer'&&!empty($_SESSION['user_id'])):?><a class="mh-saved-heart" href="customer/favourites.php" aria-label="Saved trips and favourite accommodations" title="Saved trips and favourites"><svg viewBox="0 0 24 24"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/></svg></a><?php endif;?><a class="account" href="<?=empty($_SESSION['user_id'])?'login.php':(($_SESSION['role']??'')==='owner'?'owner/profile.php':'customer/profile.php')?>" style="text-decoration:none"><?php if($mhHeaderUser): ?>
<span class="account-avatar"><?php $mhAvatar=avatar_url($mhHeaderUser);if($mhAvatar): ?><img src="<?=esc($mhAvatar)?>" alt=""><?php else: ?><?=esc(mb_strtoupper(mb_substr((string)$mhHeaderUser['full_name'],0,1)))?><?php endif; ?></span><span class="account-name"><?=esc($mhHeaderUser['full_name'])?></span>
<?php else: ?>Log in<?php endif; ?></a></div></nav>
<form class="mh-name-search" role="search" aria-label="Search by accommodation name" method="get" action="accommodation/stays.php">
    <?php foreach ($nameSearchFilters as $key => $value): ?>
        <?php if ($key === 'types'): ?>
            <?php foreach (array_keys($selectedTypes) as $selectedType): ?>
                <input type="hidden" name="types[]" value="<?= esc($selectedType) ?>">
            <?php endforeach; ?>
        <?php elseif (is_string($value)): ?>
            <input type="hidden" name="<?= esc($key) ?>" value="<?= esc($value) ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <div class="mh-name-search-field">
        <label for="accommodation-name">Accommodation name</label>
        <div class="mh-name-search-controls">
            <input type="search" id="accommodation-name" name="accommodation_name"
                placeholder="Search by accommodation name" maxlength="150"
                autocomplete="off" value="<?= esc($nameQuery) ?>">
            <button type="button" class="mh-name-search-toggle" aria-label="Show accommodation suggestions"
                title="Show accommodation suggestions" hidden></button>
        </div>
        <ul class="mh-name-suggestions" id="accommodation-suggestions" role="listbox"
            aria-label="Matching accommodations" hidden></ul>
    </div>
    <button type="submit" class="submit mh-name-submit">Search</button>
</form>
<script type="application/json" id="accommodation-name-index"><?= json_encode($nameSuggestions,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="js/accommodation-name-search.js?v=20261210d" defer></script>
<div class="hero-title"><div class="eyebrow">RESULTS · <?=esc(strtoupper($location?:'SABAH'))?> · <?=$guests?> GUEST<?=$guests===1?'':'S'?></div><h1>Search Result</h1></div></header>
<main class="shell"><div class="layout"><aside class="filters"><h2>Your search</h2><form id="searchForm" method="get" action="accommodation/stays.php">
    <?php if ($nameQuery !== ''): ?>
        <input type="hidden" name="accommodation_name" value="<?= esc($nameQuery) ?>">
    <?php endif; ?>
<?php if($eventOnly):?><input type="hidden" name="event" value="1212"><?php endif;?>
<?php
function mh_proto_select($id,$label,$name,$options,$selected){echo '<div class="field"><label for="'.$id.'">'.esc($label).'</label><div class="select" data-select="'.$id.'"><button type="button" class="select-btn" aria-expanded="false"><span>'.esc($options[(string)$selected]??reset($options)).'</span><span>⌄</span></button><div class="select-menu" role="listbox">';foreach($options as $v=>$text){echo '<button type="button" role="option" data-value="'.esc((string)$v).'" class="'.((string)$v===(string)$selected?'selected':'').'">'.esc($text).'</button>';}echo '</div><input type="hidden" id="'.$id.'" name="'.$name.'" value="'.esc((string)$selected).'"></div></div>';}
$dest=[''=>'All Sabah locations'];foreach($areas as $area)$dest[$area]=$area;if($location!==''&&!isset($dest[$location]))$dest[$location]=$location;
mh_proto_select('destination','Destination','location',$dest,$location);
mh_proto_select('propertyType','Accommodation type','type',[''=>'All types','hotel'=>'Hotel','homestay'=>'Homestay','apartment'=>'Apartment'],strtolower($type));
mh_proto_select('stayTerm','Stay duration','stay_term',[''=>'Any duration','short'=>'Short term','long'=>'Long term'],$stayTerm);
?>
<div class="field"><label for="searchDateTrigger">Check-in — Check-out</label><div class="search-calendar stay-date-wrap"><button type="button" class="select-btn" id="searchDateTrigger" aria-expanded="false"><span><?=($cin&&$cout)?esc(date('d M Y',strtotime($cin)).' – '.date('d M Y',strtotime($cout))):'Select check-in – check-out'?></span><span>⌄</span></button><input id="searchIn" type="hidden" name="checkin" value="<?=esc($cin)?>"><input id="searchOut" type="hidden" name="checkout" value="<?=esc($cout)?>"><div id="stayCalendar" class="stay-calendar" hidden><div class="stay-calendar-head"><button type="button" id="stayPrev">‹</button><strong id="stayMonth"></strong><button type="button" id="stayNext">›</button></div><div class="stay-weekdays"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div><div id="stayDays" class="stay-days"></div><p id="stayDateStatus">Select check-in, then check-out</p><div class="stay-calendar-actions"><button type="button" id="stayCancel">Cancel</button><button type="button" id="stayApply">Apply</button></div></div></div></div>
<?php $guestOpts=[];for($g=1;$g<=100;$g++)$guestOpts[$g]=$g.' '.($g===1?'guest':'guests');mh_proto_select('guestCount','Guests','guests',$guestOpts,$guests); ?>
<button class="submit" type="submit">Search stays</button><div class="rule"></div><div style="display:flex;align-items:center;justify-content:space-between"><h2 style="font-size:18px;margin:0">Popular filters</h2><a href="accommodation/stays.php" style="color:#667085;font-size:11px">Reset</a></div>
<?php foreach(['breakfast'=>'Breakfast included','wifi'=>'Free Wi-Fi','parking'=>'Free parking','cancellation'=>'Free cancellation','discount_now'=>'Discount now'] as $key=>$label):?><label class="filter-row"><input type="checkbox" name="<?=$key?>" value="1" <?=isset($_GET[$key])?'checked':''?> <?=($key==='parking'?!$mediaReady:!$optionsReady)?'disabled':''?>><?=esc($label)?></label><?php endforeach;?>
<div class="rule"></div><h2 style="font-size:17px;margin:0 0 12px">Price range</h2><div class="price-pair"><label>Min RM<input type="number" min="0" step="0.01" name="min_price" value="<?=esc($minPrice)?>"></label><label>Max RM<input type="number" min="0" step="0.01" name="max_price" placeholder="Any" value="<?=$maxPrice>0?esc($maxPrice):''?>"></label></div>
<?php mh_proto_select('sort','Sort by','sort',['newest'=>'Newest listings','price_low'=>'Price: low to high','price_high'=>'Price: high to low','rating'=>'Highest rated'],$sort); ?>
<button class="submit" type="submit">Apply filters</button></form></aside>
<section class="results"><div class="result-top"><h2><?=count($results)?> stays found in <?=esc($location?:'Sabah')?></h2></div><?php if($searchDateError):?><p class="error"><?=esc($searchDateError)?></p><?php endif;?>
<div class="results-grid" id="resultsGrid"><div class="cards" id="stayCards">
<?php foreach($results as $a):$room=$a['sample_room'];$photo=$room['images'][0]['image_path']??$a['photo'];$url=stay_details_url((int)$a['accommodation_id']);if(($a['rental_mode']??'')==='both'&&$a['rental_period']==='Monthly')$url.='&rental_mode=monthly';$saved=in_array((int)$a['accommodation_id'],$savedIds,true);$preview=['name'=>$a['accommodation_name'],'district'=>$a['district'],'type'=>$a['accommodation_type'],'photo'=>$photo?:'assets/images/stay-1.jpg','price'=>number_format((float)$a['display_price'],2),'period'=>$a['rental_period'],'rating'=>$a['rating'],'reviews'=>$a['review_count'],'guests'=>$a['max_guests'],'rooms'=>$room['room_count']??null,'wifi'=>!empty($a['wifi']),'breakfast'=>!empty($a['breakfast']),'url'=>$url];?>
<article class="stay" tabindex="0" role="button" aria-label="Preview <?=esc($a['accommodation_name'])?>" data-preview="<?=esc(json_encode($preview,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_TAG))?>"><img class="stay-image" src="<?=esc($photo?:'assets/images/stay-1.jpg')?>" alt="<?=esc($a['accommodation_name'])?>" loading="lazy"><?php if(!empty($a['mh_sale'])):?><span class="mh-sale-tag">On sale</span><?php endif;?><div class="heart-wrap"><?php if(($_SESSION['role']??'')==='customer'):?><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="favourite"><input type="hidden" name="accommodation_id" value="<?=(int)$a['accommodation_id']?>"><button class="heart <?=$saved?'saved':''?>" aria-label="<?=$saved?'Remove from favourites':'Save to favourites'?>" aria-pressed="<?=$saved?'true':'false'?>"><?=heart_icon()?></button></form><?php else:?><a href="auth/login.php" class="heart" aria-label="Log in to save"><?=heart_icon()?></a><?php endif;?></div>
<div class="stay-info"><h3><?=esc($a['accommodation_name'])?></h3><div class="subtle">⌖ <?=esc($a['district'])?>, Sabah</div><div class="perks"><?php if(!empty($a['wifi'])):?><span>Free Wi-Fi</span><?php endif;?><?php if(!empty($a['breakfast'])):?><span>Breakfast included</span><?php endif;?></div><?php if($room):?><div class="room"><?=esc($room['room_name'])?></div><div class="specs"><?=esc($room['bed_description'])?> · <?=(int)$room['bathrooms']?> bathrooms · <?=(int)$room['max_guests']?> guests</div><div class="available"><?=(int)$room['room_count']?> rooms / units left</div><?php else:?><div class="specs"><?=(int)$a['bedrooms']?> bedrooms · <?=(int)$a['bathrooms']?> bathrooms · Up to <?=(int)$a['max_guests']?> guests</div><?php endif;?><span class="type"><?=esc($a['accommodation_type'])?></span></div>
<div class="price"><div class="status"><?=$a['rating']?'★ '.number_format((float)$a['rating'],1).' / 5':'New · No reviews yet'?></div><small>Prices start from</small><strong style="<?=!empty($a['mh_sale'])?'color:#0A0F1C;font-family:Fraunces,Georgia,serif;':''?>">RM <?=number_format((float)$a['display_price'],2)?></strong><?php if(!empty($a['mh_sale'])):?><del style="color:#87909b;font-size:13px">RM <?=number_format((float)$a['mh_original_price'],2)?></del> <span class="mh-price-discount"><?=number_format((float)$a['mh_sale']['discount_percent'],0)?>% off</span><?php endif;?><small>/ <?=$a['rental_period']==='Monthly'?'month':($a['dated_price']?'night (average)':'night (base rate)')?></small></div></article><?php endforeach;?>
<?php if(!$results):?><div class="notice"><h3>No stays match your search</h3><p><?= $nameQuery !== '' ? 'Try another accommodation name or fewer filters.' : 'Try another area, fewer guests or fewer filters.' ?></p><a href="accommodation/stays.php">Clear filters</a></div><?php endif;?></div>
<aside class="preview" hidden id="preview"><button class="close" id="close" type="button" aria-label="Close accommodation preview">×</button><img class="preview-photo" id="detailPhoto" alt="Accommodation photo"><div class="preview-body"><span class="type" id="detailType"></span><h2 id="detailName"></h2><p class="subtle" id="detailLocation"></p><p id="detailRating"></p><h3>Facilities</h3><div class="preview-facilities" id="detailFacilities"></div><h3>About this stay</h3><p id="detailAbout"></p><div class="detail-box"><p id="detailCapacity"></p><p id="detailAvailability"></p><p id="detailPrice"></p></div><a class="booking" id="detailBooking" href="#">Booking →</a></div></aside></div>
<section class="promo" id="promo"><div><div class="eyebrow">FEATURED ACCOMMODATION</div><h3 id="promoName">Discover more stays in Sabah</h3></div><a class="promo-link" id="promoLink" href="index.php">View stay →</a></section><div class="promo-controls"><button id="promoPrev" type="button" aria-label="Previous advertisement">‹</button><div id="promoDots"></div><button id="promoNext" type="button" aria-label="Next advertisement">›</button></div>
</section></div></main><script src="js/myhome-search-prototype.js?v=20261206d"></script><script src="js/stays-date-range.js?v=1"></script><script src="js/currency.js?v=display2"></script><script src="js/profile-menu.js?v=20261116final"></script><?php $mhAssistantRoot='';include __DIR__.'/../includes/myhome_assistant.php';?><script src="js/home-assistant-dock.js"></script></body></html>
