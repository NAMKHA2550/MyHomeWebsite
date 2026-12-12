<?php // Include in the head of every participating page, before other styles. ?>
<style>
@view-transition { navigation: auto; }
::view-transition-old(root),::view-transition-new(root){animation-duration:.45s;animation-timing-function:ease-in-out}
html.mh-early-arrival::after{content:'';position:fixed;inset:0;z-index:2147483647;background:rgba(16,13,13,.48);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);pointer-events:auto}
@media(prefers-reduced-motion:reduce){::view-transition-old(root),::view-transition-new(root){animation-duration:0s}}
</style>
<script>
(()=>{try{const item=JSON.parse(sessionStorage.getItem('myhome-loading-transition')||'null');if(item&&Date.now()-item.time<30000){window.__mhArrival=item;document.documentElement.classList.add('mh-early-arrival');setTimeout(()=>document.documentElement.classList.remove('mh-early-arrival'),8000);}}catch(e){}window.addEventListener('pagereveal',e=>{if(e.viewTransition)window.__mhViewTransition=e.viewTransition;});})();
</script>
