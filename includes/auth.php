<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../config/db.php';
$conn->set_charset('utf8mb4');

require_once __DIR__ . '/guest_account_state.php';

if (in_array($_SESSION['role'] ?? '', ['customer', 'owner', 'admin'], true) && !empty($_SESSION['user_id'])) {
    $signedInRole = $_SESSION['role'];
    $signedInAccountId = (int)$_SESSION['user_id'];
    if ($signedInRole === 'customer' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'payment_checkout.php'
        && !mh_lock_guest_checkout($conn, $signedInAccountId)) {
        http_response_code(503);
        exit('Your account is being updated. Please try again.');
    }

    $accountState = $conn->prepare("SELECT * FROM users WHERE user_id=? AND role=?");
    $accountState->bind_param('is', $signedInAccountId, $signedInRole);
    $accountState->execute();
    $signedInAccount = $accountState->get_result()->fetch_assoc();
    $accountState->close();
    if (!$signedInAccount || mh_guest_account_deleted($signedInAccount) || mh_account_deactivated($signedInAccount)
        || ($signedInRole === 'admin' && (int)$signedInAccount['email_verified'] !== 1)) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}

function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function token() { if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function check_token() { if(!hash_equals(token(), (string)($_POST['csrf']??''))) { http_response_code(400); exit('Invalid request token.'); } }
function user($role=null) { if(empty($_SESSION['user_id'])) {header('Location: ../login.php');exit;} if($role && ($_SESSION['role']??'')!==$role){http_response_code(403);exit('Access denied.');} global $conn; $s=$conn->prepare('SELECT * FROM users WHERE user_id=?');$s->bind_param('i',$_SESSION['user_id']);$s->execute();$u=$s->get_result()->fetch_assoc();$s->close();if(!$u){session_destroy();header('Location: ../login.php');exit;} if(isset($u['email_verified']) && (int)$u['email_verified'] !== 1){unset($_SESSION['user_id'],$_SESSION['role']);$_SESSION['pending_email_user_id']=(int)$u['user_id'];header('Location: ../verify_email.php');exit;} return $u; }
function save_profile($u) { global $conn; check_token(); $name=trim($_POST['full_name']??'');$phone=trim($_POST['phone']??'');$area=trim($_POST['address']??'');if(mb_strlen($name)<2 || mb_strlen($name)>120 || !preg_match('/^[0-9+()\-\s]{7,30}$/',$phone) || mb_strlen($area)>500) return 'Please check your name, phone and area.';$s=$conn->prepare('UPDATE users SET full_name=?,phone_number=? WHERE user_id=?');$s->bind_param('ssi',$name,$phone,$u['user_id']);$s->execute();$s->close();$_SESSION['full_name']=$name;return 'Profile updated successfully.'; }
