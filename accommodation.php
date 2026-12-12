<?php
require_once __DIR__ . '/includes/verification.php';
require_once __DIR__.'/includes/accommodation.php';$id=(int)($_GET['id']??0);$role=$_SESSION['role']??'';$uid=(int)($_SESSION['user_id']??0);$a=property_row($id);if(!$a && $role==='owner' && $uid){$a=property_row($id,$uid);}if(!$a){http_response_code(404);exit('Accommodation not available.');}$a=mh_apply_rate($a,$_GET['rental_mode']??'nightly');$isPropertyOwner=($role==='owner' && $uid>0 && (int)$a['owner_id']===$uid);$message='';$searchLocation=(string)($_GET['location']??$a['district']);$searchIn=(string)($_GET['checkin']??'');$searchOut=(string)($_GET['checkout']??'');$searchGuests=max(1,min(16,(int)($_GET['guests']??1)));
if($_SERVER['REQUEST_METHOD']==='POST'){if(!$uid){header('Location: login.php');exit;}check_token();if($role==='customer'&&($_POST['action']??'')==='favourite'){$s=$conn->prepare('SELECT favourite_id FROM favourites WHERE customer_id=? AND accommodation_id=? LIMIT 1');$s->bind_param('ii',$uid,$id);$s->execute();$exists=$s->get_result()->fetch_assoc();$s->close();$sql=$exists?'DELETE FROM favourites WHERE customer_id=? AND accommodation_id=?':'INSERT INTO favourites(customer_id,accommodation_id) VALUES(?,?)';$s=$conn->prepare($sql);$s->bind_param('ii',$uid,$id);$s->execute();$s->close();header('Location: accommodation.php?id='.$id);exit;}if($role==='customer'&&($_POST['action']??'')==='review'){header('Location: customer/reviews.php');exit;}}
require_once __DIR__.'/includes/stay_completion.php';
require_once __DIR__.'/includes/avatar.php';
$categoryScores=[];if(stay_ready()){foreach(stay_rows('SELECT cs.* FROM review_category_scores cs JOIN reviews r ON r.review_id=cs.review_id WHERE r.accommodation_id=?','i',[$id]) as $score){$categoryScores[(int)$score['review_id']]=$score;}}
$s=$conn->prepare('SELECT r.*,u.full_name FROM reviews r JOIN users u ON u.user_id=r.customer_id WHERE r.accommodation_id=? ORDER BY r.review_date DESC');$s->bind_param('i',$id);$s->execute();$reviews=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();$fav=false;if($role==='customer'){$s=$conn->prepare('SELECT 1 FROM favourites WHERE customer_id=? AND accommodation_id=? LIMIT 1');$s->bind_param('ii',$uid,$id);$s->execute();$fav=(bool)$s->get_result()->num_rows;$s->close();}$photos=property_images($id);usort($photos,fn($x,$y)=>(int)$x['image_id']<=>(int)$y['image_id']);
$localPanorama='';
$legacyTour=!$localPanorama&&!empty($a['virtual_tour_url'])&&public_tour_url($a['virtual_tour_url'])?$a['virtual_tour_url']:'';
$rooms=has_room_media($a['accommodation_type'])?property_rooms($id):[];
$facilities=property_facilities($id);$hasTour=(bool)$legacyTour;foreach($rooms as $room)if(!empty($room['virtual_tour_url'])&&public_tour_url($room['virtual_tour_url']))$hasTour=true;
$terms=rental_terms($id);$reviewCount=count($reviews);$average=$reviewCount?number_format(array_sum(array_column($reviews,'rating'))/$reviewCount,2):null;
$availableRooms=array_values(array_filter($rooms,fn($r)=>(int)$r['room_count']>0));$basePrice=has_room_types($a['accommodation_type'])&&$rooms?min(array_column($availableRooms?:$rooms,'price')):$a['rental_price'];
$fromPrice=discounted_price($a,$basePrice);
$mhDetailDate=($searchIn && preg_match('/^\d{4}-\d{2}-\d{2}$/',$searchIn))?$searchIn:date('Y-m-d');
$mhDisplayOffers=[];
if(has_room_types($a['accommodation_type']) && $rooms){
 foreach($availableRooms?:$rooms as $mhRoom){$mhRid=(int)$mhRoom['room_type_id'];$mhBase=(float)$mhRoom['price'];[$mhCut,$mhOffer]=mh_quote_discount($a,$mhRid,0,$mhBase,$mhDetailDate);$mhDisplayOffers[]=['base'=>$mhBase,'price'=>round($mhBase-$mhCut,2),'offer'=>$mhOffer,'room'=>$mhRid];}
 usort($mhDisplayOffers,fn($x,$y)=>$x['price']<=>$y['price']);
 if($mhDisplayOffers){$fromPrice=$mhDisplayOffers[0]['price'];$basePrice=$mhDisplayOffers[0]['base'];}
}else{[$mhCut,$mhOffer]=mh_quote_discount($a,0,0,(float)$basePrice,$mhDetailDate);$fromPrice=round($basePrice-$mhCut,2);$mhDisplayOffers[]=['base'=>$basePrice,'price'=>$fromPrice,'offer'=>$mhOffer,'room'=>0];}
$mhLeadingOffer=$mhDisplayOffers[0]['offer']??['percent'=>0,'name'=>''];
$mhLeadingPercent=(float)($mhLeadingOffer['percent']??0);
$mapQuery=$a['latitude']!==null&&$a['longitude']!==null?$a['latitude'].','.$a['longitude']:$a['address'].', '.$a['district'].', Sabah, Malaysia';
$mapUrl='https://maps.google.com/maps?q='.rawurlencode($mapQuery).'&output=embed';
$reviewers=count(array_unique(array_column($reviews,'customer_id')));
$navUser=null;
if($uid){$navStmt=$conn->prepare('SELECT full_name,profile_image FROM users WHERE user_id=?');$navStmt->bind_param('i',$uid);$navStmt->execute();$navUser=$navStmt->get_result()->fetch_assoc();$navStmt->close();}

?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=esc($a['accommodation_name'])?> | MyHome</title><link rel="stylesheet" href="css/accounts.css"><link rel="stylesheet" href="css/accommodations.css?v=20261113d"><link rel="stylesheet" href="css/property-detail.css?v=20261113h"><link rel="stylesheet" href="css/select-controls.css?v=20261113h"><link rel="stylesheet" href="vendor/pannellum/pannellum.css"><link rel="stylesheet" href="css/design-refinements.css?v=20261114g"><link rel="stylesheet" href="css/brand-unified.css?v=20261114g"><link rel="stylesheet" href="css/currency.css?v=20261114f"><link rel="stylesheet" href="css/messaging.css?v=20261114g"><link rel="stylesheet" href="css/feature-update.css?v=20261116"><link rel="stylesheet" href="css/approved-ui.css?v=20261122propertyfix2"><link rel="stylesheet" href="css/property-approved-prototype.css?v=20261122packages3"><link rel="stylesheet" href="css/room-packages-v3.css?v=4"><link rel="stylesheet" href="css/myhome-discount-detail-compact.css?v=2"><style id="mh-calendar-isolated-style">
/* Calendar lives directly under body, outside the search form. */
body.property-body .mh-property-search {position:relative!important;z-index:3!important;overflow:visible!important}
body.property-body .mh-search-form {display:grid!important;grid-template-columns:1.1fr 1.8fr .8fr auto!important;gap:14px!important;align-items:end!important}
body.property-body .mh-search-form>label {min-width:0!important;display:flex!important;flex-direction:column!important;gap:7px!important}
body.property-body .mh-search-form .stay-date-wrap {position:relative!important;display:block!important;height:43px!important;min-width:0!important;width:100%!important}
body.property-body #searchDateTrigger {display:block!important;width:100%!important;height:43px!important;text-align:left!important;padding:0 12px!important;background:rgba(255,255,255,.15)!important;color:white!important;border:1px solid rgba(255,255,255,.3)!important;border-radius:14px!important;font:12px Inter,Arial,sans-serif!important}
body.property-body #detailLocation,body.property-body #detailGuests {border-radius:14px!important}
body.property-body #stayCalendar {position:fixed!important;display:block!important;width:340px!important;max-width:calc(100vw - 24px)!important;height:auto!important;min-height:0!important;margin:0!important;padding:16px!important;box-sizing:border-box!important;z-index:2147483000!important;background:#fff!important;color:#101827!important;border:1px solid #e5e7eb!important;border-radius:20px!important;box-shadow:0 18px 45px #0003!important;overflow:visible!important;font:12px Inter,Arial,sans-serif!important;letter-spacing:normal!important;text-align:left!important;backdrop-filter:none!important}
body.property-body #stayCalendar[hidden] {display:none!important}
body.property-body #stayCalendar .stay-calendar-head,body.property-body #stayCalendar .stay-calendar-actions {display:flex!important;flex-direction:row!important;justify-content:space-between!important;align-items:center!important;gap:8px!important}
body.property-body #stayCalendar .stay-calendar-head strong {color:#101827!important;font-size:13px!important;font-weight:700!important}
body.property-body #stayCalendar .stay-weekdays,body.property-body #stayCalendar .stay-days {display:grid!important;grid-template-columns:repeat(7,minmax(0,1fr))!important;gap:3px!important;width:100%!important;margin-top:12px!important;text-align:center!important}
body.property-body #stayCalendar .stay-weekdays span {color:#475467!important;font-size:11px!important;font-weight:500!important}
body.property-body #stayCalendar button {box-sizing:border-box!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;width:auto!important;height:auto!important;min-height:0!important;margin:0!important;padding:8px 10px!important;background:#f3f3f3!important;color:#101827!important;border:0!important;border-radius:10px!important;box-shadow:none!important;font:12px Inter,Arial,sans-serif!important;letter-spacing:normal!important;cursor:pointer!important}
body.property-body #stayCalendar .stay-days button {display:flex!important;width:100%!important;aspect-ratio:1!important;padding:0!important;background:#fff!important;color:#101827!important;border-radius:50%!important}
body.property-body #stayCalendar .stay-days button:hover:not(:disabled) {background:#f3f3f3!important}
body.property-body #stayCalendar .stay-days button:disabled {color:#b8bcc5!important;cursor:default!important}
body.property-body #stayCalendar .stay-days button.between {background:#e9e9e9!important;border-radius:8px!important}
body.property-body #stayCalendar .stay-days button.selected {background:#101827!important;color:#fff!important;border-radius:50%!important}
body.property-body #stayCalendar #stayDateStatus {margin:14px 0 12px!important;color:#475467!important;font-size:12px!important;font-weight:400!important}
body.property-body #stayCalendar #stayApply {background:#101827!important;color:#fff!important}
@media(max-width:700px){body.property-body .mh-search-form{grid-template-columns:1fr 1fr!important}body.property-body .mh-search-form>button{grid-column:span 2!important}}

/* Rounded custom dropdowns: only location and guests */
body.property-body .mh-search-form .mh-custom-select{position:relative;width:100%;min-width:0}
body.property-body .mh-custom-select>select{position:absolute!important;width:1px!important;height:1px!important;opacity:0!important;pointer-events:none!important;clip-path:inset(50%)!important}
body.property-body .mh-custom-select-trigger{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;width:100%!important;height:43px!important;padding:0 13px!important;border:1px solid rgba(255,255,255,.3)!important;border-radius:15px!important;background:rgba(255,255,255,.15)!important;color:#fff!important;text-align:left!important;font:12px Inter,Arial,sans-serif!important;box-shadow:none!important}
body.property-body .mh-custom-select-trigger::after{content:'';width:7px;height:7px;border-right:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg) translateY(-2px);flex-shrink:0}
body.property-body .mh-custom-select-menu{position:absolute!important;top:calc(100% + 7px)!important;left:0!important;width:100%!important;min-width:190px!important;max-height:260px!important;overflow-y:auto!important;z-index:2147482000!important;padding:6px!important;border:1px solid #e5e7eb!important;border-radius:17px!important;background:#fff!important;box-shadow:0 15px 40px #0003!important;box-sizing:border-box!important}
body.property-body .mh-custom-select-menu[hidden]{display:none!important}
body.property-body .mh-custom-select-menu button{display:block!important;width:100%!important;margin:0!important;padding:10px 12px!important;text-align:left!important;border:0!important;border-radius:10px!important;background:transparent!important;color:#101827!important;font:12px Inter,Arial,sans-serif!important;box-shadow:none!important;min-height:0!important;height:auto!important}
body.property-body .mh-custom-select-menu button:hover,body.property-body .mh-custom-select-menu button[aria-selected=true]{background:#f3f3f3!important;color:#101827!important}
body.property-body .mh-custom-select-trigger:focus-visible,body.property-body .mh-custom-select-menu button:focus-visible{outline:2px solid #101827!important;outline-offset:2px!important}

/* Header consistency with Search Results */
body.property-body .property-nav .detail-brand img{height:43px!important;max-width:210px!important;width:auto!important;object-fit:contain!important}
body.property-body .property-nav .detail-brand{display:inline-flex!important;align-items:center!important}
</style><link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="css/module-three-layer.css?v=1">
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
</style><style>
html body.property-body .mh-photo-grid{display:grid!important;grid-template-columns:minmax(0,4fr) minmax(0,1fr)!important;grid-template-rows:minmax(0,1fr)!important;height:clamp(260px,37vw,520px)!important;min-height:0!important;gap:10px!important;overflow:hidden!important;box-sizing:border-box!important;}
html body.property-body .mh-photo-grid.mh-single-photo{grid-template-columns:minmax(0,1fr)!important;}
html body.property-body .mh-photo-grid .property-hero{position:relative!important;height:100%!important;min-height:0!important;min-width:0!important;overflow:hidden!important;border-radius:16px!important;}
html body.property-body .mh-photo-grid .property-hero>img{display:block!important;width:100%!important;height:100%!important;object-fit:cover!important;}
html body.property-body .mh-photo-grid .mh-photo-mosaic{display:grid!important;grid-template-columns:minmax(0,1fr)!important;grid-template-rows:repeat(var(--photo-count),minmax(0,1fr))!important;height:100%!important;min-height:0!important;gap:8px!important;overflow:hidden!important;}
html body.property-body .mh-photo-grid .mh-photo-mosaic button{position:relative!important;min-height:0!important;height:100%!important;width:100%!important;padding:0!important;overflow:hidden!important;border-radius:12px!important;}
html body.property-body .mh-photo-grid .mh-photo-mosaic img{display:block!important;width:100%!important;height:100%!important;object-fit:cover!important;}
html body.property-body .mh-photo-grid .tour-link{position:absolute!important;right:16px!important;bottom:14px!important;top:auto!important;color:white!important;background:transparent!important;box-shadow:none!important;filter:none!important;text-shadow:none!important;border:0!important;}
html body.property-body .mh-photo-grid .tour-link svg{filter:none!important;}
@media(max-width:600px){html body.property-body .mh-photo-grid{height:320px!important;grid-template-columns:minmax(0,3fr) minmax(0,1fr)!important;}html body.property-body .mh-photo-grid.mh-single-photo{grid-template-columns:1fr!important;}}
</style></head><body class="mh-module-theme property-body">
<header class="property-nav"><a class="detail-brand" href="index.php"><img src="assets/myhome-logo-transparent.png" alt="MyHome"></a><nav class="detail-top-links" aria-label="Main navigation"><a href="index.php">Home</a><a class="active" href="stays.php">Stays</a><?php if($isPropertyOwner):?><?php if (!mh_property_edit_locked($conn, $id)): ?><a href="owner/edit_accommodation.php?id=<?=$id?>">Edit</a><?php endif; ?><a href="#reviews">Review</a><?php else:?><a href="index.php#footer">Contact</a><?php endif;?><a href="index.php#footer">Help</a></nav><div class="detail-top-account"><button type="button" class="currency-trigger" data-currency-open aria-label="Choose currency">MYR ▾</button><a data-profile-menu href="<?=$uid?($role==='owner'?'owner/dashboard.php':'customer/profile.php'):'login.php'?>"><?php if($navUser):?><?php $mhAvatar=avatar_url($navUser);if($mhAvatar):?><img class="mh-account-avatar" src="<?=esc($mhAvatar)?>" alt="Profile photo"><?php else:?><span class="mh-account-avatar mh-avatar-letter"><?=esc(mb_strtoupper(mb_substr($navUser['full_name'],0,1)))?></span><?php endif;?><span><?=esc($navUser['full_name'])?></span><?php else:?>Log in<?php endif;?></a></div></header><section class="mh-property-search" aria-label="Search stays"><form action="stays.php" method="get" class="mh-search-form" id="detailSearchForm"><label>LOCATION<select name="location" id="detailLocation"><option value="">Select a location in Sabah</option><?php foreach(['Beaufort','Keningau','Kinarut','Kota Kinabalu','Kudat','Kundasang','Papar','Penampang','Putatan','Ranau','Sandakan','Semporna','Tawau','Tenom','Tuaran'] as $district):?><option value="<?=esc($district)?>" <?=strcasecmp($searchLocation,$district)===0?'selected':''?>><?=esc($district)?></option><?php endforeach;?></select></label><label>DATES<div class="stay-date-wrap"><button type="button" class="mh-search-date" id="searchDateTrigger" aria-expanded="false">Choose check-in – check-out</button><input type="hidden" name="checkin" id="searchIn" value="<?=esc($searchIn)?>"><input type="hidden" name="checkout" id="searchOut" value="<?=esc($searchOut)?>"><div class="stay-calendar" id="stayCalendar" hidden><div class="stay-calendar-head"><button type="button" id="stayPrev">‹</button><strong id="stayMonth"></strong><button type="button" id="stayNext">›</button></div><div class="stay-weekdays"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div><div class="stay-days" id="stayDays"></div><p id="stayDateStatus">Select check-in, then check-out</p><div class="stay-calendar-actions"><button type="button" id="stayCancel">Cancel</button><button type="button" id="stayApply">Apply</button></div></div></div></label><label>GUESTS<select name="guests" id="detailGuests"><?php for($g=1;$g<=16;$g++):?><option value="<?=$g?>" <?=$g===$searchGuests?'selected':''?>><?=$g?> <?=$g===1?'guest':'guests'?></option><?php endfor;?></select></label><button type="submit">Search</button></form></section><main class="property-main" id="details"><p class="breadcrumbs"><a href="stays.php">Explore stays</a> / <?=esc($a['accommodation_type'])?></p><div class="property-title"><div><h1><?=esc($a['accommodation_name'])?></h1><p><?=ui_icon('location')?> <?=esc($a['district'])?>, Sabah <a class="rating-link" href="#reviews">★ <?=$average?:'New'?> · <?=$reviewCount?> reviews</a></p></div>
<?php if($role==='customer'):?><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><button name="action" value="favourite" class="detail-heart <?=$fav?'saved':''?>" aria-label="<?=$fav?'Remove from favourites':'Save to favourites'?>" aria-pressed="<?=$fav?'true':'false'?>"><?=heart_icon()?></button></form><?php else:?><a class="detail-heart" href="login.php" aria-label="Log in to save"><?=heart_icon()?></a><?php endif;?></div>
<div class="mh-photo-grid<?=count($photos)<=1?' mh-single-photo':''?>"><div class="property-hero"><?php if($photos):?><img id="heroPhoto" src="<?=esc($photos[0]['image_path'])?>" alt="<?=esc($a['accommodation_name'])?>"><?php else:?><div class="no-photo">Property photos coming soon</div><?php endif;?><span class="property-chip"><?=esc($a['accommodation_type'])?></span><?php if($mhLeadingPercent>0):?><span class="mh-detail-sale-badge">SALE <?=number_format($mhLeadingPercent,0)?>% OFF<?php if($activeSale=mh_active_campaign($id,$mhDetailDate)):?> · <?=max(0,(int)ceil((strtotime($activeSale['valid_to'].' +1 day')-time())/86400))?> days left<?php endif;?></span><?php endif;?><?php if($localPanorama||$legacyTour):?><button type="button" id="openTour" class="tour-link tour-trigger" aria-label="Open 360 degree virtual tour" title="360° tour" data-panorama="<?=esc($localPanorama)?>" data-embed="<?=esc($legacyTour)?>" aria-haspopup="dialog" aria-controls="tourDialog"><?=tour_icon()?></button><?php endif;?></div><?php if(count($photos)>1):?><div class="mh-photo-mosaic" style="--photo-count:<?=min(4,count($photos)-1)?>"><?php for($i=1;$i<=min(4,count($photos)-1);$i++):?><button type="button" class="mh-open-gallery" aria-label="Show accommodation photo <?=$i+1?>"><img src="<?=esc($photos[$i]['image_path'])?>" alt="" loading="lazy"><?php if($i===min(4,count($photos)-1)):?><strong>See all photos</strong><?php endif;?></button><?php endfor;?></div><?php endif;?></div>
<div class="property-layout"><div class="property-content"><section id="overview"><p class="detail-eyebrow"><?=has_room_types($a['accommodation_type'])?strtoupper($a['accommodation_type']).' ROOMS & UNITS':'ENTIRE '.esc(strtoupper($a['accommodation_type']))?></p><div class="property-facts"><?php if(has_room_types($a['accommodation_type'])):?><span><?=ui_icon('home')?> <?=count($rooms)?> room types</span><span><?=bed_icon()?> <?=array_sum(array_column($rooms,'room_count'))?> rooms / units left</span><span><?=people_icon()?> Up to <?=(int)$a['max_guests']?> guests per room</span><?php else:?><span><?=people_icon()?> <?=(int)$a['max_guests']?> guests</span><span><?=bed_icon()?> <?=(int)$a['bedrooms']?> bedrooms</span><span><?=facility_icon('private_bathroom')?> <?=(int)$a['bathrooms']?> bathrooms</span><?php endif;?></div><p class="description"><?=nl2br(esc($a['description']?:'The owner has not added a description yet.'))?></p></section>
<?php if(has_room_types($a['accommodation_type'])):?><section id="rooms" class="mh-choose-room"><h2>Choose your room</h2><p class="detail-muted">Choose the room and payment conditions that suit your stay. The final price is calculated at booking.</p>
<div class="mh-package-list"><?php foreach($rooms as $room):?><?php $rid=(int)$room['room_type_id'];$roomPhotos=$room['images']??[];$roomBase=(float)$room['price'];[$roomCut,$roomOffer]=mh_quote_discount($a,$rid,0,$roomBase,$mhDetailDate);$roomPrice=round($roomBase-$roomCut,2);$roomPercent=(float)($roomOffer['percent']??0);$meta=mh_room_package_info($rid);?>
<article class="mh-package-row"><div class="mh-package-room"><div class="mh-room-image"><?php if($roomPhotos):?><img id="roomPhoto<?=$rid?>" src="<?=esc($roomPhotos[0]['image_path'])?>" alt="<?=esc($room['room_name'])?>" loading="lazy"><?php else:?><span>Room photos coming soon</span><?php endif;?><?php if(!empty($room['virtual_tour_url'])&&public_tour_url($room['virtual_tour_url'])):?><button type="button" class="room-tour tour-trigger" data-embed="<?=esc($room['virtual_tour_url'])?>" aria-label="Open room 360 degree tour"><?=tour_icon()?></button><?php endif;?></div><h3><?=esc($room['room_name'])?></h3><p><?=esc($room['bed_description'])?></p><p><?=(int)$room['max_guests']?> guests · <?=(int)$room['bathrooms']?> bathrooms</p><?php if($meta['details']!==''):?><p><?=nl2br(esc($meta['details']))?></p><?php endif;?><p class="room-stock"><?=(int)$room['room_count']===0?'Sold out':(int)$room['room_count'].' rooms / units left'?></p></div>
<?php foreach(['counter'=>['Pay at counter',1,'Payment at property'],'prepay'=>['Prepay online',.95,'5% less than counter price'],'flex'=>['Free cancellation',1.10,'Cancel free up to 7 days before check-in']] as $code=>$pack):?><?php if($code==='prepay'&&!$meta['allow_prepay'])continue;if($code==='flex'&&!$meta['allow_flexible'])continue;?>
<div class="mh-package-offer"><?php if($roomCut>0):?><span class="mh-room-sale-pill"><?= $roomPercent>0?'SALE '.number_format($roomPercent,0).'% OFF':'SPECIAL OFFER' ?></span><?php endif;?><h3><?=esc($pack[0])?></h3><p>✓ <?=esc($pack[2])?></p><p>✓ <?=(int)$room['max_guests']?> guests</p><?php if($code==='counter'):?><p>✓ Room accommodation</p><?php elseif($code==='prepay'):?><p>✓ Pay online before arrival</p><?php else:?><p>✓ 10% flexible-rate premium</p><?php endif;?><div class="mh-package-bottom"><span class="mh-room-price-stack"><?php if($roomCut>0):?><del>RM <?=number_format(round($roomBase*$pack[1],2),2)?></del><?php endif;?><strong class="<?= $roomCut>0?'mh-room-discounted':'' ?>">RM <?=number_format(round($roomPrice*$pack[1],2),2)?></strong></span><small>/ <?=$a['rental_period']==='Monthly'?'month':'night'?></small><?php if((int)$room['room_count']>0):?><button type="button" class="select-room" data-room="<?=$rid?>" data-package="<?=esc($code)?>" data-name="<?=esc($room['room_name'].' — '.$pack[0])?>" data-base="<?=esc($roomBase*$pack[1])?>" data-price="<?=esc(round($roomPrice*$pack[1],2))?>" data-guests="<?=(int)$room['max_guests']?>" aria-pressed="false">Select room</button><?php else:?><button type="button" disabled>Sold out</button><?php endif;?></div></div><?php endforeach;?></article><?php endforeach;?></div><?php if(!$rooms):?><p class="detail-muted">The owner has not added room types yet.</p><?php endif;?></section><?php else:?><section><h2>Your accommodation</h2><div class="space-card"><span><?=ui_icon('home')?></span><div><h3>Entire <?=esc(strtolower($a['accommodation_type']))?></h3><p><?=(int)$a['bedrooms']?> bedrooms · <?=(int)$a['bathrooms']?> bathrooms · Up to <?=(int)$a['max_guests']?> guests</p></div></div></section><?php endif;?>
<?php include __DIR__.'/includes/rental_terms_detail.php';?><section id="amenities"><h2>Property overview</h2><div class="facility-overview"><?php foreach(facility_catalog() as $key=>$label):if(!in_array($key,$facilities,true))continue;?><div class="facility-line"><?=facility_icon($key)?><span><?=esc($label)?></span></div><?php endforeach;?><?php if(!empty($a['wifi'])):?><div class="facility-line"><?=facility_icon('wifi')?><span>Free Wi-Fi</span></div><?php endif;?></div><?php if(!$facilities&&empty($a['wifi'])):?><p class="detail-muted">The owner has not listed property facilities yet.</p><?php endif;?><div class="stay-benefits"><div><?=facility_icon('wifi')?><div><strong>Wi-Fi</strong><p><?=!empty($a['wifi'])?'Free Wi-Fi available':'Wi-Fi not listed'?></p></div></div><?php if($a['accommodation_type']!=='Apartment'):?><div><?=facility_icon('breakfast')?><div><strong>Breakfast</strong><p><?=!empty($a['breakfast'])?'Breakfast included':'Breakfast not included'?></p></div></div><?php endif;?><div><?=facility_icon('cancellation')?><div><strong>Cancellation</strong><p><?=(int)$a['cancellation_hours']>0?'Free cancellation at least '.(int)$a['cancellation_hours'].' hours before check-in.':'No free cancellation offered.'?></p></div></div></div></section>
<section id="location"><h2>Location</h2><p class="detail-muted"><?=esc($a['address'])?>, <?=esc($a['district'])?>, Sabah</p><iframe class="property-map" title="Accommodation location map" src="<?=esc($mapUrl)?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe><p class="detail-muted"><?=$a['latitude']===null?'Map based on the address; the pin may be approximate.':'Map pin supplied by the owner.'?></p><a target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?=esc(rawurlencode($mapQuery))?>">Open directions ↗</a></section>
<section id="reviews"><h2>★ <?=$average?:'New'?> · <?=$reviewCount?> reviews</h2><p class="detail-muted"><?=$reviewers?> <?= $reviewers===1?'person has':'people have'?> reviewed this accommodation.</p><?php if($message):?><div class="error" role="alert"><?=esc($message)?></div><?php endif;?>
<?php if($role==='customer'):?><p><a class="message-owner" href="customer/reviews.php">Review a completed stay</a></p><p class="detail-muted">Confirm checkout from My Bookings. Once the owner also confirms, your review will unlock.</p><?php endif;?>
<?php foreach($reviews as $r):?><article class="detail-review"><div><strong><?=esc($r['full_name'])?></strong><span class="review-stars" aria-label="<?=(int)$r['rating']?> out of 5 stars"><?=str_repeat('★',(int)$r['rating']).str_repeat('☆',5-(int)$r['rating'])?></span></div><?php if(trim($r['review_comment']??'')!==''):?><p><?=nl2br(esc($r['review_comment']))?></p><?php endif;?><?php if(isset($categoryScores[(int)$r['review_id']])):?><p class="detail-muted"><?php foreach(['cleanliness','facilities','location','service','comfort'] as $category):?><?=esc(ucfirst($category))?>: <?=(int)$categoryScores[(int)$r['review_id']][$category]?>/5 · <?php endforeach;?></p><?php endif;?><?php if($r['owner_reply']):?><div class="owner-reply"><strong>Owner reply</strong><p><?=nl2br(esc($r['owner_reply']))?></p></div><?php endif;?></article><?php endforeach;?><?php if(!$reviews):?><p class="detail-muted">No ratings yet.</p><?php endif;?></section></div>
<div class="stay-sidebar-pair">
    <aside class="stay-summary">
        <p class="detail-eyebrow">
            <?= has_room_types($a['accommodation_type']) ? 'PRICES START FROM' : 'YOUR STAY' ?>
        </p>

        <?php if($mhLeadingPercent>0):?><span class="mh-summary-sale-pill"><?=number_format($mhLeadingPercent,0)?>% OFF</span><?php endif;?>
        <div class="summary-price <?= $fromPrice<$basePrice?'mh-discount-price':'' ?>">
            <strong>RM <span id="summaryPrice"><?= number_format($fromPrice, 2) ?></span></strong>
            <span>/ <?= $a['rental_period'] === 'Monthly' ? 'month' : 'night' ?></span>
        </div>

        <?php $rateChoice = mh_rate_options($a); ?>
        <?php if ($rateChoice['rental_mode'] === 'both'): ?>
            <p class="detail-muted">
                Also available monthly: RM <?= number_format(discounted_price($a, $rateChoice['monthly_price']), 2) ?>
            </p>
            <p>
                <a class="message-owner" href="booking/booking.php?id=<?= $id ?>&amp;rental_mode=monthly">
                    Book a monthly stay
                </a>
            </p>
        <?php endif; ?>

        <p id="selectedRoom" class="detail-muted">
            <?= has_room_types($a['accommodation_type'])
                ? 'Choose a room to calculate your stay.'
                : 'Entire ' . esc(strtolower($a['accommodation_type'])) ?>
        </p>

        <?php if ($fromPrice < $basePrice): ?>
            <p class="discount-note">
                <del id="originalPrice">RM <?= number_format($basePrice, 2) ?></del>
                · <?=esc($mhLeadingOffer['name']??'Discount applied')?>
            </p>
        <?php endif; ?>

        <?php if (has_room_types($a['accommodation_type']) && $rooms && !$availableRooms): ?>
            <p class="room-stock low">All room types are currently sold out.</p>
        <?php else: ?>
            <a id="bookingNow" class="summary-cta"
               href="<?= esc(str_replace('accommodation.php', 'booking/booking.php', stay_details_url($id)) . ($a['rental_period'] === 'Monthly' ? '&rental_mode=monthly' : '')) ?>">
                Book now
            </a>
        <?php endif; ?>

        <?php if ($role === 'customer'): ?>
            <a class="message-owner" href="customer/messages.php?property=<?= $id ?>">Contact owner</a>
        <?php elseif (!$uid): ?>
            <a class="message-owner" href="login.php">Contact owner</a>
        <?php else: ?>
            <a class="message-owner" href="owner/messages.php">Contact owner</a>
        <?php endif; ?>
    </aside>

    <aside class="summary-reviews" aria-label="Reviews summary">
        <p class="detail-eyebrow">REVIEWS</p>
        <strong><?= $reviewCount ? number_format((float)$average, 1) : 'New' ?></strong>
        <?php if ($reviewCount): ?>
            <div class="review-stars" aria-label="<?= esc($average) ?> out of 5">
                <?= str_repeat('★', (int)round((float)$average)) . str_repeat('☆', 5 - (int)round((float)$average)) ?>
            </div>
        <?php endif; ?>
        <p class="detail-muted">
            <?= $reviewCount ?> <?= $reviewCount === 1 ? 'review' : 'reviews' ?>
        </p>
        <a href="#reviews">See all</a>
    </aside>
</div>
</div>
<?php include __DIR__.'/includes/related_stays.php';?><footer class="property-footer"><span>MyHome / Find your next stay.</span><a href="index.php#contact">Help &amp; support</a></footer></main>
<script src="js/stays-date-range.js?v=20261123"></script><script src="js/myhome-detail-search-fix.js?v=20261123"></script><?php if($hasTour):?><dialog class="tour-dialog" id="tourDialog" aria-labelledby="tourTitle"><header><h2 id="tourTitle"><?=esc($a['accommodation_name'])?> · 360° virtual tour</h2><button type="button" id="closeTour" class="tour-close" aria-label="Close virtual tour">✕ Close</button></header><div id="tourStage" class="tour-stage"></div><p id="tourHelp" class="tour-help" role="status"></p></dialog><script src="vendor/pannellum/pannellum.js"></script><script src="js/tour-modal.js?v=20261113h"></script><?php endif;?><script>
document.querySelectorAll('.select-room:not([disabled])').forEach(button=>button.addEventListener('click',()=>{document.querySelectorAll('.select-room').forEach(b=>{b.setAttribute('aria-pressed',String(b===button));b.textContent=b===button?'Selected':'Select room';});document.getElementById('summaryPrice').textContent=Number(button.dataset.price).toLocaleString('en-MY',{minimumFractionDigits:2,maximumFractionDigits:2});document.getElementById('selectedRoom').textContent=button.dataset.name;const original=document.getElementById('originalPrice');if(original)original.textContent='RM '+Number(button.dataset.base).toLocaleString('en-MY',{minimumFractionDigits:2,maximumFractionDigits:2});const bookingLink=document.getElementById('bookingNow');if(bookingLink){const url=new URL(bookingLink.href,window.location.href);url.searchParams.set('room',button.dataset.room);url.searchParams.set('package',button.dataset.package);bookingLink.href=url.href;}}));
document.querySelectorAll('[data-room-photo]').forEach(b=>b.addEventListener('click',()=>document.getElementById(b.dataset.target).src=b.dataset.roomPhoto));
document.querySelectorAll('[data-photo]').forEach(b=>b.addEventListener('click',()=>document.getElementById('heroPhoto').src=b.dataset.photo));
const navLinks=document.querySelectorAll('.detail-sidebar nav a');const observer=new IntersectionObserver(entries=>{entries.forEach(e=>{if(e.isIntersecting)navLinks.forEach(a=>{const active=a.hash==='#'+e.target.id;a.classList.toggle('active',active);if(active)a.setAttribute('aria-current','location');else a.removeAttribute('aria-current');});});},{rootMargin:'-10% 0px -65% 0px'});navLinks.forEach(a=>{const target=document.querySelector(a.hash);if(target)observer.observe(target);});
</script><script src="js/select-controls.js?v=20261113h"></script><script src="js/currency.js?v=display2"></script><script src="js/profile-menu.js?v=20261129detail3"></script><script id="mh-calendar-isolated-position">
/* Move the popup outside flex/grid labels and all clipping/stacking parents. */
(function () {
  const popup = document.getElementById('stayCalendar');
  const trigger = document.getElementById('searchDateTrigger');
  if (!popup || !trigger) return;
  document.body.appendChild(popup);
  function positionPopup() {
    if (popup.hidden) return;
    const r = trigger.getBoundingClientRect();
    const width = Math.min(340, window.innerWidth - 24);
    const left = Math.max(12, Math.min(r.left, window.innerWidth - width - 12));
    popup.style.setProperty('left', left + 'px', 'important');
    popup.style.setProperty('top', (r.bottom + 8) + 'px', 'important');
    popup.style.setProperty('right', 'auto', 'important');
    popup.style.setProperty('bottom', 'auto', 'important');
  }
  trigger.addEventListener('click', positionPopup);
  window.addEventListener('resize', positionPopup);
  window.addEventListener('scroll', positionPopup, true);
})();
</script><script id="mh-rounded-dropdown-script">
(function(){
  const selects=[document.getElementById('detailLocation'),document.getElementById('detailGuests')].filter(Boolean);
  const closeAll=(except)=>document.querySelectorAll('.mh-custom-select-menu').forEach(menu=>{if(menu!==except){menu.hidden=true;menu.previousElementSibling.setAttribute('aria-expanded','false');}});
  selects.forEach(select=>{
    if(select.closest('.mh-custom-select'))return;
    const wrapper=document.createElement('div');wrapper.className='mh-custom-select';
    select.parentNode.insertBefore(wrapper,select);wrapper.appendChild(select);
    const trigger=document.createElement('button');trigger.type='button';trigger.className='mh-custom-select-trigger';trigger.setAttribute('aria-haspopup','listbox');trigger.setAttribute('aria-expanded','false');
    const menu=document.createElement('div');menu.className='mh-custom-select-menu';menu.setAttribute('role','listbox');menu.hidden=true;
    const sync=()=>{trigger.textContent=select.options[select.selectedIndex]?.textContent||'Select';menu.querySelectorAll('button').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.value===select.value)));};
    [...select.options].forEach(option=>{
      const item=document.createElement('button');item.type='button';item.textContent=option.textContent;item.dataset.value=option.value;item.setAttribute('role','option');
      item.addEventListener('click',e=>{e.preventDefault();select.value=option.value;select.dispatchEvent(new Event('change',{bubbles:true}));sync();menu.hidden=true;trigger.setAttribute('aria-expanded','false');trigger.focus();});
      menu.appendChild(item);
    });
    wrapper.append(trigger,menu);sync();
    trigger.addEventListener('click',e=>{e.preventDefault();const opening=menu.hidden;closeAll(menu);menu.hidden=!opening;trigger.setAttribute('aria-expanded',String(opening));});
    trigger.addEventListener('keydown',e=>{if(e.key==='ArrowDown'||e.key==='Enter'||e.key===' '){e.preventDefault();menu.hidden=false;trigger.setAttribute('aria-expanded','true');(menu.querySelector('[aria-selected=true]')||menu.querySelector('button'))?.focus();}});
    menu.addEventListener('keydown',e=>{const items=[...menu.querySelectorAll('button')],i=items.indexOf(document.activeElement);if(e.key==='Escape'){e.preventDefault();menu.hidden=true;trigger.setAttribute('aria-expanded','false');trigger.focus();}if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();items[(i+(e.key==='ArrowDown'?1:-1)+items.length)%items.length]?.focus();}});
    select.addEventListener('change',sync);
  });
  document.addEventListener('click',e=>{if(!e.target.closest('.mh-custom-select'))closeAll();});
  document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});
})();
</script><dialog id="mhAllPhotos" style="width:min(850px,90vw);max-height:85vh;border:0;border-radius:18px;padding:44px 12px 12px;background:transparent;box-shadow:none"><button class="mh-gallery-close" type="button" aria-label="Close photos" onclick="this.closest('dialog').close()">×</button><?php foreach($photos as $photo):?><img style="display:block;width:100%;margin-top:10px" src="<?=esc($photo['image_path'])?>" alt="Accommodation photo"><?php endforeach;?></dialog><style>#mhAllPhotos{background:transparent!important;box-shadow:none!important;overflow-y:auto}#mhAllPhotos::backdrop{background:rgba(0,0,0,.82)}#mhAllPhotos .mh-gallery-close{position:fixed;top:18px;right:24px;color:white!important;background:transparent!important;border:0!important;box-shadow:none!important;font-size:36px;line-height:1;cursor:pointer;z-index:10;padding:8px}</style><script>document.querySelectorAll('.mh-open-gallery').forEach(b=>b.addEventListener('click',()=>document.getElementById('mhAllPhotos').showModal()));</script></body></html>
