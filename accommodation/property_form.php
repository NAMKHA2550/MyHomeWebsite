<?php
if (basename(dirname($_SERVER['SCRIPT_NAME'])) === 'accommodation') {
    ob_start(static function($html){return preg_replace('~(<head\b[^>]*>)~i', '$1<base href="../owner/">', $html, 1);});
}

require_once '../includes/accommodation_helpers.php';require_once '../includes/layout.php';require_once '../includes/accommodation_deletion.php';require_once '../includes/property_publication.php';$u=user('owner');$uid=(int)$u['user_id'];$id=(int)($_GET['id']??0);$editing=basename($_SERVER['SCRIPT_NAME'])==='edit_accommodation.php';$a=$editing?property_row($id,$uid):null;if($editing&&!$a){http_response_code(404);exit('Property not found');}if ($editing && !empty($a['deleted_at'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_token();
    }
    http_response_code(409);
    begin_page('Accommodation unavailable', 'owner', $u);
    ?>
    <div class="panel">
        <p>This accommodation was deleted and cannot be published again.</p>
        <a class="button secondary" href="manage_accomodation.php">Back to accommodations</a>
    </div>
    <?php
    end_page();
    exit;
}
if ($editing && mh_property_edit_locked($conn, $id)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_token();
    }
    mh_redirect_pending_property_edit($id);
}
$districtOptions=require __DIR__.'/../includes/sabah_areas.php';$errors=[];
$roomRows=$a?property_rooms($id):[];if($roomRows)foreach($roomRows as &$rr){$rr=array_merge($rr,mh_room_package_info((int)$rr['room_type_id']));}unset($rr);$existingRoomIds=array_map('intval',array_column($roomRows,'room_type_id'));$terms=rental_terms($id);$facts=stay_facts($id);$roomsReady=room_schema_ready();$filesToRemove=[];$rateOptions=$a?mh_rate_options($a):['rental_mode'=>'nightly','monthly_price'=>0];
if($_SERVER['REQUEST_METHOD']==='POST'){check_token();
$chosenMode=(string)($_POST['rental_mode']??'nightly');$chosenType=$_POST['type']??'';
if($chosenType==='Hotel')$chosenMode='nightly';if($chosenType==='Apartment')$chosenMode='monthly';
if(!in_array($chosenMode,['nightly','monthly','both'],true))$errors[]='Choose a valid rental arrangement.';
$_POST['rental_period']=$chosenMode==='monthly'?'Monthly':'Nightly';$_POST['stay_term']=$chosenMode==='monthly'?'long':($chosenMode==='both'?'both':'short');
$monthlyRate=filter_var($_POST['monthly_price']??0,FILTER_VALIDATE_FLOAT);
if($chosenMode==='both'&&($monthlyRate===false||!is_finite((float)$monthlyRate)||$monthlyRate<=0||$monthlyRate>99999999))$errors[]='Enter a valid monthly rental price.';
if($chosenMode!=='nightly'&&($_POST['duration_unit']??'months')==='years'){$_POST['minimum_units']=(int)($_POST['minimum_units']??1)*12;$_POST['duration_unit']='months';}
if($chosenMode==='nightly'){$_POST['minimum_units']=1;$_POST['maximum_units']=0;}
$selectedFacilities=is_array($_POST['facilities']??null)?$_POST['facilities']:[];
foreach(['extra_bed'=>'extra_bed','baby_cot'=>'baby_bed','bbq_area'=>'bbq'] as $facility=>$fact){if(in_array($facility,$selectedFacilities,true))$_POST[$fact]='1';else unset($_POST[$fact]);}
$methods=$_POST['accepted_payment_methods']??[];$methodCatalog=['Visa','Mastercard','DuitNow QR','Touch n Go eWallet','Online Banking'];
if(!is_array($methods)||array_diff($methods,$methodCatalog)){$errors[]='Choose valid payment methods.';$methods=[];}
$_POST['payment_methods']=implode(', ',array_unique($methods));if(isset($_POST['installments'])&&!$methods)$errors[]='Choose at least one accepted payment method for instalments.';if(array_intersect($methods,['Visa','Mastercard']))$_POST['credit_card']='1';else unset($_POST['credit_card']);
if(!mh_rate_schema_ready())$errors[]='Import sql/APPROVED_UPDATE.sql into your existing database first.';
[$facts,$factErrors]=stay_facts_input();$errors=array_merge($errors,$factErrors);if(!stay_facts_ready())$errors[]='Import FEEDBACK_AND_PROPERTY_UPDATE.sql before saving.';$name=trim($_POST['name']??'');$type=$_POST['type']??'';$address=trim($_POST['address']??'');$district=trim($_POST['district']??'');$description=trim($_POST['description']??'');$price=(float)($_POST['price']??0);$guests=(int)($_POST['max_guests']??0);$bedrooms=max(0,(int)($_POST['bedrooms']??0));$bathrooms=max(0,(int)($_POST['bathrooms']??0));$period=in_array($_POST['rental_period']??'',['Nightly','Monthly'],true)?$_POST['rental_period']:'Nightly';$status=($_POST['action']??'')==='publish'?'Available':'Unavailable';$panoee=trim($_POST['virtual_tour_url']??'');
if(!public_tour_url($panoee))$errors[]='Use a public HTTPS Panoee share link, not a studio/editor link.';
$discountType='none';$discountValue=0;
$wifi=isset($_POST['wifi'])?1:0;$breakfast=$type!=='Apartment'&&isset($_POST['breakfast'])?1:0;
$cancel=filter_var($_POST['cancellation_hours']??0,FILTER_VALIDATE_INT);
$lat=(string)($a['latitude']??'');$lng=(string)($a['longitude']??'');
if(!options_schema_ready())$errors[]='Import LATEST_DATABASE_UPDATE.sql before saving.';
if(!rental_schema_ready())$errors[]='Import rental_messaging_migration.sql before saving rental preferences.';
[$terms,$termErrors]=rental_terms_input();$errors=array_merge($errors,$termErrors);if(in_array($type,['Apartment','Homestay'],true)&&$terms['stay_term']==='long')$period='Monthly';$durationCap=$chosenMode!=='nightly'?120:366;if($terms['minimum_units']>$durationCap||$terms['maximum_units']>$durationCap)$errors[]='Choose duration limits within '.$durationCap.' '.($period==='Monthly'?'months':'nights').'.';
if(!room_media_schema_ready())$errors[]='Import LATEST_DATABASE_UPDATE.sql before saving.';
$facilityInput=$_POST['facilities']??[];$facilities=is_array($facilityInput)?array_values(array_intersect(array_keys(facility_catalog()),$facilityInput)):[];
if($cancel===false||$cancel<0||$cancel>8760)$errors[]='Cancellation notice must be between 0 and 8760 hours.';
if(($lat==='')!==($lng==='')||($lat!==''&&(!is_numeric($lat)||!is_numeric($lng)||abs((float)$lat)>90||abs((float)$lng)>180)))$errors[]='Enter both valid map coordinates or leave both blank.';
if(mb_strlen($name)<3||mb_strlen($name)>150||!in_array($type,['Hotel','Homestay','Apartment'],true)||$address===''||!in_array($district,$districtOptions,true)||(!has_room_types($type)&&($price<=0||$guests<1||$guests>100)))$errors[]='Check required fields, district, price and guests.';
$roomRows=[];
if(has_room_media($type)) {
 if($type==='Hotel'){$price=max(1,$price);$guests=max(1,min(100,$guests));$period='Nightly';}
 if(!$roomsReady)$errors[]='Import LATEST_DATABASE_UPDATE.sql into your existing database before saving hotel or apartment room types.';
 $roomNames=$_POST['room_name']??[];
 if(!is_array($roomNames)||count($roomNames)>20){$errors[]='Maximum 20 room / unit types.';$roomNames=[];}
 foreach($roomNames as $i=>$rn){
  $rn=trim((string)$rn);$bed=trim((string)($_POST['room_bed'][$i]??''));$rp=filter_var($_POST['room_price'][$i]??'',FILTER_VALIDATE_FLOAT);
  $rg=filter_var($_POST['room_guests'][$i]??'',FILTER_VALIDATE_INT);$rb=filter_var($_POST['room_bathrooms'][$i]??'',FILTER_VALIDATE_INT);$rc=filter_var($_POST['room_count'][$i]??'',FILTER_VALIDATE_INT);
  if($type==='Apartment'){$rp=$price;$rg=$guests;$rc=1;}
  $rid=(int)($_POST['room_id'][$i]??0);$key=(string)($_POST['room_key'][$i]??'');$tour=trim($_POST['room_tour'][$i]??'');
  if(($rid&&!in_array($rid,$existingRoomIds,true))||!preg_match('/^[a-zA-Z0-9_-]{1,60}$/D',$key)||!public_tour_url($tour))$errors[]='Check room identity and use public Panoee links for room tours.';
  if($rid&&in_array($rid,array_column($roomRows,'room_type_id'),true))$errors[]='A room type was submitted twice.';
  if(in_array($key,array_column($roomRows,'room_key'),true))$errors[]='A room upload key was submitted twice.';
  $roomRows[]=['room_type_id'=>$rid,'room_key'=>$key,'virtual_tour_url'=>$tour,'images'=>in_array($rid,$existingRoomIds,true)?room_images($rid):[],'room_name'=>$rn,'bed_description'=>$bed,'price'=>$rp,'max_guests'=>$rg,'bathrooms'=>$rb,'room_count'=>$rc,'details'=>trim((string)($_POST['room_details'][$i]??'')),'allow_prepay'=>!empty($_POST['room_prepay'][$i])?1:0,'allow_flexible'=>!empty($_POST['room_flexible'][$i])?1:0];
  $roomIssues = [];
  if (mb_strlen($rn) < 2 || mb_strlen($rn) > 100) {
      $roomIssues[] = 'Enter a room name with 2 to 100 characters.';
  }
  if ($bed === '' || mb_strlen($bed) > 150) {
      $roomIssues[] = 'Describe the beds, for example, 1 king bed.';
  }
  if ($rp === false || $rp <= 0 || $rp > 99999999) {
      $roomIssues[] = 'Enter a nightly price in RM greater than zero and no higher than RM 99,999,999.';
  }
  if ($rg === false || $rg < 1 || $rg > 100) {
      $roomIssues[] = 'Enter a guest limit from 1 to 100.';
  }
  if ($rb === false || $rb < 1 || $rb > 20) {
      $roomIssues[] = 'Enter the number of bathrooms from 1 to 20.';
  }
  if ($rc === false || $rc < 0 || $rc > 10000) {
      $roomIssues[] = 'Enter the room count from 0 to 10,000.';
  }
  if ($roomIssues) {
      $errors[] = 'Room type ' . count($roomRows) . '. ' . implode(' ', $roomIssues);
  }
 }
 if($type==='Hotel'&&$status==='Available'&&!$roomRows)$errors[]='Add at least one room type before publishing a hotel.';
 if($type==='Hotel'&&$roomRows&&!$errors){$price=min(array_column($roomRows,'price'));$guests=max(array_column($roomRows,'max_guests'));}
}
$publishRequested = $status === 'Available';
if ($publishRequested && !mh_publication_ready($conn)) {
    $errors[] = 'Import sql/MYHOME_AUTO_PUBLISH.sql to enable publishing.';
}
$requestId = null;
if(!$errors){$conn->begin_transaction();try{
    if (!mh_lock_verification_account($conn, $uid)) {
        $conn->rollback();
        header('Location: ../login.php', true, 303);
        exit;
    }
    if($editing){
    // Recheck under the same row lock used by the delete update.
    $deletionFilter = mh_accommodation_has_deleted_at($conn) ? ' AND deleted_at IS NULL' : '';
    $lock = $conn->prepare('SELECT accommodation_id,status FROM accommodations
        WHERE accommodation_id=? AND owner_id=?' . $deletionFilter . ' FOR UPDATE');
    $lock->bind_param('ii', $id, $uid);
    $lock->execute();
    $editable = $lock->get_result()->fetch_assoc();
    $lock->close();
    if (!$editable) {
        $conn->rollback();
        header('Location: manage_accomodation.php', true, 303);
        exit;
    }
    if (mh_property_edit_locked($conn, $id)) {
        $conn->rollback();
        mh_redirect_pending_property_edit($id);
    }
    $status = $publishRequested && $editable['status'] === 'Available'
        && mh_owner_approved($conn, $uid) && mh_property_approved($conn, $id, $address)
        ? 'Available' : 'Unavailable';
    $s=$conn->prepare('UPDATE accommodations SET accommodation_name=?,accommodation_type=?,address=?,district=?,description=?,rental_price=?,max_guests=?,bedrooms=?,bathrooms=?,rental_period=?,status=?,virtual_tour_url=? WHERE accommodation_id=? AND owner_id=?');$s->bind_param('sssssdiiisssii', $name,$type,$address,$district,$description,$price,$guests,$bedrooms,$bathrooms,$period,$status,$panoee,$id,$uid);}else{$status='Unavailable';$s=$conn->prepare('INSERT INTO accommodations(owner_id,accommodation_name,accommodation_type,address,district,description,rental_price,max_guests,bedrooms,bathrooms,rental_period,status,virtual_tour_url) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');$s->bind_param('isssssdiiisss',$uid,$name,$type,$address,$district,$description,$price,$guests,$bedrooms,$bathrooms,$period,$status,$panoee);} $s->execute();if(!$editing)$id=$conn->insert_id;$s->close();
if($roomsReady&&has_room_media($type)){
  $keep=[];
  if(has_room_media($type))foreach($roomRows as &$room){
   $rid=(int)$room['room_type_id'];
   if($rid){$q=$conn->prepare('UPDATE accommodation_room_types SET room_name=?,bed_description=?,max_guests=?,bathrooms=?,room_count=?,price=? WHERE room_type_id=? AND accommodation_id=?');$q->bind_param('ssiiidii',$room['room_name'],$room['bed_description'],$room['max_guests'],$room['bathrooms'],$room['room_count'],$room['price'],$rid,$id);}
   else{$q=$conn->prepare('INSERT INTO accommodation_room_types(accommodation_id,room_name,bed_description,max_guests,bathrooms,room_count,price) VALUES(?,?,?,?,?,?,?)');$q->bind_param('issiiid',$id,$room['room_name'],$room['bed_description'],$room['max_guests'],$room['bathrooms'],$room['room_count'],$room['price']);}
   $q->execute();if(!$rid)$rid=(int)$conn->insert_id;$q->close();$room['room_type_id']=$rid;$keep[]=$rid;if(mh_room_package_table_ready()){ $q=$conn->prepare('INSERT INTO myhome_room_packages(room_type_id,details,allow_prepay,allow_flexible) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE details=VALUES(details),allow_prepay=VALUES(allow_prepay),allow_flexible=VALUES(allow_flexible)');$q->bind_param('isii',$rid,$room['details'],$room['allow_prepay'],$room['allow_flexible']);$q->execute();$q->close();}
   $q=$conn->prepare('INSERT INTO accommodation_room_extras(room_type_id,virtual_tour_url) VALUES(?,?) ON DUPLICATE KEY UPDATE virtual_tour_url=VALUES(virtual_tour_url)');$q->bind_param('is',$rid,$room['virtual_tour_url']);$q->execute();$q->close();
  }unset($room);
  foreach(array_diff($existingRoomIds,$keep) as $rid){foreach(room_images($rid) as $photo)$filesToRemove[]=$photo['image_path'];foreach(['accommodation_room_images','accommodation_room_extras','accommodation_room_types'] as $table){$q=$conn->prepare("DELETE FROM $table WHERE room_type_id=?");$q->bind_param('i',$rid);$q->execute();$q->close();}}
  $removeIds=$_POST['remove_room_image']??[];
  if(is_array($removeIds))foreach($removeIds as $imageId){$imageId=(int)$imageId;$q=$conn->prepare('SELECT i.image_path FROM accommodation_room_images i JOIN accommodation_room_types r ON r.room_type_id=i.room_type_id WHERE i.image_id=? AND r.accommodation_id=?');$q->bind_param('ii',$imageId,$id);$q->execute();$photo=$q->get_result()->fetch_assoc();$q->close();if($photo){$q=$conn->prepare('DELETE FROM accommodation_room_images WHERE image_id=?');$q->bind_param('i',$imageId);$q->execute();$q->close();$filesToRemove[]=$photo['image_path'];}}
}
$q=$conn->prepare('DELETE FROM accommodation_facilities WHERE accommodation_id=?');$q->bind_param('i',$id);$q->execute();$q->close();
foreach($facilities as $facility){$q=$conn->prepare('INSERT INTO accommodation_facilities(accommodation_id,facility) VALUES(?,?)');$q->bind_param('is',$id,$facility);$q->execute();$q->close();}
$q=$conn->prepare('INSERT INTO accommodation_options(accommodation_id,discount_type,discount_value,wifi,breakfast,cancellation_hours,latitude,longitude) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE wifi=VALUES(wifi),breakfast=VALUES(breakfast),cancellation_hours=VALUES(cancellation_hours),latitude=VALUES(latitude),longitude=VALUES(longitude)');
$latitude=$lat===''?null:(float)$lat;$longitude=$lng===''?null:(float)$lng;
$q->bind_param('isdiiidd',$id,$discountType,$discountValue,$wifi,$breakfast,$cancel,$latitude,$longitude);$q->execute();$q->close();
$monthlyRate=$chosenMode==='monthly'?$price:($chosenMode==='both'?(float)$monthlyRate:0);
$q=$conn->prepare('INSERT INTO accommodation_rate_options(accommodation_id,rental_mode,monthly_price) VALUES(?,?,?) ON DUPLICATE KEY UPDATE rental_mode=VALUES(rental_mode),monthly_price=VALUES(monthly_price)');$q->bind_param('isd',$id,$chosenMode,$monthlyRate);$q->execute();$q->close();
save_rental_terms($id,$terms);save_stay_facts($id,$facts);
mh_cancel_publication($conn, $id);
if ($publishRequested) {
    $requestId = mh_start_publication($conn, $id);
}
$conn->commit();}catch(Throwable $e){$conn->rollback();$errors[]=$e instanceof DomainException ? $e->getMessage() : 'Could not save accommodation and room types. Please try again.';}
if(!$errors){
foreach($filesToRemove as $path)@unlink(__DIR__.'/../'.$path);
if(has_room_media($type))foreach($roomRows as $room)$errors=array_merge($errors,save_room_photos((int)$room['room_type_id'],$room['room_key']));
if($editing&&!empty($_POST['remove_image'])){foreach((array)$_POST['remove_image'] as $imageId){$imageId=(int)$imageId;$s=$conn->prepare('SELECT image_path FROM accommodation_images WHERE image_id=? AND accommodation_id=?');$s->bind_param('ii',$imageId,$id);$s->execute();$img=$s->get_result()->fetch_assoc();$s->close();if($img){$s=$conn->prepare('DELETE FROM accommodation_images WHERE image_id=? AND accommodation_id=?');$s->bind_param('ii',$imageId,$id);$s->execute();$s->close();@unlink(__DIR__.'/../'.$img['image_path']);}}}$errors=array_merge($errors,upload_photos($id));if (!$errors && $requestId !== null) {
    try {
        $publication = mh_finish_publication_request($conn, $uid, $id, $requestId);
        if ($publication === 'awaiting') {
            $_SESSION['publication_notice'] = ['owner_id' => $uid, 'property_id' => $id];
            header('Location: ' . myhome_url('owner/business.php?property_id=' . $id . '#property-evidence'), true, 303);
            exit;
        }
        header('Location: ' . myhome_url('accommodation/manage_accomodation.php'), true, 303);
        exit;
    } catch (Throwable $e) {
        error_log('MyHome could not finish a publish request: ' . $e->getCode());
        $errors[] = 'Your details were saved. Please click Publish again to request publication.';
    }
}
if(!$errors){
    if ($status === 'Unavailable' && (!$editing || !mh_property_approved($conn, $id, $address))) {
        header('Location: ' . myhome_url('owner/property_verification.php?id=' . $id), true, 303);
        exit;
    }
    header('Location: manage_accomodation.php');exit;
}$a=property_row($id,$uid);$editing=true;}}}
begin_page($editing?'Edit accommodation':'Add accommodation','owner',$u);?><link rel="stylesheet" href="../css/add-accommodation-refresh.css?v=20261211-compact"><style>
.add-accommodation-design #pricingCapacitySection[hidden] { display: none !important; }
.room-type-add-action {
    display: flex;
    justify-content: center;
    width: 100%;
}
html body .add-accommodation-design #hotelRoomSection #addRoom {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 6px;
    font-size: 12px;
    text-align: center;
    width: auto !important;
}
html body .add-accommodation-design #hotelRoomSection #addRoom::after { content: none; }
.room-type-add-action #addRoom span { font-size: 20px; line-height: 1; }
@media(min-width:901px){.add-accommodation-design .room-type-table tr.room-editor>td.room-media-editor{grid-column:3/5!important;grid-template-columns:minmax(0,1fr)!important;align-content:start!important;gap:8px!important;}}
.add-accommodation-design .room-media-editor>label,.add-accommodation-design .room-media-editor>input[type=file]{grid-column:1/-1!important;}
.add-accommodation-design .room-media-editor>input[type=file]{box-sizing:border-box;}
</style><div class="add-accommodation-design"><?php if(!room_media_schema_ready()):?><div class="error">Import LATEST_DATABASE_UPDATE.sql into your existing MyHome database to enable room photos, tours and facilities.</div><?php endif;?><p class="mh-accommodation-back"><a href="manage_accomodation.php">← Back to accommodations</a></p><?php foreach($errors as $error):?><div class="error"><?=esc($error)?></div><?php endforeach;?>
<?php require __DIR__ . '/../includes/property_publication_guide.php'; ?>
<form method="post" enctype="multipart/form-data" class="ac-form" action="<?=$editing?'edit_accommodation.php?id='.(int)$id:'add_accommodation.php'?>"><input type="hidden" name="csrf" value="<?=esc(token())?>"><section class="panel"><h2>Property details</h2><div class="field"><label>Accommodation name *</label><input required maxlength="150" name="name" value="<?=esc($_POST['name']??$a['accommodation_name']??'')?>"></div><div class="field"><label>Accommodation type *</label><select data-styled-select aria-label="Accommodation type" name="type" required><option value="">Select accommodation type</option><?php foreach(['Hotel','Homestay','Apartment'] as $t):?><option value="<?=$t?>" <?=($_POST['type']??$a['accommodation_type']??'')===$t?'selected':''?>><?=$t?></option><?php endforeach;?></select></div><div class="field"><label>Rental arrangement</label><select data-styled-select name="rental_mode"><?php foreach(['nightly'=>'Nightly','monthly'=>'Monthly','both'=>'Nightly & monthly'] as $value=>$label):?><option value="<?=$value?>" <?=($_POST['rental_mode']??$rateOptions['rental_mode'])===$value?'selected':''?>><?=esc($label)?></option><?php endforeach;?></select></div><div class="field"><label>Address *</label><input required name="address" value="<?=esc($_POST['address']??$a['address']??'')?>"></div><div class="field"><label>District *</label><select data-styled-select aria-label="District or area" required name="district"><option value="">Select a district / area in Sabah</option><?php foreach($districtOptions as $districtOption):?><option value="<?=esc($districtOption)?>" <?=($_POST['district']??$a['district']??'')===$districtOption?'selected':''?>><?=esc($districtOption)?></option><?php endforeach;?></select></div><div class="field"><label>Description</label><textarea name="description" rows="5"><?=esc($_POST['description']??$a['description']??'')?></textarea></div></section><section class="panel" id="pricingCapacitySection"><h2>Pricing & capacity</h2><div class="grid"><div class="field"><label>Rental price (RM) *</label><input type="number" step="0.01" min="0.01" name="price" required value="<?=esc($_POST['price']??$a['rental_price']??'')?>"></div><div class="field"><label>Maximum guests *</label><input type="number" min="1" max="100" name="max_guests" required value="<?=esc($_POST['max_guests']??$a['max_guests']??2)?>"></div><div class="field"><label>Bedrooms</label><input type="number" min="0" name="bedrooms" value="<?=esc($_POST['bedrooms']??$a['bedrooms']??1)?>"></div><div class="field"><label>Bathrooms</label><input type="number" min="0" name="bathrooms" value="<?=esc($_POST['bathrooms']??$a['bathrooms']??1)?>"></div><input type="hidden" name="rental_period" value="<?=esc($_POST['rental_period']??$a['rental_period']??'Nightly')?>"><input type="hidden" name="stay_term" value="<?=esc($terms['stay_term'])?>"><div class="field" id="monthlyPriceField"><label>Monthly price (RM) *<input type="number" name="monthly_price" min="0.01" max="99999999" step="0.01" required value="<?=esc($_POST['monthly_price']??$rateOptions['monthly_price'])?>"></label></div></div></section><section class="panel" id="hotelRoomSection"><h2 id="roomSectionTitle">Hotel room types</h2><p class="muted">Add Deluxe, Twin, Suite or your own room types. Each has its own rate for the selected billing period, beds, guest limit, remaining room count, photos and 360° link. For hotels, remaining counts are maintained by the owner.</p><?php if(!$roomsReady):?><div class="error">Import LATEST_DATABASE_UPDATE.sql before saving room types.</div><?php endif;?><p class="room-table-hint">Each row is one room type. Use “Add room type” for another category. Scroll horizontally on smaller screens.</p><div class="room-table-scroll"><table class="room-type-table"><thead><tr><th scope="col">Room type</th><th scope="col">Beds</th><th scope="col">RM / night</th><th scope="col">Guests / room</th><th scope="col">Bathrooms</th><th scope="col">Rooms left</th><th scope="col">Room photos &amp; 360°</th><th scope="col">Action</th></tr></thead><tbody id="roomRows"><?php foreach($roomRows as $room):?><tr class="room-editor"><?php $roomKey=$room['room_key']??'r'.(int)$room['room_type_id'];foreach(['room_name'=>['Room type name','room_name','text'],'bed_description'=>['Beds','room_bed','text'],'price'=>['Nightly price in RM','room_price','number'],'max_guests'=>['Guests per room','room_guests','number'],'bathrooms'=>['Bathrooms per room','room_bathrooms','number'],'room_count'=>['Number of rooms','room_count','number']] as $key=>$field):?><td><input aria-label="<?=esc($field[0])?>" name="<?=$field[1]?>[]" type="<?=$field[2]?>" value="<?=esc($room[$key])?>" <?=$field[2]==='number'?'min="'.($key==='price'?'0.01':($key==='room_count'?'0':'1')).'" step="'.($key==='price'?'0.01':'1').'"':''?> maxlength="<?=$key==='bed_description'?150:100?>" required></td><?php endforeach;?><td class="room-media-editor"><input type="hidden" name="room_id[]" value="<?=(int)($room['room_type_id']??0)?>"><input type="hidden" name="room_key[]" value="<?=esc($roomKey)?>"><label>Drop photo or file for room (up to 5)</label><input type="file" name="room_photos[<?=esc($roomKey)?>][]" accept="image/jpeg,image/png,image/webp" multiple><div class="room-editor-images"><?php foreach($room['images']??[] as $photo):?><label><img src="<?=esc('../'.$photo['image_path'])?>" alt="Room photo"><span><input type="checkbox" name="remove_room_image[]" value="<?=(int)$photo['image_id']?>"> Remove</span></label><?php endforeach;?></div><input type="hidden" name="room_details[]" value=""><label>Public 360° tour link</label><input type="url" name="room_tour[]" value="<?=esc($room['virtual_tour_url']??'')?>" placeholder="https://tour.panoee.net/..."></td><td><button type="button" class="remove-room" aria-label="Remove room" title="Remove room">−</button></td></tr><?php endforeach;?></tbody></table></div><div class="room-type-add-action">
    <button type="button" id="addRoom"><span aria-hidden="true">+</span> Add room type</button>
</div></section><section class="panel"><h2>Accommodation photos</h2><p class="muted">Upload up to 10 normal JPG, PNG or WebP photos (5 MB each). Not 360° photos.</p><label for="accommodationPhotos">Drop photos here or choose files</label><input id="accommodationPhotos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple><p id="photoSelectionStatus" class="muted" aria-live="polite">Up to 10 photos, 5 MB each.</p><div id="photoSelectionPreview" class="photo-selection-preview"></div><?php if($editing):?><div class="ac-grid ac-images"><?php foreach(property_images($id) as $img):?><label><img src="<?=esc('../'.$img['image_path'])?>" alt="Property photo"><input type="checkbox" name="remove_image[]" value="<?=$img['image_id']?>"> Remove photo</label><?php endforeach;?></div><?php endif;?></section><section class="panel"><h2>Virtual tour link</h2><p class="muted">Paste the public Panoee share / embed link. The tour opens inside MyHome. Do not use the studio editor URL.</p><input type="url" name="virtual_tour_url" placeholder="https://...panoee..." value="<?=esc($_POST['virtual_tour_url']??(public_tour_url($a['virtual_tour_url']??'')?($a['virtual_tour_url']??''):''))?>"><p class="muted">Leave blank to remove the tour. Panoee must permit embedding.</p></section>
<section class="panel mh-facility-panel"><h2>Property overview</h2><div class="tags"><?php foreach(facility_catalog() as $key=>$label):?><label class="tag facility-choice"><input type="checkbox" name="facilities[]" value="<?=esc($key)?>" <?=in_array($key,$_SERVER['REQUEST_METHOD']==='POST'?$facilities:array_merge($a?property_facilities($id):[],!empty($facts['extra_bed'])?['extra_bed']:[],!empty($facts['baby_bed'])?['baby_cot']:[],!empty($facts['bbq'])?['bbq_area']:[]),true)?'checked':''?>><?=facility_icon($key)?> <?=esc($label)?></label><?php endforeach;?></div><div class="grid" style="margin-top:18px"><?php foreach(['extra_bed'=>'Extra bed','baby_bed'=>'Baby cot'] as $key=>$label):?><div class="field" data-bed-price="<?=$key?>"><label><?=esc($label)?> price (RM / bed / night; 0 = free)<input type="number" name="<?=$key?>_price" min="0" max="999999" step="0.01" value="<?=esc($facts[$key.'_price'])?>"></label></div><?php endforeach;?></div><input type="hidden" name="bbq_notes" value="<?=esc($facts['bbq_notes'])?>"><h3>Stay benefits</h3><div class="tags"><?php foreach(['wifi'=>'Free Wi-Fi available','breakfast'=>'Breakfast included'] as $key=>$label):?><label class="tag facility-choice" <?= $key==='breakfast'?'id="breakfastField"':''?>><?=facility_icon($key)?><input type="checkbox" name="<?=$key?>" value="1" <?=($_SERVER['REQUEST_METHOD']==='POST'?isset($_POST[$key]):!empty($a[$key]))?'checked':''?>> <?=$label?></label><?php endforeach;?></div>
</section><?php include __DIR__.'/../includes/stay_facts_form.php';include __DIR__.'/../includes/rental_terms_form.php';?><div class="ac-form-buttons"><a class="button secondary" href="manage_accomodation.php">Cancel</a><button type="submit" name="action" value="draft">Save draft</button><button type="submit" name="action" value="publish">Publish</button></div></form><script src="../js/rental-form.js?v=20261114g"></script><script src="../js/photo-selection.js?v=20261114e"></script><template id="roomTemplate"><table><tbody><tr class="room-editor"><td><input aria-label="Room type name" name="room_name[]" placeholder="Deluxe King" maxlength="100" required></td><td><input aria-label="Beds" name="room_bed[]" placeholder="1 king bed" maxlength="150" required></td><td><input aria-label="Nightly price in RM" name="room_price[]" type="number" min="0.01" step="0.01" required></td><td><input aria-label="Guests per room" name="room_guests[]" type="number" min="1" max="100" value="2" required></td><td><input aria-label="Bathrooms per room" name="room_bathrooms[]" type="number" min="1" max="20" value="1" required></td><td><input aria-label="Rooms left" name="room_count[]" type="number" min="0" max="10000" value="1" required></td><td class="room-media-editor"><input type="hidden" name="room_id[]" value="0"><input type="hidden" name="room_key[]"><label>Drop photo or file for room (up to 5)</label><input type="file" data-room-upload accept="image/jpeg,image/png,image/webp" multiple><input type="hidden" name="room_details[]" value=""><label>Public 360° tour link</label><input type="url" name="room_tour[]" placeholder="https://tour.panoee.net/..."></td><td><button type="button" class="remove-room" aria-label="Remove room" title="Remove room">−</button></td></tr></tbody></table></template><script>
const typeSelect=document.querySelector('select[name="type"]'),roomSection=document.getElementById('hotelRoomSection'),roomRows=document.getElementById('roomRows');
function addRoomRow(){const row=document.getElementById('roomTemplate').content.querySelector('tr').cloneNode(true);const key='n'+Date.now().toString(36)+Math.random().toString(36).slice(2,8);row.querySelector('[name="room_key[]"]').value=key;row.querySelector('[data-room-upload]').name='room_photos['+key+'][]';roomRows.append(row);syncStock();}
function syncStock(){roomRows.querySelectorAll('[name="room_count[]"]').forEach(i=>{i.classList.toggle('stock-low',Number(i.value)<5);i.setAttribute('title',Number(i.value)===0?'Sold out':Number(i.value)<5?'Low inventory: fewer than 5 left':'Rooms / units left');});}
roomRows.addEventListener('input',syncStock);
function syncHotel(){const hotel=typeSelect.value==='Hotel',apartment=typeSelect.value==='Apartment',media=hotel;
if(hotel&&!roomRows.children.length)addRoomRow();roomSection.hidden=!media;roomSection.querySelectorAll('input').forEach(i=>i.disabled=!media);
['price','max_guests','bedrooms','bathrooms'].forEach(name=>{const field=document.querySelector('[name="'+name+'"]');field.closest('.field').hidden=hotel;field.disabled=hotel;});document.getElementById('pricingCapacitySection').hidden=hotel;
roomRows.querySelectorAll('[name="room_price[]"],[name="room_guests[]"],[name="room_count[]"]').forEach(i=>{i.disabled=apartment||!media;i.closest('td').hidden=apartment;});
roomSection.querySelectorAll('thead th').forEach((th,i)=>{if([2,3,5].includes(i))th.hidden=apartment;});
document.getElementById('roomSectionTitle').textContent='Hotel room types';
const breakfast=document.querySelector('[name="breakfast"]');if(breakfast){document.getElementById('breakfastField').hidden=apartment;breakfast.disabled=apartment;if(apartment)breakfast.checked=false;}
}
typeSelect.addEventListener('change',syncHotel);syncHotel();syncStock();
document.getElementById('addRoom').addEventListener('click',()=>{if(roomRows.children.length>=20)return;addRoomRow();syncHotel();});
roomRows.addEventListener('click',e=>{const row=e.target.closest('.room-editor');if(!row)return;if(e.target.closest('.remove-room')){row.remove();return;}if(e.target.closest('input,select,textarea,label,a,button'))return;const selected=row.classList.contains('room-selected');roomRows.querySelectorAll('.room-selected').forEach(r=>r.classList.remove('room-selected'));row.classList.toggle('room-selected',!selected);});
roomRows.addEventListener('keydown',e=>{if(e.key==='Escape')roomRows.querySelectorAll('.room-selected').forEach(r=>r.classList.remove('room-selected'));});
function prepareRoomRows(){roomRows.querySelectorAll('.room-editor').forEach(row=>{if(row.querySelector('.room-select'))return;['Room type','Beds','RM / night','Guests','Bathrooms','Room count'].forEach((text,i)=>{const cell=row.children[i];const label=document.createElement('label');label.textContent=text;cell.prepend(label);const input=cell.querySelector('input');if(input)input.setAttribute('aria-label',text);});const b=document.createElement('button');b.type='button';b.className='room-select';b.textContent='⋮';b.setAttribute('aria-label','Show room removal control');b.onclick=()=>row.classList.toggle('room-selected');row.firstElementChild.prepend(b);});}new MutationObserver(prepareRoomRows).observe(roomRows,{childList:true});prepareRoomRows();
</script><script src="../js/select-controls.js?v=20261113h"></script><script src="../js/add-accommodation-preview.js?v=20261123"></script>
<style>
/* Invalid input design */
/* Red border directly around the input box */
/* Red border directly around the invalid input */
html body form.ac-form input.mh-invalid,
html body form.ac-form select.mh-invalid,
html body form.ac-form textarea.mh-invalid,
html body form.ac-form .mh-invalid:focus {
    border: 2px solid #DC3545 !important;
    border-color: #DC3545 !important;
    outline: none !important;
    background: #FFFFFF !important;
    box-shadow: inset 0 0 0 1px #DC3545 !important;
}

/* Remove red border around the entire section */
.ac-form .mh-invalid-field {
    background: transparent !important;
    outline: none !important;
    box-shadow: none !important;
}

/* Error message below input */
.ac-form .mh-field-error {
    display: block;
    color: #DC3545 !important;
    font-family: Inter, Arial, sans-serif;
    font-size: 12px;
    font-weight: 500;
    margin: 6px 0 8px;
}
</style>

<script>
(function () {
    const form = document.querySelector('.ac-form');

    if (!form) return;

    function fieldContainer(field) {
        return field.closest('.field') ||
               field.closest('td') ||
               field.parentElement;
    }

    function showError(field) {
        const container = fieldContainer(field);

        field.classList.add('mh-invalid');

field.style.setProperty('border', '2px solid #DC3545', 'important');
field.style.setProperty('border-color', '#DC3545', 'important');
field.style.setProperty('box-shadow', 'none', 'important');
field.style.setProperty('outline', 'none', 'important');
        field.setAttribute('aria-invalid', 'true');

        container.classList.add('mh-invalid-field');

        let message = container.querySelector('.mh-field-error');

        if (!message) {
            message = document.createElement('span');
            message.className = 'mh-field-error';
            message.setAttribute('role', 'alert');
            container.appendChild(message);
        }

        if (field.validity.valueMissing) {
            message.textContent = field.tagName === 'SELECT'
                ? 'Please select an option.'
                : 'Please fill in this field.';
        } else {
            message.textContent = field.validationMessage;
        }
    }

    function clearError(field) {
        const container = fieldContainer(field);

        field.classList.remove('mh-invalid');

field.style.removeProperty('border');
field.style.removeProperty('border-color');
field.style.removeProperty('box-shadow');
field.style.removeProperty('outline');
        field.removeAttribute('aria-invalid');

        if (!container.querySelector('.mh-invalid')) {
            container.classList.remove('mh-invalid-field');

            const message =
                container.querySelector('.mh-field-error');

            if (message) message.remove();
        }
    }

    let scrolling = false;

    form.addEventListener('invalid', function (event) {
        event.preventDefault();

        const field = event.target;

        showError(field);

        if (!scrolling) {
            scrolling = true;

            requestAnimationFrame(function () {
                fieldContainer(field).scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

                field.focus({ preventScroll: true });
                scrolling = false;
            });
        }
    }, true);

    function updateErrors() {
        form.querySelectorAll('.mh-invalid').forEach(field => {
            if (!field.willValidate || field.validity.valid) {
                clearError(field);
            } else {
                showError(field);
            }
        });
    }

    form.addEventListener('input', updateErrors);
    form.addEventListener('change', updateErrors);
})();
</script>

</div>
<?php end_page();
