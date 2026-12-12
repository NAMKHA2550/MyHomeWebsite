<?php // Shared MyHome loading overlay. Include once per page. ?>
<style>
#mh-loading{position:fixed;inset:0;z-index:2147483647;background:rgba(16,13,13,.48);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);opacity:0;transition:opacity .55s ease;color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;font-family:Inter,Arial,sans-serif;text-align:center;padding:24px;box-sizing:border-box}
#mh-loading.mh-visible{opacity:1}
#mh-loading.mh-arriving .mh-mark,#mh-loading.mh-arriving .mh-draw,#mh-loading.mh-arriving .mh-dot{animation:none;opacity:1;stroke-dashoffset:0}
#mh-loading[hidden]{display:none!important}
#mh-loading svg{display:block;margin:0 auto;flex-shrink:0}
#mh-loading .mh-draw{stroke-dasharray:100;stroke-dashoffset:101;animation:mhDraw 2.5s linear infinite}
#mh-loading .mh-dot{opacity:0;animation:mhDot 2.5s ease-in-out infinite}
#mh-loading .mh-mark{animation:mhFade 2.5s ease-in-out infinite}
#mh-loading-message{font-size:16px;font-weight:600;margin-top:24px;text-align:center;width:100%}
#mh-loading .mh-wait{font-size:13px;color:#ddd;margin-top:12px}
#mh-loading .mh-brand{position:absolute;bottom:24px;left:0;right:0;text-align:center;padding-left:6px;font-size:10px;letter-spacing:6px;color:#ddd}
@keyframes mhDraw{0%,4%{stroke-dashoffset:101;opacity:0}5%{opacity:1}60%,100%{stroke-dashoffset:0;opacity:1}}
@keyframes mhDot{0%,62%{opacity:0}75%,100%{opacity:1}}
@keyframes mhFade{0%,85%{opacity:1}100%{opacity:0}}
#mh-loading-message,#mh-loading .mh-wait,#mh-loading .mh-brand{text-shadow:0 1px 5px #0008}
@media(prefers-reduced-motion:reduce){#mh-loading{transition:none!important}#mh-loading .mh-draw,#mh-loading .mh-dot,#mh-loading .mh-mark{animation:none;stroke-dashoffset:0;opacity:1}}
</style>
<div id="mh-loading" hidden role="status" aria-live="polite">
<svg width="110" height="110" viewBox="0 0 120 120" aria-hidden="true"><g class="mh-mark" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round">
<path class="mh-draw" pathLength="100" d="M16 106 L16 24 L43 51 L77 17 L104 44"/>
<path class="mh-draw" pathLength="100" d="M104 24 L104 106"/>
<circle class="mh-dot" cx="60" cy="100" r="8" fill="#EC6940" stroke="none"/>
</g></svg>
<div id="mh-loading-message">Loading...</div><div class="mh-wait">Please wait.</div><div class="mh-brand">MYHOME</div>
</div>
<script>
(()=>{
 const overlay=document.getElementById('mh-loading');
 const message=document.getElementById('mh-loading-message');
 let active=false, previousOverflow='', timer=null, hideTimer=null;
 const key='myhome-loading-transition';
 const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
 const delay=2500;
 const loader=window.MyHomeLoading={show(text='Loading...'){if(active)return false;clearTimeout(hideTimer);active=true;if(overlay.hidden)previousOverflow=document.body.style.overflow;message.textContent=text;overlay.hidden=false;overlay.classList.remove('mh-arriving');document.body.style.overflow='hidden';void overlay.offsetWidth;overlay.classList.add('mh-visible');return true;},hide(){clearTimeout(timer);timer=null;if(!active)return;active=false;overlay.classList.remove('mh-visible');hideTimer=setTimeout(()=>{if(!active){overlay.hidden=true;overlay.classList.remove('mh-arriving');document.body.style.overflow=previousOverflow;}},reduced?0:550);},run(text,action){if(typeof action!=='function'||!loader.show(text))return false;timer=setTimeout(()=>{timer=null;try{const result=action();if(result&&typeof result.then==='function')result.then(()=>loader.hide(),err=>{loader.hide();console.error(err);});else if(result===false)loader.hide();}catch(err){loader.hide();console.error(err);}},delay);return true;}};
 document.addEventListener('click',e=>{
 const a=e.target.closest('a[data-loading]');
 if(!a||e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey||a.hasAttribute('download')||(a.target&&a.target!=='_self'))return;
 const url=new URL(a.href,location.href);if(url.origin!==location.origin||!['http:','https:'].includes(url.protocol)||(url.pathname===location.pathname&&url.search===location.search&&url.hash))return;
 e.preventDefault();loader.run(a.dataset.loading||'Loading...',()=>location.assign(url.href));
 });
 const resuming=new WeakSet();
 document.addEventListener('submit',e=>{
 const f=e.target;if(!(f instanceof HTMLFormElement)||resuming.has(f))return;
 const b=e.submitter;const text=b?.dataset.loading??f.dataset.loading;
 if(text===undefined||e.defaultPrevented||(b?.formTarget||f.target||'_self')!=='_self')return;
 e.preventDefault();loader.run(text||'Loading...',()=>{
 resuming.add(f);
 try{let submitted=false;const mark=ev=>{submitted=true;queueMicrotask(()=>{if(ev.defaultPrevented)loader.hide();});};f.addEventListener('submit',mark,{once:true});try{if(b)f.requestSubmit(b);else f.requestSubmit();}finally{f.removeEventListener('submit',mark);}if(!submitted)loader.hide();}finally{resuming.delete(f);}
 });
 });
 // Carry the loading message across same-tab page navigation.
 window.addEventListener('pagehide',()=>{if(active){try{sessionStorage.setItem(key,JSON.stringify({text:message.textContent,time:Date.now()}));}catch(e){}}});
 let arrival=window.__mhArrival||null;
 try{const raw=sessionStorage.getItem(key);sessionStorage.removeItem(key);if(raw){const item=JSON.parse(raw);if(Date.now()-item.time<30000)arrival=item;}}catch(e){}
 if(arrival&&loader.show(arrival.text)){
   overlay.style.transition='none';
   overlay.style.opacity='1';
   document.documentElement.classList.remove('mh-early-arrival');
   void overlay.offsetWidth;
   overlay.style.transition='';
   overlay.style.opacity='';
   overlay.classList.add('mh-arriving');
   const reveal=async()=>{
     try {
       const urls=new Set();
       for(const el of [document.documentElement,document.body,...document.querySelectorAll('body *')]){
         if(el.closest('#mh-loading')||!el.getClientRects().length)continue;
         const r=el.getBoundingClientRect();if(r.bottom<0||r.top>innerHeight)continue;
         for(const m of getComputedStyle(el).backgroundImage.matchAll(/url\([\"']?(.*?)[\"']?\)/g))urls.add(m[1]);
       }
       const ready=Promise.allSettled([...Array.from(urls,u=>{const i=new Image();i.src=u;return i.decode();}),document.fonts?.ready]);
       await Promise.race([ready,new Promise(r=>setTimeout(r,4000))]);
       if(window.__mhViewTransition)await window.__mhViewTransition.finished.catch(()=>{});
     }catch(e){}
     requestAnimationFrame(()=>requestAnimationFrame(()=>loader.hide()));
   };
   if(document.readyState==='complete')reveal();else window.addEventListener('load',reveal,{once:true});
 }
 document.documentElement.classList.remove('mh-early-arrival');
 window.addEventListener('pageshow',e=>{if(e.persisted){try{sessionStorage.removeItem(key);}catch(err){}loader.hide();}});
})();
</script>
