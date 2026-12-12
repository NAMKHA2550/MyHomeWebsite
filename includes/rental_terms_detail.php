<?php $facts=stay_facts($id); ?>
<section class="important-information" id="important-information">
<h2>Important information</h2>
<dl class="information-facts">
<?php if(!empty($facts['checkin_time'])):?><div><dt>Check-in</dt><dd><?=$facts['checkin_time']?'From '.esc(substr($facts['checkin_time'],0,5)):'Confirm with the owner'?></dd></div><?php endif;?>
<?php if(!empty($facts['checkout_time'])):?><div><dt>Check-out</dt><dd><?=$facts['checkout_time']?'By '.esc(substr($facts['checkout_time'],0,5)):'Confirm with the owner'?></dd></div><?php endif;?>
<?php $paymentLabel=trim((string)stay_payment_label($facts,$terms)); if($paymentLabel!=='' && stripos($paymentLabel,'confirm with the owner')===false && stripos($paymentLabel,'not specified')===false):?><div><dt>Payment methods</dt><dd><?=esc($paymentLabel)?></dd></div><?php endif;?>
<?php if(!empty($terms['installments']) && ($a['rental_period']==='Monthly'||in_array($terms['stay_term'],['long','both'],true))):?><div><dt>Long-term instalments</dt><dd><?=$terms['installments']?'Available in '.(int)$terms['installment_count'].' payments; confirm terms with the owner':'Not offered by the owner'?></dd></div><?php endif;?>
<?php foreach(['extra_bed'=>'Extra bed','baby_bed'=>'Baby cot'] as $key=>$label):if(empty($facts[$key]))continue;?><div><dt><?=$label?></dt><dd><?=$facts[$key]?((float)$facts[$key.'_price']>0?'RM '.number_format($facts[$key.'_price'],2).' per bed / night':'Free').' · On request; subject to owner confirmation':'Not provided'?></dd></div><?php endforeach;?>
<?php if(!empty($facts['bbq'])):?><div><dt>BBQ facilities</dt><dd><?=$facts['bbq']?'Available'.($facts['bbq_notes']?' · '.esc($facts['bbq_notes']):' · Confirm conditions with the owner'):'Not listed'?></dd></div><?php endif;?>
<?php $rateOptions=mh_rate_options($a);if($rateOptions['rental_mode']!=='nightly'):?><div><dt>Minimum monthly rental</dt><dd><?=(int)$terms['minimum_units']?> month(s)</dd></div><?php endif;?>
</dl></section>
