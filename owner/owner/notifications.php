<?php
require_once '../includes/owner_notifications.php';
require_once '../includes/layout.php';
$u=user('owner');
$id=(int)$u['user_id'];
require_once '../includes/promotion_rules.php';

owner_notification_sync($id);
$items=owner_notification_items($id,50);
$unread=owner_notification_count($id);
begin_page('Notification Centre','owner',$u);
?>
<?php if (mh_event_window()): ?>
<section class="panel" id="event-invitation">
    <h2>12.12 Special Event Invitation</h2>
    <p>Offer 12% off all room types in selected accommodations for bookings made 1–12 December.</p>
    <a class="button" href="promotions.php#event-campaign">Manage campaign participation →</a>
</section>
<?php endif; ?>
<section class="panel owner-notification-centre">
<div class="owner-notification-heading"><div><h2>Notifications</h2><p class="muted">Reservations, messages and reviews for your accommodations.</p></div><button type="button" class="owner-mark-read" id="centreMarkAll">Mark all read</button></div>
<div class="owner-notification-filters" role="group" aria-label="Filter notifications">
<button type="button" class="active" data-filter="all">All</button><button type="button" data-filter="unread">Unread</button><button type="button" data-filter="booking">Reservations</button><button type="button" data-filter="message">Messages</button><button type="button" data-filter="review">Reviews</button><button type="button" data-filter="promotion">Promotions</button>
</div>
<div id="centreList">
<?php foreach($items as $notice): ?>
<a class="owner-centre-item <?=empty($notice['is_read'])?'is-unread':''?>" href="<?=esc($notice['link'])?>" data-type="<?=esc($notice['event_type'])?>" data-notification-id="<?=(int)$notice['notification_id']?>">
<span class="owner-centre-icon"><?= $notice['event_type']==='booking'?'🗓️':($notice['event_type']==='message'?'💬':($notice['event_type']==='promotion'?'🎟️':'⭐')) ?></span><span class="owner-centre-text"><strong><?=esc($notice['title'])?></strong><small><?=esc($notice['created_at'])?></small></span><span class="owner-centre-dot" aria-label="Unread"></span></a>
<?php endforeach; ?>
<p id="centreEmpty" class="muted" <?=count($items)?'hidden':''?>>No notifications in this category.</p>
</div>
</section>
<script>
(()=>{
const csrf=<?=json_encode(token())?>,endpoint='notification_action.php';
const items=[...document.querySelectorAll('.owner-centre-item')],filters=[...document.querySelectorAll('[data-filter]')],empty=document.getElementById('centreEmpty');let selected='all';
function render(){let shown=0;items.forEach(item=>{const show=selected==='all'||(selected==='unread'&&item.classList.contains('is-unread'))||selected===item.dataset.type;item.hidden=!show;if(show)shown++});empty.hidden=shown!==0;filters.forEach(b=>b.classList.toggle('active',b.dataset.filter===selected))}
filters.forEach(b=>b.addEventListener('click',()=>{selected=b.dataset.filter;render()}));
async function mark(action,id){const body=new URLSearchParams({csrf,action});if(id)body.set('notification_id',id);const response=await fetch(endpoint,{method:'POST',body,credentials:'same-origin'});if(!response.ok)throw Error('Unable to update notifications');return response.json()}
document.getElementById('centreMarkAll').addEventListener('click',async()=>{try{await mark('all');items.forEach(i=>i.classList.remove('is-unread'));render()}catch(e){alert(e.message)}});
items.forEach(a=>a.addEventListener('click',async e=>{e.preventDefault();try{await mark('one',a.dataset.notificationId)}catch(err){console.error(err)}window.location.href=a.href}));render();
})();
</script>
<?php end_page(); ?>
