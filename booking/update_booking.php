<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/accommodation_helpers.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
$customer=user('customer'); $cid=(int)$customer['user_id'];
$post=$_SERVER['REQUEST_METHOD']==='POST';
$id=(int)($post?($_POST['booking_id']??0):($_GET['booking_id']??0));
function edit_response($data,$status=200){http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($data);exit;}
if($post) check_token();
$transaction=false;
try {
 if($post){$conn->begin_transaction();$transaction=true;}
 $sql="SELECT b.booking_id,b.booking_status,b.check_in,b.customer_deleted_at,a.accommodation_name,COALESCE(c.full_name,u.full_name) AS full_name,COALESCE(c.email,u.email) AS email,COALESCE(c.phone_number,u.phone_number) AS phone_number FROM bookings b JOIN accommodations a ON a.accommodation_id=b.accommodation_id JOIN users u ON u.user_id=b.customer_id LEFT JOIN booking_contact_details c ON c.booking_id=b.booking_id WHERE b.booking_id=? AND b.customer_id=?".($post?' FOR UPDATE':'');
 $s=$conn->prepare($sql);$s->bind_param('ii',$id,$cid);$s->execute();$b=$s->get_result()->fetch_assoc();$s->close();
 if(!$b || !empty($b['customer_deleted_at']) || strtolower($b['booking_status'])!=='confirmed' || empty($b['check_in']) || substr((string)$b['check_in'],0,10)<date('Y-m-d',strtotime('+7 days'))) throw new DomainException('Booking updates are available only for confirmed bookings at least 7 days before check-in.');
 if(!$post) edit_response(['ok'=>true,'full_name'=>$b['full_name'],'email'=>$b['email'],'phone_number'=>$b['phone_number'],'accommodation_name'=>$b['accommodation_name']]);
 $name=trim((string)($_POST['full_name']??''));$email=trim((string)($_POST['email']??''));$phone=trim((string)($_POST['phone_number']??''));
 $digits=preg_replace('/\D/','',$phone);
 if($name===''||mb_strlen($name)>150||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($phone)>32||!preg_match('/^\+?[0-9 ()-]+$/D',$phone)||strlen($digits)<7||strlen($digits)>15) throw new DomainException('Please enter a valid name, email and phone number.');
 $s=$conn->prepare('INSERT INTO booking_contact_details (booking_id,full_name,email,phone_number) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE full_name=VALUES(full_name),email=VALUES(email),phone_number=VALUES(phone_number)');$s->bind_param('isss',$id,$name,$email,$phone);$s->execute();$s->close();$s=$conn->prepare('UPDATE payments SET billing_updated_at=NOW() WHERE booking_id=?');$s->bind_param('i',$id);$s->execute();$s->close();$conn->commit();$transaction=false;
 $_SESSION['booking_notice']='Your booking contact information has been updated.';$_SESSION['booking_update_success']=true;
} catch(Throwable $e){if($transaction)$conn->rollback();$message=$e instanceof DomainException?$e->getMessage():'Unable to update booking. Please check that the booking contact SQL update has been installed.';if(!$e instanceof DomainException)error_log('Booking contact update: '.$e->getMessage());if(!$post)edit_response(['ok'=>false,'message'=>$message],400);$_SESSION['booking_notice']=$message;unset($_SESSION['booking_update_success']);}
header('Location: ../customer/history.php',true,303);exit;
