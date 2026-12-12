<?php
$isOwner = $role === 'owner';
$active=(bool)($thread||$property);$totalUnread=0;$person='';foreach($threads as $t){if((int)$t['conversation_id']!==$tid)$totalUnread+=(int)$t['unread'];if((int)$t['conversation_id']===$tid)$person=$t['full_name'];}
if(!$person&&$property){if($role==='owner')foreach($bookingContacts as $contact){if((int)$contact['booking_id']===$bookingId)$person=$contact['full_name'];}if(!$person)$person=$role==='owner'?'Guest':'Property owner';}
function mh_chat_initials($name){$parts=preg_split('/\s+/u',trim($name));return mb_strtoupper(mb_substr($parts[0]??'?',0,1).(count($parts)>1?mb_substr($parts[count($parts)-1],0,1):''));}
function mh_chat_time($value){$time=strtotime($value);if(!$time)return '';return date('Y-m-d',$time)===date('Y-m-d')?mh_guest_time($value, 'H:i'):(date('Y-m-d',$time)===date('Y-m-d',strtotime('yesterday'))?'Yesterday':mh_guest_date($value, 'd M'));}
?>
<div class="wa-shell wa-account-chat" data-unread="<?=$totalUnread?>" data-active="<?=$active?'1':'0'?>">
    <div class="unified-page-heading"><h1>Messages</h1></div>
    <div class="wa-workspace">
<section class="wa-list-panel" aria-label="Chats">
    <div class="wa-list-title"><h2>Chats</h2><?php if($totalUnread):?><span class="wa-unread" aria-label="<?=$totalUnread?> unread messages"><?=$totalUnread?></span><?php endif;?></div>
    <div class="wa-search">
        <label for="wa-chat-search"><?= $isOwner ? 'Search conversations' : 'Search by owner or accommodation' ?></label>
        <input type="search" id="wa-chat-search" placeholder="<?= $isOwner ? 'e.g. Sakuya or Padas Courtyard Hotel' : 'e.g. sion or Padas Courtyard Hotel' ?>">
    </div>
<div class="wa-chat-list">
<?php foreach ($threads as $t):
    $selected = (int)$t['conversation_id'] === $tid;
    $unread = $selected ? 0 : (int)$t['unread'];
?>
<a class="wa-chat-row <?=$unread?'wa-has-unread':''?>" href="messages.php?thread=<?=(int)$t['conversation_id']?>" <?= $selected ? 'aria-current="page"' : '' ?> aria-label="<?=esc($t['full_name'].' · '.$t['accommodation_name'].' · '.$unread.' unread messages')?>">
<span class="wa-avatar"><?=esc(mh_chat_initials($t['full_name']))?></span><span class="wa-chat-info"><strong><?=esc($t['full_name'])?></strong><span class="wa-property-name"><?=esc($t['accommodation_name'])?></span><span class="wa-preview"><?=esc(preg_replace('/\s+/u',' ',mb_strimwidth($t['last_body']??'',0,110,'…')))?></span></span><span class="wa-chat-meta"><time datetime="<?=esc($t['updated_at'])?>"><?=esc(mh_chat_time($t['updated_at']))?></time><?php if($unread):?><b class="wa-unread" aria-label="<?=$unread?> unread messages"><?=$unread?></b><?php endif;?></span>
</a><?php endforeach;?>
<?php if(!$threads):?><div class="wa-empty-list"><p>No conversations yet.</p><small><?=$role==='owner'?'Start a chat with a booked guest below.':'Open an accommodation and choose Contact owner.'?></small></div><?php endif;?></div>
    <p class="wa-search-empty" role="status" hidden>No matching conversations.</p>
    <?php if ($isOwner && $bookingContacts): ?>
        <details class="wa-new-chat">
            <summary>Message a booked guest</summary>
            <form method="get">
                <label for="waBooking">Guest and accommodation</label>
                <select id="waBooking" name="booking" required>
                    <?php foreach ($bookingContacts as $contact): ?>
                        <option value="<?= (int)$contact['booking_id'] ?>"><?= esc($contact['full_name'].' · '.$contact['accommodation_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Open chat</button>
            </form>
        </details>
    <?php endif; ?>
</section>
<?php if ($active): ?>
<section class="wa-conversation" aria-label="Conversation with <?=esc($person)?>">
<div class="wa-conversation-head"><a href="messages.php" class="wa-back" aria-label="Back to all chats">←</a><span class="wa-avatar"><?=esc(mh_chat_initials($person))?></span><div class="wa-chat-info"><strong><?=esc($person)?></strong><span class="wa-property-name"><?=esc(($thread??$property)['accommodation_name'])?></span></div><a class="wa-refresh" href="messages.php?<?=$tid?'thread='.$tid:($bookingId?'booking='.$bookingId:'property='.$propertyId)?>" aria-label="Refresh messages">↻</a></div>
<?php if($thread&&$thread['status']!=='Available'):?><p class="wa-paused">This listing is paused. Existing stay conversations remain available.</p><?php endif;?>
<div class="wa-history" role="log" aria-label="Chat messages" aria-live="polite" data-older="<?=$before?'1':'0'?>">
<?php if($more):?><a class="wa-earlier" href="messages.php?thread=<?=$tid?>&amp;before=<?=(int)$messages[0]['message_id']?>">Load earlier messages</a><?php endif;?>
<?php $lastDay='';foreach($messages as $m):$day=substr($m['created_at'],0,10);$mine=(int)$m['sender_id']===$uid;$seen=$thread?(int)$thread[$role==='owner'?'customer_read_message_id':'owner_read_message_id']:0;if($day!==$lastDay):$lastDay=$day;?><div class="wa-day"><?=esc($day===date('Y-m-d')?'Today':mh_guest_date($day))?></div><?php endif;?>
<article class="wa-bubble <?=$mine?'wa-mine':'wa-incoming'?> <?=$m['message_kind']==='rental_notice'?'wa-notice':''?>" data-message-id="<?=(int)$m['message_id']?>">
<?php if($m['message_kind']==='rental_notice'):?><strong class="wa-notice-label">Rental notice</strong><?php endif;?><p><?=nl2br(esc($m['body']))?></p><div class="wa-bubble-meta"><time datetime="<?=esc($m['created_at'])?>"><?=esc(mh_guest_time($m['created_at'], 'H:i'))?></time><?php if($mine):?><span class="wa-ticks <?=$seen>=(int)$m['message_id']?'wa-seen':''?>" aria-label="<?=$seen>=(int)$m['message_id']?'Read':'Sent'?>"><?=$seen>=(int)$m['message_id']?'✓✓':'✓'?></span><?php endif;?></div></article>
<?php endforeach;?><?php if(!$messages):?><p class="wa-start">Start the conversation about this accommodation.</p><?php endif;?><span id="latest"></span></div>
<?php if($error):?><p class="wa-error" role="alert"><?=esc($error)?></p><?php endif;?>
<form class="wa-composer" method="post" action="messages.php?<?=$tid?'thread='.$tid:($bookingId?'booking='.$bookingId:'property='.$propertyId)?>">
<input type="hidden" name="csrf" value="<?=esc(token())?>">
<?php if($role==='owner'):?><details class="wa-options"><summary aria-label="Owner chat options">＋</summary><div class="wa-options-panel"><label>Message type<select name="kind"><option value="message">Message</option><option value="rental_notice">Rental notice</option></select></label><label class="wa-pause-choice"><input type="checkbox" name="pause_listing"> Pause this listing and notify its conversations</label><small>Existing bookings are not cancelled.</small></div></details><?php endif;?>
<label class="wa-compose-label" for="messageBody">Message</label><textarea id="messageBody" name="body" rows="1" maxlength="4000" required placeholder="Type a message…"><?=esc($_POST['body']??'')?></textarea><button class="wa-send" type="submit" aria-label="Send message">➤</button>
</form><p class="wa-send-status" role="status" aria-live="polite"></p>
</section>
<?php else: ?>
    <section class="wa-conversation wa-chat-placeholder" aria-label="Conversation">
        <h2><?= $threads ? 'Select a conversation' : 'Start a conversation' ?></h2>
        <?php if (!$threads && !$isOwner): ?><a href="../accommodation/stays.php">Browse stays</a><?php endif; ?>
    </section>
<?php endif; ?>
    </div>
</div>
