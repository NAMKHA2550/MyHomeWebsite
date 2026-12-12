<?php
global $conn;
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
$mhRole=$_SESSION['role']??'guest';$mhId=(int)($_SESSION['user_id']??0);$mhRoot=isset($mhAssistantRoot)?$mhAssistantRoot:'../';
$mhStats=['arrivals'=>0,'departures'=>0,'reservations'=>0,'notifications'=>0];$mhStays=[];
if(isset($conn)&&$mhRole==='owner'&&$mhId){$q=$conn->prepare("SELECT SUM(CASE WHEN b.check_in=CURDATE() THEN 1 ELSE 0 END) arrivals,SUM(CASE WHEN b.check_out=CURDATE() THEN 1 ELSE 0 END) departures,COUNT(*) reservations FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed') AND (b.check_in=CURDATE() OR b.check_out=CURDATE() OR DATE(b.booking_date)=CURDATE())");$q->bind_param('i',$mhId);$q->execute();$mhStats=array_merge($mhStats,$q->get_result()->fetch_assoc()?:[]);$q->close();try{$q=$conn->prepare('SELECT COUNT(*) n FROM owner_notifications WHERE owner_id=? AND is_read=0');$q->bind_param('i',$mhId);$q->execute();$mhStats['notifications']=(int)$q->get_result()->fetch_assoc()['n'];$q->close();}catch(Throwable $e){$mhStats['notifications']=null;}}
if (isset($conn) && $mhRole !== 'owner') {
    require_once __DIR__ . '/rate_options.php';
    require_once __DIR__ . '/accommodation_deletion.php';
    try {
        $hasRates = mh_rate_schema_ready();
        $rateFields = $hasRates ? ', ro.rental_mode, ro.monthly_price' : '';
        $rateJoin = $hasRates ? ' LEFT JOIN accommodation_rate_options ro ON ro.accommodation_id=a.accommodation_id' : '';
        $active = mh_accommodation_has_deleted_at($conn) ? ' AND a.deleted_at IS NULL' : '';
        $mhStays = $conn->query("SELECT a.accommodation_id, a.accommodation_name, a.district, a.accommodation_type,
            a.rental_price, a.max_guests, a.rental_period, a.address$rateFields,
            (SELECT image_path FROM accommodation_images im WHERE im.accommodation_id=a.accommodation_id
                ORDER BY im.is_cover DESC, im.image_id LIMIT 1) AS cover_image
            FROM accommodations a$rateJoin WHERE a.status='Available'$active
            ORDER BY a.accommodation_id")->fetch_all(MYSQLI_ASSOC);
        if ($conn->query("SHOW TABLES LIKE 'accommodation_room_types'")->num_rows) {
            $rooms = $conn->query("SELECT r.accommodation_id, r.max_guests, r.price, r.room_count
                FROM accommodation_room_types r JOIN accommodations a ON a.accommodation_id=r.accommodation_id
                WHERE a.accommodation_type='Hotel' AND a.status='Available'$active")->fetch_all(MYSQLI_ASSOC);
            $byStay = [];
            foreach ($rooms as $room) {
                $byStay[$room['accommodation_id']][] = $room;
            }
            foreach ($mhStays as &$stay) {
                $stay['rooms'] = $byStay[$stay['accommodation_id']] ?? [];
            }
            unset($stay);
        }
    } catch (mysqli_sql_exception $e) {
        $mhStays = [];
        $mhStaysUnavailable = true;
        error_log('MyHome Hom listings query: ' . $e->getMessage());
    }
}

?>
<link rel="stylesheet" href="<?=$mhRoot?>css/myhome-ai-features.css"><link rel="stylesheet" href="<?=$mhRoot?>css/hom-panel.css?v=15"><link rel="stylesheet" href="<?=$mhRoot?>css/mh-requested-update.css?v=1">
<div class="mh-assistant" id="mhAssistant"><button class="mh-mascot-trigger" id="mhAssistantTrigger" type="button" aria-label="Open MyHome assistant" aria-expanded="false"><span class="mh-mascot"><span class="mh-headband"></span><span class="mh-jelly"><span class="mh-eye left"></span><span class="mh-eye right"></span></span><span class="mh-ear left"></span><span class="mh-ear right"></span></span></button><section class="mh-chat" id="mhChat" hidden><header><div class="hom-heading"><span class="hom-mini" aria-hidden="true"><span class="mh-mascot"><span class="mh-headband"></span><span class="mh-jelly"><span class="mh-eye left"></span><span class="mh-eye right"></span></span><span class="mh-ear left"></span><span class="mh-ear right"></span></span></span><div><strong>Hom</strong><small><?= $mhRole==='owner'?'Your business assistant':'Your personal stay assistant' ?></small></div></div><div class="hom-header-actions"><?php if($mhRole!=='owner'):?><button type="button" id="homSaved" aria-label="Saved trips" title="Saved trips"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3h12v18l-6-4-6 4z"/></svg></button><?php endif;?><button type="button" id="mhChatClose" aria-label="Close">×</button></div></header><div id="mhChatBody" class="mh-chat-body"></div><div class="mh-chat-controls" id="mhChatControls"></div><form id="homInput" class="hom-input"><input name="message" aria-label="Ask Hom" placeholder="Ask Hom..." required><button aria-label="Send"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button></form><small>Suggestions use MyHome data. Check availability and local travel details.</small></section></div>
<script>window.mhAssistantConfig=<?=json_encode(['role'=>$mhRole,'userId'=>$mhId,'stats'=>$mhStats,'stays'=>$mhStays,'staysUnavailable'=>$mhStaysUnavailable??false,'root'=>$mhRoot],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;</script><script src="<?=$mhRoot?>js/myhome-assistant.js?v=16"></script>
