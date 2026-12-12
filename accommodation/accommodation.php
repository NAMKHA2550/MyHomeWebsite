<?php
require_once __DIR__ . '/../includes/verification.php';
require_once __DIR__.'/../includes/accommodation_helpers.php';$id=(int)($_GET['id']??0);$role=$_SESSION['role']??'';$uid=(int)($_SESSION['user_id']??0);$a=property_row($id);if(!$a && $role==='owner' && $uid){$a=property_row($id,$uid);}if(!$a){http_response_code(404);exit('Accommodation not available.');}$a=mh_apply_rate($a,$_GET['rental_mode']??'nightly');$isPropertyOwner=($role==='owner' && $uid>0 && (int)$a['owner_id']===$uid);$message='';$searchLocation=(string)($_GET['location']??$a['district']);$searchIn=(string)($_GET['checkin']??'');$searchOut=(string)($_GET['checkout']??'');$searchGuests=max(1,min(16,(int)($_GET['guests']??1)));
if($_SERVER['REQUEST_METHOD']==='POST'){if(!$uid){header('Location: ../auth/login.php');exit;}check_token();if($role==='customer'&&($_POST['action']??'')==='favourite'){$s=$conn->prepare('SELECT favourite_id FROM favourites WHERE customer_id=? AND accommodation_id=? LIMIT 1');$s->bind_param('ii',$uid,$id);$s->execute();$exists=$s->get_result()->fetch_assoc();$s->close();$sql=$exists?'DELETE FROM favourites WHERE customer_id=? AND accommodation_id=?':'INSERT INTO favourites(customer_id,accommodation_id) VALUES(?,?)';$s=$conn->prepare($sql);$s->bind_param('ii',$uid,$id);$s->execute();$s->close();header('Location: accommodation.php?id='.$id);exit;}if($role==='customer'&&($_POST['action']??'')==='review'){header('Location: ../reviews/customer.php');exit;}}
require_once __DIR__.'/../includes/stay_completion.php';
require_once __DIR__.'/../includes/avatar.php';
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
 foreach($availableRooms?:$rooms as $mhRoom){$mhRid=(int)$mhRoom['room_type_id'];$mhBase=(float)$mhRoom['price'];[$mhCut,$mhOffer]=mh_quote_discount($a,$mhRid,(($role==='customer')?$uid:0),$mhBase,$mhDetailDate);$mhDisplayOffers[]=['base'=>$mhBase,'price'=>round($mhBase-$mhCut,2),'offer'=>$mhOffer,'room'=>$mhRid];}
 usort($mhDisplayOffers,fn($x,$y)=>$x['price']<=>$y['price']);
 if($mhDisplayOffers){$fromPrice=$mhDisplayOffers[0]['price'];$basePrice=$mhDisplayOffers[0]['base'];}
}else{[$mhCut,$mhOffer]=mh_quote_discount($a,0,(($role==='customer')?$uid:0),(float)$basePrice,$mhDetailDate);$fromPrice=round($basePrice-$mhCut,2);$mhDisplayOffers[]=['base'=>$basePrice,'price'=>$fromPrice,'offer'=>$mhOffer,'room'=>0];}
$mhLeadingOffer=$mhDisplayOffers[0]['offer']??['percent'=>0,'name'=>''];
$mhLeadingPercent=(float)($mhLeadingOffer['percent']??0);
$mapQuery=$a['latitude']!==null&&$a['longitude']!==null?$a['latitude'].','.$a['longitude']:$a['address'].', '.$a['district'].', Sabah, Malaysia';
$mapUrl='https://maps.google.com/maps?q='.rawurlencode($mapQuery).'&output=embed';
$reviewers=count(array_unique(array_column($reviews,'customer_id')));
$navUser=null;
if($uid){$navStmt=$conn->prepare('SELECT full_name,profile_image FROM users WHERE user_id=?');$navStmt->bind_param('i',$uid);$navStmt->execute();$navUser=$navStmt->get_result()->fetch_assoc();$navStmt->close();}

?><!doctype html><html lang="en"><head><base href="../"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=esc($a['accommodation_name'])?> | MyHome</title><link rel="stylesheet" href="css/accounts.css"><link rel="stylesheet" href="css/accommodations.css?v=20261113d"><link rel="stylesheet" href="css/property-detail.css?v=20261113h"><link rel="stylesheet" href="css/select-controls.css?v=20261113h"><link rel="stylesheet" href="vendor/pannellum/pannellum.css"><link rel="stylesheet" href="css/design-refinements.css?v=20261114g"><link rel="stylesheet" href="css/brand-unified.css?v=20261114g"><link rel="stylesheet" href="css/currency.css?v=20261114f"><link rel="stylesheet" href="css/messaging.css?v=20261114g"><link rel="stylesheet" href="css/feature-update.css?v=20261116"><link rel="stylesheet" href="css/approved-ui.css?v=20261122propertyfix2"><link rel="stylesheet" href="css/property-approved-prototype.css?v=20261122packages3"><link rel="stylesheet" href="css/room-packages-v3.css?v=4"><link rel="stylesheet" href="css/myhome-discount-detail-compact.css?v=2"><style id="mh-calendar-isolated-style">
/* Calendar lives directly under body, outside the search form. */
body.property-body .mh-property-search {position:relative!important;z-index:3!important;overflow:visible!important}
body.property-body .mh-search-form {display:grid!important;grid-template-columns:1.1fr 1.8fr .8fr auto!important;gap:14px!important;align-items:end!important}
body.property-body .mh-search-form>label {min-width:0!important;display:flex!important;flex-direction:column!important;gap:7px!important}
body.property-body .mh-search-form .stay-date-wrap {position:relative!important;display:block!important;height:43px!important;min-width:0!important;width:100%!important}
body.property-body #searchDateTrigger {display:block!important;width:100%!important;height:43px!important;text-align:left!important;padding:0 12px!important;background:rgba(255,255,255,.15)!important;color:white!important;border:1px solid rgba(255,255,255,.3)!important;border-radius:14px!important;font:12px Inter,Arial,sans-serif!important}
body.property-body #detailLocation,body.property-body #detailGuests {border-radius:14px!important}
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
</style><style>body .mh-package-list{display:grid;gap:16px}body .mh-package-row{display:grid!important;grid-template-columns:minmax(0,1fr) 190px!important;gap:20px;background:white!important;border:1px solid #e3e3e3!important;border-radius:16px;padding:16px!important}body .mh-package-room{display:grid!important;grid-template-columns:minmax(120px,44%) minmax(0,1fr);gap:18px;border:0!important;padding:0!important}body .mh-room-image{height:180px!important;width:100%!important;overflow:hidden;border-radius:12px}body .mh-room-image img{width:100%;height:100%;object-fit:cover}body .mh-room-info h3{margin:0 0 12px}body .mh-room-info p{margin:7px 0}body .mh-package-offer{display:flex!important;flex-direction:column;justify-content:flex-start!important;border:0!important;padding:12px!important;background:white!important}body .mh-package-bottom{display:flex!important;flex-direction:column;align-items:flex-end;gap:8px}body .mh-package-bottom button{width:100%;background:#111!important;color:white!important;border-radius:999px!important;padding:12px!important} @media(max-width:700px){body .mh-package-row,body .mh-package-room{grid-template-columns:1fr!important}body .mh-package-offer{border-left:0!important}}</style><link rel="stylesheet" href="css/mh-final-approved.css?v=20261125d"><link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="css/module-three-layer.css?v=1">
<link rel="stylesheet" href="css/search-detail-refined.css?v=20261206e">
<link rel="stylesheet" href="css/transaction-refined.css?v=20261128e">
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
html body.mh-module-theme.property-body .mh-package-offer button.room-sold-out:disabled {
    background:#fff!important;
    color:#586779!important;
    border:1px solid #b5c2d0!important;
    box-shadow:none!important;
    cursor:not-allowed;
}
html body.mh-module-theme.property-body .mh-package-offer .select-room:is(.selected,.active,[aria-pressed=true]) {outline:2px solid #71859D!important;outline-offset:2px;}
html body :is(button,a,input[type=submit]):focus-visible {outline:2px solid #71859D;outline-offset:3px;}
}
</style><link rel="stylesheet" href="css/mh-requested-update.css?v=20261201fix2"><style>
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
</style>
<style>
html body.mh-module-theme.property-body header.property-nav {
    background: #29394F !important;
    color: #FFFFFF !important;
}

html body.property-body .property-nav .detail-top-links a,
html body.property-body .property-nav .detail-top-account > a,
html body.property-body .property-nav .currency-trigger {
    color: #FFFFFF !important;
}

html body.mh-module-theme.property-body .property-nav .detail-top-account > a.mh-saved-heart {
    background: #FFFFFF !important;
    color: #29394F !important;
    width: 38px !important;
    height: 38px !important;
    border-radius: 50% !important;
    padding: 0 !important;
    flex-shrink: 0;
}
html body.mh-module-theme.property-body .property-nav .detail-top-account > a.mh-saved-heart svg,
html body.mh-module-theme.property-body .property-nav .detail-top-account > a.mh-saved-heart svg path {
    stroke: #29394F !important;
    fill: none !important;
    stroke-width: 1.7 !important;
}
html body.mh-module-theme.property-body .property-nav .detail-top-account > a.mh-saved-heart svg {
    display: block !important;
    width: 23px !important;
    height: 23px !important;
}
</style>
<style id="mh-detail-price-fix">
html body.mh-module-theme.property-body .mh-package-row .mh-package-offer {justify-content:flex-start!important;border:0!important;padding:12px!important;}
html body.mh-module-theme.property-body .mh-package-row .mh-package-bottom {margin-top:0!important;padding-top:0!important;align-items:flex-end!important;gap:5px!important;}
html body.mh-module-theme.property-body .mh-package-bottom .mh-room-price-stack strong {font:700 20px/1.2 Inter,Arial,sans-serif!important;}
html body.mh-module-theme.property-body .mh-room-price-stack del {font-size:12px!important;}
html body.mh-module-theme.property-body .stay-summary .summary-price strong,html body.mh-module-theme.property-body #summaryPrice {font:700 22px/1.2 Inter,Arial,sans-serif!important;}
</style>
<style id="mh-sidebar-final-fix">

/* Larger price */
html body.mh-module-theme.property-body
.stay-summary .summary-price strong,
html body.mh-module-theme.property-body
#summaryPrice {
    font-size: 28px !important;
    font-weight: 700 !important;
    line-height: 1.3 !important;
}

/* Expand review white background */
html body.mh-module-theme.property-body
.stay-sidebar-pair .summary-reviews {
    height: auto !important;
    min-height: 190px !important;
    max-height: none !important;
    padding: 20px !important;
    box-sizing: border-box !important;
    overflow: visible !important;
    display: flex !important;
    flex-direction: column !important;
    gap: 12px !important;
    background: #F5F8FC !important;
    border-radius: 22px !important;
}

</style>
<link rel="stylesheet" href="css/search-calendar.css?v=20261206">
</head>
<body class="mh-module-theme property-body">
<header class="property-nav" style="background: #263649 !important;"><a class="detail-brand" href="index.php"><img src="assets/myhome-logo-transparent.png" alt="MyHome"></a><nav class="detail-top-links" aria-label="Main navigation"><a href="index.php">Home</a><a class="active" href="accommodation/stays.php">Stays</a><?php if($isPropertyOwner):?><?php if (!mh_property_edit_locked($conn, $id)): ?><a href="accommodation/edit_accommodation.php?id=<?=$id?>">Edit</a><?php endif; ?><a href="#reviews">Review</a><?php else:?><a href="index.php#footer">Contact</a><?php endif;?><a href="index.php#footer">Help</a></nav><div class="detail-top-account"><button type="button" class="currency-trigger" data-currency-open aria-label="Choose currency">MYR ▾</button><?php if(($_SESSION['role']??'')==='customer'&&!empty($_SESSION['user_id'])):?><a class="mh-saved-heart" href="customer/favourites.php" aria-label="Saved trips and favourite accommodations" title="Saved trips and favourites"><svg viewBox="0 0 24 24"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/></svg></a><?php endif;?><a data-profile-menu href="<?=$uid?($role==='owner'?'owner/dashboard.php':'customer/profile.php'):'auth/login.php'?>"><?php if($navUser):?><?php $mhAvatar=avatar_url($navUser);if($mhAvatar):?><img class="mh-account-avatar" src="<?=esc($mhAvatar)?>" alt="Profile photo"><?php else:?><span class="mh-account-avatar mh-avatar-letter"><?=esc(mb_strtoupper(mb_substr($navUser['full_name'],0,1)))?></span><?php endif;?><span><?=esc($navUser['full_name'])?></span><?php else:?>Log in<?php endif;?></a></div></header><section class="mh-property-search" aria-label="Search stays"><form action="accommodation/stays.php" method="get" class="mh-search-form mh-detail-search" id="detailSearchForm"><label>LOCATION<select name="location" id="detailLocation"><option value="">Select a location in Sabah</option><?php foreach(['Beaufort','Keningau','Kinarut','Kota Kinabalu','Kudat','Kundasang','Papar','Penampang','Putatan','Ranau','Sandakan','Semporna','Tawau','Tenom','Tuaran'] as $district):?><option value="<?=esc($district)?>" <?=strcasecmp($searchLocation,$district)===0?'selected':''?>><?=esc($district)?></option><?php endforeach;?></select></label><label>DATES<div class="stay-date-wrap"><button type="button" class="mh-search-date" id="searchDateTrigger" aria-haspopup="dialog" aria-controls="stayCalendar" aria-expanded="false">Choose check-in – check-out</button><input type="hidden" name="checkin" id="searchIn" value="<?=esc($searchIn)?>"><input type="hidden" name="checkout" id="searchOut" value="<?=esc($searchOut)?>"><div class="range-popover" id="stayCalendar" role="dialog" aria-label="Choose check-in and check-out" hidden><div class="range-month"><button type="button" id="stayPrev" aria-label="Previous month">‹</button><strong id="stayMonth"></strong><button type="button" id="stayNext" aria-label="Next month">›</button></div><div class="range-weekdays"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div><div class="stay-days range-days" id="stayDays"></div><p class="range-selection" id="stayDateStatus" aria-live="polite">Select check-in, then check-out</p><div class="range-actions"><button type="button" id="stayCancel">Cancel</button><button type="button" id="stayApply" class="range-apply">Apply</button></div></div></div></label><label>GUESTS<select name="guests" id="detailGuests"><?php for($g=1;$g<=16;$g++):?><option value="<?=$g?>" <?=$g===$searchGuests?'selected':''?>><?=$g?> <?=$g===1?'guest':'guests'?></option><?php endfor;?></select></label><button type="submit">Search</button></form></section><main class="property-main" id="details"><p class="breadcrumbs"><a href="accommodation/stays.php">Explore stays</a> / <?=esc($a['accommodation_type'])?></p><div class="property-title"><div><h1><?=esc($a['accommodation_name'])?></h1><p><?=ui_icon('location')?> <?=esc($a['district'])?>, Sabah <a class="rating-link" href="#reviews">★ <?=$average?:'New'?> · <?=$reviewCount?> reviews</a></p></div>
<?php if($role==='customer'):?><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><button name="action" value="favourite" class="detail-heart <?=$fav?'saved':''?>" aria-label="<?=$fav?'Remove from favourites':'Save to favourites'?>" aria-pressed="<?=$fav?'true':'false'?>"><?=heart_icon()?></button></form><?php else:?><a class="detail-heart" href="auth/login.php" aria-label="Log in to save"><?=heart_icon()?></a><?php endif;?></div>
<div class="mh-photo-grid<?=count($photos)<=1?' mh-single-photo':''?>"><div class="property-hero"><?php if($photos):?><img id="heroPhoto" src="<?=esc($photos[0]['image_path'])?>" alt="<?=esc($a['accommodation_name'])?>"><?php else:?><div class="no-photo">Property photos coming soon</div><?php endif;?><span class="property-chip"><?=esc($a['accommodation_type'])?></span><?php if($mhLeadingPercent>0):?><span class="mh-detail-sale-badge">On sale · <?=number_format($mhLeadingPercent,0)?>% off<?php if($activeSale=mh_active_campaign($id,$mhDetailDate)):?> · <?=max(0,(int)ceil((strtotime($activeSale['valid_to'].' +1 day')-time())/86400))?> days left<?php endif;?></span><?php endif;?><?php if($localPanorama||$legacyTour):?><button type="button" id="openTour" class="tour-link tour-trigger" aria-label="Open 360 degree virtual tour" title="360° tour" data-panorama="<?=esc($localPanorama)?>" data-embed="<?=esc($legacyTour)?>" aria-haspopup="dialog" aria-controls="tourDialog"><?=tour_icon()?></button><?php endif;?></div><?php if(count($photos)>1):?><div class="mh-photo-mosaic" style="--photo-count:<?=min(4,count($photos)-1)?>"><?php for($i=1;$i<=min(4,count($photos)-1);$i++):?><button type="button" class="mh-open-gallery" aria-label="Show accommodation photo <?=$i+1?>"><img src="<?=esc($photos[$i]['image_path'])?>" alt="" loading="lazy"><?php if($i===min(4,count($photos)-1)):?><strong>See all photos</strong><?php endif;?></button><?php endfor;?></div><?php endif;?></div>
<div class="property-layout"><div class="property-content"><section id="overview"><p class="detail-eyebrow"><?=has_room_types($a['accommodation_type'])?strtoupper($a['accommodation_type']).' ROOMS & UNITS':'ENTIRE '.esc(strtoupper($a['accommodation_type']))?></p><div class="property-facts"><?php if(has_room_types($a['accommodation_type'])):?><span><?=ui_icon('home')?> <?=count($rooms)?> room types</span><span><?=bed_icon()?> <?=array_sum(array_column($rooms,'room_count'))?> rooms / units left</span><span><?=people_icon()?> Up to <?=(int)$a['max_guests']?> guests per room</span><?php else:?><span><?=people_icon()?> <?=(int)$a['max_guests']?> guests</span><span><?=bed_icon()?> <?=(int)$a['bedrooms']?> bedrooms</span><span><?=facility_icon('private_bathroom')?> <?=(int)$a['bathrooms']?> bathrooms</span><?php endif;?></div><p class="description"><?=nl2br(esc($a['description']?:'The owner has not added a description yet.'))?></p></section>
<?php if(has_room_types($a['accommodation_type'])):?><section id="rooms" class="mh-choose-room"><h2>Choose your room</h2><p class="detail-muted">Choose the room and payment conditions that suit your stay. The final price is calculated at booking.</p>
<div class="mh-package-list"><?php foreach($rooms as $room):?><?php $rid=(int)$room['room_type_id'];$roomPhotos=$room['images']??[];$roomBase=(float)$room['price'];[$roomCut,$roomOffer]=mh_quote_discount($a,$rid,(($role==='customer')?$uid:0),$roomBase,$mhDetailDate);$roomPrice=round($roomBase-$roomCut,2);$roomPercent=(float)($roomOffer['percent']??0);$meta=mh_room_package_info($rid);?>
<article class="mh-package-row"><div class="mh-package-room"><div class="mh-room-image"><?php if($roomPhotos):?><img id="roomPhoto<?=$rid?>" src="<?=esc($roomPhotos[0]['image_path'])?>" alt="<?=esc($room['room_name'])?>" loading="lazy"><?php else:?><span>Room photos coming soon</span><?php endif;?><?php if(!empty($room['virtual_tour_url'])&&public_tour_url($room['virtual_tour_url'])):?><button type="button" class="room-tour tour-trigger" data-embed="<?=esc($room['virtual_tour_url'])?>" aria-label="Open room 360 degree tour"><?=tour_icon()?></button><?php endif;?></div><div class="mh-room-info"><h3><?=esc($room['room_name'])?></h3><p><?=esc($room['bed_description'])?></p><p><?=(int)$room['max_guests']?> guests</p><p><?=(int)$room['bathrooms']?> bathrooms</p><?php if($meta['details']!==''):?><p><?=nl2br(esc($meta['details']))?></p><?php endif;?><p class="room-stock"><?=(int)$room['room_count']===0?'Sold out':(int)$room['room_count'].' rooms / units left'?></p><p><?=(int)$a['cancellation_hours']>0?'Free cancellation at least '.(int)$a['cancellation_hours'].' hours before check-in':'No free cancellation offered'?></p></div></div>
<div class="mh-package-offer"><?php if($roomCut>0):?><span class="mh-room-sale-pill"><?= $roomPercent>0?'On sale · '.number_format($roomPercent,0).'% off':'SPECIAL OFFER' ?></span><?php endif;?><div class="mh-package-bottom"><span class="mh-room-price-stack"><?php if($roomCut>0):?><del>RM <?=number_format(round($roomBase,2),2)?></del><?php endif;?><strong class="<?= $roomCut>0?'mh-room-discounted':'' ?>">RM <?=number_format(round($roomPrice,2),2)?></strong></span><small>/ <?=$a['rental_period']==='Monthly'?'month':'night'?></small><?php if((int)$room['room_count']>0):?><button type="button" class="select-room" data-room="<?=$rid?>" data-package="counter" data-name="<?=esc($room['room_name'])?>" data-base="<?=esc($roomBase)?>" data-price="<?=esc(round($roomPrice,2))?>" data-guests="<?=(int)$room['max_guests']?>" aria-pressed="false">Select room</button><?php else:?><button type="button" class="room-sold-out" disabled>Sold out</button><?php endif;?></div></div></article><?php endforeach;?></div><?php if(!$rooms):?><p class="detail-muted">The owner has not added room types yet.</p><?php endif;?></section><?php else:?><section><h2>Your accommodation</h2><div class="space-card"><span><?=ui_icon('home')?></span><div><h3>Entire <?=esc(strtolower($a['accommodation_type']))?></h3><p><?=(int)$a['bedrooms']?> bedrooms · <?=(int)$a['bathrooms']?> bathrooms · Up to <?=(int)$a['max_guests']?> guests</p></div></div></section><?php endif;?>
<?php include __DIR__.'/../includes/rental_terms_detail.php';?><section id="amenities"><h2>Property overview</h2><div class="facility-overview"><?php foreach(facility_catalog() as $key=>$label):if(!in_array($key,$facilities,true))continue;?><div class="facility-line"><?=facility_icon($key)?><span><?=esc($label)?></span></div><?php endforeach;?><?php if(!empty($a['wifi'])):?><div class="facility-line"><?=facility_icon('wifi')?><span>Free Wi-Fi</span></div><?php endif;?></div><?php if(!$facilities&&empty($a['wifi'])):?><p class="detail-muted">The owner has not listed property facilities yet.</p><?php endif;?><div class="stay-benefits"><div><?=facility_icon('wifi')?><div><strong>Wi-Fi</strong><p><?=!empty($a['wifi'])?'Free Wi-Fi available':'Wi-Fi not listed'?></p></div></div><?php if($a['accommodation_type']!=='Apartment'):?><div><?=facility_icon('breakfast')?><div><strong>Breakfast</strong><p><?=!empty($a['breakfast'])?'Breakfast included':'Breakfast not included'?></p></div></div><?php endif;?><div><?=facility_icon('cancellation')?><div><strong>Cancellation</strong><p><?=(int)$a['cancellation_hours']>0?'Free cancellation at least '.(int)$a['cancellation_hours'].' hours before check-in.':'No free cancellation offered.'?></p></div></div></div></section>
<section id="location"><h2>Location</h2><p class="detail-muted"><?=esc($a['address'])?>, <?=esc($a['district'])?>, Sabah</p><iframe class="property-map" title="Accommodation location map" src="<?=esc($mapUrl)?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe><p class="detail-muted"><?=$a['latitude']===null?'Map based on the address; the pin may be approximate.':'Map pin supplied by the owner.'?></p><a target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?=esc(rawurlencode($mapQuery))?>">Open directions ↗</a></section>
</div>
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
            <a
            data-loading="Preparing your booking..."
             id="bookingNow" class="summary-cta" <?=has_room_types($a['accommodation_type'])?'aria-disabled="true" tabindex="-1"':''?>
               href="<?= esc(str_replace('accommodation.php', 'booking/booking.php', stay_details_url($id)) . ($a['rental_period'] === 'Monthly' ? '&rental_mode=monthly' : '')) ?>">
                Book now
            </a>
        <?php endif; ?>

        <?php if ($role === 'customer'): ?>
            <a class="message-owner" href="customer/messages.php?property=<?= $id ?>">Contact owner</a>
        <?php elseif (!$uid): ?>
            <a class="message-owner" href="auth/login.php">Contact owner</a>
        <?php else: ?>
            <a class="message-owner" href="owner/messages.php">Contact owner</a>
        <?php endif; ?>
    </aside>

    <aside id="reviews" class="summary-reviews" aria-label="Reviews summary">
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
        <button type="button" class="mh-see-reviews" aria-haspopup="dialog" aria-controls="mhReviewDialog">See all</button>
<?php if($reviews): $preview=$reviews[0]; ?><div class="mh-review-preview"><strong><?=esc($preview['full_name'])?></strong><span class="review-stars"><?=str_repeat('★',max(0,min(5,(int)$preview['rating'])))?></span><p><?=esc($preview['review_comment']??'')?></p></div><?php else: ?><p class="detail-muted">No guest reviews yet.</p><?php endif; ?>
    </aside>
</div>
</div>
<?php include __DIR__.'/../includes/related_stays.php';?><footer class="property-footer"><span>MyHome / Find your next stay.</span><a href="index.php#contact">Help &amp; support</a></footer></main>
<script src="js/stays-date-range.js?v=20261206"></script><script src="js/myhome-detail-search-fix.js?v=20261123"></script><?php if($hasTour):?><dialog class="tour-dialog" id="tourDialog" aria-labelledby="tourTitle"><header><h2 id="tourTitle"><?=esc($a['accommodation_name'])?> · 360° virtual tour</h2><button type="button" id="closeTour" class="tour-close" aria-label="Close virtual tour">✕ Close</button></header><div id="tourStage" class="tour-stage"></div><p id="tourHelp" class="tour-help" role="status"></p></dialog><script src="vendor/pannellum/pannellum.js"></script><script src="js/tour-modal.js?v=20261113h"></script><?php endif;?><script>
document.querySelectorAll('.select-room:not([disabled])').forEach(button=>button.addEventListener('click',()=>{document.querySelectorAll('.select-room').forEach(b=>{b.setAttribute('aria-pressed',String(b===button));b.textContent=b===button?'Selected':'Select room';});document.getElementById('summaryPrice').textContent=Number(button.dataset.price).toLocaleString('en-MY',{minimumFractionDigits:2,maximumFractionDigits:2});document.getElementById('selectedRoom').textContent=button.dataset.name;const original=document.getElementById('originalPrice');if(original)original.textContent='RM '+Number(button.dataset.base).toLocaleString('en-MY',{minimumFractionDigits:2,maximumFractionDigits:2});const bookingLink=document.getElementById('bookingNow');if(bookingLink){const url=new URL(bookingLink.href,window.location.href);url.searchParams.set('room',button.dataset.room);url.searchParams.set('package',button.dataset.package || 'counter');bookingLink.href=url.href;bookingLink.removeAttribute("aria-disabled");bookingLink.removeAttribute("tabindex");}}));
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
    const {width, height} = popup.getBoundingClientRect();
    const left = Math.max(12, Math.min(r.left, window.innerWidth - width - 12));
    const top = Math.max(12, Math.min(r.bottom + 10, window.innerHeight - height - 12));
    popup.style.left = left + 'px';
    popup.style.top = top + 'px';
  }
  trigger.addEventListener('click', positionPopup);
  window.addEventListener('resize', positionPopup);
  window.addEventListener('scroll', positionPopup, true);
  new ResizeObserver(positionPopup).observe(popup);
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
</script><dialog id="mhAllPhotos" style="width:min(850px,90vw);max-height:85vh;border:0;border-radius:18px;padding:44px 12px 12px;background:transparent;box-shadow:none"><button class="mh-gallery-close" type="button" aria-label="Close photos" onclick="this.closest('dialog').close()">×</button><div class="mh-gallery-all"><?php foreach($photos as $photo):?><img src="<?=esc($photo['image_path'])?>" alt="Accommodation photo" loading="lazy"><?php endforeach;?></div></dialog><style>#mhAllPhotos{background:transparent!important;box-shadow:none!important;overflow-y:auto}#mhAllPhotos::backdrop{background:rgba(0,0,0,.82)}#mhAllPhotos .mh-gallery-close{position:fixed;top:18px;right:24px;color:white!important;background:transparent!important;border:0!important;box-shadow:none!important;font-size:36px;line-height:1;cursor:pointer;z-index:10;padding:8px}</style><script>document.querySelectorAll('.mh-open-gallery').forEach(b=>b.addEventListener('click',()=>document.getElementById('mhAllPhotos').showModal()));</script><style>body.property-body #bookingNow[aria-disabled="true"]{background:#e5e7eb!important;color:#9ca3af!important;cursor:not-allowed!important}</style><script>document.getElementById("bookingNow")?.addEventListener("click",e=>{if(e.currentTarget.getAttribute("aria-disabled")==="true")e.preventDefault()});</script><?php $mhAssistantRoot="";include __DIR__."/../includes/myhome_assistant.php";?>
<?php require_once __DIR__ . '/../includes/loading.php'; ?>
<dialog id="mhReviewDialog" aria-labelledby="mhReviewTitle"><header class="mh-review-head"><h2 id="mhReviewTitle">Guest reviews</h2><button type="button" class="mh-review-close" aria-label="Close reviews">×</button></header><div class="mh-review-scroll"><section class="mh-all-review-content"><h2>★ <?=$average?:'New'?> · <?=$reviewCount?> reviews</h2><p class="detail-muted"><?=$reviewers?> <?= $reviewers===1?'person has':'people have'?> reviewed this accommodation.</p><?php if($message):?><div class="error" role="alert"><?=esc($message)?></div><?php endif;?>
<?php if($role==='customer'):?><p><a class="message-owner" href="reviews/customer.php">Review a completed stay</a></p><p class="detail-muted">Confirm checkout from My Bookings to unlock your review.</p><?php endif;?>
<?php foreach($reviews as $r):?><article class="detail-review"><div><strong><?=esc($r['full_name'])?></strong><span class="review-stars" aria-label="<?=(int)$r['rating']?> out of 5 stars"><?=str_repeat('★',(int)$r['rating']).str_repeat('☆',5-(int)$r['rating'])?></span></div><?php if(trim($r['review_comment']??'')!==''):?><p><?=nl2br(esc($r['review_comment']))?></p><?php endif;?><?php if(isset($categoryScores[(int)$r['review_id']])):?><p class="detail-muted"><?php foreach(['cleanliness','facilities','location','service','comfort'] as $category):?><?=esc(ucfirst($category))?>: <?=(int)$categoryScores[(int)$r['review_id']][$category]?>/5 · <?php endforeach;?></p><?php endif;?><?php if($r['owner_reply']):?><div class="owner-reply"><strong>Owner reply</strong><p><?=nl2br(esc($r['owner_reply']))?></p></div><?php endif;?></article><?php endforeach;?><?php if(!$reviews):?><p class="detail-muted">No ratings yet.</p><?php endif;?></section></div></dialog>
<style>
html body.mh-module-theme.property-body .stay-sidebar-pair {display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:14px!important;min-width:0!important;grid-template-columns:minmax(0,1fr)!important;align-self:start!important;}
html body.mh-module-theme.property-body .stay-sidebar-pair > :is(.stay-summary,.summary-reviews){width:100%!important;max-width:none!important;min-width:0!important;min-height:0!important;height:auto!important;box-sizing:border-box!important;position:static!important;}
html body.mh-module-theme.property-body .stay-sidebar-pair .summary-reviews{display:block!important;padding:18px!important;text-align:left!important;scroll-margin-top:100px;}
html body.property-body .mh-see-reviews{display:inline-block!important;background:transparent!important;color:#263649!important;border:0!important;box-shadow:none!important;text-decoration:underline;cursor:pointer;padding:6px 0!important;font:600 13px Inter,Arial,sans-serif!important;}
html body.property-body .mh-review-preview{border-top:1px solid #dce2e9;margin-top:12px;padding-top:12px;overflow-wrap:anywhere;}
html body.property-body .mh-review-preview strong{display:block;font:600 14px Inter,Arial,sans-serif!important;}
html body.property-body .mh-review-preview p{display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;font-size:13px;}
html body.property-body #mhReviewDialog{position:fixed!important;inset:0!important;margin:auto!important;width:min(680px,calc(100vw - 28px))!important;max-height:85vh!important;padding:0!important;border:0!important;border-radius:20px!important;background:#f7fafc!important;color:#263649!important;box-sizing:border-box!important;overflow:hidden!important;}
#mhReviewDialog::backdrop{background:rgba(10,15,28,.55)}
#mhReviewDialog .mh-review-head{display:flex;align-items:center;justify-content:space-between;padding:18px 24px;border-bottom:1px solid #dce2e9;}
#mhReviewDialog .mh-review-head h2{margin:0;font-size:23px;}
html body.property-body #mhReviewDialog .mh-review-close{background:transparent!important;border:0!important;color:#263649!important;font-size:30px!important;cursor:pointer;box-shadow:none!important;padding:0 8px!important;}
#mhReviewDialog .mh-review-scroll{max-height:calc(85vh - 76px);overflow-y:auto;padding:20px 24px;box-sizing:border-box;}
#mhReviewDialog .detail-review{overflow-wrap:anywhere;border-bottom:1px solid #dce2e9;padding:14px 0;}
</style><script>(function(){const d=document.getElementById('mhReviewDialog');const b=document.querySelector('.mh-see-reviews');b.addEventListener('click',()=>d.showModal());d.querySelector('.mh-review-close').addEventListener('click',()=>d.close());d.addEventListener('click',e=>{if(e.target===d){const r=d.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)d.close();}});})();</script>
</body>
<style id="mh-compact-room-price-final">

/* Smaller price column */
html body.mh-module-theme.property-body .mh-package-row {
    grid-template-columns: minmax(0, 1fr) 175px !important;
    align-items: start !important;
}

/* Compact white price block */
html body.mh-module-theme.property-body
.mh-package-row .mh-package-offer {
    align-self: start !important;
    height: auto !important;
    min-height: 130px !important;
    width: 100% !important;
    padding: 16px !important;
    border: none !important;
    border-radius: 16px !important;
    background: #F7FAFC !important;
    box-sizing: border-box !important;
    justify-content: flex-start !important;
    gap: 4px !important;
}

/* Remove unnecessary empty space */
html body.mh-module-theme.property-body
.mh-package-offer .mh-package-bottom {
    margin: 0 !important;
    padding: 0 !important;
    gap: 8px !important;
    align-items: flex-end !important;
}

/* Normal and discounted price */
html body.mh-module-theme.property-body
.mh-package-offer .mh-room-price-stack strong {
    font-family: Inter, Arial, sans-serif !important;
    font-size: 16px !important;
    font-weight: 600 !important;
    line-height: 1.3 !important;
    color: #263649 !important;
}

/* Original price before discount */
html body.mh-module-theme.property-body
.mh-package-offer .mh-room-price-stack del {
    font-size: 12px !important;
    color: #85909D !important;
}

/* Price alignment */
html body.mh-module-theme.property-body
.mh-room-price-stack {
    align-items: flex-end !important;
    text-align: right !important;
}

/* Per night or per month */
html body.mh-module-theme.property-body
.mh-package-bottom small {
    font-size: 11px !important;
    color: #64748B !important;
}

/* Discount label */
html body.mh-module-theme.property-body
.mh-room-sale-pill {
    align-self: flex-end !important;
    background: #E2F1E8 !important;
    color: #286344 !important;
    font-size: 10px !important;
    margin: 0 0 4px !important;
}

/* Smaller Select room button */
html body.mh-module-theme.property-body
.mh-package-offer .mh-package-bottom button {
    width: 100% !important;
    padding: 9px 8px !important;
    font-size: 12px !important;
    background: #263649 !important;
    border-radius: 999px !important;
}

/* Mobile layout */
@media (max-width: 700px) {
    html body.mh-module-theme.property-body .mh-package-row {
        grid-template-columns: 1fr !important;
    }

    html body.mh-module-theme.property-body
    .mh-package-row .mh-package-offer {
        width: 150px !important;
        justify-self: end !important;
    }
}

</style>
<style>
html body.property-body #mhReviewDialog.mh-inline-reviews {
    position: static !important;
    inset: auto !important;
    margin: 0 !important;
    width: 100% !important;
    max-width: none !important;
    max-height: none !important;
    background: #F5F8FC !important;
    border-radius: 22px !important;
    box-shadow: none !important;
}

#mhReviewDialog.mh-inline-reviews .mh-review-scroll {
    max-height: 500px !important;
    overflow-y: auto !important;
    padding: 20px !important;
}

#mhReviewDialog.mh-inline-reviews:not([open]) {
    display: none !important;
}
</style>

<script>
(function () {
    const reviews = document.getElementById('mhReviewDialog');
    const sidebar = document.querySelector('.stay-sidebar-pair');
    const oldButton = document.querySelector('.mh-see-reviews');

    if (!reviews || !sidebar || !oldButton) return;

    reviews.classList.add('mh-inline-reviews');
    sidebar.appendChild(reviews);

    const button = oldButton.cloneNode(true);
    oldButton.replaceWith(button);

    button.removeAttribute('aria-haspopup');
    button.setAttribute('aria-expanded', 'false');

    button.addEventListener('click', function () {
        if (reviews.open) {
            reviews.close();
        } else {
            reviews.show();
            button.textContent = 'Show less';
            button.setAttribute('aria-expanded', 'true');

            reviews.scrollIntoView({
                behavior: 'smooth',
                block: 'nearest'
            });
        }
    });

    reviews.addEventListener('close', function () {
        button.textContent = 'See all';
        button.setAttribute('aria-expanded', 'false');
    });
})();
</script>
<style id="mh-review-compact-final">

/* Smaller review summary card */
html body.mh-module-theme.property-body
.stay-sidebar-pair > aside#reviews.summary-reviews {
    height: auto !important;
    min-height: 0 !important;
    max-height: none !important;
    padding: 16px 20px !important;
    margin-bottom: 0 !important;
    gap: 5px !important;
}

/* Reduce spacing between words */
html body #reviews.summary-reviews p,
html body #reviews.summary-reviews strong {
    margin: 0 0 6px !important;
    line-height: 1.3 !important;
}

/* Hide duplicate review preview */
#reviews .mh-review-preview {
    display: none !important;
}

/* Remove Guest reviews heading */
#mhReviewDialog .mh-review-head h2 {
    display: none !important;
}

/* Smaller close button area */
#mhReviewDialog .mh-review-head {
    padding: 6px 12px !important;
    justify-content: flex-end !important;
    border: none !important;
    background: transparent !important;
}

/* Remove repeated rating summary */
#mhReviewDialog .mh-all-review-content > h2,
#mhReviewDialog .mh-all-review-content > p {
    display: none !important;
}

/* Compact review content */
#mhReviewDialog.mh-inline-reviews .mh-review-scroll {
    padding: 0 16px 12px !important;
    max-height: 350px !important;
    overflow-y: auto !important;
}

#mhReviewDialog .mh-all-review-content {
    padding: 0 !important;
    margin: 0 !important;
}

/* Consistent font and smaller spacing */
#mhReviewDialog .detail-review {
    font-family: Inter, Arial, sans-serif !important;
    font-size: 12px !important;
    padding: 8px 0 !important;
    margin: 0 !important;
    line-height: 1.4 !important;
}

#mhReviewDialog .detail-review p {
    margin: 4px 0 !important;
}

#mhReviewDialog .detail-review strong {
    font-family: Inter, Arial, sans-serif !important;
    font-size: 13px !important;
    font-weight: 600 !important;
}

</style>
<style id="mh-review-size-final">

html body.mh-module-theme.property-body
.stay-sidebar-pair > aside#reviews.summary-reviews {
    height: auto !important;
    min-height: 150px !important;
    max-height: none !important;
    padding: 16px 20px !important;
    margin: 0 !important;
    box-sizing: border-box !important;
    align-self: start !important;
    flex: 0 0 auto !important;
    gap: 4px !important;
}

html body #reviews.summary-reviews p {
    margin: 4px 0 !important;
    line-height: 1.3 !important;
}

html body #reviews.summary-reviews strong {
    margin: 4px 0 !important;
    line-height: 1.2 !important;
}

</style>

<?php if ($reviewCount === 0): ?>
<style>
html body #reviews .mh-see-reviews,
html body #mhReviewDialog {
    display: none !important;
}
</style>

<script>
const emptyReviewDialog =
    document.getElementById('mhReviewDialog');

if (emptyReviewDialog && emptyReviewDialog.open) {
    emptyReviewDialog.close();
}
</script>
<?php endif; ?>
<style id="mh-clean-review-design">

/* Main review background */
html body #mhReviewDialog.mh-inline-reviews {
    background: #F5F8FC !important;
    border: none !important;
    border-radius: 20px !important;
    padding: 10px !important;
    box-shadow: none !important;
}

/* Compact close button */
#mhReviewDialog .mh-review-head {
    padding: 0 0 4px !important;
    margin: 0 !important;
    min-height: 0 !important;
    border: none !important;
    background: transparent !important;
}

/* Review content spacing */
#mhReviewDialog.mh-inline-reviews .mh-review-scroll {
    padding: 0 !important;
    max-height: 350px !important;
    overflow-y: auto !important;
}

/* Remove individual review boxes */
html body #mhReviewDialog .detail-review {
    background: transparent !important;
    border: none !important;
    border-bottom: 1px solid #D9E0E7 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    padding: 12px 0 !important;
    margin: 0 !important;
    font-family: Inter, Arial, sans-serif !important;
    font-size: 13px !important;
    line-height: 1.5 !important;
}

/* Remove last divider */
#mhReviewDialog .detail-review:last-child {
    border-bottom: none !important;
}

/* Guest name */
#mhReviewDialog .detail-review strong {
    font-size: 13px !important;
    font-weight: 600 !important;
    color: #263649 !important;
}

/* Guest comment */
#mhReviewDialog .detail-review p {
    font-size: 13px !important;
    margin: 5px 0 !important;
    color: #263649 !important;
}

/* Dark navy rating stars */
#mhReviewDialog .detail-review [class*="star"],
#mhReviewDialog .detail-review [class*="rating"] {
    color: #263649 !important;
    font-size: 12px !important;
}

</style>
<style id="mh-review-spacing-fix">

/* White background padding */
html body #mhReviewDialog.mh-inline-reviews {
    padding: 12px 18px !important;
}

/* Reduce space around close button */
html body #mhReviewDialog .mh-review-head {
    height: 24px !important;
    min-height: 0 !important;
    padding: 0 !important;
    margin: 0 !important;
}

/* Remove empty space above reviews */
html body #mhReviewDialog.mh-inline-reviews .mh-review-scroll {
    padding: 0 6px 0 0 !important;
    margin: 0 !important;
}

/* Remove unnecessary content spacing */
#mhReviewDialog .mh-all-review-content {
    padding: 0 !important;
    margin: 0 !important;
    gap: 0 !important;
}

/* Smaller spacing between reviews */
html body #mhReviewDialog .detail-review {
    padding: 10px 0 !important;
    margin: 0 !important;
    line-height: 1.4 !important;
}

#mhReviewDialog .detail-review:first-child {
    padding-top: 0 !important;
}

#mhReviewDialog .detail-review p {
    margin: 4px 0 !important;
}

</style>
</html>

<style id="mh-review-background-final">

html body.mh-module-theme.property-body
.stay-sidebar-pair > aside#reviews.summary-reviews {
    display: block !important;
    position: relative !important;
    width: 100% !important;
    height: auto !important;
    min-height: 140px !important;
    max-height: none !important;
    flex: 0 0 auto !important;
    padding: 20px !important;
    background: #F5F8FC !important;
    border-radius: 22px !important;
    box-sizing: border-box !important;
    overflow: hidden !important;
}

html body #reviews.summary-reviews > * {
    position: static !important;
}

</style>