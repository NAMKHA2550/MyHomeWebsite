(function(){
'use strict';
const triggers=document.querySelectorAll('.tour-trigger'),dialog=document.getElementById('tourDialog');if(!triggers.length||!dialog)return;
const stage=document.getElementById('tourStage'),help=document.getElementById('tourHelp');let activeTrigger=null;
triggers.forEach(trigger=>trigger.addEventListener('click',()=>{
 activeTrigger=trigger;stage.replaceChildren();dialog.showModal();
 const frame=document.createElement('iframe');frame.src=trigger.dataset.embed;frame.title=trigger.getAttribute('aria-label')||'360° accommodation tour';frame.allow='fullscreen; gyroscope; accelerometer';frame.setAttribute('allowfullscreen','');frame.referrerPolicy='strict-origin-when-cross-origin';stage.append(frame);
 help.textContent='Drag to look around. If the tour is blank or says No scene available, the owner needs to check its public Panoee scene and share settings.';
}));
document.getElementById('closeTour').addEventListener('click',()=>dialog.close());
dialog.addEventListener('click',e=>{if(e.target===dialog){const r=dialog.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)dialog.close();}});
dialog.addEventListener('close',()=>{stage.replaceChildren();activeTrigger?.focus();});
})();
