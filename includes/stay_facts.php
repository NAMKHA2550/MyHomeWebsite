<?php
function stay_facts_ready(){global $conn;static $ready;if($ready===null)$ready=$conn->query("SHOW TABLES LIKE 'accommodation_stay_facts'")->num_rows>0;return $ready;}
function stay_facts($id){global $conn;$d=['checkin_time'=>'','checkout_time'=>'','payment_methods'=>'','extra_bed'=>0,'extra_bed_price'=>0,'baby_bed'=>0,'baby_bed_price'=>0,'bbq'=>0,'bbq_notes'=>''];if(!stay_facts_ready())return $d;$s=$conn->prepare('SELECT * FROM accommodation_stay_facts WHERE accommodation_id=?');$s->bind_param('i',$id);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();return array_merge($d,$row?:[]);}
function stay_facts_input(){
 $f=[];$errors=[];
 foreach(['checkin_time','checkout_time'] as $k){$f[$k]=trim((string)($_POST[$k]??''));if($f[$k]!==''&&!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$f[$k]))$errors[]='Enter valid check-in and check-out times.';}
 foreach(['payment_methods'=>300,'bbq_notes'=>500] as $k=>$limit){$f[$k]=trim((string)($_POST[$k]??''));if(mb_strlen($f[$k])>$limit)$errors[]='Property information is too long.';}
 foreach(['extra_bed','baby_bed'] as $k){$f[$k]=isset($_POST[$k])?1:0;$v=filter_var($_POST[$k.'_price']??0,FILTER_VALIDATE_FLOAT);if($v===false||!is_finite((float)$v)||$v<0||$v>999999)$errors[]='Enter a valid bed charge.';$f[$k.'_price']=$f[$k]?(float)$v:0;}
 $f['bbq']=isset($_POST['bbq'])?1:0;return [$f,$errors];
}
function save_stay_facts($id,$f){global $conn;$ci=$f['checkin_time']?:null;$co=$f['checkout_time']?:null;
 $s=$conn->prepare('INSERT INTO accommodation_stay_facts(accommodation_id,checkin_time,checkout_time,payment_methods,extra_bed,extra_bed_price,baby_bed,baby_bed_price,bbq,bbq_notes) VALUES(?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE checkin_time=VALUES(checkin_time),checkout_time=VALUES(checkout_time),payment_methods=VALUES(payment_methods),extra_bed=VALUES(extra_bed),extra_bed_price=VALUES(extra_bed_price),baby_bed=VALUES(baby_bed),baby_bed_price=VALUES(baby_bed_price),bbq=VALUES(bbq),bbq_notes=VALUES(bbq_notes)');
 $s->bind_param('isssididis',$id,$ci,$co,$f['payment_methods'],$f['extra_bed'],$f['extra_bed_price'],$f['baby_bed'],$f['baby_bed_price'],$f['bbq'],$f['bbq_notes']);$s->execute();
}
function stay_payment_label($f,$t){if(trim($f['payment_methods'])!=='')return $f['payment_methods'];$cards=[];if($t['credit_card'])$cards[]='Credit card';if($t['debit_card'])$cards[]='Debit card';return $cards?implode(', ',$cards):'Confirm with the owner';}

function stay_property_time(int $propertyId, string $event): string
{
    $facts = stay_facts($propertyId);
    return $facts[$event . '_time'] ?: ($event === 'checkin' ? '15:00' : '12:00');
}

function stay_time_label(string $time): string
{
    return (new DateTimeImmutable('2000-01-01 ' . $time, new DateTimeZone('Asia/Kuala_Lumpur')))->format('g:i A');
}
