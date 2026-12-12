<?php
require_once __DIR__.'/accommodation_helpers.php';require_once __DIR__.'/layout.php';
require_once __DIR__.'/property_publication.php';
$conn->query("SET time_zone = '+08:00'");$u=user($messageRole);$uid=(int)$u['user_id'];$role=$messageRole;$tid=(int)($_GET['thread']??0);$propertyId=(int)($_GET['property']??0);$error='';$thread=null;$property=null;$recipient=0;$bookingId=max(0,(int)($_GET['booking']??0));
function messaging_ready(){global $conn;foreach(['accommodation_conversations','accommodation_messages'] as $table){$r=$conn->query("SHOW TABLES LIKE '$table'");if(!$r->num_rows)return false;}return true;}
$ready=messaging_ready();
if($ready){
 if(!$tid&&$bookingId&&$role==='owner'){$s=$conn->prepare('SELECT b.accommodation_id,b.customer_id FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE b.booking_id=? AND a.owner_id=?');$s->bind_param('ii',$bookingId,$uid);$s->execute();$bookingContact=$s->get_result()->fetch_assoc();$s->close();if(!$bookingContact){http_response_code(404);exit('Booking not found.');}$propertyId=(int)$bookingContact['accommodation_id'];$recipient=(int)$bookingContact['customer_id'];}
 if($tid){$s=$conn->prepare('SELECT c.*,a.accommodation_name,a.status,a.owner_id AS current_owner FROM accommodation_conversations c JOIN accommodations a ON a.accommodation_id=c.accommodation_id WHERE c.conversation_id=? AND c.'.($role==='owner'?'owner_id':'customer_id').'=?');$s->bind_param('ii',$tid,$uid);$s->execute();$thread=$s->get_result()->fetch_assoc();$s->close();if(!$thread||(int)$thread['current_owner']!==(int)$thread['owner_id']){http_response_code(404);exit('Conversation not found.');}$propertyId=(int)$thread['accommodation_id'];}
 elseif($propertyId&&($role==='customer'||$recipient)){$property=property_row($propertyId,$role==='owner'?$uid:null);if(!$property||($role==='customer'&&(int)$property['owner_id']===$uid)){http_response_code(404);exit('Accommodation not available.');}$s=$conn->prepare('SELECT conversation_id FROM accommodation_conversations WHERE accommodation_id=? AND customer_id=?');$contactCustomer=$role==='owner'?$recipient:$uid;$s->bind_param('ii',$propertyId,$contactCustomer);$s->execute();$existing=$s->get_result()->fetch_assoc();$s->close();if($existing){header('Location: messages.php?thread='.(int)$existing['conversation_id']);exit;}}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  check_token();$body=trim($_POST['body']??'');$kind=($role==='owner'&&($_POST['kind']??'')==='rental_notice')?'rental_notice':'message';
  if($body===''||mb_strlen($body)>4000)$error='Enter a message between 1 and 4,000 characters.';
  elseif(!$thread&&!$property)$error='Choose a conversation first.';
  else{try{$conn->begin_transaction();
   if(!$thread){$owner=(int)$property['owner_id'];$contactCustomer=$role==='owner'?$recipient:$uid;$s=$conn->prepare('INSERT INTO accommodation_conversations(accommodation_id,owner_id,customer_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE conversation_id=LAST_INSERT_ID(conversation_id)');$s->bind_param('iii',$propertyId,$owner,$contactCustomer);$s->execute();$tid=(int)$conn->insert_id;$s->close();}
   $s=$conn->prepare('INSERT INTO accommodation_messages(conversation_id,sender_id,message_kind,body) VALUES(?,?,?,?)');$s->bind_param('iiss',$tid,$uid,$kind,$body);$s->execute();$s->close();
   $s=$conn->prepare('UPDATE accommodation_conversations SET updated_at=NOW() WHERE conversation_id=?');$s->bind_param('i',$tid);$s->execute();$s->close();
   if($role==='owner'&&isset($_POST['pause_listing'])){
    $s=$conn->prepare("UPDATE accommodations SET status='Unavailable' WHERE accommodation_id=? AND owner_id=?");$s->bind_param('ii',$propertyId,$uid);$s->execute();$s->close();
    mh_cancel_publication($conn, $propertyId);
    $notice='The owner has paused this listing for new enquiries/bookings. Existing bookings or rental agreements have not been cancelled. Please discuss any proposed rental end date and arrangements here.';
    $s=$conn->prepare("INSERT INTO accommodation_messages(conversation_id,sender_id,message_kind,body) SELECT conversation_id,?,'rental_notice',? FROM accommodation_conversations WHERE accommodation_id=? AND owner_id=?");$s->bind_param('isii',$uid,$notice,$propertyId,$uid);$s->execute();$s->close();
    $s=$conn->prepare('UPDATE accommodation_conversations SET updated_at=NOW() WHERE accommodation_id=? AND owner_id=?');$s->bind_param('ii',$propertyId,$uid);$s->execute();$s->close();
   }
   $conn->commit();header('Location: messages.php?thread='.$tid.'#latest');exit;
  }catch(Throwable $e){$conn->rollback();$error='Your message could not be saved. Please try again.';}}
 }
}

if(!$ready){begin_page('Messages',$role,$u);echo '<div class="error">Import rental_messaging_migration.sql into your existing database to enable private MyHome messages.</div>';end_page();exit;}
$sql='SELECT c.*,a.accommodation_name,u.full_name,(SELECT body FROM accommodation_messages last_m WHERE last_m.conversation_id=c.conversation_id ORDER BY last_m.message_id DESC LIMIT 1) last_body,(SELECT COUNT(*) FROM accommodation_messages m WHERE m.conversation_id=c.conversation_id AND m.sender_id<>? AND m.message_id>c.'.($role==='owner'?'owner_read_message_id':'customer_read_message_id').') unread FROM accommodation_conversations c JOIN accommodations a ON a.accommodation_id=c.accommodation_id AND a.owner_id=c.owner_id JOIN users u ON u.user_id=c.'.($role==='owner'?'customer_id':'owner_id').' WHERE c.'.($role==='owner'?'owner_id':'customer_id').'=? ORDER BY c.updated_at DESC,c.conversation_id DESC';$s=$conn->prepare($sql);$s->bind_param('ii',$uid,$uid);$s->execute();$threads=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();
$before=max(0,(int)($_GET['before']??0));$messages=[];$more=false;if($thread){$s=$conn->prepare('SELECT m.*,u.full_name FROM accommodation_messages m JOIN users u ON u.user_id=m.sender_id WHERE m.conversation_id=?'.($before?' AND m.message_id<?':'').' ORDER BY m.message_id DESC LIMIT 201');if($before)$s->bind_param('ii',$tid,$before);else $s->bind_param('i',$tid);$s->execute();$messages=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();$more=count($messages)>200;if($more)array_pop($messages);$messages=array_reverse($messages);$latest=$messages?(int)$messages[count($messages)-1]['message_id']:0;$s=$conn->prepare('UPDATE accommodation_conversations SET '.($role==='owner'?'owner_read_message_id':'customer_read_message_id').'=GREATEST('.($role==='owner'?'owner_read_message_id':'customer_read_message_id').',?) WHERE conversation_id=?');$s->bind_param('ii',$latest,$tid);$s->execute();$s->close();}
$bookingContacts=[];if($role==='owner'){$s=$conn->prepare('SELECT b.booking_id,a.accommodation_name,u.full_name FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id JOIN users u ON u.user_id=b.customer_id WHERE a.owner_id=? ORDER BY b.booking_id DESC LIMIT 100');$s->bind_param('i',$uid);$s->execute();$bookingContacts=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();}
begin_page('Messages',$role,$u,true);
?>
<link rel="stylesheet" href="../css/whatsapp-messages.css?v=20261210green">
<?php include __DIR__.'/messages_view.php'; ?>
<script src="../js/whatsapp-messages.js?v=20261116chat2"></script>
<?php end_page(); ?>
