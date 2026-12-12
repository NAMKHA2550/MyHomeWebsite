<?php
function mh_phone_rules(){return json_decode('{"Malaysia":["60","1[0-9]{8,9}|[3-9][0-9]{7,8}|8[0-9]{7}","[A-Z][0-9]{8}","Malaysian"],"Singapore":["65","[3689][0-9]{7}","[A-Z][0-9]{7}[A-Z]","Singaporean"],"Indonesia":["62","[2-9][0-9]{7,11}","[A-Z][0-9]{7}","Indonesian"],"Thailand":["66","[2-9][0-9]{7,8}","[A-Z]{2}[0-9]{7}","Other"],"Brunei":["673","[2-8][0-9]{6}","[A-Z][0-9]{7}","Bruneian"],"Philippines":["63","[2-9][0-9]{7,9}","[A-Z][0-9]{7}[A-Z]|[A-Z]{2}[0-9]{7}","Filipino"],"China":["86","1[3-9][0-9]{9}|[2-9][0-9]{9,10}","[A-Z][A-Z0-9][0-9]{7}","Chinese"],"India":["91","[1-9][0-9]{9}","[A-Z][0-9]{7}","Indian"],"United Kingdom":["44","[1-9][0-9]{8,9}","[0-9]{9}","Other"],"United States":["1","[2-9][0-9]{2}[2-9][0-9]{6}","[0-9]{9}|[A-Z][0-9]{8}","Other"],"Australia":["61","[2-478][0-9]{8}","[A-Z]{1,2}[0-9]{7}","Other"],"Japan":["81","[1-9][0-9]{8,9}","[A-Z]{2}[0-9]{7}","Other"],"South Korea":["82","[1-9][0-9]{7,9}","[A-Z][0-9]{8}|[A-Z][0-9]{3}[A-Z][0-9]{4}","Other"]}',true);}
function mh_phone_normalize($country,$raw,$required=true){
 $r=mh_phone_rules()[$country]??null;
 if(!$r)return null;
 if($raw==='')return $required?null:'';
 if(!preg_match('/\A[0-9]+\z/',$raw))return null;
 if($r[0]!=='1' && $r[0]!=='65' && $r[0]!=='673' && str_starts_with($raw,'0'))$raw=substr($raw,1);
 return preg_match('/\A(?:'.$r[1].')\z/',$raw)?'+'.$r[0].$raw:null;
}
function mh_phone_field($name,$stored,$required=false,$country=null){
 $rules=mh_phone_rules();$stored=(string)$stored;
 if($country===null){$country='Malaysia';if(str_starts_with($stored,'+'))foreach($rules as $c=>$r){if(str_starts_with($stored,'+'.$r[0])){$country=$c;$stored=substr($stored,strlen($r[0])+1);break;}}}
 $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 ?>
 <div class="mh-phone-control"><label for="phone_country">Country / Region</label><select id="phone_country" name="phone_country" required><?php foreach($rules as $c=>$r):?><option value="<?=$e($c)?>" <?=$c===$country?'selected':''?>><?=$e($c)?> (+<?=$e($r[0])?>)</option><?php endforeach;?></select><label for="mh_phone_local" style="margin-top:8px">Phone Number</label><div style="display:flex;align-items:center;gap:8px"><span id="mh_phone_code"></span><input style="min-width:0;flex:1" id="mh_phone_local" name="<?=$e($name)?>" type="tel" inputmode="numeric" pattern="[0-9]+" maxlength="15" autocomplete="tel-national" value="<?=$e($stored)?>" <?=$required?'required':''?>></div><small>Enter digits only. Country code is added automatically.</small></div>
 <script>(()=>{const rules=<?=json_encode($rules,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>,c=document.getElementById('phone_country'),p=document.getElementById('mh_phone_local'),d=document.getElementById('mh_phone_code');function check(){const r=rules[c.value];d.textContent='+'+r[0];let n=p.value;if(!['1','65','673'].includes(r[0])&&n.startsWith('0'))n=n.slice(1);p.setCustomValidity((!p.value&&!p.required)||new RegExp('^(?:'+r[1]+')$').test(n)?'':'Enter a valid phone number for '+c.value+'.');}p.addEventListener('input',()=>{p.value=p.value.replace(/[^0-9]/g,'');check();});c.addEventListener('change',()=>{p.value='';check();});check();})();</script>
 <?php
}
