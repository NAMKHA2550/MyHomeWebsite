<?php
require_once '../includes/owner_smart.php';
require_once '../includes/layout.php';
$u=user('owner'); $uid=(int)$u['user_id'];
$month=(string)($_GET['month']??date('Y-m'));
if(!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/',$month)) $month=date('Y-m');
$start=$month.'-01'; $end=date('Y-m-d',strtotime($start.' +1 month'));
$notice='';
$photos=owner_rows('SELECT ai.accommodation_id,ai.image_path FROM accommodation_images ai JOIN accommodations a ON a.accommodation_id=ai.accommodation_id WHERE a.owner_id=? ORDER BY ai.is_cover DESC,ai.image_id ASC','i',[$uid]);
$photoById=[];foreach($photos as $ph){$pid=(int)$ph['accommodation_id'];if(!isset($photoById[$pid]))$photoById[$pid]=$ph['image_path'];}

$properties=owner_rows('SELECT a.accommodation_id,a.accommodation_name,a.accommodation_type,a.rental_price,a.rental_period,a.status,COALESCE(o.discount_type,\'none\') discount_type,COALESCE(o.discount_value,0) discount_value FROM accommodations a LEFT JOIN accommodation_options o ON o.accommodation_id=a.accommodation_id WHERE a.owner_id=? ORDER BY a.accommodation_name','i',[$uid]);
$byId=[];foreach($properties as $a)$byId[(int)$a['accommodation_id']]=$a;
$history=owner_rows("SELECT b.accommodation_id,b.check_in,b.check_out,b.booking_status,b.total_price FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed') AND b.check_in<? AND b.check_out>? ORDER BY b.check_in",'iss',[$uid,$end,$start]);
$revenueRows=owner_rows("SELECT b.accommodation_id,COALESCE(SUM(p.payment_amount-COALESCE(p.security_deposit,0)),0) revenue,COUNT(DISTINCT b.booking_id) bookings FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id JOIN payments p ON p.booking_id=b.booking_id AND p.payment_status='Successful' WHERE a.owner_id=? AND p.payment_date>=? AND p.payment_date<? GROUP BY b.accommodation_id",'iss',[$uid,$start,$end]);
$totals=[];foreach($revenueRows as $r)$totals[(int)$r['accommodation_id']]=$r;
$days=(int)((strtotime($end)-strtotime($start))/86400);
$cards=[];$allRevenue=0;$allBookings=0;
foreach($properties as $a){
 $id=(int)$a['accommodation_id'];$ranges=[];
 foreach($history as $b)if((int)$b['accommodation_id']===$id){$s=max($start,$b['check_in']);$e=min($end,$b['check_out']);if($e>$s)$ranges[]=[$s,$e];}
 usort($ranges,fn($x,$y)=>strcmp($x[0],$y[0]));$covered=0;$cursor=$start;$gaps=[];
 foreach($ranges as $r){if($r[0]>$cursor)$gaps[]=[$cursor,$r[0]];if($r[1]>$cursor){$covered+=(int)((strtotime($r[1])-strtotime(max($r[0],$cursor)))/86400);$cursor=$r[1];}}
 if($cursor<$end)$gaps[]=[$cursor,$end];
 $largest=0;$gapText='';foreach($gaps as $g){$length=(int)((strtotime($g[1])-strtotime($g[0]))/86400);if($length>$largest){$largest=$length;$gapText=$g[0].' to '.date('Y-m-d',strtotime($g[1].' -1 day'));}}
 $rev=(float)($totals[$id]['revenue']??0);$num=(int)($totals[$id]['bookings']??0);$allRevenue+=$rev;$allBookings+=$num;
 $occupancy=$days?round($covered/$days*100):0;
 $suggest=($num===0 && $covered===0)?20:($occupancy<25?15:($occupancy<45?10:0));
 $cards[]=['id'=>$id,'available'=>$a['status']==='Available','name'=>$a['accommodation_name'],'type'=>$a['accommodation_type'],'revenue'=>$rev,'bookings'=>$num,'occupancy'=>$occupancy,'gap'=>$largest,'gapText'=>$gapText,'suggest'=>$suggest,'existing'=>$a['discount_type'],'existingValue'=>$a['discount_value'],'monthly'=>$a['rental_period']==='Monthly','photo'=>$photoById[$id]??''];
}
require_once '../includes/promotion_rules.php';
$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
// Recommendations always use the current demand window, independent of report month.
$demandEnd=date('Y-m-d',strtotime($today.' +30 days'));
$demandRows=owner_rows("SELECT b.accommodation_id,b.check_in,b.check_out FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND b.booking_status IN ('Confirmed','Completed') AND b.check_in<? AND b.check_out>?",'iss',[$uid,$demandEnd,$today]);
$coveredDates=[];foreach($demandRows as $b){for($d=max($today,$b['check_in']);$d<min($demandEnd,$b['check_out']);$d=date('Y-m-d',strtotime($d.' +1 day'))){$coveredDates[(int)$b['accommodation_id']][$d]=true;}}
function growth_blocked($id,$uid,$today){
 $rows=owner_rows("SELECT a.accommodation_id FROM accommodations a LEFT JOIN accommodation_options o ON o.accommodation_id=a.accommodation_id WHERE a.owner_id=? AND a.accommodation_id=? AND (a.status<>'Available' OR (o.discount_type IN ('percent','fixed') AND o.discount_value>0) OR EXISTS(SELECT 1 FROM mh_discount_campaigns c WHERE c.accommodation_id=a.accommodation_id AND c.active=1 AND c.discount_percent>0 AND c.valid_to>=?) OR EXISTS(SELECT 1 FROM accommodation_room_types r JOIN mh_room_discount_campaigns c ON c.room_type_id=r.room_type_id WHERE r.accommodation_id=a.accommodation_id AND c.active=1 AND c.discount_percent>0 AND c.valid_to>=?))",'iiss',[$uid,$id,$today,$today]);
 return !empty($rows)||mh_event_participates($id);
}
$eligible=[];foreach($cards as &$c){$coverage=round(count($coveredDates[$c['id']]??[])/30*100);$c['futureCoverage']=$coverage;$c['suggest']=$coverage===0?20:($coverage<25?15:($coverage<45?10:0));if($c['available']&&$c['suggest']>0&&!growth_blocked($c['id'],$uid,$today))$eligible[$c['id']]=$c;}unset($c);
// Forecast from observed calendar days, including days with no successful payments.
$currentMonth=substr($today,0,7).'-01';$historyStart=date('Y-m-d',strtotime($today.' -89 days'));$tomorrow=date('Y-m-d',strtotime($today.' +1 day'));
$daily=owner_rows("SELECT DATE(p.payment_date) AS day,SUM(p.payment_amount-COALESCE(p.security_deposit,0)) AS revenue FROM payments p JOIN bookings b ON b.booking_id=p.booking_id JOIN accommodations a ON a.accommodation_id=b.accommodation_id WHERE a.owner_id=? AND p.payment_status='Successful' AND p.payment_date>=? AND p.payment_date<? GROUP BY day ORDER BY day",'iss',[$uid,$historyStart,$tomorrow]);
$monthly=[];$forecast=[];$forecastBase=null;$observedDays=0;
if($daily){$first=$daily[0]['day'];$observedDays=(int)(new DateTimeImmutable($first))->diff(new DateTimeImmutable($today))->days+1;$byMonth=[];foreach($daily as $r){$ym=substr($r['day'],0,7);$byMonth[$ym]=($byMonth[$ym]??0)+(float)$r['revenue'];}foreach($byMonth as $ym=>$rev)$monthly[]=['ym'=>$ym,'revenue'=>round($rev,2)];if($observedDays>=7){$dailyAverage=max(0,array_sum(array_column($daily,'revenue'))/$observedDays);for($i=1;$i<=3;$i++){$m=date('Y-m-d',strtotime($currentMonth.' +'.$i.' months'));$forecast[]=['ym'=>substr($m,0,7),'revenue'=>round($dailyAverage*(int)date('t',strtotime($m)),2)];}$forecastBase=$forecast[0]['revenue'];}}

// Promotion-period sales compared with an equally long preceding period.
// This is an observed change, not a causal estimate of the discount effect.
$promoImpact=[];
if(mh_promotion_table_ready()){
 $campaigns=owner_rows("SELECT c.*,a.accommodation_name FROM mh_discount_campaigns c JOIN accommodations a ON a.accommodation_id=c.accommodation_id WHERE a.owner_id=? ORDER BY c.valid_from DESC",'i',[$uid]);
 foreach($campaigns as $campaign){
  $from=new DateTimeImmutable($campaign['valid_from']);$to=new DateTimeImmutable($campaign['valid_to']);
  $impactToday=new DateTimeImmutable('today',new DateTimeZone('Asia/Kuala_Lumpur'));$effectiveEnd=$to<$impactToday?$to:$impactToday;
  if(!empty($campaign['ended_at'])){$ended=new DateTimeImmutable(substr($campaign['ended_at'],0,10));if($ended<$effectiveEnd)$effectiveEnd=$ended;}
  if($effectiveEnd<$from){$promoImpact[]=['campaign'=>$campaign,'upcoming'=>true];continue;}
  $periodDays=(int)$from->diff($effectiveEnd)->days+1;
  $priorStart=$from->modify('-'.$periodDays.' days')->format('Y-m-d');
  $beforeEnd=$from->format('Y-m-d');$afterStart=$beforeEnd;
  $afterEnd=$effectiveEnd->modify('+1 day')->format('Y-m-d');
  $query="SELECT COALESCE(SUM(p.payment_amount-COALESCE(p.security_deposit,0)),0) revenue,COUNT(DISTINCT b.booking_id) bookings FROM bookings b JOIN payments p ON p.booking_id=b.booking_id AND p.payment_status='Successful' WHERE b.accommodation_id=? AND p.payment_date>=? AND p.payment_date<?";
  $before=owner_rows($query,'iss',[(int)$campaign['accommodation_id'],$priorStart,$beforeEnd])[0]??['revenue'=>0,'bookings'=>0];
  $after=owner_rows($query,'iss',[(int)$campaign['accommodation_id'],$afterStart,$afterEnd])[0]??['revenue'=>0,'bookings'=>0];
  $baseRevenue=(float)$before['revenue'];$promoRevenue=(float)$after['revenue'];
  $change=$baseRevenue>0?round(($promoRevenue-$baseRevenue)/$baseRevenue*100,1):null;
  $promoImpact[]=['campaign'=>$campaign,'upcoming'=>false,'before'=>$baseRevenue,'after'=>$promoRevenue,'beforeBookings'=>(int)$before['bookings'],'afterBookings'=>(int)$after['bookings'],'change'=>$change,'days'=>$periodDays];
 }
}

begin_page('Business Growth','owner',$u,true);
?>
<link rel="stylesheet" href="../css/myhome-ai-features.css?v=20261210c"><link rel="stylesheet" href="../css/mh-final-approved.css?v=20261125d">
<section class="mh-growth">
    <div class="mh-growth-heading owner-report-heading">
        <div class="page-intro">
            <span class="section-kicker">OWNER ACCOUNT</span>
            <h1>Business Growth</h1>
            <p class="muted">Welcome back, <?=esc($u['full_name'])?>.</p>
            <p class="muted mh-growth-description">Portfolio performance, revenue forecasts and promotion impact.</p>
        </div>
        <form method="get" class="mh-month-inline">
            <label>Reporting month <input type="month" name="month" value="<?=esc($month)?>"></label>
            <button type="submit">View</button>
        </form>
    </div>
<div class="mh-metrics mh-growth-metrics"><div><span>Revenue from payments</span><strong>RM <?=number_format($allRevenue,2)?></strong></div><div><span>Paid bookings</span><strong><?=$allBookings?></strong></div><div><span>Properties</span><strong><?=count($cards)?></strong></div></div>
<div class="mh-growth-pair"><div class="panel mh-forecast"><h3>Revenue Forecast</h3><p class="muted">Estimated successful-payment revenue for the next three months.</p><?php if($forecastBase===null):?><div class="mh-forecast-empty"><strong>Not enough historical data yet</strong><p>At least seven calendar days of payment history are required.</p></div><?php else:?><strong class="mh-forecast-number">RM <?=number_format($forecastBase,2)?></strong><p class="muted"><?= $observedDays<30 ? "Preliminary forecast" : "Revenue forecast" ?> · Next month estimate · <?=$observedDays?> days of payment history</p><svg id="growthForecastChart" viewBox="0 0 640 210" role="img" aria-label="Historical revenue and projected monthly revenue" style="width:100%;height:auto"></svg><p class="muted">Solid: actual (current month is partial) · Dashed: forecast. Average daily revenue × days in each future month. Estimates are not guaranteed.</p><?php endif;?></div><div class="panel mh-promotion-summary"><h3>Promotion Impact</h3><p class="muted">Performance of applied discounts</p><?php $measured=array_values(array_filter($promoImpact,fn($v)=>!$v['upcoming'])); $beforeSum=array_sum(array_column($measured,'before'));$afterSum=array_sum(array_column($measured,'after'));$uplift=$beforeSum>0?($afterSum-$beforeSum)/$beforeSum*100:null; ?><strong class="mh-forecast-number"><?= $uplift===null?'—':(($uplift>0?'+':'').number_format($uplift,1).'%') ?></strong><p class="muted">Sales change</p><div class="mh-summary-line"><span>Before promotion</span><b>RM <?=number_format($beforeSum,2)?></b></div><div class="mh-summary-line"><span>During promotion</span><b>RM <?=number_format($afterSum,2)?></b></div><div class="mh-summary-track"><div style="width:<?=max(0,min(100,100*$afterSum/max(1,$beforeSum,$afterSum)))?>%"></div></div><p class="muted"><?= !$measured?'No started campaigns yet.':($uplift===null?($afterSum>0?'New sales recorded.':'No records yet.'):'Combined campaign comparisons; not proof of causation.') ?></p><a href="#growth-impact-details">View discount performance</a></div></div><div class="panel mh-performance-panel"><h3>Accommodation Performance</h3><p class="muted">Compare all your accommodations, not just one. Revenue uses successful payments in this month; bookings are paid bookings. Occupancy is an approximate property-level date coverage, not verified hotel room occupancy.</p><div class="mh-tabs"><button type="button" class="selected" data-metric="revenue">Revenue (RM)</button><button type="button" data-metric="bookings">Bookings</button><button type="button" data-metric="occupancy">Date coverage (%)</button></div><div class="mh-chart-viewport"><div class="mh-bars" id="mhPerformance" role="img" aria-label="Accommodation performance chart"></div></div></div>
<div class="panel mh-discount-impact" id="growth-impact-details"><h3>Discount Performance · Sales Impact</h3>
<?php if(!$promoImpact):?><p class="muted">No discount campaigns to compare yet.</p><?php else:?><div class="mh-impact-grid"><?php foreach($promoImpact as $impact): $promo=$impact['campaign'];?><article class="mh-impact-card"><div class="mh-impact-top"><strong><?=esc($promo['accommodation_name'])?></strong><span><?=esc((float)$promo['discount_percent'])?>% OFF</span></div><small><?=esc($promo['valid_from'])?> – <?=esc($promo['valid_to'])?></small><?php if($impact['upcoming']):?><p>Upcoming promotion · results available after the campaign begins.</p><?php else:?><?php if(!empty($promo['active']) && $promo['valid_to'] >= $today):?><p class="muted" style="margin:8px 0 0">In progress</p><?php endif;?><div class="mh-impact-value" style="color:<?= $impact['change']>0?'#13834c':($impact['change']<0?'#c23843':'#263649') ?>;<?= $impact['change']===null?'font-size:22px':'' ?>"><?php if($impact['change']===null):?><?= $impact['after']>0?'New sales recorded':(($impact['beforeBookings']+$impact['afterBookings'])===0?'No records yet':'No revenue recorded') ?><?php else:?><?=($impact['change']>0?'+':'').number_format($impact['change'],1)?>%<?php endif;?></div><p class="muted">Revenue change during promotion period</p><div class="mh-impact-pair"><span>Before: <b>RM <?=number_format($impact['before'],2)?></b></span><span>During: <b>RM <?=number_format($impact['after'],2)?></b></span></div><div class="mh-impact-pair"><span>Bookings before: <b><?=$impact['beforeBookings']?></b></span><span>During: <b><?=$impact['afterBookings']?></b></span></div><?php endif;?></article><?php endforeach;?></div><?php endif;?></div>
<style>.mh-impact-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:14px;margin-top:16px}.mh-impact-card{border:1px solid #e0e3eb;border-radius:16px;padding:18px;background:#fff}.mh-impact-top{display:flex;justify-content:space-between;gap:10px;align-items:center}.mh-impact-top span{background:#dcf2e6;color:#17573e;border-radius:8px;padding:6px 9px;font-family:Fraunces,Georgia,serif;font-weight:700;white-space:nowrap}.mh-impact-card small{color:#677186}.mh-impact-value{font-family:Fraunces,Georgia,serif;font-weight:700;font-size:30px;margin-top:14px}.mh-impact-pair{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:10px;font-size:13px}</style>
</section>

<style>.mh-growth .mh-forecast{border-radius:16px;padding:24px}.mh-forecast-number{font-family:Fraunces,Georgia,serif;font-size:32px}.mh-forecast-empty{padding:30px 20px;background:#f3f3f3;border-radius:12px;margin-top:16px}.mh-growth .mh-recommendation{border-radius:14px}.mh-growth .mh-metrics>div{min-width:0}.mh-growth .mh-metrics strong{overflow-wrap:anywhere}</style>
<script>const forecastChart=document.getElementById('growthForecastChart');if(forecastChart){const actual=<?=json_encode($monthly)?>,future=<?=json_encode($forecast)?>,all=[...actual,...future],max=Math.max(1,...all.map(v=>Number(v.revenue)))*1.15;const pts=all.map((v,i)=>[55+i*560/Math.max(1,all.length-1),165-145*Number(v.revenue)/max]);const ns='http://www.w3.org/2000/svg';function el(tag,attrs,text){const n=document.createElementNS(ns,tag);Object.entries(attrs).forEach(([k,v])=>n.setAttribute(k,v));if(text!==undefined)n.textContent=text;forecastChart.append(n);return n}for(let i=0;i<=3;i++){let y=165-i*145/3;el('line',{x1:55,x2:615,y1:y,y2:y,stroke:'#dce1e8','stroke-dasharray':'4 4'});el('text',{x:0,y:y+4,fill:'#64748b','font-size':10},Math.round(max*i/3).toLocaleString())}function curve(p){return p.reduce((d,v,i)=>i?d+' C '+((p[i-1][0]+v[0])/2)+' '+p[i-1][1]+' '+((p[i-1][0]+v[0])/2)+' '+v[1]+' '+v.join(' '):'M '+v.join(' '),'')}el('path',{d:curve(pts.slice(0,actual.length)),fill:'none',stroke:'#17243d','stroke-width':3});el('path',{d:curve(pts.slice(actual.length-1)),fill:'none',stroke:'#64748b','stroke-width':3,'stroke-dasharray':'7 5'});all.forEach((v,i)=>{el('circle',{cx:pts[i][0],cy:pts[i][1],r:3,fill:'#263853'});el('text',{x:pts[i][0],y:188,'text-anchor':'middle',fill:'#64748b','font-size':10},v.ym)})}</script>
<script>const mhData=<?=json_encode($cards,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;const mhPrices=<?=json_encode(array_column($properties,'rental_price','accommodation_id'))?>;const mhChart=document.getElementById('mhPerformance');function mhDraw(metric){if(!mhChart)return;mhChart.replaceChildren();const max=Math.max(1,...mhData.map(x=>Number(x[metric])));mhData.forEach((x,i)=>{const item=document.createElement('div');item.className='mh-bar-item';const value=document.createElement('strong');value.textContent=metric==='revenue'?'RM '+Number(x[metric]).toLocaleString():x[metric]+(metric==='occupancy'?'%':'');const bar=document.createElement('div');bar.className='mh-bar';bar.style.height=Math.max(3,Number(x[metric])/max*175)+'px';bar.style.background='#263853';const name=document.createElement('span');name.textContent=x.name;name.title=x.name;item.append(value,bar,name);mhChart.append(item)});if(!mhData.length)mhChart.textContent='No accommodation data yet.'}document.querySelectorAll('[data-metric]').forEach(b=>b.addEventListener('click',()=>{document.querySelectorAll('[data-metric]').forEach(x=>x.classList.remove('selected'));b.classList.add('selected');mhDraw(b.dataset.metric)}));mhDraw('revenue');
</script>
<style>.mh-month-inline{display:flex!important;align-items:end!important;gap:10px!important;flex-wrap:wrap}.mh-month-inline label{display:flex;align-items:center;gap:10px}.mh-duration{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:14px 0}.mh-duration label{display:flex;flex-direction:column;gap:6px}.mh-duration input,.mh-duration select{max-width:100%;padding:10px;border:1px solid #d7dce5;border-radius:10px}@media(max-width:650px){.mh-duration{grid-template-columns:1fr}}</style>
<style>.mh-growth .mh-month-inline button{margin:0!important;align-self:flex-end!important;transform:none!important}.mh-growth .mh-month-inline label{margin:0!important}.mh-growth .mh-month-inline input{margin:0!important;display:block!important}.mh-growth .mh-month-inline{align-items:flex-end!important}</style>
<link rel="stylesheet" href="../css/mh-requested-update.css?v=1"><?php end_page(); ?>

<style> .mh-growth .mh-month-inline{display:flex!important;align-items:flex-end!important;gap:12px!important;flex-wrap:nowrap!important}.mh-growth .mh-month-inline label{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:7px!important}.mh-growth .mh-month-inline button,.mh-growth .mh-month-inline input{height:44px!important;box-sizing:border-box!important;margin:0!important}.mh-growth .mh-duration{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;align-items:end!important;gap:12px!important}.mh-growth .mh-duration label{display:flex!important;flex-direction:column!important;gap:7px!important}.mh-growth .mh-duration input,.mh-growth .mh-duration select{height:44px!important;box-sizing:border-box!important;width:100%!important}@media(max-width:640px){.mh-growth .mh-duration{grid-template-columns:1fr!important}} </style>

<style>.mh-growth .mh-growth-pair{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(0,1fr);gap:16px;align-items:stretch;margin:16px 0}.mh-growth .mh-growth-pair>.panel{margin:0!important;min-width:0;width:auto;box-sizing:border-box;border-radius:16px;padding:24px}.mh-promotion-summary .mh-forecast-number{display:block;margin-top:24px}.mh-summary-line{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 0;border-bottom:1px solid #e5e7eb;font-size:13px}.mh-summary-track{height:7px;background:#e9edf2;border-radius:8px;overflow:hidden;margin:18px 0}.mh-summary-track>div{height:100%;background:#263853}.mh-promotion-summary a{font-size:13px;color:#16223b;text-decoration:underline}@media(max-width:900px){.mh-growth .mh-growth-pair{grid-template-columns:minmax(0,1fr)}}</style>


