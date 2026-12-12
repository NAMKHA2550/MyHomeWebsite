document.addEventListener('DOMContentLoaded',()=>{
const mode=document.querySelector('[name="rental_mode"]'),type=document.querySelector('[name="type"]'),period=document.querySelector('[name="rental_period"]');if(!mode)return;
function update(){const hotel=type.value==='Hotel',apartment=type.value==='Apartment';if(hotel)mode.value='nightly';

mode.closest('.field').hidden=false;

Array.from(mode.options).forEach(option=>{
    option.disabled=hotel && option.value!=='nightly';
});period.value=mode.value==='monthly'?'Monthly':'Nightly';document.querySelector('[name="stay_term"]').value=mode.value==='monthly'?'long':mode.value==='both'?'both':'short';const monthly=mode.value!=='nightly',both=mode.value==='both';document.getElementById('monthlyDuration').hidden=!monthly;document.querySelector('[name="minimum_units"]').disabled=!monthly;document.querySelector('[name="duration_unit"]').disabled=!monthly;document.getElementById('monthlyPriceField').hidden=!both;document.querySelector('[name="monthly_price"]').disabled=!both;document.querySelector('[name="price"]').closest('.field').querySelector('label').firstChild.textContent=mode.value==='monthly'?'Rental price (RM / month) *':'Rental price (RM / night) *';document.querySelector('[name="minimum_units"]').max=document.querySelector('[name="duration_unit"]').value==='years'?'10':'120';document.getElementById('durationSummary').textContent='Minimum rental: '+document.querySelector('[name="minimum_units"]').value+' '+document.querySelector('[name="duration_unit"]').value;const custom=mode.closest('.styled-select');if(custom){custom.querySelector('.select-trigger>span').textContent=mode.selectedOptions[0].textContent;custom.querySelectorAll('[role=option]').forEach(b=>b.setAttribute('aria-selected',String(b.dataset.value===mode.value)));}}
[type,mode,document.querySelector('[name="duration_unit"]'),document.querySelector('[name="minimum_units"]')].forEach(el=>el.addEventListener('change',update));update();
for(const [facility,field] of [['extra_bed','extra_bed'],['baby_cot','baby_bed']]){const cb=document.querySelector('[name="facilities[]"][value="'+facility+'"]');const box=document.querySelector('[data-bed-price="'+field+'"]');const sync=()=>{box.hidden=!cb.checked;box.querySelector('input').disabled=!cb.checked;};cb.addEventListener('change',sync);sync();}
const instalments=document.getElementById('allowInstallments');const syncInst=()=>document.getElementById('installmentOptions').hidden=!instalments.checked;instalments.addEventListener('change',syncInst);syncInst();
});
