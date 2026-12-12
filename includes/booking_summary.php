<?php
require_once __DIR__ . '/stay_completion.php';
// Read-only, role-scoped booking insights. No estimated payments are presented as paid revenue.
function mh_columns(mysqli $db,string $table):array {
    if(!preg_match('/^[a-z_]+$/i',$table))return [];
    try {$r=$db->query("SHOW COLUMNS FROM `$table`");return $r?array_column($r->fetch_all(MYSQLI_ASSOC),'Field'):[];}catch(Throwable $e){return [];}
}
function mh_pick(array $cols,array $candidates):?string {foreach($candidates as $c)if(in_array($c,$cols,true))return $c;return null;}
function mh_date($v):string {return $v && strtotime((string)$v)?date('d M Y',strtotime((string)$v)):'—';}
function mh_money($v):string {return $v===null?'Not available':'RM '.number_format((float)$v,2);}
function myhome_report(mysqli $db,array $u,string $role,array $search=[]):array {
 $ownerHistory = $role === 'owner' && basename($_SERVER['SCRIPT_NAME'] ?? '') === 'history.php';
 $out=['available'=>false,'reason'=>'Booking information is not connected yet.','rows'=>[],'total'=>0,'completed'=>0,'cancelled'=>0,'upcoming'=>0,'amount'=>null,'paid_amount'=>null,'paid_available'=>false,'periods'=>['today'=>0,'week'=>0,'month'=>0,'year'=>0],'top'=>[],'status'=>[],'monthly'=>[],'guest_counts'=>[],'feedback_available'=>false,'note'=>''];
 $bc=mh_columns($db,'bookings');$ac=mh_columns($db,'accommodations');if(!$bc)return $out;
 $bid=mh_pick($bc,['booking_id','id']);$customer=mh_pick($bc,['customer_id','user_id']);$property=mh_pick($bc,['accommodation_id','property_id']);$start=mh_pick($bc,['check_in_date','check_in','checkin_date','start_date']);$end=mh_pick($bc,['check_out_date','check_out','checkout_date','end_date']);$status=mh_pick($bc,['booking_status','status']);$amount=mh_pick($bc,['total_amount','total_price','total_cost','amount']);$guests=mh_pick($bc,['num_guests','number_of_guests','guest_count','guests']);$created=mh_pick($bc,['created_at','booking_date','booked_at']);
 $aid=mh_pick($ac,['accommodation_id','id']);$owner=mh_pick($ac,['owner_id','user_id']);$aname=mh_pick($ac,['accommodation_name','property_name','name','title']);$location=mh_pick($ac,['address','location','city','area']);$type=mh_pick($ac,['accommodation_type','property_type','type']);
 if(!$customer || ($role==='owner'&&(!$property||!$aid||!$owner)))return $out;
 $join=($property&&$aid)?" LEFT JOIN accommodations a ON b.`$property`=a.`$aid` ":'';
 if($role==='owner'&&!$join)return $out;
 $userJoin=($role==='owner')?" LEFT JOIN users c ON b.`$customer`=c.user_id ":'';
 $extra=[];
 foreach(['property_name'=>$aname,'property_location'=>$location,'property_type'=>$type] as $alias=>$col)if($join&&$col)$extra[]="a.`$col` AS `$alias`";
 if($role==='owner')$extra[]='c.full_name AS customer_name';
 $confirmationJoin = '';
 if ($role === 'owner' && $bid) {
    $confirmationColumns = mh_columns($db, 'booking_checkout_confirmations');
    if (in_array('booking_id', $confirmationColumns, true)) {
        $confirmationJoin = " LEFT JOIN booking_checkout_confirmations sc ON sc.booking_id=b.`$bid` ";
        foreach (['customer_checked_in_at', 'owner_checked_in_at', 'customer_confirmed_at', 'owner_confirmed_at'] as $field) {
            if (in_array($field, $confirmationColumns, true)) $extra[] = "sc.`$field`";
        }
    }
 }
 $scope = $role === 'owner' ? "a.`$owner`=?" : "b.`$customer`=?";
 $conditions = [$scope];
 $types = 'i';
 $accountId = (int)$u['user_id'];
 $params = [$accountId];
 if ($ownerHistory && $search) {
    if ($search['keyword'] !== '') {
        $matches = [];
        if ($aname) {
            $matches[] = "LOCATE(LOWER(?), LOWER(a.`$aname`)) > 0";
            $types .= 's';
            $params[] = $search['keyword'];
        }
        if ($bid && $search['reference'] !== null) {
            $matches[] = "b.`$bid` = ?";
            $types .= 's';
            $params[] = $search['reference'];
        }
        $conditions[] = $matches ? '(' . implode(' OR ', $matches) . ')' : '1=0';
    }
    if ($search['date_invalid']) {
        $conditions[] = '1=0';
    } elseif ($search['date'] !== '') {
        $matches = [];
        if ($created) {
            $matches[] = "DATE(b.`$created`) = ?";
            $types .= 's';
            $params[] = $search['date'];
        }
        if ($start && $end) {
            $matches[] = "? BETWEEN DATE(b.`$start`) AND DATE(b.`$end`)";
            $types .= 's';
            $params[] = $search['date'];
        } elseif ($start || $end) {
            $dateColumn = $start ?? $end;
            $matches[] = "DATE(b.`$dateColumn`) = ?";
            $types .= 's';
            $params[] = $search['date'];
        }
        $conditions[] = $matches ? '(' . implode(' OR ', $matches) . ')' : '1=0';
    }
 }
 $where = implode(' AND ', $conditions);
 $orderColumn = $created ? "b.`$created`" : ($start ? "b.`$start`" : ($bid ? "b.`$bid`" : '1'));
 $sql = 'SELECT b.*' . ($extra ? ', ' . implode(', ', $extra) : '') . ' FROM bookings b '
    . $join . $userJoin . $confirmationJoin . " WHERE $where ORDER BY $orderColumn DESC LIMIT 1000";
 try {
    $statement = $db->prepare($sql);
    $statement->bind_param($types, ...$params);
    $statement->execute();
    $raw = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();
 } catch (Throwable $e) {
    error_log('MyHome reporting: ' . $e->getMessage());
    return $out;
 }
 $out['available']=true;$out['reason']='';$out['total']=count($raw);$out['amount']=$amount?0:null;
 if ($ownerHistory) {
    // The suggestions stay available when a search or status filter narrows the displayed rows.
    $district = mh_pick($ac, ['district', 'city', 'area']);
    $columns = [
        ($bid ? "b.`$bid`" : 'NULL') . ' AS booking_id',
        ($aname ? "a.`$aname`" : 'NULL') . ' AS accommodation_name',
        ($district ? "a.`$district`" : 'NULL') . ' AS district',
        ($type ? "a.`$type`" : 'NULL') . ' AS accommodation_type',
    ];
    try {
        $statement = $db->prepare('SELECT ' . implode(', ', $columns)
            . " FROM bookings b $join WHERE $scope ORDER BY $orderColumn DESC");
        $statement->bind_param('i', $accountId);
        $statement->execute();
        $out['booking_search_records'] = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement->close();
    } catch (Throwable $e) {
        error_log('MyHome booking suggestions: ' . $e->getMessage());
    }
 }
 // The payment amount already includes the deposit. Sum deposit amounts separately for the receipt breakdown.
 $pc = mh_columns($db, 'payments');
 $payBook = mh_pick($pc, ['booking_id']);
 $payStatus = mh_pick($pc, ['payment_status', 'status']);
 $payAmount = mh_pick($pc, ['amount', 'total_amount', 'payment_amount']);
 $payDate = mh_pick($pc, ['paid_at', 'payment_date', 'created_at']);
 $depositCharged = in_array('security_deposit', $pc, true) ? 'COALESCE(security_deposit, 0)' : '0';
 $depositPaid = in_array('security_deposit_paid', $pc, true) ? 'NULLIF(security_deposit_paid, 0)' : 'NULL';
 $paid = [];
 $failedPayments = [];
 $refundedPayments = [];
 if ($raw && $bid && $payBook && $payStatus && $payAmount) {
    $ids = array_values(array_unique(array_map(static fn($r) => (int)$r[$bid], $raw)));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $paymentDate = $payDate ? "`$payDate`" : 'NULL';
    try {
        $q = $db->prepare("SELECT `$payBook` AS booking_ref, `$payAmount` AS payment_value,
            `$payStatus` AS payment_state, $paymentDate AS payment_time,
            COALESCE($depositPaid, $depositCharged) AS payment_deposit
            FROM payments WHERE `$payBook` IN ($placeholders)");
        $q->bind_param(str_repeat('i', count($ids)), ...$ids);
        $q->execute();
        foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $payment) {
            $state = strtolower(trim((string)$payment['payment_state']));
            $key = (int)$payment['booking_ref'];
            if (in_array($state, ['failed', 'expired'], true)) $failedPayments[$key] = true;
            if ($state === 'refunded') $refundedPayments[$key] = true;
            if (!in_array($state, ['paid', 'completed', 'successful', 'success', 'succeeded'], true)) continue;
            $paid[$key]['amount'] = ($paid[$key]['amount'] ?? 0) + (float)$payment['payment_value'];
            $paid[$key]['deposit'] = ($paid[$key]['deposit'] ?? 0) + (float)$payment['payment_deposit'];
            $paid[$key]['date'] = $payment['payment_time'];
        }
        $q->close();
        $out['paid_available'] = true;
    } catch (Throwable $e) {
        error_log('MyHome payment report: ' . $e->getMessage());
    }
 }
 if($out['paid_available'])$out['paid_amount']=0;
 $top=[];$now=time();$weekStart=strtotime('monday this week');$monthStart=strtotime(date('Y-m-01'));$yearStart=strtotime(date('Y-01-01'));$todayStart=strtotime('today');
 foreach($raw as $r){$st=strtolower((string)($status?$r[$status]:''));
 $stayProgress = [];
 if ($ownerHistory) {
    $stay = array_merge($r, [
        'booking_status' => $st,
        'check_in' => $start ? ($r[$start] ?? null) : null,
        'check_out' => $end ? ($r[$end] ?? null) : null,
        'accommodation_id' => $property ? ($r[$property] ?? null) : null,
        'accommodation_type' => $r['property_type'] ?? '—',
    ]);
    $stayProgress = stay_guest_progress($stay, stay_is_apartment($stay));
 }
 $cancel=in_array($st,['cancelled','canceled'],true);
 $done = in_array($st,['completed','complete','checked_out','checked-out'],true)
    || ($stayProgress[0] ?? '') === 'completed';
 if($cancel)$out['cancelled']++;if($done)$out['completed']++;if($start&&!$cancel&&!$done&&strtotime((string)$r[$start])>=$todayStart)$out['upcoming']++;
 $price=$amount?(float)$r[$amount]:null;if(!$cancel&&$price!==null)$out['amount']+=$price;
 $p=$bid?($paid[(int)$r[$bid]]??null):null;$paidValue=$p['amount']??null;if($out['paid_available']&&$paidValue!==null)$out['paid_amount']+=$paidValue;
 $when=$p['date']??($created?$r[$created]:null);$timestamp=$when?strtotime((string)$when):false;
 if($timestamp && $paidValue!==null){foreach(['today'=>$todayStart,'week'=>$weekStart,'month'=>$monthStart,'year'=>$yearStart] as $period=>$threshold)if($timestamp>=$threshold&&$timestamp<=$now)$out['periods'][$period]+=$paidValue;$month=date('Y-m',$timestamp);$out['monthly'][$month]=($out['monthly'][$month]??0)+$paidValue;}
 $name=(string)($r['property_name']??'Accommodation #'.($property?($r[$property]??''):'—'));$key=$property?(string)($r[$property]??$name):$name;
 if(!$cancel){$top[$key]['name']=$name;$top[$key]['count']=($top[$key]['count']??0)+1;$top[$key]['value']=($top[$key]['value']??0)+($price??0);}
 $out['status'][$st?:'unknown']=($out['status'][$st?:'unknown']??0)+1;
 if($guests&&is_numeric($r[$guests])){$g=(int)$r[$guests];$label=$g===1?'Solo guest':($g===2?'Couple / two guests':($g<=4?'Small group (3–4)':'Large group (5+)'));$out['guest_counts'][$label]=($out['guest_counts'][$label]??0)+1;}
 $row=['id'=>$bid?($r[$bid]??'—'):'—','name'=>$name,'location'=>$r['property_location']??'—','type'=>$r['property_type']??'—','customer'=>$r['customer_name']??'—','checkin'=>$start?($r[$start]??null):null,'checkout'=>$end?($r[$end]??null):null,'guests'=>$guests?($r[$guests]??null):null,'status'=>$st?:'Unknown','amount'=>$price,'paid'=>$paidValue,'booked'=>$created?($r[$created]??null):null,'property_id'=>$property?($r[$property]??null):null];
 if ($ownerHistory) {
    $row['paid_deposit'] = $p['deposit'] ?? null;
    [$row['stay_state'], $row['stay_label'], $row['stay_note']] = $stayProgress;
    if (in_array($st, ['expired', 'cancelled', 'canceled'], true)) {
        $bookingId = (int)$row['id'];
        $row['stay_state'] = 'cancelled';
        $row['stay_label'] = 'Cancelled';
        $row['stay_note'] = match (true) {
            $st === 'expired' => 'Payment was not completed within 15 minutes.',
            $p === null && !empty($failedPayments[$bookingId]) && empty($refundedPayments[$bookingId])
                => 'Payment was unsuccessful or the 15-minute payment window ended.',
            default => 'This booking was cancelled.',
        };
    }
 }
 $out['rows'][] = $row;
 }
 uasort($top,static fn($a,$b)=>$b['count']<=>$a['count']);$out['top']=array_slice(array_values($top),0,5);ksort($out['monthly']);
 $out['note']=$out['paid_available']?'Paid totals are based on payment records marked successful. Check refunds separately.':'No compatible confirmed-payment records are available; booking values are not treated as paid income.';
 return $out;
}
