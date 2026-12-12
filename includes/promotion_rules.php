<?php
/** Timed owner promotions; safe fallback before optional SQL migration. */
function mh_promotion_table_ready(){global $conn;static $ready=null;if($ready===null){try{$ready=(bool)$conn->query("SHOW TABLES LIKE 'mh_discount_campaigns'")->num_rows;}catch(Throwable $e){$ready=false;}}return $ready;}
function mh_promo_dates($mode,$from,$to){$tz=new DateTimeZone('Asia/Kuala_Lumpur');$today=new DateTimeImmutable('today',$tz);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from))return null;$a=DateTimeImmutable::createFromFormat('!Y-m-d',$from,$tz);if(!$a||$a->format('Y-m-d')!==$from||$a<$today)return null;$days=['day'=>0,'week'=>6,'month'=>29,'weekends'=>29];if(isset($days[$mode]))return [$from,$a->modify('+'.$days[$mode].' days')->format('Y-m-d')];if($mode!=='custom'||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to))return null;$b=DateTimeImmutable::createFromFormat('!Y-m-d',$to,$tz);if(!$b||$b->format('Y-m-d')!==$to||$a>$b)return null;return [$from,$to];}
function mh_active_campaign($id,$date=null){global $conn;static $cache=[];$date=$date?:date('Y-m-d');$key=(int)$id.'|'.$date;if(array_key_exists($key,$cache))return $cache[$key];if(!mh_promotion_table_ready())return $cache[$key]=null;$s=$conn->prepare('SELECT discount_percent,valid_to,weekends_only FROM mh_discount_campaigns WHERE accommodation_id=? AND active=1 AND valid_from<=? AND valid_to>=? AND (weekends_only=0 OR DAYOFWEEK(?) IN (1,7)) ORDER BY discount_percent DESC, valid_to DESC LIMIT 1');$s->bind_param('isss',$id,$date,$date,$date);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();if($row&&!empty($row['weekends_only'])&&(int)date('N',strtotime($date))<6)$row=null;return $cache[$key]=$row;}
function mh_promo_label($id){$p=mh_active_campaign($id);return $p?('SALE '.(float)$p['discount_percent'].'% OFF'):'';}
function mh_first_booking_eligible($customerId){global $conn;if(!$customerId)return false;try { if (!$conn->query("SHOW TABLES LIKE 'mh_booking_discounts'")->num_rows) return false; } catch (Throwable $e) { return false; } $q=$conn->prepare("SELECT COUNT(*) AS n FROM bookings b JOIN payments p ON p.booking_id=b.booking_id JOIN mh_booking_discounts d ON d.booking_id=b.booking_id WHERE b.customer_id=? AND p.payment_status='Successful' AND d.promotion_type='first_booking' AND d.discount_amount>0");$q->bind_param('i',$customerId);$q->execute();$n=(int)($q->get_result()->fetch_assoc()['n']??0);$q->close();return $n===0;}

/** Highest eligible rate offer; owner room campaigns override neither automatically nor cumulatively. */
function mh_discount_offer($property,$roomId=0,$customerId=0,$date=null){
 global $conn;
 $date=$date?:date('Y-m-d');$id=(int)$property['accommodation_id'];$offers=[];
 $opt=property_options($id);$kind=$opt['discount_type']??'none';$val=(float)($opt['discount_value']??0);
 if($kind==='percent'&&$val>0)$offers[]=['type'=>'accommodation','name'=>'Owner discount','percent'=>min(30,$val)];
 $campaign=mh_active_campaign($id,$date);
 if($campaign)$offers[]=['type'=>'accommodation','name'=>'Accommodation sale','percent'=>(float)$campaign['discount_percent']];
 if($roomId>0){
  static $ready=null;if($ready===null){try{$ready=(bool)$conn->query("SHOW TABLES LIKE 'mh_room_discount_campaigns'")->num_rows;}catch(Throwable $e){$ready=false;}}
  if($ready){$q=$conn->prepare('SELECT discount_percent FROM mh_room_discount_campaigns WHERE room_type_id=? AND active=1 AND valid_from<=? AND valid_to>=? AND (weekends_only=0 OR DAYOFWEEK(?) IN (1,7)) ORDER BY discount_percent DESC LIMIT 1');$q->bind_param('isss',$roomId,$date,$date,$date);$q->execute();$row=$q->get_result()->fetch_assoc();$q->close();if($row)$offers[]=['type'=>'room','name'=>'Room sale','percent'=>(float)$row['discount_percent']];}
 }
 if(mh_event_approved($id))$offers[]=['type'=>'event','name'=>'12.12 Special Event','percent'=>12.0];
 if($customerId>0&&mh_first_booking_eligible($customerId))$offers[]=['type'=>'first_booking','name'=>'First booking offer','percent'=>20.0];
 usort($offers,fn($a,$b)=>$b['percent']<=>$a['percent']);return $offers[0]??['type'=>'none','name'=>'','percent'=>0.0];
}
function mh_quote_discount($property,$roomId,$customerId,$base,$date){
 $offer=mh_discount_offer($property,$roomId,$customerId,$date);
 $cut=round($base*max(0,min(50,(float)$offer['percent']))/100,2);
 $opt=property_options((int)$property['accommodation_id']);
 if(($opt['discount_type']??'')==='fixed'){$fixed=min($base*.30,(float)$opt['discount_value']);if($fixed>$cut){$cut=round($fixed,2);$offer=['type'=>'accommodation','name'=>'Owner fixed discount','percent'=>0];}}
 return [$cut,$offer];
}

function mh_event_window(){ $d=new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur')); $md=$d->format('m-d'); return $md>='11-17'&&$md<='12-12'; }
function mh_event_active(){ $d=new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur'));return $d->format('m-d')>='12-01'&&$d->format('m-d')<='12-12'; }
function mh_event_year(){return (int)(new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y');}
function mh_event_approved($id){return mh_event_active() && mh_event_participates($id);}
function mh_event_participates($id){global $conn; if(!mh_event_window())return false;try{$q=$conn->prepare('SELECT accommodation_id FROM mh_event_participation WHERE accommodation_id=? AND event_year=?');$year=mh_event_year();$q->bind_param('ii',$id,$year);$q->execute();$ok=(bool)$q->get_result()->num_rows;$q->close();return $ok;}catch(Throwable $e){return false;}}

function mh_owner_visible_campaign($id) {
    global $conn;
    $id = (int)$id;
    $tz = new DateTimeZone('Asia/Kuala_Lumpur');
    $today = (new DateTimeImmutable('today', $tz))->format('Y-m-d');
    $offers = [];

    if (mh_promotion_table_ready()) {
        $s = $conn->prepare("SELECT discount_percent, valid_from, valid_to, weekends_only
            FROM mh_discount_campaigns
            WHERE accommodation_id = ? AND active = 1
              AND valid_from <= ? AND valid_to >= ?
            ORDER BY discount_percent DESC, valid_to DESC LIMIT 1");
        $s->bind_param('iss', $id, $today, $today);
        $s->execute();
        $row = $s->get_result()->fetch_assoc();
        $s->close();
        if ($row) $offers[] = $row;
    }

    if (mh_event_approved($id)) {
        $year = mh_event_year();
        $offers[] = [
            'discount_percent' => 12,
            'valid_from' => $year . '-12-01',
            'valid_to' => $year . '-12-12',
            'weekends_only' => 0
        ];
    }

    usort($offers, function ($a, $b) {
        return (float)$b['discount_percent'] <=> (float)$a['discount_percent'];
    });
    return $offers[0] ?? null;
}
