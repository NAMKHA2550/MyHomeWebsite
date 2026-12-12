/* Rounded opened select menus, preserving native select values and change events. */
(()=>{'use strict';
const controls=[];
const closeAll=except=>controls.forEach(c=>{if(c!==except)c.close()});
function enhance(sel){
 if(sel.multiple||sel.size>1||sel.closest('.mh-select-root,.styled-select,.mh-rounded-wrap,.birthday-dialog,.birthday-wheels')||sel.classList.contains('mh-original-select')||sel.dataset.enhanced)return;
 if(sel.closest('[hidden]')||sel.dataset.nativeSelect==='true')return;
 const wrap=document.createElement('span');wrap.className='mh-rounded-wrap';
 const trigger=document.createElement('button');trigger.type='button';trigger.className='mh-rounded-trigger';trigger.setAttribute('aria-haspopup','listbox');trigger.setAttribute('aria-expanded','false');
 const value=document.createElement('span');const arrow=document.createElement('span');arrow.textContent='⌄';arrow.setAttribute('aria-hidden','true');trigger.append(value,arrow);
 const menu=document.createElement('div');menu.className='mh-rounded-menu';menu.hidden=true;menu.setAttribute('role','listbox');
 sel.parentNode.insertBefore(wrap,sel);wrap.append(sel,trigger,menu);sel.classList.add('mh-rounded-native');sel.tabIndex=-1;
 const sync=()=>{value.textContent=sel.selectedOptions[0]?.textContent.trim()||'Select';trigger.disabled=sel.disabled;menu.querySelectorAll('button').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.index===String(sel.selectedIndex))))};
 const close=()=>{menu.hidden=true;trigger.setAttribute('aria-expanded','false')};
 const open=()=>{closeAll(api);menu.hidden=false;trigger.setAttribute('aria-expanded','true');menu.querySelector('[aria-selected=true]')?.scrollIntoView({block:'nearest'});};
 const render=()=>{menu.replaceChildren();Array.from(sel.options).forEach((opt,i)=>{if(opt.hidden||opt.disabled)return;const b=document.createElement('button');b.type='button';b.className='mh-rounded-option';b.dataset.index=i;b.textContent=opt.textContent;b.setAttribute('role','option');b.onclick=()=>{sel.selectedIndex=i;sel.dispatchEvent(new Event('input',{bubbles:true}));sel.dispatchEvent(new Event('change',{bubbles:true}));sync();close();trigger.focus()};menu.append(b)});sync()};
 const api={close};controls.push(api);trigger.onclick=()=>menu.hidden?open():close();
 trigger.onkeydown=e=>{if(['ArrowDown','ArrowUp','Enter',' '].includes(e.key)){e.preventDefault();open();menu.querySelector('[aria-selected=true]')?.focus()}};
 menu.onkeydown=e=>{const opts=[...menu.querySelectorAll('button')],i=opts.indexOf(document.activeElement);if(e.key==='Escape'){close();trigger.focus()}else if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();opts[(i+(e.key==='ArrowDown'?1:-1)+opts.length)%opts.length]?.focus()}else if(e.key==='Tab')close()};
 sel.addEventListener('change',sync);new MutationObserver(render).observe(sel,{childList:true,subtree:true});render();
 document.addEventListener('click',e=>{if(!wrap.contains(e.target))close()});
}
function run(){document.querySelectorAll('select').forEach(enhance)}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',run);else run();
})();
