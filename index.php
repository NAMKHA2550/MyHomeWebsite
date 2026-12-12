<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
// MyHome homepage
require_once __DIR__ . '/includes/avatar.php';
$headerAvatar='';
$headerDisplayName='';
if (!empty($_SESSION['user_id'])) {
    require_once __DIR__ . '/config/db.php';
    $avatarQuery=$conn->prepare('SELECT full_name, profile_image FROM users WHERE user_id=?');
    $avatarQuery->bind_param('i',$_SESSION['user_id']);
    $avatarQuery->execute();
    $headerUser=$avatarQuery->get_result()->fetch_assoc() ?: [];
    $headerAvatar=avatar_url($headerUser);
    $headerDisplayName=trim((string)($headerUser['full_name'] ?? ''));
    if ($headerDisplayName === '') $headerDisplayName='My profile';
    $avatarQuery->close();
}

require_once __DIR__.'/includes/accommodation_helpers.php';
$homepageOwnerNotices = [];
$homepageOwnerUnread = 0;
$homepageCustomerNotices = [];
$homepageCustomerUnread = 0;
if (($_SESSION['role'] ?? '') === 'customer' && !empty($_SESSION['user_id'])) {
    require_once __DIR__.'/includes/customer_notifications.php';
    $homepageCustomerId = (int)$_SESSION['user_id'];
    customer_notification_sync($homepageCustomerId);
    $homepageCustomerNotices = customer_notification_items($homepageCustomerId, 8);
    $homepageCustomerUnread = customer_notification_count($homepageCustomerId);
}

if (($_SESSION['role'] ?? '') === 'owner' && !empty($_SESSION['user_id'])) {
    require_once __DIR__.'/includes/owner_notifications.php';
    $homepageOwnerId = (int)$_SESSION['user_id'];
    owner_notification_sync($homepageOwnerId);
    $homepageOwnerNotices = owner_notification_items($homepageOwnerId, 8);
    $homepageOwnerUnread = owner_notification_count($homepageOwnerId);
}

$locationOptions = require __DIR__.'/includes/sabah_areas.php';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='favourite') {
    if (($_SESSION['role']??'')!=='customer') { header('Location: login.php'); exit; }
    check_token(); toggle_favourite((int)$_SESSION['user_id'],(int)($_POST['accommodation_id']??0));
    header('Location: index.php#stays'); exit;
}
$savedIds=[];
if (($_SESSION['role']??'')==='customer') {
    $q=$conn->prepare('SELECT accommodation_id FROM favourites WHERE customer_id=?');$q->bind_param('i',$_SESSION['user_id']);$q->execute();
    $savedIds=array_map('intval',array_column($q->get_result()->fetch_all(MYSQLI_ASSOC),'accommodation_id'));$q->close();
}
$selectedLocation = $_GET['location'] ?? '';
$location = in_array($selectedLocation, $locationOptions, true)
    ? htmlspecialchars($selectedLocation, ENT_QUOTES, 'UTF-8')
    : '';
$checkin = htmlspecialchars($_GET['checkin'] ?? '', ENT_QUOTES, 'UTF-8');
$checkout = htmlspecialchars($_GET['checkout'] ?? '', ENT_QUOTES, 'UTF-8');
?>
<?php
$homeStays=[]; $homeOffers=[];
try {
 $homeResult=$conn->query("SELECT a.*, (SELECT i.image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY i.is_cover DESC,i.image_id DESC LIMIT 1) AS photo FROM accommodations a WHERE a.status='Available' ORDER BY a.created_at DESC LIMIT 12");
 if($homeResult) $homeStays=$homeResult->fetch_all(MYSQLI_ASSOC);
 if(mh_promotion_table_ready()){
  $q=$conn->query("SELECT a.accommodation_id,a.accommodation_name,c.discount_percent,(SELECT i.image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY i.is_cover DESC,i.image_id LIMIT 1) photo FROM mh_discount_campaigns c JOIN accommodations a ON a.accommodation_id=c.accommodation_id WHERE a.status='Available' AND c.active=1 AND c.valid_from<=CURDATE() AND c.valid_to>=CURDATE() AND (c.weekends_only=0 OR WEEKDAY(CURDATE())>=5) ORDER BY c.discount_percent DESC LIMIT 8");
  if($q)$homeOffers=$q->fetch_all(MYSQLI_ASSOC);
 }

 // Discount schema varies across installations; use the existing database only when present.
 $discountTable=$homeOffers?null:$conn->query("SHOW TABLES LIKE 'owner_discounts'");
 if($discountTable && $discountTable->num_rows){
   $cols=$conn->query('SHOW COLUMNS FROM owner_discounts'); $names=[];
   while($c=$cols->fetch_assoc()) $names[]=$c['Field'];
   if(in_array('accommodation_id',$names,true) && in_array('discount_percent',$names,true)){
    $where=[];
    if(in_array('valid_from',$names,true)) $where[]='(d.valid_from IS NULL OR d.valid_from<=CURDATE())';
    if(in_array('valid_to',$names,true)) $where[]='(d.valid_to IS NULL OR d.valid_to>=CURDATE())';
    $filter=$where?' AND '.implode(' AND ',$where):'';
    $sql="SELECT a.accommodation_id,a.accommodation_name,d.discount_percent,(SELECT i.image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY i.is_cover DESC,i.image_id DESC LIMIT 1) AS photo FROM owner_discounts d JOIN accommodations a ON a.accommodation_id=d.accommodation_id WHERE a.status='Available' AND d.discount_percent>0".$filter." ORDER BY d.discount_percent DESC LIMIT 8";
    $offersResult=$conn->query($sql); if($offersResult) $homeOffers=$offersResult->fetch_all(MYSQLI_ASSOC);
   }
  }
} catch(Throwable $e){error_log('Homepage data: '.$e->getMessage());}
$mhEventWindow=mh_event_window();
$mhLive=mh_event_active();
$mhEventYear=mh_event_year();
$mhEventStays=[];
if($mhEventWindow){
    try{
        $q=$conn->prepare("SELECT a.accommodation_id,a.accommodation_name,(SELECT i.image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY i.is_cover DESC,i.image_id DESC LIMIT 1) AS photo FROM accommodations a JOIN mh_event_participation e ON e.accommodation_id=a.accommodation_id WHERE e.event_year=? AND a.status='Available' ORDER BY a.accommodation_id");
        $q->bind_param('i',$mhEventYear); $q->execute();
        $mhEventStays=$q->get_result()->fetch_all(MYSQLI_ASSOC); $q->close();
    }catch(Throwable $e){error_log('Homepage event: '.$e->getMessage());}
}
$mhEventPhoto='';
foreach($mhEventStays as $eventStay){if(!empty($eventStay['photo'])){$mhEventPhoto=$eventStay['photo'];break;}}

?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MyHome — Transparent Homepage Prototype</title><style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:ital,wght@1,600;1,700&display=swap');
:root{--ink:#0b1222;--paper:#f5f6f8;--navy:#111a30}*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--paper);font-family:'DM Sans',Arial,sans-serif;color:var(--ink)}button,input,select{font:inherit}button,a{cursor:pointer}a{text-decoration:none;color:inherit}.serif{font-family:'Playfair Display',Georgia,serif;font-style:italic}.hero{height:min(850px,100svh);min-height:680px;position:relative;background:linear-gradient(90deg,rgba(8,10,19,.44),rgba(8,10,19,.1) 65%),url('assets/mount-kinabalu.png') center center/cover no-repeat;color:#fff}.top{height:78px;max-width:1400px;margin:auto;padding:16px 38px;display:flex;justify-content:space-between;align-items:center;position:relative;z-index:5}.logo{font-size:24px;font-weight:800;display:flex;align-items:center;gap:10px}.logo-mark{background:#fff;color:#111a30;border-radius:12px;padding:5px 10px}.nav{position:absolute;left:50%;transform:translateX(-50%);display:flex;gap:30px;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.32);backdrop-filter:blur(18px);padding:13px 30px;border-radius:30px;font-size:13px}.nav a:first-child{border-bottom:2px solid white}.account{display:flex;align-items:center;gap:20px;font-size:13px}.register{background:#fff;border:0;border-radius:22px;padding:12px 23px;font-weight:800;color:var(--ink)}.hero-inner{max-width:1350px;margin:0 auto;padding:45px 45px 0}.eyebrow{font-size:12px;letter-spacing:3px;font-weight:800}.hero h1{font-size:clamp(43px,5.1vw,74px);line-height:1.05;margin:12px 0 14px;letter-spacing:-2px}.hero-sub{display:flex;gap:16px;align-items:center;font-size:13px;flex-wrap:wrap}.pill{background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.3);border-radius:25px;padding:8px 14px;backdrop-filter:blur(10px)}.promo{margin-top:30px;max-width:740px;min-height:150px;border:1px solid rgba(255,255,255,.42);border-radius:26px;background:linear-gradient(90deg,rgba(15,19,34,.78) 0%,rgba(24,26,42,.53) 45%,rgba(24,26,42,.04) 100%),url('assets/stay-1.jpg') center/cover;display:flex;align-items:center;justify-content:space-between;padding:25px 32px;box-shadow:0 15px 40px #0c13202b}.promo strong{font-size:42px;line-height:1.1}.promo small{display:block;margin-top:9px}.promo button{border:0;border-radius:24px;padding:12px 18px;background:#fff;font-weight:800;align-self:end}.dots{text-align:center;max-width:740px;margin:10px 0;color:#ffffffc7}.search-panel{margin-top:8px;border-radius:28px;background:rgba(126,96,94,.46);border:1px solid rgba(255,255,255,.32);backdrop-filter:blur(19px);-webkit-backdrop-filter:blur(19px);padding:19px 24px 15px;box-shadow:0 12px 45px #13111a20}.types{display:flex;gap:12px;margin-bottom:18px}.type{background:transparent;border:0;color:white;border-radius:22px;padding:10px 19px;font-weight:700}.type.active{background:#fff;color:var(--ink)}.fields{display:grid;grid-template-columns:1.5fr 1fr 1fr .9fr auto;gap:14px;align-items:end}.field label{display:block;font-size:11px;font-weight:800;letter-spacing:1.2px;margin-bottom:8px}.field select,.field input{height:46px;width:100%;border:1px solid rgba(255,255,255,.25);border-radius:11px;background:rgba(255,255,255,.26);color:#fff;padding:0 12px;outline:none}.field select option{color:#111}.field input::-webkit-calendar-picker-indicator{filter:invert(1)}.search-button{height:46px;border:0;background:#fff;border-radius:28px;padding:0 28px;font-weight:800}.search-note{display:flex;justify-content:space-between;gap:12px;border-top:1px solid rgba(255,255,255,.3);margin-top:18px;padding-top:12px;font-size:12px}.content{position:relative;z-index:2;background:var(--paper);border-radius:42px 42px 0 0;margin-top:-38px;padding:70px max(30px,calc((100vw - 1320px)/2)) 32px;min-height:100vh}.section-title{font-size:clamp(32px,3.1vw,47px);letter-spacing:-1.4px;margin:12px 0 25px}.section-kicker{font-size:11px;letter-spacing:2px;color:#727987;font-weight:800}.offers-head{display:flex;justify-content:space-between;align-items:end}.outline{border:1px solid #d4d6dd;border-radius:25px;background:white;padding:12px 22px;font-weight:700}.offers{display:grid;grid-template-columns:1.85fr 1fr;gap:18px}.offer-large{min-height:265px;border-radius:27px;color:#fff;padding:28px;background:linear-gradient(90deg,#0c1428 0%,rgba(12,20,40,.92) 36%,rgba(12,20,40,.08)),url('assets/stay-2.jpg') center/cover}.offer-large h3{font-size:46px;margin:16px 0 6px}.offer-large p{max-width:310px;font-size:13px;line-height:1.5}.offer-large button{background:white;color:var(--ink);border:0;border-radius:22px;padding:11px 19px;font-weight:800;margin-top:9px}.offer-side{display:grid;gap:16px}.offer-mini{border-radius:24px;padding:26px;color:white;background:linear-gradient(120deg,#26324f,#0b1326);min-height:124px}.offer-mini h3{margin:0 0 10px;font-size:20px}.offer-mini p{font-size:12px;color:#d9deec;margin:0}.offer-mini a{display:inline-block;font-size:12px;margin-top:15px;font-weight:800}.center{text-align:center}.dest-section{padding:95px 0 45px}.dest-section h2,.stays-section h2{font-size:clamp(32px,3vw,46px);letter-spacing:-1px;margin:12px 0 4px}.muted{color:#7b818c;font-size:14px}.destination-carousel{display:flex;align-items:center;justify-content:center;gap:0;margin:50px auto 22px;min-height:330px}.dest{position:relative;width:21%;height:270px;margin:0 -9px;border-radius:25px;overflow:hidden;flex-shrink:0;background-position:center;background-size:cover;box-shadow:0 16px 30px #0002;transition:transform .45s ease,height .45s ease,filter .45s ease;cursor:pointer;border:2px solid #fff}.dest:nth-child(3){width:24%;height:340px;z-index:4}.dest:nth-child(2),.dest:nth-child(4){z-index:3;height:290px}.dest:nth-child(1),.dest:nth-child(5){z-index:2;filter:brightness(.83)}.dest:before{content:'';position:absolute;inset:0;background:linear-gradient(transparent 35%,rgba(5,11,24,.83))}.dest-label{position:absolute;bottom:18px;left:12px;right:12px;color:white;text-align:center}.dest-label strong{font-size:19px}.dest-label small{display:block;font-size:12px;margin:4px 0 10px}.dest-label span{display:inline-block;background:#fff;color:#0b1222;padding:8px 30px;border-radius:20px;font-size:12px;font-weight:800}.arrows{display:flex;align-items:center;justify-content:center;gap:16px}.arrow{border:1px solid #ccd0d8;background:#e8e9ec;border-radius:50%;width:37px;height:37px;font-size:20px}.stays-section{padding:20px 0 55px}.stay-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin:35px 0}.stay{background:white;border:1px solid #e6e8ee;border-radius:24px;padding:11px;box-shadow:0 10px 25px #1018270a}.stay-image{height:205px;background-size:cover;background-position:center;border-radius:17px;position:relative}.stay-tag,.price{position:absolute;top:11px;border-radius:15px;padding:6px 11px;font-size:11px;font-weight:800}.stay-tag{left:11px;background:#fff}.price{right:11px;background:#0a1325;color:white}.stay-body{padding:15px 6px 9px}.stay-body strong{font-size:17px}.stay-body p{color:#7b818c;font-size:12px;margin:6px 0}.footer{border:1px solid #e4e6eb;border-radius:25px;background:#fff;display:grid;grid-template-columns:1.2fr repeat(4,1fr);gap:20px;padding:30px 25px;font-size:12px}.footer strong{display:block;font-size:14px;margin-bottom:14px}.footer a{display:block;color:#626a78;margin:8px 0}.footer-bottom{grid-column:1/-1;border-top:1px solid #e5e7ed;padding-top:18px;color:#858b95;display:flex;justify-content:space-between}.scroll-hint{position:absolute;bottom:48px;right:50px;font-size:12px;color:#fff9}.floating{position:fixed;bottom:18px;right:18px;background:#10192e;color:white;padding:10px 15px;border-radius:30px;z-index:8;font-size:12px;box-shadow:0 10px 30px #0002}
@media(max-width:800px){.hero{height:auto;min-height:830px}.top{padding:14px}.logo{font-size:17px}.nav{position:static;transform:none;gap:10px;padding:9px}.account{gap:5px}.account .signin{display:none}.hero-inner{padding:50px 18px}.hero h1{font-size:44px}.promo{min-height:160px}.fields{grid-template-columns:1fr 1fr}.search-button{grid-column:1/-1}.content{padding:55px 18px}.offers{grid-template-columns:1fr}.destination-carousel{min-height:240px}.dest{height:170px;border-radius:14px}.dest:nth-child(3){height:250px}.dest:nth-child(2),.dest:nth-child(4){height:210px}.dest-label strong{font-size:12px}.dest-label small,.dest-label span{display:none}.stay-grid{grid-template-columns:1fr}.footer{grid-template-columns:repeat(2,1fr)}.footer-bottom{flex-direction:column;gap:8px}}

/* Scroll-driven reveal inspired by the supplied reference video */
.reveal-track{height:145vh;position:relative;background:#f5f6f8;margin-top:-1px}
.reveal-stage{position:sticky;top:0;height:100svh;overflow:hidden;isolation:isolate;background:#f5f6f8}
.reveal-backdrop{position:absolute;inset:0;background:linear-gradient(#0c142825,#0c142855),url('assets/mount-kinabalu.png') center/cover;transform:none;will-change:auto}
.reveal-window{position:absolute;top:50%;width:46vmin;height:46vmin;border-radius:50%;background-position:center;background-size:cover;border:4px solid #ffffffa8;box-shadow:0 20px 80px #0005;will-change:transform,opacity;transition:box-shadow .2s}
.reveal-left{left:-12vmin;background-image:url('assets/destination-kk.jpg');transform:translate3d(var(--left-x,0px),-50%,0) scale(var(--circle-scale,1))}
.reveal-right{right:-12vmin;background-image:url('assets/destination-semporna.jpg');transform:translate3d(var(--right-x,0px),-50%,0) scale(var(--circle-scale,1))}
.reveal-copy{position:absolute;left:50%;top:48%;transform:translate(-50%,calc(-50% + var(--copy-y,0px)));text-align:center;color:white;width:min(85vw,650px);opacity:var(--copy-opacity,1);text-shadow:0 3px 24px #0008}
.reveal-copy .eyebrow{font-size:12px}.reveal-copy h2{font-size:clamp(36px,5vw,70px);line-height:1.06;margin:15px 0}.reveal-copy p{font-size:clamp(14px,1.5vw,18px)}
.reveal-wash{position:absolute;inset:0;background:#f5f6f8;opacity:var(--wash-opacity,0);pointer-events:none}
.reveal-bottom{position:absolute;bottom:4vh;left:50%;transform:translateX(-50%);color:white;font-size:12px;letter-spacing:2px;opacity:var(--copy-opacity,1)}
.content{margin-top:-1px;border-radius:42px 42px 0 0}
@media(max-width:800px){.reveal-track{height:135vh}.reveal-window{width:55vmin;height:55vmin}.reveal-left{left:-29vmin}.reveal-right{right:-29vmin}.reveal-copy{width:72vw}.reveal-copy h2{font-size:34px}}
@media(prefers-reduced-motion:reduce){.reveal-track{height:70vh}.reveal-stage{height:70vh}.reveal-window{transform:translateY(-50%)!important}.reveal-copy{transform:translate(-50%,-50%)!important}}

/* Real sticky, scroll-scrubbed transition: rectangular imagery, never circles. */
.reveal-photo{position:absolute;top:50%;width:26vw;max-width:390px;height:53vh;max-height:530px;min-height:250px;border-radius:28px;background-size:cover;background-position:center;border:2px solid rgba(255,255,255,.7);box-shadow:0 24px 75px rgba(0,0,0,.38);will-change:transform,opacity;opacity:var(--photo-opacity,1)}
.reveal-left{left:3vw;background-image:url('assets/destination-kk.jpg');transform:translate3d(var(--left-x,0px),calc(-50% + var(--photo-y,0px)),0) rotate(var(--left-rotate,-9deg)) scale(var(--circle-scale,1))}
.reveal-right{right:3vw;background-image:url('assets/destination-semporna.jpg');transform:translate3d(var(--right-x,0px),calc(-50% + var(--photo-y,0px)),0) rotate(var(--right-rotate,9deg)) scale(var(--circle-scale,1))}
.reveal-track{margin-top:-42px;z-index:1}.reveal-stage{border-radius:42px 42px 0 0}.reveal-copy{z-index:2}.reveal-wash{z-index:3}.content{z-index:4;position:relative}
@media(max-width:800px){.reveal-photo{width:30vw;height:36vh;min-height:190px;border-radius:18px}.reveal-left{left:-12vw}.reveal-right{right:-12vw}.reveal-copy{width:74vw}.reveal-copy h2{font-size:36px}}
@media(prefers-reduced-motion:reduce){.reveal-photo{transform:translateY(-50%)!important}}
/* Requested exact adjustments: supplied logo, no debug badge or photo cards, fixed scene. */
.logo .reference-logo{display:block;width:154px;max-width:100%;height:auto;object-fit:contain;border-radius:4px}
.reveal-backdrop{transform:none!important;background-position:center center;background-size:cover}
.reveal-photo,.reveal-window,.floating{display:none!important}
.reveal-copy{transition:none;will-change:transform,opacity}
@media(max-width:800px){.logo .reference-logo{width:118px}}

/* MyHome requested homepage refinement, 21 Nov 2026 */
:root{--paper:#fff}
body,.content,.reveal-track,.reveal-stage{background-color:#fff}
.hero{min-height:760px;height:100svh;max-height:none}
.hero-inner{padding-top:48px}
.logo .reference-logo{width:174px;height:auto;background:transparent}
.top{max-width:1500px}
.account .register{background:#fff;color:#0b1222}
.field select,.field input{background:rgba(255,255,255,.16)!important;border:1px solid rgba(255,255,255,.35)!important;backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);color:#fff;color-scheme:dark}
.field select option{color:#182033;background:#f7f7f9}
.field input::-webkit-calendar-picker-indicator{opacity:.9;cursor:pointer}
.search-note .rewards-link{color:#fff;text-decoration:underline;text-underline-offset:3px}
.offers-head{gap:32px;margin-bottom:32px;align-items:center}
.offers-head .section-title{margin-bottom:0}
.offers-head .outline{flex-shrink:0;display:inline-block}
.promo-cta{display:inline-block;border-radius:24px;padding:12px 18px;background:#fff;color:#0b1222;font-weight:800;align-self:end}
.dest-section{background:#fff;padding-top:105px;padding-bottom:75px}
.dest-section h2{color:#0b1222}
.destination-carousel{min-height:450px;margin-top:55px;margin-bottom:30px}
.dest{width:20%;height:335px;margin:0 -7px;border-radius:25px}
.dest:nth-child(3){width:23%;height:430px}
.dest:nth-child(2),.dest:nth-child(4){height:385px}
.dest:nth-child(1),.dest:nth-child(5){height:345px}
.dest-label{bottom:15px}
.dest-label span{background:#10192d;color:#fff;min-width:125px}
.dest-section .section-kicker{color:#707988}
.stays-section,.footer{background:#fff}
@media(max-width:800px){.hero{height:auto;min-height:850px}.offers-head{align-items:start}.destination-carousel{min-height:310px}.dest{height:240px}.dest:nth-child(3){height:310px}.dest:nth-child(2),.dest:nth-child(4){height:270px}.dest:nth-child(1),.dest:nth-child(5){height:240px}}
</style><style>
.logo{font-family:Georgia,serif;font-size:26px;color:#fff}.brand-mark{width:32px;height:32px;object-fit:contain}.logo span{font-weight:800}.hero{background-attachment:fixed}.content{background:#fff}.dest-section,.stays-section{background:#fff;color:#0b1222}.dest{width:18%;height:315px}.dest:nth-child(3){width:22%;height:390px}.dest:nth-child(2),.dest:nth-child(4){height:345px}.dest:hover{transform:translateY(-13px)!important;filter:brightness(1)!important}.stay{transition:transform .2s ease,box-shadow .2s ease}.stay:hover{transform:translateY(-7px);box-shadow:0 18px 35px #10182718}.stay-link{display:block}.home-favourite{padding:0 10px 10px}.home-favourite button{border:1px solid #e2e4e8;background:white;border-radius:18px;padding:7px 13px}.dots button{background:#ffffff38;color:white;border:1px solid #ffffff77;border-radius:50%;width:30px;height:30px}.dots{display:flex;align-items:center;justify-content:center;gap:12px}.promo{transition:background-image .35s ease}.field input[type=date]{color-scheme:dark;cursor:pointer}.field select,.field input{background:rgba(255,255,255,.19);backdrop-filter:blur(12px);color:white}.field select:focus,.field input:focus{border-color:#fff}.offers-head{margin-bottom:38px}.offer-large{min-height:295px}.hero .search-panel{margin-top:18px}.reference-logo{display:none}@media(max-width:800px){.hero{background-attachment:scroll}.dest{width:21%;height:230px}.dest:nth-child(3){height:310px}.logo{font-size:18px}.brand-mark{width:25px;height:25px}}

/* 21 Nov homepage refinements */
.reveal-backdrop{background:#fff!important}.reveal-stage,.reveal-track{background:#fff!important}.reveal-copy,.reveal-bottom{color:#0b1222!important;text-shadow:none}.reveal-wash{background:#fff}.reveal-track{height:110vh}.reveal-copy{opacity:1!important}.reveal-bottom{color:#6d7480!important}
.currency-label{background:transparent;color:white;border:0;font-weight:700;padding:10px;cursor:pointer}
.fields{grid-template-columns:1.5fr 2.1fr .9fr auto}.date-field{position:relative}.range-trigger{width:100%;height:46px;border:1px solid rgba(255,255,255,.4);background:rgba(255,255,255,.18);color:#fff;border-radius:12px;text-align:left;padding:0 14px;display:flex;justify-content:space-between;align-items:center;backdrop-filter:blur(12px)}.field select{background:rgba(255,255,255,.18)!important;color:#fff;border-radius:12px;backdrop-filter:blur(14px)}.stay[hidden]{display:none!important}.stay-navigation{display:flex;justify-content:center;align-items:center;gap:18px;margin:24px auto 0}.stay-navigation button{border:1px solid #d8dce3;background:#fff;border-radius:50%;width:39px;height:39px;font-size:24px}.stay-navigation button:disabled{opacity:.3;cursor:default}.stays-section{padding-bottom:35px}
.currency-dialog{border:0;border-radius:22px;padding:26px;max-width:min(850px,95vw);width:850px;max-height:85vh;box-shadow:0 25px 80px #0005}.currency-dialog::backdrop{background:#0008}.currency-heading{display:flex;justify-content:space-between;align-items:center}.currency-heading button{border:0;background:transparent;font-size:28px}.mh-currency-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.mh-currency-option{border:0;background:#f6f7f9;border-radius:10px;text-align:left;padding:13px;cursor:pointer}.mh-currency-option[aria-pressed=true]{background:#e7edff;color:#2659d7}.currency-rate,.currency-disclaimer{font-size:12px;color:#7a8190}@media(max-width:800px){.fields{grid-template-columns:1fr 1fr}.date-field{grid-column:1/-1}.mh-currency-grid{grid-template-columns:1fr 1fr}}


.hero{z-index:5;isolation:isolate}
.hero:has(.range-popover:not([hidden])){z-index:50}
.search-panel{position:relative;z-index:6}
.reveal-track{height:92vh!important;z-index:1}
.reveal-stage{height:92vh}
.reveal-copy{top:43%}
.reveal-bottom{bottom:7vh}
.content{background:#fff!important;padding-top:100px}
.reveal-wash{background:linear-gradient(to bottom,rgba(255,255,255,0),#fff)}
.nav-bookings{font-size:15px;font-weight:800;white-space:nowrap}
.account .signin{display:flex;align-items:center;gap:9px}
.account-avatar{width:31px;height:31px;border-radius:50%;object-fit:cover;border:2px solid #ffffffa8}
.account-avatar-fallback{display:inline-flex;align-items:center;justify-content:center;background:#e9edf2;color:#667085}
.guest-stepper{display:flex;align-items:center;justify-content:space-between;height:46px;border:1px solid #ffffff66;border-radius:12px;background:#ffffff2b;color:white;overflow:hidden}
.guest-stepper button{width:35px;height:100%;border:0;background:transparent;color:white;font-size:23px}
.guest-stepper input{width:52px!important;min-width:0;text-align:center;border:0!important;background:transparent!important;color:white!important;padding:0!important;appearance:textfield;-moz-appearance:textfield}
.guest-stepper input::-webkit-inner-spin-button,.guest-stepper input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}
@media(max-width:800px){.reveal-track,.reveal-stage{height:80vh!important}.nav-bookings{font-size:12px}.content{padding-top:75px}}

.home-favourite{display:flex!important;justify-content:flex-end;padding:0 18px 15px!important}
.home-favourite button{border:1px solid #dce3ed!important;border-radius:50%!important;width:39px;height:39px;padding:0!important;font-size:24px!important;color:#d34b6b;line-height:1}
.reveal-side{position:absolute;top:21%;height:53%;width:min(25vw,350px);border-radius:28px;background-size:cover;background-position:center;box-shadow:0 24px 50px #07172c38;border:2px solid #ffffffb8;z-index:1;transition:transform .35s}
.reveal-side-left{left:4%;background-image:url('assets/destination-kk.jpg');transform:rotate(-9deg)}
.reveal-side-right{right:4%;background-image:url('assets/destination-tawau.jpg');transform:rotate(9deg)}
.reveal-side-left:hover{transform:rotate(-6deg) translateY(-12px)}
.reveal-side-right:hover{transform:rotate(6deg) translateY(-12px)}
.reveal-copy{z-index:2!important}
@media(max-width:700px){.reveal-side{width:24vw;height:33%;top:35%}.reveal-side-left{left:1%}.reveal-side-right{right:1%}.reveal-copy h2{font-size:clamp(26px,8vw,45px)}}
</style><link rel="stylesheet" href="css/currency.css"><link rel="stylesheet" href="css/myhome-ai-features.css"><link rel="stylesheet" href="css/home-assistant-dock.css"><style id="homepage-currency-refinement">
.currency-dialog.mh-currency-grid-dialog{width:min(850px,calc(100vw - 36px));max-width:850px;max-height:88vh;padding:0 30px 22px;border:1px solid #e6e8ed;border-radius:15px;background:#fff;color:#172033;font:14px/1.45 'DM Sans',Arial,sans-serif}
.currency-heading{position:sticky;top:0;background:white;z-index:2;border-bottom:1px solid #e9ebef;margin:0 -30px 25px;padding:0 30px;min-height:66px}
.currency-tabs{display:flex;align-items:center;gap:40px;height:66px;font-size:16px}.currency-tabs span{color:#89909b}.currency-tabs strong{height:66px;display:flex;align-items:center;border-bottom:2px solid #101828}
.currency-subhead{font-size:13px;font-weight:800;margin:22px 0 12px}.currency-top{display:flex;margin-bottom:27px}.currency-top .mh-currency-option{width:220px}
.currency-dialog .mh-currency-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:5px 18px}
.currency-dialog .mh-currency-option{background:transparent;color:#182033;padding:12px 10px;border-radius:5px;font-size:13px;min-height:45px;line-height:1.5;overflow-wrap:anywhere}
.currency-dialog .mh-currency-option:hover,.currency-dialog .mh-currency-option[aria-pressed="true"]{background:#f1f3f6;color:#285fd4}
@media(max-width:600px){.currency-dialog .mh-currency-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.currency-dialog.mh-currency-grid-dialog{padding:0 16px 20px}.currency-heading{margin:0 -16px 20px;padding:0 16px}}
.scroll-hint{left:50%!important;right:auto!important;bottom:20px!important;transform:translateX(-50%)!important;white-space:nowrap;text-align:center}.reveal-stage{position:sticky!important;top:0!important;overflow:hidden}.reveal-side{opacity:var(--side-opacity,1);will-change:transform,opacity;pointer-events:auto}.reveal-side-left{transform:translateY(var(--side-y,0px)) rotate(-9deg)}.reveal-side-right{transform:translateY(var(--side-y,0px)) rotate(9deg)}.reveal-copy{transform:translate(-50%,calc(-50% + var(--copy-y,0px)))!important;opacity:var(--copy-opacity,1)!important}.reveal-wash{opacity:var(--wash-opacity,0)!important;pointer-events:none}

 /* 6.3: clean white, scroll-driven photo reveal (no sunset image) */
 .reveal-track{height:190vh!important;margin-top:0!important;background:#fff!important}
 .reveal-stage{height:100vh!important;background:#fff!important;border-radius:0!important}
 .reveal-backdrop{background:#fff!important}
 .reveal-side{display:block!important;opacity:var(--side-opacity,1)!important;top:23%;height:54%;width:min(25vw,350px);background-size:cover;background-position:center;transition:box-shadow .25s;will-change:transform,opacity}
 .reveal-side-left{left:4%;transform:translate3d(calc(var(--left-x,0px) - 18vw),var(--side-y,0px),0) rotate(var(--left-rotate,-9deg)) scale(var(--circle-scale,1))}
 .reveal-side-right{right:4%;transform:translate3d(calc(var(--right-x,0px) + 18vw),var(--side-y,0px),0) rotate(var(--right-rotate,9deg)) scale(var(--circle-scale,1))}
 .reveal-copy{color:#101a2d!important;text-shadow:none!important;opacity:var(--copy-opacity,1)!important}
 .reveal-bottom{color:#4d5a6e!important}
 .reveal-wash{background:#fff!important}
 @media(max-width:700px){.reveal-track{height:160vh!important}.reveal-stage{height:100vh!important}.reveal-side{width:28vw;height:37%;top:33%}.reveal-side-left{left:1%}.reveal-side-right{right:1%}}

/* tiered overlapping destination cards */
.destination-carousel .dest{animation:mhDestIn .48s cubic-bezier(.2,.8,.2,1) both}@keyframes mhDestIn{from{opacity:.65;filter:blur(2px)}to{opacity:1;filter:blur(0)}}
.destination-carousel{display:flex!important;align-items:center!important;justify-content:center!important;gap:0!important;overflow:visible!important;padding:25px 0!important;perspective:1100px}.destination-carousel .dest{position:relative!important;flex:0 0 clamp(150px,21vw,295px)!important;width:clamp(150px,21vw,295px)!important;height:clamp(250px,28vw,380px)!important;margin-left:calc(-1 * clamp(35px,5.2vw,76px))!important;transform:scale(calc(1 - .11 * max(var(--offset), -1 * var(--offset)))) translateY(calc(10px * max(var(--offset), -1 * var(--offset))))!important;z-index:calc(5 - max(var(--offset), -1 * var(--offset)))!important;transition:transform .55s cubic-bezier(.2,.8,.2,1),filter .55s ease,box-shadow .55s ease!important;cursor:pointer!important}.destination-carousel .dest:first-child{margin-left:0!important}.destination-carousel .dest:nth-child(3){transform:scale(1.08)!important;z-index:8!important}.destination-carousel .dest:hover{transform:translateY(-12px) scale(1.04)!important;z-index:10!important}.destination-carousel .dest:nth-child(3):hover{transform:translateY(-12px) scale(1.09)!important}@media(max-width:750px){.destination-carousel .dest{flex-basis:28vw!important;width:28vw!important;height:230px!important;margin-left:-8vw!important}.destination-carousel .dest:nth-child(3){height:265px!important}}
.promo-indicators{display:inline-flex;align-items:center;justify-content:center;gap:9px;vertical-align:middle}.promo-dot{width:8px!important;height:8px!important;min-width:8px!important;border-radius:50%!important;background:#ffffff70!important;border:0!important;padding:0!important;cursor:pointer}.promo-dot.active{background:#fff!important;transform:scale(1.18)}



</style><link rel="stylesheet" href="css/owner-notification-settings.css?v=20261208"><link rel="stylesheet" href="css/home-owner-notifications.css?v=1"><style>.account .home-owner-bell-wrap{position:relative}.account .owner-notice-panel{color:#0A0F1C;text-align:left}.account .owner-bell{cursor:pointer}</style><link rel="stylesheet" href="css/myhome-small-adjustments.css?v=20261122"><link rel="stylesheet" href="css/myhome-approved-discount.css?v=20261123"><link rel="stylesheet" href="css/home-photo-cards.css?v=20261125-1"><link rel="stylesheet" href="css/mh-final-approved.css?v=20261125d"><style>body .offers .offer-side a.mh-event-ticket-white,body .offers .offer-side a.mh-event-ticket-white *{color:#fff!important}body .offers .offer-side a.mh-event-ticket-white .ticket-line{border-color:#fff!important}</style><style id="homepage-single-row">

#homeStayGrid {
    display: flex !important;
    flex-wrap: nowrap !important;
    gap: 20px !important;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    scroll-snap-type: x mandatory;
    scroll-behavior: smooth;
    padding: 10px 0 20px !important;
}

#homeStayGrid > .mh-photo-stay {
    flex: 0 0 calc((100% - 60px) / 4) !important;
    width: calc((100% - 60px) / 4) !important;
    min-width: 0 !important;
    max-width: none !important;
    height: 460px !important;
    scroll-snap-align: start;
    box-sizing: border-box;
}

#homeStayGrid > .mh-photo-stay[hidden] {
    display: block !important;
}

#homeStayGrid .mh-photo-link {
    height: 100% !important;
}

#homeStayGrid .mh-photo-cover {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover !important;
}

#homeStayGrid::-webkit-scrollbar {
    height: 5px;
}

#homeStayGrid::-webkit-scrollbar-thumb {
    background: #0A0F1C;
    border-radius: 20px;
}

#homeStayGrid::-webkit-scrollbar-track {
    background: #E5E5E5;
}

@media (max-width: 1000px) {
    #homeStayGrid > .mh-photo-stay {
        flex-basis: calc((100% - 40px) / 3) !important;
        width: calc((100% - 40px) / 3) !important;
    }
}

@media (max-width: 600px) {
    #homeStayGrid > .mh-photo-stay {
        flex-basis: 78% !important;
        width: 78% !important;
        height: 420px !important;
    }
}

</style>
<link rel="stylesheet" href="css/approved-summit-home.css?v=20261128">
<link rel="stylesheet" href="css/summit-sitewide.css?v=20261128fix">
<link rel="stylesheet" href="css/home-auth-gradient.css?v=continuous2">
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
</style><link rel="stylesheet" href="css/mh-requested-update.css?v=1"><link rel="stylesheet" href="css/search-calendar.css?v=20261206"></head><body><section class="hero" id="home"><header class="top"><div class="logo"><img src="assets/images/myhome-mark.svg" alt="" class="brand-mark"><span>MyHome</span></div><nav class="nav"><a href="#home">Home</a><a href="#stays">Stays</a><?php if(($_SESSION["role"]??"")==="customer"): ?><a class="nav-bookings" href="booking/view_booking.php">My Bookings</a><?php endif; ?><a href="#footer">Contact</a><a href="#footer">Help</a></nav><div class="account"><button type="button" class="currency-label" data-currency-open aria-label="Choose display currency">MYR ▾</button><?php if(!empty($_SESSION['user_id'])): ?>                <?php if (($_SESSION['role'] ?? '') === 'customer'): ?>
                <div class="owner-bell-wrap home-owner-bell-wrap">
                    <button type="button" class="owner-bell" id="ownerBell" data-action-url="customer/notification_action.php" data-csrf="<?=htmlspecialchars(token(),ENT_QUOTES,'UTF-8')?>" aria-label="Guest notifications" aria-expanded="false" aria-controls="ownerNoticePanel"><svg class="mh-bell-icon" viewBox="0 0 24 24" width="19" height="19" fill="currentColor" aria-hidden="true"><path d="M12 2a2 2 0 0 0-2 2.1A7 7 0 0 0 5 11v4l-2 3v1h18v-1l-2-3v-4a7 7 0 0 0-5-6.9A2 2 0 0 0 12 2Zm-3 19a3 3 0 0 0 6 0H9Z"/></svg> <span id="ownerUnreadCount"><?= (int)$homepageCustomerUnread ?></span></button>
                    <div class="owner-notice-panel" id="ownerNoticePanel" hidden>
                        <div class="owner-notice-header"><strong>Notifications</strong><button type="button" id="ownerMarkAll" class="owner-mark-read">Mark all read</button></div>
                        <div class="owner-notice-scroll">
                            <?php foreach ($homepageCustomerNotices as $notice): ?>
                            <a class="owner-notice-row <?= !empty($notice['is_read']) ? '' : 'is-unread' ?>" href="<?=htmlspecialchars('customer/'.$notice['link'],ENT_QUOTES,'UTF-8')?>" data-notification-id="<?= (int)$notice['notification_id'] ?>"><span><?= $notice['event_type']==='booking'?'🗓️':($notice['event_type']==='message'?'💬':'⭐') ?></span><span><strong><?=htmlspecialchars($notice['title'],ENT_QUOTES,'UTF-8')?></strong><small><?=htmlspecialchars($notice['created_at'],ENT_QUOTES,'UTF-8')?></small></span></a>
                            <?php endforeach; ?>
                            <?php if (!$homepageCustomerNotices): ?><p class="owner-notice-empty">No notifications yet.</p><?php endif; ?>
                        </div>
                        <a class="owner-notice-footer" href="customer/notifications.php">View all notifications</a>
                    </div>
                </div>
                <?php endif; ?>
                <?php if (($_SESSION['role'] ?? '') === 'owner'): ?>
                <div class="owner-bell-wrap home-owner-bell-wrap">
                    <button type="button" class="owner-bell" id="ownerBell" data-action-url="owner/notification_action.php" data-csrf="<?=htmlspecialchars(token(),ENT_QUOTES,'UTF-8')?>" aria-label="Owner notifications" aria-expanded="false" aria-controls="ownerNoticePanel"><svg class="mh-bell-icon" viewBox="0 0 24 24" width="19" height="19" fill="currentColor" aria-hidden="true"><path d="M12 2a2 2 0 0 0-2 2.1A7 7 0 0 0 5 11v4l-2 3v1h18v-1l-2-3v-4a7 7 0 0 0-5-6.9A2 2 0 0 0 12 2Zm-3 19a3 3 0 0 0 6 0H9Z"/></svg> <span id="ownerUnreadCount"><?= (int)$homepageOwnerUnread ?></span></button>
                    <div class="owner-notice-panel" id="ownerNoticePanel" hidden>
                        <div class="owner-notice-header"><strong>Notifications</strong><button type="button" id="ownerMarkAll" class="owner-mark-read">Mark all read</button></div>
                        <div class="owner-notice-scroll">
                            <?php foreach ($homepageOwnerNotices as $notice): ?>
                            <a class="owner-notice-row <?= !empty($notice['is_read']) ? '' : 'is-unread' ?>" href="<?=htmlspecialchars('owner/'.$notice['link'],ENT_QUOTES,'UTF-8')?>" data-notification-id="<?= (int)$notice['notification_id'] ?>"><span><?= $notice['event_type']==='booking'?'🗓️':($notice['event_type']==='message'?'💬':'⭐') ?></span><span><strong><?=htmlspecialchars($notice['title'],ENT_QUOTES,'UTF-8')?></strong><small><?=htmlspecialchars($notice['created_at'],ENT_QUOTES,'UTF-8')?></small></span></a>
                            <?php endforeach; ?>
                            <?php if (!$homepageOwnerNotices): ?><p class="owner-notice-empty">No notifications yet.</p><?php endif; ?>
                        </div>
                        <a class="owner-notice-footer" href="owner/notifications.php">View all notifications</a>
                    </div>
                </div>
                <?php endif; ?>
<?php if(($_SESSION['role']??'')==='customer'&&!empty($_SESSION['user_id'])):?><a class="mh-saved-heart" href="customer/favourites.php" aria-label="Saved trips and favourite accommodations" title="Saved trips and favourites"><svg viewBox="0 0 24 24"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/></svg></a><?php endif;?><a class="signin" href="<?=($_SESSION['role']??'')==='owner'?'owner/dashboard.php':'customer/profile.php'?>"><?php if($headerAvatar): ?><img class="account-avatar" src="<?=htmlspecialchars($headerAvatar,ENT_QUOTES,'UTF-8')?>" alt="Profile picture"><?php else: ?><span class="account-avatar account-avatar-fallback" aria-hidden="true">●</span><?php endif; ?><?=htmlspecialchars($headerDisplayName, ENT_QUOTES, 'UTF-8')?></a><a class="register" href="auth/logout.php">Log out</a><?php else: ?><a class="signin" href="auth/login.php">Log in</a><a class="register" href="auth/register.php">Register</a><?php endif; ?></div></header><div class="hero-inner"><div class="eyebrow">FIND YOUR NEXT STAY</div><h1>Welcome to <span class="serif">MyHome</span></h1><div class="hero-sub"><span class="pill">◇ Explore offers from accommodation owners</span><span>Monthly stays available</span></div><div class="promo" id="promoBanner"><div><div id="promoEyebrow">FEATURED STAYS</div><strong id="promoHeadline">Explore <span class="serif">Sabah stays</span></strong><small id="promoCaption">Discover available accommodation across Sabah</small></div><a class="promo-cta" id="promoLink" href="accommodation/stays.php">View stays →</a></div><div class="dots"><button type="button" id="promoPrev" aria-label="Previous offer">‹</button> <span id="promoCount" class="promo-indicators" aria-label="Featured slide pagination"></span> <button type="button" id="promoNext" aria-label="Next offer">›</button></div><form class="search-panel" action="accommodation/stays.php" method="get"><div class="types"><span id="home-accommodation-types"></span><label class="type mh-native-type"><input type="checkbox" name="types[]" value="Hotel"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 7h2m3 0h2M9 11h2m3 0h2M10 21v-5h4v5"/></svg> Hotel</label><label class="type mh-native-type"><input type="checkbox" name="types[]" value="Apartment"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="7" width="8" height="14" rx="1"/><rect x="11" y="3" width="10" height="18" rx="1"/><path d="M6 11h2m-2 4h2m8-8h2m-2 4h2m-2 4h2"/></svg> Apartment</label><label class="type mh-native-type"><input type="checkbox" name="types[]" value="Homestay"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m3 11 9-8 9 8v10H3z"/><path d="M9 21v-7h6v7"/></svg> Homestay</label></div><div class="fields"><div class="field"><label>LOCATION</label><select name="location"><option value="">Select a location in Sabah</option><option>Beaufort</option><option>Keningau</option><option>Kinarut</option><option>Kota Kinabalu</option><option>Kudat</option><option>Kundasang</option><option>Papar</option><option>Penampang</option><option>Putatan</option><option>Ranau</option><option>Sandakan</option><option>Semporna</option><option>Tawau</option><option>Tenom</option><option>Tuaran</option></select></div><div class="field date-field"><label>DATES</label><button type="button" class="range-trigger" id="dateRangeTrigger" aria-haspopup="dialog" aria-expanded="false">Select check-in – check-out <span>▾</span></button><input type="hidden" name="checkin" id="homeCheckin"><input type="hidden" name="checkout" id="homeCheckout"><div class="range-popover" id="rangePopover" role="dialog" aria-label="Choose check-in and check-out" hidden><div class="range-month"><button type="button" id="monthBack" aria-label="Previous month">‹</button><strong id="monthTitle"></strong><button type="button" id="monthForward" aria-label="Next month">›</button></div><div class="range-weekdays"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div><div class="range-days" id="rangeDays"></div><div class="range-selection" id="rangeSelection">Select your arrival date</div><div class="range-actions"><button type="button" id="dateCancel">Cancel</button><button type="button" class="range-apply" id="dateApply">Apply</button></div></div></div><div class="field"><label>GUESTS</label><div class="guest-stepper"><button type="button" id="guestMinus" aria-label="Decrease guests">−</button><input id="guestNumber" name="guests" type="number" min="1" max="30" value="1" aria-label="Number of guests"><button type="button" id="guestPlus" aria-label="Increase guests">+</button></div></div><button class="search-button">Search</button></div><div class="search-note"><span>◇ Check owner offers on eligible stays</span><a href="auth/register.php" class="rewards-link">Sign in or register to unlock exclusive coupons &amp; rewards</a></div></form></div><div class="scroll-hint">Scroll to explore ↓</div></section><div class="home-gradient-flow"><section class="reveal-track" id="scrollEffect" aria-label="Discover Sabah scroll animation"><div class="reveal-stage" id="revealStage"><div class="reveal-backdrop"></div><div class="reveal-side reveal-side-left" aria-hidden="true"></div><div class="reveal-side reveal-side-right" aria-hidden="true"></div><div class="reveal-copy"><div class="eyebrow">FIND YOUR NEXT STAY</div><h2>Explore <span class="serif">Sabah</span></h2><p>From sunset shores to mountain retreats.</p></div><div class="reveal-bottom">SCROLL TO REVEAL ↓</div><div class="reveal-wash"></div></div></section><main class="content"><section id="offers"><div class="offers-head"><div><div class="section-kicker">SPECIAL OFFERS</div><h2 class="section-title">Save on your <span class="serif">next stay</span></h2></div><a class="outline" href="accommodation/stays.php?offers=1">View all offers →</a></div><div class="offers"><?php if($mhEventWindow): ?>
<div class="offer-large" id="mhEventOfferLarge" data-event-photo="<?=esc($mhEventPhoto)?>">
<div class="pill" style="display:inline-block;font-size:11px">12.12 SPECIAL EVENT · <?=$mhLive?'NOW LIVE':'COMING SOON'?></div>
<h3>12.12 · <span class="serif">12%</span> off</h3>
<p>Discover selected owner-approved stays across Sabah.<br>1–12 December <?=$mhEventYear?></p>
<button type="button" onclick="location.href='accommodation/stays.php?event=1212'"> <?=$mhLive?'Book now':'Explore upcoming offers'?> →</button>
</div>
<?php else: ?><div class="offer-large"><div class="pill" style="display:inline-block;font-size:11px">SPECIAL OFFERS · SELECTED STAYS</div><h3><?php if($homeOffers): ?>Up to <span class="serif"><?=number_format(max(array_column($homeOffers,'discount_percent')),0)?>%</span> off<?php else: ?>Discover <span class="serif">Sabah stays</span><?php endif; ?></h3><p><?php if($homeOffers): ?>Discover owner-approved room and accommodation discounts across Sabah.<?php else: ?>Explore accommodation across Sabah. Owner discounts will appear here when available.<?php endif; ?></p><button onclick="document.getElementById('stays').scrollIntoView({behavior:'smooth'})">Book now →</button></div><?php endif; ?><div class="offer-side"><?php if(mh_event_window()):?><a class="offer-mini mh-ticket mh-offer-link mh-event-ticket-white" href="accommodation/stays.php?event=1212"><small>12.12 SPECIAL EVENT</small><div class="ticket-rate">12% <small style="font-size:14px">OFF</small></div><div class="ticket-line"></div><b>1 December – 12 December</b><p>Selected owner-approved stays</p></a><?php endif;?><a class="offer-mini mh-ticket mh-welcome mh-offer-link" href="#stays"><small>WELCOME VOUCHER</small><div class="ticket-rate">20% <small style="font-size:14px">OFF</small></div><div class="ticket-line"></div><b>Your first booking offer</b><p>Exclusive to new guests · Until redeemed</p></a></div></div></section><section class="dest-section center" id="explore"><div class="section-kicker">DISCOVER THE REGION</div><h2>Explore <span class="serif">Sabah</span>, Malaysia</h2><p class="muted">Most popular choices for you</p><div class="destination-carousel" id="destinationCarousel"></div><div class="arrows"><button class="arrow" id="prev">‹</button><span class="muted">View more destinations</span><button class="arrow" id="next">›</button></div></section><section class="stays-section center" id="stays"><div class="section-kicker">FIND YOUR NEXT STAY</div><h2>Looking for <span class="serif">where to stay?</span></h2><p class="muted">Explore a place that makes your trip feel like home.</p><div class="stay-grid" id="homeStayGrid"><?php foreach($homeStays as $stay):
$stay=mh_apply_rate($stay); $id=(int)$stay['accommodation_id']; $hotel=has_room_types($stay['accommodation_type']);
$rooms=$hotel?array_filter(property_rooms($id),fn($r)=>(int)$r['room_count']>0):[];
$rates=[]; foreach($rooms as $r)$rates[]=[(float)$r['price'],(int)$r['room_type_id']];
if(!$rates)$rates[]=[(float)$stay['rental_price'],0];
$best=null; foreach($rates as [$base,$rid]){[$cut,$offer]=mh_quote_discount($stay,$rid,0,$base,date('Y-m-d')); $net=round($base-$cut,2); if($best===null||$net<$best[0])$best=[$net,$base,$cut];}
[$net,$base,$cut]=$best; $percent=$base>0?round($cut/$base*100,1):0;
$unit=$stay['rental_period']==='Monthly'?'month':'night';
$q=$conn->prepare('SELECT AVG(rating) AS score FROM reviews WHERE accommodation_id=?');$q->bind_param('i',$id);$q->execute();$score=$q->get_result()->fetch_assoc()['score'];$q->close();
?>
<article class="stay mh-photo-stay"><a class="mh-photo-link" href="<?=esc(stay_details_url($id))?>"><img class="mh-photo-cover" src="<?=esc($stay['photo'] ?: 'assets/images/stay-1.jpg')?>" alt="" loading="lazy"><div class="mh-photo-badges"><?php if($cut>0):?><span class="mh-photo-sale">On sale</span><?php endif;?><span class="mh-photo-type"><?=esc($stay['accommodation_type'])?></span><?php if($cut>0):?><span class="mh-photo-glass"><?=esc($percent)?>% off</span><?php endif;?></div><div class="mh-photo-details"><div class="mh-photo-price"><?php if($cut>0):?><del>RM <?=number_format($base,2)?></del><?php endif;?><strong><?=$hotel?'From ':''?>RM <?=number_format($net,2)?> / <?=$unit?></strong></div><h3><?=esc($stay['accommodation_name'])?></h3><p><?=esc($stay['description']??'')?></p><div class="mh-photo-tags"><span class="mh-photo-glass">★ <?=$score===null?'New':number_format((float)$score,1)?></span><span class="mh-photo-glass"><?=esc($stay['district'])?></span></div><span class="mh-photo-book">Book now</span></div></a><?php if(($_SESSION['role']??'')==='customer'):?><form method="post" class="mh-photo-favourite"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="favourite"><input type="hidden" name="accommodation_id" value="<?=$id?>"><button type="submit" aria-label="Toggle favourite"><?=in_array($id,$savedIds,true)?'♥':'♡'?></button></form><?php elseif(empty($_SESSION['user_id'])):?><a class="mh-photo-guest-heart" href="auth/login.php" aria-label="Sign in to save">♡</a><?php endif;?></article><?php endforeach; ?><?php if(!$homeStays): ?><p>No accommodations are currently available.</p><?php endif; ?></div><div class="stay-navigation"><button type="button" id="staysPrev" aria-label="Previous accommodations">‹</button><span id="stayPageLabel"></span><button type="button" id="staysNext" aria-label="Next accommodations">›</button></div><a class="mh-see-stays" href="accommodation/stays.php">See all stays →</a></section><footer class="footer" id="footer"><div><strong>▣ MyHome</strong><p>Find your place.<br>Feel at home in Sabah.</p></div><div><strong>Contact us</strong><a href="customer_support.php">Guest Support</a><a href="#footer" id="footer-open-hom">Booking assistance</a><small id="footer-hom-help" hidden>Use the Hom character at the bottom right to start chatting.</small><a href="services.php">More service info</a></div><div><strong>About</strong><a href="about.php">About MyHome</a><a href="#explore">Explore Sabah</a><a href="terms.php">Terms &amp; Conditions</a><a href="privacy.php">Privacy Statement</a></div><div><strong>Other services</strong><a href="#stays">Browse stays</a><a href="<?=empty($_SESSION['user_id'])?'auth/login.php':(($_SESSION['role']??'')==='owner'?'owner/dashboard.php':'customer/profile.php')?>">Manage your account</a></div><div><strong>Payment methods</strong><p>VISA · Mastercard · AMEX · FPX · DuitNow</p><strong>Our partners</strong><p>MyHome · Sabah Tourism</p></div><div class="footer-bottom"><span>© 2026 MyHome Sabah. All rights reserved.</span><span>Find your place. Feel at home.</span></div></footer></main></div><script>
const places=[['Sandakan','Nature & wildlife','destination-sandakan.jpg'],['Tawau','Town & coast','destination-tawau.jpg'],['Kota Kinabalu','City & seaside','destination-kk.jpg'],['Semporna','Island adventures','destination-semporna.jpg'],['Kudat','Quiet beaches','destination-kudat.jpg'],['Kundasang','Mountain views','destination-kundasang.jpg']];let center=2;function render(){let el=document.getElementById('destinationCarousel');el.querySelectorAll('.dest').forEach(n=>n.remove());for(let offset=-2;offset<=2;offset++){let idx=(center+offset+places.length)%places.length;let p=places[idx];let node=document.createElement('div');node.className='dest';node.style.backgroundImage=`url("assets/${p[2]}")`;node.innerHTML=`<div class="dest-label"><strong>${p[0]}</strong><small>${p[1]}</small>${offset===0?'<span>Explore →</span>':''}</div>`;node.onclick=()=>{if(offset===0){window.location.href='accommodation/stays.php?location='+encodeURIComponent(p[0]);}else{center=idx;el.classList.add('carousel-changing');render();requestAnimationFrame(()=>el.classList.remove('carousel-changing'))}};node.style.setProperty('--offset',offset);el.appendChild(node)}}render();document.getElementById('prev').onclick=()=>{center=(center+places.length-1)%places.length;render()};document.getElementById('next').onclick=()=>{center=(center+1)%places.length;render()};document.querySelectorAll('.type').forEach(btn=>btn.onclick=()=>{document.querySelectorAll('.type').forEach(b=>b.classList.remove('active'));btn.classList.add('active')});

const revealTrack=document.getElementById('scrollEffect');const revealStage=document.getElementById('revealStage');
let revealTick=false;function updateReveal(){const rect=revealTrack.getBoundingClientRect();const distance=Math.max(1,revealTrack.offsetHeight-innerHeight);const progress=Math.min(1,Math.max(0,-rect.top/distance));const smooth=progress*progress*(3-2*progress);revealStage.style.setProperty('--circle-scale',(1+smooth*.35).toFixed(3));revealStage.style.setProperty('--photo-opacity',Math.max(0,1-Math.max(0,progress-.55)*2.5).toFixed(3));revealStage.style.setProperty('--photo-y',Math.round(-smooth*110)+'px');revealStage.style.setProperty('--left-rotate',(-9+smooth*9)+'deg');revealStage.style.setProperty('--right-rotate',(9-smooth*9)+'deg');revealStage.style.setProperty('--left-x',Math.round(smooth*innerWidth*.08)+'px');revealStage.style.setProperty('--right-x',Math.round(-smooth*innerWidth*.08)+'px');revealStage.style.setProperty('--copy-y',Math.round(-smooth*60)+'px');revealStage.style.setProperty('--copy-opacity',Math.max(0,1-smooth*1.45).toFixed(3));revealStage.style.setProperty('--side-y',Math.round(-smooth*90)+'px');revealStage.style.setProperty('--side-opacity',Math.max(0,1-Math.max(0,progress-.70)*3.2).toFixed(3));revealStage.style.setProperty('--wash-opacity',Math.max(0,(progress-.64)/.36).toFixed(3));revealTick=false;}
addEventListener('scroll',()=>{if(!revealTick){revealTick=true;requestAnimationFrame(updateReveal)}},{passive:true});addEventListener('resize',updateReveal);updateReveal();
</script><script>(()=>{const buttons=[...document.querySelectorAll('[data-accommodation-type]')],holder=document.getElementById('home-accommodation-types');function sync(){holder.replaceChildren();buttons.filter(b=>b.classList.contains('active')).forEach(b=>{const input=document.createElement('input');input.type='hidden';input.name='types[]';input.value=b.dataset.accommodationType;holder.append(input)})}buttons.forEach(b=>{b.setAttribute('aria-pressed','false');b.addEventListener('click',()=>{b.classList.toggle('active');b.setAttribute('aria-pressed',String(b.classList.contains('active')));sync()})});sync()})();</script><script>
const ownerOffers=<?=json_encode(array_map(static function($o){return ['title'=>$o['accommodation_name'],'percent'=>(float)$o['discount_percent'],'photo'=>$o['photo'],'url'=>stay_details_url((int)$o['accommodation_id'])];},$homeOffers),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const featuredStays=<?=json_encode(array_map(static function($o){return ['title'=>$o['accommodation_name'],'photo'=>$o['photo'],'url'=>stay_details_url((int)$o['accommodation_id'])];},array_slice($homeStays,0,6)),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const eventStays=<?=json_encode($mhEventStays,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
const eventWindow=<?=$mhEventWindow?'true':'false'?>, eventLive=<?=$mhLive?'true':'false'?>, eventYear=<?=$mhEventYear?>;
const eventSlides=eventWindow?(eventStays.length?eventStays:[{accommodation_name:'Selected stays across Sabah',photo:null}]).map(o=>({kind:'event',title:o.accommodation_name,photo:o.photo,url:'accommodation/stays.php?event=1212'})):[];
const slides=[...eventSlides,...(ownerOffers.length?ownerOffers.map(o=>({...o,kind:'sale'})):featuredStays.map(o=>({...o,kind:'featured'})))];let slideIndex=0;
const promoBackground=document.getElementById('promoBanner').style.backgroundImage;
const eventLarge=document.getElementById('mhEventOfferLarge');
if(eventLarge&&!eventLarge.dataset.eventPhoto)eventLarge.style.backgroundImage='linear-gradient(120deg,#0a0f1c,#26324f)';
if(eventLarge&&eventLarge.dataset.eventPhoto)eventLarge.style.backgroundImage=`linear-gradient(90deg,#0c1428 0%,rgba(12,20,40,.92) 36%,rgba(12,20,40,.08)),url(${JSON.stringify(eventLarge.dataset.eventPhoto)})`;
function showOffer(n){if(!slides.length)return;slideIndex=(n+slides.length)%slides.length;const o=slides[slideIndex],event=o.kind==='event',sale=o.kind==='sale';document.getElementById('promoEyebrow').textContent=event?`12.12 SPECIAL EVENT · ${eventLive?'NOW LIVE':'COMING SOON'}`:sale?'ACCOMMODATION SALE':'FEATURED ACCOMMODATION';document.getElementById('promoHeadline').textContent=event?'12.12 · Save 12%':sale?`Save ${o.percent}%`:o.title;document.getElementById('promoCaption').textContent=event?`${o.title} · 1–12 December ${eventYear}`:o.title;document.getElementById('promoLink').href=o.url;document.getElementById('promoLink').textContent=event?(eventLive?'Book now →':'Explore offers →'):sale?'View offer →':'View stay →';document.getElementById('promoBanner').style.backgroundImage=o.photo?`linear-gradient(90deg,rgba(15,19,34,.84),rgba(24,26,42,.13)),url(${JSON.stringify(o.photo)})`:event?'linear-gradient(120deg,#0a0f1c,#26324f)':promoBackground;document.getElementById('promoCount').innerHTML=slides.map((_,i)=>`<button type="button" class="promo-dot ${i===slideIndex?'active':''}" data-slide="${i}" aria-label="View featured accommodation ${i+1}" aria-current="${i===slideIndex?'true':'false'}"></button>`).join('');document.querySelectorAll('.promo-dot').forEach(b=>b.addEventListener('click',()=>showOffer(Number(b.dataset.slide))));}
showOffer(0);document.getElementById('promoPrev').onclick=()=>showOffer(slideIndex-1);document.getElementById('promoNext').onclick=()=>showOffer(slideIndex+1);if(slides.length>1)setInterval(()=>showOffer(slideIndex+1),10000);

// Homepage accommodation carousel: horizontal scrolling.
(() => {
    const grid = document.getElementById('homeStayGrid');
    const prev = document.getElementById('staysPrev');
    const next = document.getElementById('staysNext');
    const label = document.getElementById('stayPageLabel');

    if (!grid) return;

    const cards = grid.querySelectorAll('.mh-photo-stay');

    cards.forEach(card => {
        card.hidden = false;
    });

    prev.onclick = () => {
        grid.scrollBy({
            left: -grid.clientWidth,
            behavior: 'smooth'
        });
    };

    next.onclick = () => {
        grid.scrollBy({
            left: grid.clientWidth,
            behavior: 'smooth'
        });
    };

    function updateButtons() {
        prev.disabled = grid.scrollLeft <= 1;
        next.disabled =
            grid.scrollLeft + grid.clientWidth
            >= grid.scrollWidth - 2;
    }

    label.textContent = 'Explore more stays';

    grid.addEventListener('scroll', updateButtons);
    window.addEventListener('resize', updateButtons);

    updateButtons();
})();

// Two-click date range: the first click selects check-in, the next selects check-out without closing.
(()=>{const trigger=document.getElementById('dateRangeTrigger'),popover=document.getElementById('rangePopover'),days=document.getElementById('rangeDays'),title=document.getElementById('monthTitle'),checkin=document.getElementById('homeCheckin'),checkout=document.getElementById('homeCheckout'),selection=document.getElementById('rangeSelection');
const today=new Date();today.setHours(0,0,0,0);let month=new Date(today.getFullYear(),today.getMonth(),1),start=null,end=null;
const iso=d=>`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`,pretty=d=>d.toLocaleDateString('en-MY',{day:'numeric',month:'short',year:'numeric'});
function open(){popover.hidden=false;trigger.setAttribute('aria-expanded','true');render()}
function close(){popover.hidden=true;trigger.setAttribute('aria-expanded','false')}
function render(){title.textContent=month.toLocaleDateString('en-MY',{month:'long',year:'numeric'});days.replaceChildren();for(let i=0;i<new Date(month.getFullYear(),month.getMonth(),1).getDay();i++)days.append(document.createElement('span'));
const count=new Date(month.getFullYear(),month.getMonth()+1,0).getDate();
for(let i=1;i<=count;i++){const d=new Date(month.getFullYear(),month.getMonth(),i),button=document.createElement('button');button.type='button';button.textContent=i;button.disabled=d<today;button.className=(start&&iso(d)===iso(start)?' selected':'')+(end&&iso(d)===iso(end)?' selected':'')+(start&&end&&d>start&&d<end?' between':'');
button.addEventListener('click',event=>{event.stopPropagation();if(!start||end||d<=start){start=d;end=null;checkin.value='';checkout.value='';selection.textContent=pretty(start)+' · Now select check-out';}else{end=d;selection.textContent=pretty(start)+' – '+pretty(end);checkin.value=iso(start);checkout.value=iso(end);trigger.firstChild.textContent=pretty(start)+' – '+pretty(end)+' ';}render();open()});days.append(button)}}
trigger.addEventListener('click',()=>popover.hidden?open():close());popover.addEventListener('click',event=>event.stopPropagation());
document.getElementById('monthBack').onclick=()=>{const prev=new Date(month.getFullYear(),month.getMonth()-1,1);if(prev>=new Date(today.getFullYear(),today.getMonth(),1)){month=prev;render()}};
document.getElementById('monthForward').onclick=()=>{month=new Date(month.getFullYear(),month.getMonth()+1,1);render()};
document.getElementById('dateCancel').onclick=close;
document.getElementById('dateApply').onclick=()=>{if(!start||!end){selection.textContent='Select check-in, then check-out';return}checkin.value=iso(start);checkout.value=iso(end);trigger.firstChild.textContent=pretty(start)+' – '+pretty(end)+' ';close()};
document.addEventListener('click',event=>{if(!event.target.closest('.date-field'))close()});
trigger.closest('form').addEventListener('submit',event=>{if(!checkin.value||!checkout.value){event.preventDefault();open()}});render()})();
</script><script>
(()=>{const field=document.getElementById('guestNumber');if(!field)return;
const clamp=v=>Math.max(1,Math.min(30,Number.parseInt(v,10)||1));
document.getElementById('guestMinus').addEventListener('click',()=>field.value=clamp(+field.value-1));
document.getElementById('guestPlus').addEventListener('click',()=>field.value=clamp(+field.value+1));
field.addEventListener('change',()=>field.value=clamp(field.value));
})();
</script><?php $mhAssistantRoot=''; include __DIR__.'/includes/myhome_assistant.php'; ?><script src="js/owner-notifications.js?v=3"></script><script src="js/currency.js?v=home6"></script><script src="js/home-assistant-dock.js"></script><script>document.getElementById('footer-open-hom').addEventListener('click',(event)=>{event.preventDefault();const candidates=[...document.querySelectorAll('button,[role="button"]')].filter(el=>el.id!=='footer-open-hom'&&el.getClientRects().length);const trigger=candidates.find(el=>/\b(open|chat|launch|toggle)\b.*\b(hom|assistant)\b|\b(hom|assistant)\b.*\b(open|chat|launch|toggle)\b/i.test([el.getAttribute('aria-label'),el.title,el.id,el.className].join(' ').replace(/[-_]/g,' ')));if(trigger){if(trigger.getAttribute('aria-expanded')!=='true')trigger.click();}else{document.getElementById('footer-hom-help').hidden=false;}});</script></body></html>
