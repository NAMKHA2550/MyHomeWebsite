<?php
$s=$conn->prepare("SELECT a.*, (SELECT image_path FROM accommodation_images i WHERE i.accommodation_id=a.accommodation_id ORDER BY is_cover DESC,image_id LIMIT 1) photo FROM accommodations a WHERE a.status='Available' AND a.accommodation_id<>? ORDER BY (a.district=?) DESC,(a.accommodation_type=?) DESC,a.created_at DESC,a.accommodation_id DESC LIMIT 6");
$s->bind_param('iss',$id,$a['district'],$a['accommodation_type']);$s->execute();$suggestions=$s->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<section class="related-stays"><h2>You might also like</h2><p class="detail-muted">Explore more stays, with nearby and similar accommodation shown first.</p><div class="related-grid">
<?php foreach($suggestions as $stay):$stay= array_merge($stay,property_options((int)$stay['accommodation_id']));?>
<a class="related-card" href="<?=esc(stay_details_url((int)$stay['accommodation_id']))?>">
<?php if($stay['photo']):?><img src="<?=esc($stay['photo'])?>" alt="<?=esc($stay['accommodation_name'])?>" loading="lazy"><?php else:?><div class="related-placeholder">Photo not provided</div><?php endif;?>
<div><small><?=esc($stay['accommodation_type'])?></small><h3><?=esc($stay['accommodation_name'])?></h3><p><?=esc($stay['district'])?>, Sabah</p><strong><?=esc(property_price_label($stay))?>RM <?=number_format(display_price($stay),2)?> / <?=$stay['rental_period']==='Monthly'?'month':'night'?></strong></div></a>
<?php endforeach;?></div><?php if(!$suggestions):?><p class="detail-muted">No other accommodation is currently available.</p><?php endif;?></section>
