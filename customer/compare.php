<?php
require_once '_portal.php';
require_once __DIR__ . '/_saved_stay_search.php';
$rows=customer_rows('SELECT a.*, (SELECT image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY is_cover DESC, image_id LIMIT 1) AS photo FROM favourites f JOIN accommodations a ON a.accommodation_id=f.accommodation_id WHERE f.customer_id=? ORDER BY f.added_at DESC','i',[$uid]);
$validIds=array_map(fn($r)=>(int)$r['accommodation_id'],$rows);
$raw=$_GET['ids']??[];if(!is_array($raw))$raw=[];
$selected=array_values(array_unique(array_filter(array_map('intval',$raw),fn($id)=>in_array($id,$validIds,true))));
$compare=count($selected)===2?array_values(array_filter($rows,fn($r)=>in_array((int)$r['accommodation_id'],$selected,true))):[];
begin_page('Compare Stays','customer',$u);
?>
<style>
body.account-body .compare-shell .compare-choice-grid {
    gap: 16px;
    margin: 18px 0;
}
body.account-body .compare-shell .compare-choice {
    flex-direction: column;
    align-items: stretch;
    gap: 0;
    position: relative;
    overflow: hidden;
    padding: 0 !important;
    border-radius: 16px;
    transition: border-color .2s, box-shadow .2s;
}
.compare-shell .compare-choice:focus-within {
    outline: 2px solid #29394f;
    outline-offset: 3px;
}
.compare-shell .compare-choice input[type="checkbox"] {
    position: absolute;
    top: 12px;
    left: 12px;
    width: 22px;
    height: 22px;
    margin: 0;
    z-index: 1;
    accent-color: #29394f;
}
.compare-choice-photo {
    display: block;
    height: clamp(150px, 18vw, 220px);
    background: #e8eef5;
}
.compare-choice-photo img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.compare-choice-details {
    display: flex;
    flex: 1;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px 18px;
    padding: 16px 18px;
    background: #fff;
    overflow-wrap: anywhere;
}
.compare-choice-info {
    display: grid;
    gap: 3px;
    min-width: 0;
}
.compare-choice-info strong {
    font-size: 1rem;
}
.compare-choice-price {
    font-weight: 700;
    color: #29394f;
}
.compare-choice-price small {
    font-weight: 500;
}
body.account-body .compare-shell .compare-footer {
    gap: 10px 16px;
    padding-top: 16px;
    border-top: 1px solid #9faebe;
}
.compare-footer #compare-submit {
    min-height: 44px;
    min-width: 145px;
}
.compare-footer #compare-submit:disabled {
    background: #e0e7ef !important;
    border-color: #aebac8 !important;
    color: #40536b !important;
    opacity: 1;
}
@media (max-width: 760px) {
    body.account-body .compare-shell .compare-choice-grid {
        grid-template-columns: 1fr;
    }
}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page :is(.customer-draft-title){font-family:Fraunces,Georgia,serif!important;color:#fff!important;font-size:clamp(28px,2.5vw,38px)!important;text-shadow:0 2px 5px #10263e!important}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page :is(.customer-draft-kicker){color:#fff!important;text-shadow:0 1px 4px #10263e!important}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page :is(.customer-draft-sub, p.muted){color:#14283f!important;text-shadow:none!important;opacity:1!important;font-weight:500}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page :is(.compare-shell,.panel,.ac-card,.compare-choice,.customer-panel){background:#f7f9fc!important;color:#14283f!important;border:1px solid #d6e0ea!important;box-shadow:0 4px 14px #10263e19!important;backdrop-filter:none!important}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page .compare-shell{width:100%!important;max-width:none!important;box-sizing:border-box;padding:24px!important}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page .compare-count{background:#e2eaf3!important;color:#14283f!important;text-shadow:none!important;border:1px solid #b9cadd!important}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page :is(.panel,.ac-card,.compare-shell,.compare-table) a{color:#173b60!important;text-shadow:none!important;text-decoration:underline!important;font-weight:600}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page .compare-choice.is-selected{border-color:#284663!important;box-shadow:0 0 0 2px #91abc5!important}
html body.account-body.customer-workspace-2026.owner-workspace-2026 .account-page .compare-choice-details small{color:#475569!important}
</style>
<div class="customer-draft-kicker">EXPLORE</div><h2 class="customer-draft-title">Compare Stays</h2><p class="customer-draft-sub">Choose exactly two saved accommodations to compare side by side.</p>
<section class="customer-panel compare-shell"><div class="compare-heading"><div><h2>Select 2 accommodations</h2><p class="customer-muted">Select two of your favourites below.</p></div><span class="compare-count" id="compare-count" aria-live="polite"><?=count($selected)?> / 2 selected</span></div>
<?php if($rows):?>
<?php mh_saved_stay_search('compareStayGrid', $rows); ?>
<form method="get" id="compare-form"><div class="compare-choice-grid" id="compareStayGrid">
<?php foreach($rows as $a):$id=(int)$a['accommodation_id'];?><label class="compare-choice <?=in_array($id,$selected,true)?'is-selected':''?>" data-saved-stay="<?=esc(mh_saved_stay_search_text($a))?>" data-stay-location="<?=esc($a['district'])?>" data-stay-type="<?=esc($a['accommodation_type'])?>"><input type="checkbox" name="ids[]" value="<?=$id?>" <?=in_array($id,$selected,true)?'checked':''?>><span class="compare-choice-photo"><img src="<?=esc(!empty($a['photo']) ? '../'.ltrim($a['photo'],'/') : '../assets/images/stay-1.jpg')?>" alt="<?=esc($a['accommodation_name'])?>" loading="lazy"></span><span class="compare-choice-details"><span class="compare-choice-info"><strong><?=esc($a['accommodation_name'])?></strong><small><?=esc($a['district']??'Sabah')?> · <?=esc($a['accommodation_type']??'Accommodation')?></small></span><span class="compare-choice-price">RM <?=number_format((float)($a['rental_price']??0),2)?> <small>/ <?=esc(strtolower($a['rental_period']??'stay'))?></small></span></span></label><?php endforeach;?></div><div class="compare-footer"><button class="button" id="compare-submit" type="submit" <?=count($selected)!==2?'disabled':''?>>Compare 2 stays</button><span class="customer-muted" id="compare-help"><?= count($selected) === 2 ? 'Ready to compare.' : 'Choose two stays to continue.' ?></span></div></form>
<?php else:?><p>You have no saved accommodations yet. Save properties using the heart icon on the main website.</p><?php endif;?></section>
<?php if(count($compare)===2):?><section class="customer-panel"><h2>Side-by-side comparison</h2><div class="compare-table-wrap"><table class="compare-table"><thead><tr><th>Details</th><?php foreach($compare as $a):?><th><?=esc($a['accommodation_name'])?></th><?php endforeach;?></tr></thead><tbody><?php foreach(['Accommodation type'=>'accommodation_type','District'=>'district','Rental period'=>'rental_period','Maximum guests'=>'max_guests'] as $label=>$key):?><tr><th><?=$label?></th><?php foreach($compare as $a):?><td><?=esc((string)($a[$key]??'—'))?></td><?php endforeach;?></tr><?php endforeach;?><tr><th>Rental price</th><?php foreach($compare as $a):?><td>RM <?=number_format((float)($a['rental_price']??0),2)?></td><?php endforeach;?></tr><tr><th>Details</th><?php foreach($compare as $a):?><td><a href="../accommodation/accommodation.php?id=<?=(int)$a['accommodation_id']?>">View accommodation</a></td><?php endforeach;?></tr></tbody></table></div></section><?php endif;?>
<script>(function(){const form=document.getElementById('compare-form');if(!form)return;const boxes=[...form.querySelectorAll('input[type="checkbox"]')],count=document.getElementById('compare-count'),submit=document.getElementById('compare-submit'),help=document.getElementById('compare-help');function sync(){const n=boxes.filter(b=>b.checked).length;boxes.forEach(b=>{b.disabled=!b.checked&&n>=2;b.closest('.compare-choice').classList.toggle('is-selected',b.checked)});count.textContent=n+' / 2 selected';submit.disabled=n!==2;help.textContent=n===2?'Ready to compare.':n===1?'Choose one more stay.':'Choose two stays to continue.';}boxes.forEach(b=>b.addEventListener('change',sync));sync()})();</script>
<?php end_page();?>
