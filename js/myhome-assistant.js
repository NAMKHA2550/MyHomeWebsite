(()=>{const cfg=window.mhAssistantConfig||{},el=document.getElementById('mhAssistant'),panel=document.getElementById('mhChat'),body=document.getElementById('mhChatBody'),controls=document.getElementById('mhChatControls'),trigger=document.getElementById('mhAssistantTrigger'),input=document.getElementById('homInput');if(!el)return;let started=false,busy=false,mode='',step=0,v={};const root=cfg.root||'',scroll=()=>body.scrollTop=body.scrollHeight;function msg(t,user=false){const p=document.createElement('p');p.className=user?'hom-user':'';body.append(p);p.textContent=t;scroll();return p}async function say(t){busy=true;const p=msg('');if(matchMedia('(prefers-reduced-motion: reduce)').matches)p.textContent=t;else for(const c of t){p.textContent+=c;scroll();await new Promise(r=>setTimeout(r,9))}busy=false;scroll()}function button(t,fn){const b=document.createElement('button');b.type='button';b.textContent=t;b.onclick=()=>{if(!busy)fn()};controls.append(b)}function clear(){controls.replaceChildren()}function link(t,url,parent=body){const a=document.createElement('a');a.textContent=t;a.href=url;parent.append(a);return a}const pages=[['Notifications','owner/notifications.php'],['Reservations','owner/history.php'],['Business Growth / discounts','owner/growth.php'],['Accommodation management','accommodation/manage_accomodation.php'],['Add accommodation','accommodation/add_accommodation.php'],['Feedback & Improvements','owner/feedback_analytics.php'],['Summary report','owner/report.php'],['Messages','owner/messages.php'],['Account','owner/profile.php']];async function home(){clear();mode='';if(cfg.role==='owner'){const s=cfg.stats||{};await say(`Hello! Today you have ${s.arrivals||0} scheduled arrivals, ${s.departures||0} departures and ${s.notifications??'an unknown number of'} unread notifications. Which page can I help you find?`);pages.forEach(([t,u])=>button(t,()=>location.href=root+u))}else{await say('Hi! I’m Hom. Planning a holiday or looking for somewhere to live?');button('Plan a trip',()=>begin('trip'));button('Find an idea',()=>begin('idea'))}}function begin(m){mode=m;step=0;v={};msg(m==='trip'?'Plan a trip':'Find an idea',true);ask()}function questions(){return mode==='trip'?[['dates','Choose your check-in and check-out dates.','range'],['district','Which district in Sabah?','district'],['budget','Total accommodation budget (RM)?','number'],['guests','How many people?','number'],['transport','Preferred transport?',['Rental car','Own car','E-hailing','Public transport']]]:[['term','Short-term or long-term stay?',['Short-term','Long-term']],...(v.term==='Long-term'?[['occupation','Are you a student or worker?',['Student','Worker','Other']]]:[]),['interest','What would you like nearby?',['Shopping mall','School or university','Sunset view','Supermarket','Restaurants','Workplace','Mountain view','Other']],['district','Which district in Sabah?','district'],['budget',v.term==='Long-term'?'Monthly budget (RM)?':'Nightly budget (RM)?','number'],['guests','How many people?','number']]}async function ask(){clear();const q=questions()[step];if(!q){await results();return}await say(q[1]);if(q[2]==='range'){calendar();return}if(q[2]==='district'){districtCards();return}if(Array.isArray(q[2]))q[2].forEach(x=>button(x,()=>answer(x)));else{const f=document.createElement('form');f.className='mh-plan';const i=document.createElement('input');i.type=q[2];i.required=true;i.placeholder=q[0]==='district'?'e.g. Kundasang':'';if(i.type==='number'){i.min=q[0]==='budget'?'0.01':'1';i.step=q[0]==='budget'?'0.01':'1';}if(q[0]==='end')i.min=v.start;const b=document.createElement('button');b.textContent='Continue';f.append(i,b);controls.append(f);f.onsubmit=e=>{e.preventDefault();answer(i.value)}}}function districtCards(){const box=document.createElement('div');box.className='hom-districts';const photos={'Kota Kinabalu':'kk','Kundasang':'kundasang','Kudat':'kudat','Sandakan':'sandakan','Semporna':'semporna','Tawau':'tawau'};for(const name of ['Not sure — Anywhere in Sabah','Beaufort','Keningau','Kinarut','Kota Kinabalu','Kudat','Kundasang','Papar','Penampang','Putatan','Ranau','Sandakan','Semporna','Tawau','Tenom','Tuaran']){const b=document.createElement('button');b.type='button';const stay=(cfg.stays||[]).find(a=>normalizeDistrict(a.district)===normalizeDistrict(name)&&a.cover_image);if(photos[name]||stay){const im=document.createElement('img');im.src=root+(photos[name]?'assets/destination-'+photos[name]+'.jpg':stay.cover_image);im.alt=photos[name]?name:'Example accommodation in '+name;b.append(im)}b.append(document.createTextNode(name));b.onclick=()=>answer(name);box.append(b)}const wrap=document.createElement('div');wrap.className='hom-district-wrap';const nav=document.createElement('div');nav.className='hom-district-nav';for(const [label,dir] of [['‹',-1],['›',1]]){const arrow=action(nav,label,()=>box.scrollBy({left:dir*180,behavior:'smooth'}));arrow.setAttribute('aria-label',dir<0?'Previous districts':'Next districts')}wrap.append(nav,box);controls.append(wrap)}function calendar(){let month=new Date();month.setDate(1);let start='',end='';const today=new Date();const fmt=d=>[d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-');const wrap=document.createElement('div');wrap.className='hom-calendar';controls.append(wrap);function draw(){wrap.replaceChildren();const head=document.createElement('div');head.className='hom-calendar-head';const prev=action(head,'‹',()=>{month.setMonth(month.getMonth()-1);draw()});const title=document.createElement('strong');title.textContent=month.toLocaleDateString('en-MY',{month:'long',year:'numeric'});head.append(title);action(head,'›',()=>{month.setMonth(month.getMonth()+1);draw()});wrap.append(head);const grid=document.createElement('div');grid.className='hom-calendar-grid';for(const day of ['Su','Mo','Tu','We','Th','Fr','Sa']){const e=document.createElement('span');e.textContent=day;grid.append(e)}for(let i=0;i<month.getDay();i++)grid.append(document.createElement('span'));for(let n=1;n<=new Date(month.getFullYear(),month.getMonth()+1,0).getDate();n++){const date=fmt(new Date(month.getFullYear(),month.getMonth(),n));const b=action(grid,String(n),()=>{if(!start||end||date<=start){start=date;end=''}else end=date;draw()});b.disabled=date<fmt(today);if(date===start||date===end||(end&&date>start&&date<end))b.classList.add('selected')}wrap.append(grid);const p=document.createElement('p');p.textContent=(start||'Check-in')+' → '+(end||'Check-out');wrap.append(p);const confirm=action(wrap,'Confirm',()=>{answer(start+' → '+end)});confirm.disabled=!end}draw()}
async function answer(value) {
    if (busy) return;
    const question = questions()[step];
    if (!question) return;
    const [key, , type] = question;
    if (type === 'range') {
        const dates = String(value).trim().match(/^(\d{4}-\d{2}-\d{2})\s*(?:→|to|–|—)\s*(\d{4}-\d{2}-\d{2})$/i);
        const validDate = date => Number.isFinite(Date.parse(date)) && new Date(date).toISOString().slice(0, 10) === date;
        if (!dates || !validDate(dates[1]) || !validDate(dates[2]) || dates[1] >= dates[2]) {
            await say('Choose dates on the calendar, or enter a range like YYYY-MM-DD to YYYY-MM-DD.');
            return;
        }
        [, v.start, v.end] = dates;
    } else if (type === 'number') {
        const number = key === 'budget' ? Number(String(value).replace(/^RM\s*/i, '').replace(/,/g, '')) : Number(value);
        if (!Number.isFinite(number) || number <= 0 || (key === 'guests' && !Number.isInteger(number))) {
            await say(key === 'guests' ? 'Enter the number of guests as a whole number.' : 'Enter a budget greater than RM 0.');
            return;
        }
        v[key] = number;
    } else {
        v[key] = value;
    }
    msg(value, true);
    step++;
    ask();
}

function maps(term,address){return 'https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(term+' near '+address)}const storageKey='myhome.hom.saved.v2.'+(cfg.userId||'anonymous');function saved(){try{return JSON.parse(localStorage.getItem(storageKey)||'[]')}catch(e){return []}}function saveItem(item,b){if(cfg.role!=='customer'||!cfg.userId){location.href=root+'auth/login.php';return}try{const list=saved();if(!list.some(x=>x.id===item.id))list.push(item);localStorage.setItem(storageKey,JSON.stringify(list));b.textContent='Saved'}catch(e){b.textContent='Unable to save'}}function action(parent,label,fn){const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=()=>fn(b);parent.append(b);return b}function mapCard(parent,query){const details=document.createElement('details'),summary=document.createElement('summary');summary.textContent='View location map';details.append(summary);details.addEventListener('toggle',()=>{if(details.open&&!details.querySelector('iframe')){const frame=document.createElement('iframe');frame.title='Location map';frame.loading='lazy';frame.src='https://maps.google.com/maps?q='+encodeURIComponent(query)+'&output=embed';details.append(frame)}});parent.append(details);link('Open in Google Maps','https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(query),parent)}function itemCard(item,parent=body,removable=false){const d=document.createElement('div');d.className='hom-result';if(item.photo){const img=document.createElement('img');img.src=root+item.photo;img.alt=item.photoLabel||item.title;img.loading='lazy';img.onerror=()=>img.remove();d.append(img)}const h=document.createElement('strong');h.textContent=item.title;d.append(h);const p=document.createElement('div');p.textContent=item.text||'';p.style.whiteSpace='pre-wrap';d.append(p);if(item.photoLabel){const note=document.createElement('small');note.textContent=item.photoLabel;d.append(note)}if(item.url)link(item.id.startsWith('trip-')?'Book now!':'View stay',item.url,d);if(item.location)mapCard(d,item.location);if(removable)action(d,'Remove',()=>{try{localStorage.setItem(storageKey,JSON.stringify(saved().filter(x=>x.id!==item.id)));d.remove()}catch(e){}});else action(d,item.id.startsWith('trip-')?'Save trip':'Save suggestion',b=>saveItem(item,b));parent.append(d);return d}const savedButton=document.getElementById('homSaved');if(savedButton)savedButton.onclick=()=>{if(busy)return;const old=Array.from(body.childNodes),oldControls=Array.from(controls.childNodes);body.replaceChildren();clear();msg('Saved trips and places · saved on this browser');const list=saved();if(!list.length)msg('No saved suggestions yet.');list.forEach(x=>itemCard(x,body,true));button('Back to conversation',()=>{body.replaceChildren(...old);controls.replaceChildren(...oldControls);scroll()});scroll()};
function normalizeDistrict(value) {
    return String(value ?? '').trim().toLowerCase();
}

function isAnyDistrict(value) {
    const district = normalizeDistrict(value);
    return !district || district.startsWith('not sure') || ['anywhere', 'anywhere in sabah', 'all sabah'].includes(district);
}

function stayRate(stay, monthly, guests) {
    const rentalMode = String(stay.rental_mode || stay.rental_period || '').toLowerCase();
    if (monthly ? !['monthly', 'both'].includes(rentalMode) : !['nightly', 'both'].includes(rentalMode)) return 0;
    if (stay.accommodation_type === 'Hotel' && stay.rooms?.length) {
        const prices = stay.rooms
            .filter(room => Number(room.room_count) > 0 && Number(room.max_guests) >= guests && Number(room.price) > 0)
            .map(room => Number(room.price));
        return prices.length ? Math.min(...prices) : 0;
    }
    if (Number(stay.max_guests) < guests) return 0;
    return Number(monthly && Number(stay.monthly_price) > 0 ? stay.monthly_price : stay.rental_price);
}

async function results() {
    clear();
    if (cfg.staysUnavailable) {
        await say('Hom couldn’t load the accommodation listings right now.');
        link('Open Stays', root + 'accommodation/stays.php');
        button('Start again', home);
        scroll();
        return;
    }
    const nights = mode === 'trip' ? Math.round((Date.parse(v.end) - Date.parse(v.start)) / 86400000) : 1;
    const monthly = v.term === 'Long-term';
    const anywhere = isAnyDistrict(v.district);
    const districtFilter = normalizeDistrict(v.district);
    const candidates = (cfg.stays || [])
        .filter(stay => anywhere || normalizeDistrict(stay.district).includes(districtFilter)
            || normalizeDistrict(stay.address).includes(districtFilter))
        .map(stay => ({...stay, rate: stayRate(stay, monthly, Number(v.guests))}))
        .filter(stay => stay.rate > 0)
        .map(stay => ({...stay, estimate: Math.round(stay.rate * nights * 100) / 100}))
        .sort((left, right) => left.estimate - right.estimate);
    const matches = candidates.filter(stay => stay.estimate <= Number(v.budget));
    const overBudget = !matches.length && candidates.length > 0;
    const rows = overBudget ? candidates.slice(0, 3) : matches;
    if (overBudget) {
        await say('The lowest listed rates that fit your other choices are above your budget. Here are the closest options.');
    } else if (rows.length) {
        await say('Here are stays within your budget based on listed base rates. Check the property page for availability and final prices.');
    } else {
        await say('I couldn’t find a stay for this district, guest count and rental type. Try a different district or guest count.');
        if (!anywhere) button('Search anywhere in Sabah', () => {v.district = 'Anywhere in Sabah'; results()});
    }
    rows.slice(0, 5).forEach(stay => {
        const card = document.createElement('div');
        card.className = 'hom-result';
        const title = document.createElement('strong');
        title.textContent = stay.accommodation_name;
        if (stay.cover_image) {
            const photo = document.createElement('img');
            photo.src = root + stay.cover_image;
            photo.alt = stay.accommodation_name;
            photo.loading = 'lazy';
            photo.onerror = () => photo.remove();
            card.append(photo);
        }
        const summary = document.createElement('div');
        summary.textContent = stay.district + ' · RM ' + stay.rate.toFixed(2) + ' / ' + (monthly ? 'month' : 'night');
        if (mode === 'trip') {
            const unit = nights === 1 ? ' night' : ' nights';
            summary.textContent += ' · RM ' + stay.estimate.toFixed(2) + ' base estimate for ' + nights + unit;
        }
        if (overBudget) summary.textContent += ' · Above budget';
        card.append(title, summary);

        const params = new URLSearchParams({id: stay.accommodation_id, guests: v.guests});
        if (monthly) params.set('rental_mode', 'monthly');
        if (mode === 'trip') {
            params.set('checkin', v.start);
            params.set('checkout', v.end);
        }
        const detailsUrl = root + 'accommodation/accommodation.php?' + params;
        link('View stay', detailsUrl, card);
        if (mode === 'trip') {
            link('Book now!', root + 'booking/booking.php?' + params, card);
            link('Explore nearby attractions', maps('tourist attractions', stay.address), card);
            link('Nearby restaurants', maps('restaurants', stay.address), card);
        } else {
            link('Check ' + v.interest + ' nearby', maps(v.interest, stay.address), card);
            if (monthly) {
                link('Nearby supermarkets', maps('supermarket', stay.address), card);
                link('Nearby restaurants', maps('restaurants', stay.address), card);
            }
        }
        mapCard(card, stay.address);
        action(card, 'Save stay', button => saveItem({
            id: 'stay-' + stay.accommodation_id,
            title: stay.accommodation_name,
            text: summary.textContent,
            photo: stay.cover_image,
            location: stay.address,
            url: detailsUrl,
        }, button));
        body.append(card);
    });
    if(matches.length&&mode==='trip'){const district=(anywhere?rows[0].district:v.district).toLowerCase(),spots=/kundasang|ranau/.test(district)?['Desa Dairy Farm','Kinabalu Park']:/kota kinabalu/.test(district)?['Tanjung Aru Beach','Sabah State Museum']:[];const itinerary=`Suggested ${nights+1}-day plan (${nights} nights):\nDay 1: 10 AM explore ${spots[0]||'a nearby attraction'}, 12:30 PM lunch, 3 PM check-in if permitted.\n${nights>1?'Day 2: 9 AM visit '+(spots[1]||'a local attraction')+', 12 PM lunch.\n':''}${nights>2?'Other full days: explore local markets and attractions at your own pace.\n':''}Final day: 8 AM breakfast, check out by the property deadline.\nTransport: ${v.transport}. Confirm opening hours, distances and transport availability before travelling.`;await say(itinerary);const region=/kundasang|ranau/.test(district)?'kundasang':/kota kinabalu/.test(district)?'kk':null;spots.forEach((spot,i)=>itemCard({id:'place-'+spot,title:spot,text:'Day '+(i+1)+' · '+(i?'9:00 AM':'10:00 AM')+' · '+v.transport,location:spot+', Sabah, Malaysia',photo:region?'assets/destination-'+region+'.jpg':null,photoLabel:region?'Destination area photo (not a verified attraction photo)':null}));itemCard({id:'trip-'+Date.now(),title:(anywhere?rows[0].district:v.district)+' trip · '+v.start+' to '+v.end,text:itinerary+'\nSuggested stays: '+rows.slice(0,5).map(a=>a.accommodation_name).join(', '),location:rows[0].district+', Sabah, Malaysia',url:root+'booking/booking.php?'+new URLSearchParams({id:rows[0].accommodation_id,checkin:v.start,checkout:v.end,guests:v.guests})})}button('Start again',home);scroll()}input.onsubmit=e=>{e.preventDefault();if(busy)return;const x=input.elements.message.value.trim();if(!x)return;input.reset();if(cfg.role==='owner'){msg(x,true);clear();const words=x.toLowerCase();const match=pages.find(([t])=>t.toLowerCase().split(/\W+/).some(w=>w.length>3&&words.includes(w)));if(match){say('You can find that here:').then(()=>button(match[0],()=>location.href=root+match[1]))}else home()}else if(mode&&questions()[step])answer(x);else if(/trip|holiday|travel/i.test(x))begin('trip');else begin('idea')};trigger.onclick=()=>{panel.hidden=!panel.hidden;trigger.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden&&!started){started=true;home()}};document.getElementById('mhChatClose').onclick=()=>{panel.hidden=true;trigger.setAttribute('aria-expanded','false');trigger.focus()};document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!panel.hidden)document.getElementById('mhChatClose').click()})})();
