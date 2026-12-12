<?php
/* Category scores and English keyword matching for written feedback. */
function feedback_categories(){return ['cleanliness'=>'Cleanliness','facilities'=>'Facilities','location'=>'Location','service'=>'Service','comfort'=>'Comfort'];}
function feedback_issue_catalog(){return [
 'dirty'=>['cleanliness','Dirt or hygiene','/\b(dirty|filthy|dusty|stain\w*|mould\w*|mold\w*|cockroach\w*|unclean|not clean)\b/i'],
 'aircon'=>['facilities','Air-conditioning problems','/\b(air.?con\w*|ac|air conditioning)\b/i'],
 'wifi'=>['facilities','Wi-Fi problems','/\b(wi.?fi|internet)\b/i'],
 'equipment'=>['facilities','Equipment or plumbing problems','/\b(broken|leak\w*|faulty|not working|no hot water|blocked drain)\b/i'],
 'access'=>['location','Access or location concerns','/\b(far|remote|hard to find|difficult to find|inconvenient|unsafe)\b/i'],
 'service'=>['service','Service or communication concerns','/\b(rude|unhelpful|unresponsive|slow response|poor service|ignored)\b/i'],
 'noise'=>['comfort','Noise or sleeping comfort','/\b(noisy|noise|uncomfortable|hard mattress|cannot sleep|could not sleep)\b/i']
];}
function feedback_classify($text){
 $patterns=[
 'cleanliness'=>'/\b(clean\w*|dirty|filthy|dust\w*|stain\w*|hygiene|mould\w*|mold\w*|cockroach\w*)\b/i',
 'facilities'=>'/\b(facilit\w*|wi.?fi|internet|air.?con\w*|ac|shower|pool|parking|bbq|equipment|broken|leak\w*|hot water|drain)\b/i',
 'location'=>'/\b(location|near\w*|far|remote|access|central|convenient|inconvenient|unsafe|hard to find)\b/i',
 'service'=>'/\b(service|staff|owner|host|helpful|unhelpful|rude|friendly|response|unresponsive|ignored)\b/i',
 'comfort'=>'/\b(comfort\w*|uncomfortable|bed\w*|mattress|noise|noisy|quiet|sleep|cosy|cozy)\b/i'
 ];
 $out=['categories'=>[],'issues'=>[]];
 $clauses=preg_split('/[.!?;\n]+|\b(?:but|however|although|yet)\b/i',(string)$text);
 foreach($clauses as $clause){
  $clause=preg_replace('/\bnot (?:dirty|filthy|unclean)\b/i','clean',$clause);
  $negative=(bool)preg_match('/\b(dirty|filthy|dusty|stain\w*|mould\w*|mold\w*|cockroach\w*|unclean|broken|leak\w*|faulty|slow|weak|poor|bad|rude|unhelpful|unresponsive|ignored|noisy|noise|uncomfortable|far|remote|unsafe|inconvenient|hard mattress|hard to find|difficult to find|cannot sleep|could not sleep|not (?:very )?(?:clean|good|comfortable|helpful|working)|no (?:hot water|wi.?fi|internet))\b/i',$clause);
  $positive=!$negative&&(bool)preg_match('/\b(clean\w*|spotless|excellent|great|good|comfortable|helpful|friendly|quiet|convenient|central|cosy|cozy)\b/i',$clause);
  foreach($patterns as $category=>$pattern)if(preg_match($pattern,$clause)){
   if(!isset($out['categories'][$category]))$out['categories'][$category]=['positive'=>false,'negative'=>false,'neutral'=>false];
   $out['categories'][$category][$negative?'negative':($positive?'positive':'neutral')]=true;
  }
  if($negative)foreach(feedback_issue_catalog() as $key=>$issue)if(preg_match($issue[2],$clause))$out['issues'][$key]=true;
 }
 return $out;
}
function feedback_classify_review(array $review): array
{
    $classified = feedback_classify($review['review_comment'] ?? '');
    foreach (feedback_categories() as $category => $label) {
        $score = (int)($review[$category] ?? 0);
        if ($score < 1 || $score > 5) continue;

        $classified['categories'][$category] = [
            'positive' => $score >= 4,
            'negative' => $score <= 2,
            'neutral' => $score === 3,
        ];
    }
    return $classified;
}
function feedback_stats($reviews){
 $stats=['total'=>count($reviews),'complaints'=>0,'categories'=>[],'issues'=>[]];
 foreach(feedback_categories() as $k=>$label)$stats['categories'][$k]=['mentions'=>0,'positive'=>0,'negative'=>0,'neutral'=>0];
 foreach($reviews as $r){$c=feedback_classify_review($r);$bad=!empty($c['issues']);
  foreach($c['categories'] as $k=>$v){$stats['categories'][$k]['mentions']++;$sent=$v['negative']?'negative':($v['positive']?'positive':'neutral');$stats['categories'][$k][$sent]++;if($v['negative'])$bad=true;}
  if($bad)$stats['complaints']++;
  foreach($c['issues'] as $key=>$yes)$stats['issues'][$key][]=$r;
 }
 uasort($stats['issues'],fn($a,$b)=>count($b)<=>count($a));return $stats;
}
function feedback_improvement_ready(){global $conn;return $conn->query("SHOW TABLES LIKE 'feedback_improvements'")->num_rows>0;}
function feedback_compare($all,$action,$today=null){
 if(!$action['completed_at'])return ['message'=>'Complete this action to begin monitoring.'];
 $completed=new DateTimeImmutable(substr($action['completed_at'],0,10));$now=new DateTimeImmutable($today?:date('Y-m-d'));
 $days=min(30,max(0,(int)$completed->diff($now)->format('%r%a')-1));
 if($days<1)return ['message'=>'Monitoring begins the day after completion; results use full days.'];
 $beforeStart=$completed->modify("-$days days")->format('Y-m-d');$cutoff=$completed->format('Y-m-d');
 $afterStart=$completed->modify('+1 day')->format('Y-m-d');$afterEnd=$completed->modify('+'.($days+1).' days')->format('Y-m-d');
 $sets=['before'=>[],'after'=>[]];foreach($all as $r){if((int)$r['accommodation_id']!==(int)$action['accommodation_id'])continue;$d=substr($r['review_date'],0,10);if($d>=$beforeStart&&$d<$cutoff)$sets['before'][]=$r;if($d>=$afterStart&&$d<$afterEnd)$sets['after'][]=$r;}
 $counts=[];foreach($sets as $k=>$rows){$bad=0;foreach($rows as $r){$c=feedback_classify_review($r);if($action['issue_key']==='category'){if(!empty($c['categories'][$action['category']]['negative']))$bad++;}elseif(isset($c['issues'][$action['issue_key']]))$bad++;}$counts[$k]=['total'=>count($rows),'bad'=>$bad,'rate'=>$rows?round(100*$bad/count($rows),1):null];}
 return ['days'=>$days,'counts'=>$counts,'before_start'=>$beforeStart,'before_end'=>$completed->modify('-1 day')->format('Y-m-d'),'after_start'=>$afterStart,'after_end'=>$completed->modify("+$days days")->format('Y-m-d')];
}

function feedback_suggestion($issue){
 $suggestions=[
 'dirty'=>'Introduce a room-cleaning checklist, deep-clean affected areas and inspect hygiene before every check-in.',
 'aircon'=>'Arrange air-conditioner servicing, clean filters and test cooling before the next guest arrives.',
 'wifi'=>'Test Wi-Fi in every room, inspect router placement and contact the provider about recurring connection problems.',
 'equipment'=>'Inspect the reported equipment or plumbing, arrange repairs and test the repair before accepting the next stay.',
 'access'=>'Improve arrival directions, add clear landmarks and confirm parking and access instructions before check-in.',
 'service'=>'Set a response-time target, review unanswered enquiries and train staff on clear and helpful guest communication.',
 'noise'=>'Inspect noise sources and mattresses, repair loose fittings and consider quiet-hour guidance or sound reduction.'
 ];return $suggestions[$issue]??'Review the original feedback and agree a practical improvement with your team.';
}

/* Rolling recommendations: one complaint per booking, property and issue. */
function feedback_recommendations(array $reviews, DateTimeImmutable $today, int $pid=0): array {
    $from=$today->modify('-29 days')->format('Y-m-d');
    $to=$today->format('Y-m-d');
    $groups=[];
    foreach($reviews as $r){
        $property=(int)$r['accommodation_id'];
        $booking=(int)$r['booking_id'];
        $date=substr((string)$r['review_date'],0,10);
        if(!$booking || ($pid && $property!==$pid) || $date<$from || $date>$to) continue;
        $classified=feedback_classify_review($r);
        foreach($classified['issues'] as $key=>$yes){
            if(!$yes) continue;
            $groups[$property][$key][$booking]=$r;
        }
    }
    $result=[];
    foreach($groups as $issues) foreach($issues as $key=>$rows){
        $count=count($rows);
        if($count<3) continue;
        $result[]=['issue'=>$key,'count'=>$count,'priority'=>$count>=5?'High':'Medium','property'=>reset($rows)['accommodation_name'],'reviews'=>array_values($rows)];
    }
    usort($result,fn($a,$b)=>$b['count']<=>$a['count']);
    return $result;
}
