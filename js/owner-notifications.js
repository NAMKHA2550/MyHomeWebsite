(()=>{
const bell=document.getElementById('ownerBell'),panel=document.getElementById('ownerNoticePanel');
if(!bell||!panel)return;
const endpoint=bell.dataset.actionUrl||'notification_action.php';
function close(){panel.hidden=true;bell.setAttribute('aria-expanded','false')}
bell.addEventListener('click',e=>{e.stopPropagation();panel.hidden=!panel.hidden;bell.setAttribute('aria-expanded',String(!panel.hidden))});
document.addEventListener('click',e=>{if(!e.target.closest('.owner-bell-wrap'))close()});
document.addEventListener('keydown',e=>{if(e.key==='Escape')close()});
async function mark(action,id){const body=new URLSearchParams({csrf:bell.dataset.csrf,action});if(id)body.set('notification_id',id);const response=await fetch(endpoint,{method:'POST',body,credentials:'same-origin'});if(!response.ok)throw new Error('Unable to update notifications');const data=await response.json();const count=document.getElementById('ownerUnreadCount');if(count)count.textContent=data.unread;return data}
document.getElementById('ownerMarkAll')?.addEventListener('click',async()=>{try{await mark('all');panel.querySelectorAll('.owner-notice-row').forEach(el=>el.classList.remove('is-unread'))}catch(e){alert(e.message)}});
panel.querySelectorAll('[data-notification-id]').forEach(a=>a.addEventListener('click',async e=>{e.preventDefault();try{await mark('one',a.dataset.notificationId)}catch(err){console.error(err)}window.location.href=a.href}));
})();
