<?php
require_once __DIR__.'/../includes/accommodation_helpers.php';
$id=(int)($_GET['id']??0);
$a=property_row($id) ?: (($_SESSION['role']??'')==='owner' ? property_row($id,(int)($_SESSION['user_id']??0)) : null);
$scene=(string)($_GET['scene']??'');
if(!$a||!preg_match('/^'.preg_quote((string)$id,'/').'\-[a-f0-9]{32}\.(jpg|png|webp)$/D',$scene)||$a['virtual_tour_url']!=='virtual_tour.php?id='.$id.'&scene='.$scene||!is_file(__DIR__.'/../uploads/panoramas/'.$scene)){
    http_response_code(404);exit('Virtual tour not available.');
}
?><!doctype html><html lang="en"><head><base href="../"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=esc($a['accommodation_name'])?> – 360° | MyHome</title><link rel="stylesheet" href="vendor/pannellum/pannellum.css"><style>body{margin:0;background:#13243a;color:white;font:16px system-ui}header{padding:16px;display:flex;gap:20px;align-items:center}a{color:#f0d29b}h1{font-size:18px;margin:0}#panorama{height:calc(100dvh - 110px);min-height:300px}p{padding:0 16px}</style><link rel="stylesheet" href="css/brand-unified.css?v=20261114e"><link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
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
</style></head><body><header><a href="accommodation/accommodation.php?id=<?=$id?>">← Back to accommodation</a><h1><?=esc($a['accommodation_name'])?></h1></header><div id="panorama"></div><p id="tour-help">Drag to look around. Scroll or use + / − to zoom. Use the fullscreen button for a larger view.</p><noscript>Enable JavaScript to view the interactive tour.</noscript><script src="vendor/pannellum/pannellum.js"></script><script>
try {pannellum.viewer('panorama',{type:'equirectangular',panorama:<?=json_encode('uploads/panoramas/'.$scene,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>,autoLoad:true,showZoomCtrl:true,showFullscreenCtrl:true}).on('error',function(){document.getElementById('tour-help').textContent='The panorama could not load. Try a browser with WebGL enabled.';});}catch(e){document.getElementById('tour-help').textContent='Your browser cannot display this panorama. Please enable WebGL or try another browser.';}
</script></body></html>
