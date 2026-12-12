<?php
require_once __DIR__.'/stay_facts.php';
require_once __DIR__.'/auth.php';
require_once __DIR__.'/icons.php';
require_once __DIR__.'/pricing.php';
require_once __DIR__.'/rental_terms.php';
require_once __DIR__.'/rate_options.php';
require_once __DIR__.'/promotion_rules.php';
function property_row($id,$owner=null){global $conn;$id=(int)$id;if($owner===null){$s=$conn->prepare("SELECT * FROM accommodations WHERE accommodation_id=? AND status='Available'");$s->bind_param('i',$id);}else{$s=$conn->prepare('SELECT * FROM accommodations WHERE accommodation_id=? AND owner_id=?');$s->bind_param('ii',$id,$owner);} $s->execute();$r=$s->get_result()->fetch_assoc();$s->close();if($r){$r=array_merge($r,property_options($id));if($r['accommodation_type']==='Apartment')$r['breakfast']=0;}return $r;}
function property_images($id){global $conn;$s=$conn->prepare('SELECT * FROM accommodation_images WHERE accommodation_id=? ORDER BY is_cover DESC,image_id');$s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();return $r;}
function valid_panoee($url){if($url==='')return true;$p=parse_url($url);$host=strtolower($p['host']??'');$allowed=($host==='panoee.com'||str_ends_with($host,'.panoee.com')||$host==='panoee.net'||str_ends_with($host,'.panoee.net'));return ($p['scheme']??'')==='https'&&$allowed;}
function upload_photos($id){global $conn;$files=$_FILES['photos']??null;if(!$files||!is_array($files['name']))return [];$errors=[];$dir=__DIR__.'/../uploads/accommodations/';if(!is_dir($dir))mkdir($dir,0755,true);$count=count(property_images($id));$mime=new finfo(FILEINFO_MIME_TYPE);foreach($files['name'] as $i=>$name){if(($files['error'][$i]??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;if($count>=10){$errors[]='Maximum 10 photos.';break;}$tmp=$files['tmp_name'][$i]??'';if($files['error'][$i]!==UPLOAD_ERR_OK||$files['size'][$i]>5*1024*1024||!is_uploaded_file($tmp)){$errors[]='Photo upload failed or exceeded 5 MB.';continue;}$type=$mime->file($tmp);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$type]??null;if(!$ext||!getimagesize($tmp)){$errors[]='Only valid JPG, PNG and WebP images allowed.';continue;}$file=bin2hex(random_bytes(16)).'.'.$ext;if(!move_uploaded_file($tmp,$dir.$file)){$errors[]='Could not save photo.';continue;}$path='uploads/accommodations/'.$file;$cover=$count===0?1:0;$s=$conn->prepare('INSERT INTO accommodation_images(accommodation_id,image_path,is_cover) VALUES(?,?,?)');$s->bind_param('isi',$id,$path,$cover);$s->execute();$s->close();$count++;}return $errors;}

function validate_panorama_upload() {
    $f=$_FILES['panorama']??null;
    if(!$f||$f['error']===UPLOAD_ERR_NO_FILE)return '';
    if($f['error']!==UPLOAD_ERR_OK||$f['size']>20*1024*1024||!is_uploaded_file($f['tmp_name']))return 'Panorama upload failed. Maximum size is 20 MB.';
    $size=@getimagesize($f['tmp_name']);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if(!$size||!in_array($mime,['image/jpeg','image/png','image/webp'],true))return 'Upload a valid JPG, PNG or WebP panorama.';
    if($size[0]<1024||$size[0]>8192||$size[1]>4096||abs($size[0]/$size[1]-2)>0.02)return 'Use a 2:1 equirectangular panorama, 1024–8192 pixels wide.';
    return '';
}
function save_panorama_upload($id) {
    global $conn;
    $f=$_FILES['panorama']??null;
    if(!$f||$f['error']===UPLOAD_ERR_NO_FILE)return [];
    if($error=validate_panorama_upload())return [$error];
    $dir=__DIR__.'/../uploads/panoramas/';
    if(!is_dir($dir)&&!mkdir($dir,0755,true))return ['Could not create panorama storage.'];
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime];
    $name=(int)$id.'-'.bin2hex(random_bytes(16)).'.'.$ext;
    if(!move_uploaded_file($f['tmp_name'],$dir.$name))return ['Could not save panorama.'];
    $url='virtual_tour.php?id='.(int)$id.'&scene='.$name;
    try {
        $s=$conn->prepare('UPDATE accommodations SET virtual_tour_url=? WHERE accommodation_id=?');
        $s->bind_param('si',$url,$id);$s->execute();$s->close();
    } catch(Throwable $e) {unlink($dir.$name);return ['Could not save virtual tour. Please retry.'];}
    foreach(glob($dir.(int)$id.'-*') as $old)if(basename($old)!==$name)@unlink($old);
    return [];
}

function toggle_favourite($customer,$property) {
    global $conn;
    if(!property_row($property))return;
    // Serialise toggles by customer, including concurrent clicks.
    $conn->begin_transaction();
    try {
        $s=$conn->prepare('SELECT user_id FROM users WHERE user_id=? FOR UPDATE');$s->bind_param('i',$customer);$s->execute();$s->get_result();$s->close();
        $s=$conn->prepare('SELECT favourite_id FROM favourites WHERE customer_id=? AND accommodation_id=?');$s->bind_param('ii',$customer,$property);$s->execute();$exists=$s->get_result()->num_rows;$s->close();
        $s=$conn->prepare($exists?'DELETE FROM favourites WHERE customer_id=? AND accommodation_id=?':'INSERT INTO favourites(customer_id,accommodation_id) VALUES(?,?)');$s->bind_param('ii',$customer,$property);$s->execute();$s->close();$conn->commit();
    }catch(Throwable $e){$conn->rollback();throw $e;}
}
function room_schema_ready() {
    global $conn;
    try {$r=$conn->query("SHOW TABLES LIKE 'accommodation_room_types'");return $r&&$r->num_rows>0;}catch(Throwable $e){return false;}
}
function property_rooms($id) {
    global $conn;
    if(!room_schema_ready())return [];
    $s=$conn->prepare('SELECT * FROM accommodation_room_types WHERE accommodation_id=? ORDER BY price,room_type_id');$s->bind_param('i',$id);$s->execute();$rows=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();
    if(room_media_schema_ready())foreach($rows as &$room){$rid=(int)$room['room_type_id'];$q=$conn->prepare('SELECT virtual_tour_url FROM accommodation_room_extras WHERE room_type_id=?');$q->bind_param('i',$rid);$q->execute();$room['virtual_tour_url']=$q->get_result()->fetch_assoc()['virtual_tour_url']??'';$q->close();$room['images']=room_images($rid);}unset($room);
    return $rows;
}

function local_panorama_path($property) {
    $id=(int)$property['accommodation_id'];
    $url=(string)($property['virtual_tour_url']??'');
    if(!preg_match('/^virtual_tour\.php\?id='.$id.'&scene=('.$id.'-[a-f0-9]{32}\.(?:jpg|png|webp))$/D',$url,$match))return '';
    $path='uploads/panoramas/'.$match[1];
    return is_file(__DIR__.'/../'.$path)?$path:'';
}

function options_schema_ready() {
 global $conn; static $ready=null;
 if($ready===null){try{$ready=$conn->query("SHOW TABLES LIKE 'accommodation_options'")->num_rows>0;}catch(Throwable $e){$ready=false;}}
 return $ready;
}
function property_options($id) {
 global $conn; static $cache=[];
 if(isset($cache[$id]))return $cache[$id];
 $row=['discount_type'=>'none','discount_value'=>0,'wifi'=>0,'breakfast'=>0,'cancellation_hours'=>0,'latitude'=>null,'longitude'=>null];
 if(options_schema_ready()){$s=$conn->prepare('SELECT * FROM accommodation_options WHERE accommodation_id=?');$s->bind_param('i',$id);$s->execute();$row=array_merge($row,$s->get_result()->fetch_assoc()?:[]);$s->close();}
 return $cache[$id]=$row;
}
function discounted_price($property,$base=null) {
 $base=(float)($base??$property['rental_price']);
 $o=array_key_exists('discount_type',$property)?$property:property_options((int)$property['accommodation_id']);
 $campaign=mh_active_campaign((int)$property['accommodation_id']);
 if($campaign){$o['discount_type']='percent';$o['discount_value']=(float)$campaign['discount_percent'];}
 $value=max(0,(float)$o['discount_value']);
 $cut=$o['discount_type']==='percent'?$base*$value/100:($o['discount_type']==='fixed'?$value:0);
 return round(max(0,$base-min($base*.30,$cut)),2);
}
function public_tour_url($url) {
 if(!valid_panoee($url))return false;
 $p=parse_url($url);$host=strtolower($p['host']??'');$path=$p['path']??'';
 return $url===''||(!str_starts_with($host,'studio.')&&!preg_match('~/(editor|tour-editor)(/|$)~i',$path)&&empty($p['user'])&&empty($p['pass']));
}

function has_room_types($type){return $type==='Hotel';}
function has_room_media($type){return $type==='Hotel';}
function facility_catalog(){return ['parking'=>'Free parking','air_conditioning'=>'Air conditioning','private_bathroom'=>'Private bathroom','front_desk'=>'24-hour front desk','key_card'=>'Key card access','pool'=>'Swimming pool','gym'=>'Gym','kitchen'=>'Kitchen','lift'=>'Lift / elevator','non_smoking'=>'Non-smoking','accessible'=>'Wheelchair access','pets'=>'Pets allowed','restaurant'=>'Restaurant','spa'=>'Spa / sauna','fridge'=>'Refrigerator','washing_machine'=>'Washing machine','dryer'=>'Clothes dryer','workspace'=>'Dedicated workspace','balcony'=>'Balcony / terrace','garden'=>'Garden / outdoor area','bbq_area'=>'BBQ area','family_friendly'=>'Family friendly','baby_cot'=>'Baby cot available','extra_bed'=>'Extra bed available','self_checkin'=>'Self check-in','security_cameras'=>'Outdoor security cameras','ev_charging'=>'EV charging','airport_transfer'=>'Airport transfer','luggage_storage'=>'Luggage storage','water_heater'=>'Hot water','iron'=>'Iron / ironing board'];}
function room_media_schema_ready(){
 global $conn;static $ready=null;if($ready===null){$ready=true;foreach(['accommodation_facilities','accommodation_room_extras','accommodation_room_images'] as $table){try{if(!$conn->query("SHOW TABLES LIKE '".$table."'")->num_rows)$ready=false;}catch(Throwable $e){$ready=false;}}}return $ready;
}
function property_facilities($id){
 global $conn;if(!room_media_schema_ready())return [];$s=$conn->prepare('SELECT facility FROM accommodation_facilities WHERE accommodation_id=?');$s->bind_param('i',$id);$s->execute();$rows=array_column($s->get_result()->fetch_all(MYSQLI_ASSOC),'facility');$s->close();return $rows;
}
function room_images($rid){
 global $conn;if(!room_media_schema_ready())return [];$s=$conn->prepare('SELECT * FROM accommodation_room_images WHERE room_type_id=? ORDER BY image_id');$s->bind_param('i',$rid);$s->execute();$rows=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();return $rows;
}
function save_room_photos($rid,$key){
 global $conn;$f=$_FILES['room_photos']??null;if(!$f)return [];$names=$f['name'][$key]??[];if(!is_array($names))return ['Invalid room photo upload.'];$errors=[];$count=count(room_images($rid));$dir=__DIR__.'/../uploads/rooms/';if(!is_dir($dir)&&!mkdir($dir,0755,true))return ['Could not create room photo storage.'];
 foreach($names as $i=>$name){$err=$f['error'][$key][$i]??UPLOAD_ERR_NO_FILE;if($err===UPLOAD_ERR_NO_FILE)continue;if($count>=5){$errors[]='Maximum 5 photos per room type.';break;}$tmp=$f['tmp_name'][$key][$i]??'';if($err!==UPLOAD_ERR_OK||($f['size'][$key][$i]??0)>5*1024*1024||!is_uploaded_file($tmp)){$errors[]='Room photo upload failed or exceeded 5 MB.';continue;}$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;if(!$ext||!@getimagesize($tmp)){$errors[]='Room photos must be valid JPG, PNG or WebP images.';continue;}$path='uploads/rooms/'.bin2hex(random_bytes(16)).'.'.$ext;if(!move_uploaded_file($tmp,__DIR__.'/../'.$path)){$errors[]='Could not save room photo.';continue;}
 try{$q=$conn->prepare('INSERT INTO accommodation_room_images(room_type_id,image_path) VALUES(?,?)');$q->bind_param('is',$rid,$path);$q->execute();$q->close();$count++;}catch(Throwable $e){@unlink(__DIR__.'/../'.$path);$errors[]='Could not save room photo record.';}}
 return $errors;
}
function property_price_label($a){return has_room_types($a['accommodation_type'])?'From ':'';}

function owner_property_tabs($id,$root=''){
 $id=(int)$id;$owner=$root.'owner/';
 echo '<nav class="owner-property-tabs" aria-label="Manage this accommodation">';
 foreach(['Edit'=>[$root.'accommodation/edit_accommodation.php?id='.$id,'edit'],'Reviews'=>[$owner.'reviews.php?id='.$id,'reviews']] as $label=>$tab){echo '<a href="'.$tab[0].'">'.ui_icon($tab[1]).$label.'</a>';}
 echo '</nav>';
}

function display_price($a){
 $rooms=has_room_types($a['accommodation_type'])?property_rooms((int)$a['accommodation_id']):[];$available=array_values(array_filter($rooms,fn($r)=>(int)$r['room_count']>0));$base=$rooms?min(array_column($available?:$rooms,'price')):$a['rental_price'];return discounted_price($a,$base);
}

function stay_details_url($id){$args=['id'=>(int)$id];if(!empty($_GET['location']) && is_string($_GET['location']))$args['location']=substr($_GET['location'],0,100);foreach(['checkin','checkout'] as $key)if(mh_date_object($_GET[$key]??''))$args[$key]=$_GET[$key];$g=filter_var($_GET['guests']??null,FILTER_VALIDATE_INT);if($g&&$g<=100)$args['guests']=$g;return 'accommodation.php?'.http_build_query($args);}

function mh_room_package_info($roomId) {
 global $conn;
 $default=['details'=>'','allow_prepay'=>1,'allow_flexible'=>1];
 try {static $exists=null;if($exists===null)$exists=(bool)$conn->query("SHOW TABLES LIKE 'myhome_room_packages'")->num_rows;
 if(!$exists)return $default;
 $s=$conn->prepare('SELECT details,allow_prepay,allow_flexible FROM myhome_room_packages WHERE room_type_id=?');$s->bind_param('i',$roomId);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();return $row?array_merge($default,$row):$default;
 }catch(Throwable $e){return $default;}
}

function mh_room_package_table_ready(){global $conn;try{return (bool)$conn->query("SHOW TABLES LIKE 'myhome_room_packages'")->num_rows;}catch(Throwable $e){return false;}}
