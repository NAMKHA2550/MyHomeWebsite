(function(){
'use strict';
let sequence=0;const controls=[];
function closeAll(except){controls.forEach(c=>{if(c!==except)c.close();});}
function enhance(select){
 if(select.dataset.enhanced)return;select.dataset.enhanced='true';
 const required=select.required;select.required=false;
 const wrapper=document.createElement('span');wrapper.className='styled-select';
 const trigger=document.createElement('button');trigger.type='button';trigger.className='select-trigger';
 const title=document.createElement('span'),arrow=document.createElement('span');arrow.className='select-arrow';arrow.textContent='▾';arrow.setAttribute('aria-hidden','true');trigger.append(title,arrow);
 const menu=document.createElement('span');menu.className='select-options';menu.hidden=true;menu.id='select-options-'+(++sequence);menu.setAttribute('role','listbox');
 const label=select.getAttribute('aria-label')||select.closest('label')?.textContent.trim()||select.closest('.field')?.querySelector('label')?.textContent||select.name;
 trigger.setAttribute('aria-label',label);trigger.setAttribute('aria-haspopup','listbox');trigger.setAttribute('aria-controls',menu.id);trigger.setAttribute('aria-expanded','false');menu.setAttribute('aria-label',label);
 select.before(wrapper);wrapper.append(select,trigger,menu);select.classList.add('select-native-enhanced');select.tabIndex=-1;select.setAttribute('aria-hidden','true');
 function sync(){title.textContent=select.selectedOptions[0]?.textContent.trim()||'Select an option';trigger.disabled=select.disabled;trigger.setAttribute('aria-label',label+': '+title.textContent);menu.querySelectorAll('button').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.value===select.value)));}
 function render(){menu.replaceChildren();Array.from(select.options).filter(o=>!o.disabled).forEach(o=>{const b=document.createElement('button');b.type='button';b.setAttribute('role','option');b.tabIndex=-1;b.dataset.value=o.value;b.textContent=o.textContent.trim();b.addEventListener('click',()=>{select.value=o.value;select.dispatchEvent(new Event('change',{bubbles:true}));close();trigger.focus();});menu.append(b);});sync();}
 function close(){menu.hidden=true;trigger.setAttribute('aria-expanded','false');}
 function open(){closeAll(control);document.getElementById('calendarPopover')?.setAttribute('hidden','');menu.hidden=false;trigger.setAttribute('aria-expanded','true');(menu.querySelector('[aria-selected=true]')||menu.querySelector('button'))?.focus();}
 const control={close,wrapper};controls.push(control);
 trigger.addEventListener('click',()=>menu.hidden?open():close());trigger.addEventListener('keydown',e=>{if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();open();}});
 menu.addEventListener('keydown',e=>{const buttons=Array.from(menu.querySelectorAll('button'));const i=buttons.indexOf(document.activeElement);let target;
 if(e.key==='ArrowDown')target=(i+1)%buttons.length;if(e.key==='ArrowUp')target=(i-1+buttons.length)%buttons.length;if(e.key==='Home')target=0;if(e.key==='End')target=buttons.length-1;
 if(target!==undefined){e.preventDefault();buttons[target]?.focus();}
 if(e.key==='Escape'){e.preventDefault();close();trigger.focus();}if(e.key==='Tab')close();
 if(e.key.length===1&&!e.ctrlKey&&!e.metaKey){buttons.find(b=>b.textContent.toLowerCase().startsWith(e.key.toLowerCase()))?.focus();}
 });
 select.addEventListener('change',sync);new MutationObserver(render).observe(select,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled']});
 wrapper.addEventListener('focusout',()=>setTimeout(()=>{if(!wrapper.contains(document.activeElement))close();},0));
 select.form?.addEventListener('submit',e=>{if(!e.defaultPrevented&&required&&!select.disabled&&!select.value){e.preventDefault();open();}});
 select.form?.addEventListener('reset',()=>setTimeout(sync,0));render();
}
document.querySelectorAll('select[data-styled-select]').forEach(enhance);
document.addEventListener('click',e=>controls.forEach(c=>{if(!c.wrapper.contains(e.target))c.close();}));
document.querySelectorAll('.date-trigger').forEach(b=>b.addEventListener('click',()=>closeAll()));
})();
