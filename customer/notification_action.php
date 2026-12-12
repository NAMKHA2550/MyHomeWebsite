<?php
require_once '../includes/customer_notifications.php';
$u=user('customer');header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['error'=>'Method not allowed']);exit;}
check_token();$id=(int)$u['user_id'];
if(!customer_notifications_ready()){http_response_code(409);echo json_encode(['error'=>'Install sql/CUSTOMER_NOTIFICATIONS.sql first']);exit;}
global $conn;$action=$_POST['action']??'';
$where=customer_notification_conditions($id);
if($action==='all'){$s=$conn->prepare("UPDATE customer_notifications SET is_read=1 WHERE $where");$s->bind_param('i',$id);}
elseif($action==='one'){$nid=(int)($_POST['notification_id']??0);$s=$conn->prepare("UPDATE customer_notifications SET is_read=1 WHERE $where AND notification_id=?");$s->bind_param('ii',$id,$nid);}
else{http_response_code(400);echo json_encode(['error'=>'Invalid action']);exit;}
$s->execute();$s->close();echo json_encode(['ok'=>true,'unread'=>customer_notification_count($id)]);
