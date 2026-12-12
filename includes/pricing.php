<?php
function mh_calendar(){static $calendar=null;if($calendar===null)$calendar=require __DIR__.'/sabah_holidays.php';return $calendar;}
function mh_date_object($date){if(!is_string($date))return false;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Asia/Kuala_Lumpur'));return $d&&$d->format('Y-m-d')===$date?$d:false;}
function mh_day_surcharge($date){
 $d=mh_date_object($date);if(!$d)throw new InvalidArgumentException('Choose a valid date.');$calendar=mh_calendar();
 if(!in_array((int)$d->format('Y'),$calendar['years'],true))throw new DomainException('Holiday pricing is not configured for '.$d->format('Y').'. Please request an owner quote.');
 $holiday=$calendar['dates'][$date]??null;$weekend=(int)$d->format('N')>=6;
 return ['amount'=>$holiday?30:($weekend?20:0),'kind'=>$holiday?'Public holiday':($weekend?'Weekend':'Weekday'),'holiday'=>$holiday];
}
function mh_nightly_quote($a,$base,$checkin,$checkout,$roomId=0,$customerId=0){
 $start=mh_date_object($checkin);$end=mh_date_object($checkout);if(!$start||!$end||$end<=$start)throw new InvalidArgumentException('Check-out must be after check-in.');$nights=(int)$start->diff($end)->days;
 if($nights>366)throw new InvalidArgumentException('Choose a nightly stay of 366 nights or fewer.');
 $rate=(float)$base;$rows=[];$extras=0;$weekends=0;$holidays=0;$savings=0;$originalBase=0;$selectedOffer=['type'=>'none','name'=>'','percent'=>0];
 for($date=$start;$date<$end;$date=$date->modify('+1 day')){$key=$date->format('Y-m-d');$day=mh_day_surcharge($key);[$cut,$offer]=mh_quote_discount($a,$roomId,$customerId,$rate,$key);$nightRate=round($rate-$cut,2);$savings+=$cut;$originalBase+=$rate;if($cut>0&&($selectedOffer['type']!=='first_booking'||$offer['type']==='first_booking'))$selectedOffer=$offer;$extras+=$day['amount'];if($day['kind']==='Weekend')$weekends++;if($day['kind']==='Public holiday')$holidays++;$rows[]=['date'=>$key,'rate'=>$nightRate,'surcharge'=>$day['amount'],'kind'=>$day['kind'],'holiday'=>$day['holiday'],'total'=>round($nightRate+$day['amount'],2)];}
 return ['nights'=>$nights,'base_rate'=>$rate,'base_total'=>round($originalBase-$savings,2),'original_subtotal'=>round($originalBase,2),'discount_amount'=>round($savings,2),'promotion'=>$selectedOffer,'surcharges'=>$extras,'weekend_nights'=>$weekends,'holiday_nights'=>$holidays,'total'=>round($originalBase-$savings+$extras,2),'rows'=>$rows];
}
