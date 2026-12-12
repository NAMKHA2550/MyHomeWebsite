<?php require_once __DIR__ . '/../includes/phone_country.php';require_once '../includes/auth.php';require_once '../includes/layout.php';require_once '../includes/avatar.php';require_once '../includes/profile_identity.php';$u=user('customer');$notice=$_SESSION['identity_profile_message']??'';$error='';
$bookingVerificationNotice = $_SESSION['booking_verification_notice'] ?? '';
unset($_SESSION['identity_profile_message'], $_SESSION['booking_verification_notice']);
if($_SERVER['REQUEST_METHOD']==='POST'){check_token();$action=$_POST['action']??'';if($action==='identity') {[$ok,$feedback]=mh_profile_identity_submit($conn,(int)$u['user_id']);if($ok){$_SESSION['identity_profile_message']=$feedback;header('Location: profile.php#identity-verification',true,303);exit;}$error=$feedback;}elseif($action==='profile'){$name=trim($_POST['full_name']??'');$phone=mh_phone_normalize((string)($_POST['phone_country']??''),trim((string)($_POST['phone_number']??'')),false);$dob=trim($_POST['date_of_birth']??'');$gender=trim($_POST['gender']??'');$area=trim($_POST['area']??'');$areas=require '../includes/sabah_areas.php';$date=$dob!==''?DateTime::createFromFormat('!Y-m-d',$dob):false;if($phone===null){$error='Enter a valid phone number for your selected country.';}elseif(mb_strlen($name)<2||mb_strlen($name)>120||($dob!==''&&(!$date||$date->format('Y-m-d')!==$dob||$dob>date('Y-m-d')))||!in_array($gender,['','Male','Female','Other','Prefer not to say'],true)||($area!==''&&!in_array($area,$areas,true))){$error='Please check the profile details.';}else{$s=$conn->prepare("UPDATE users SET full_name=?,phone_number=?,date_of_birth=NULLIF(?, ''),gender=NULLIF(?, ''),address=NULLIF(?, '') WHERE user_id=?");$s->bind_param('sssssi',$name,$phone,$dob,$gender,$area,$u['user_id']);$s->execute();$s->close();$_SESSION['full_name']=$name;$notice='Personal details saved.';}}elseif($action==='password'){$old=$_POST['old_password']??'';$new=$_POST['new_password']??'';if(!password_verify($old,$u['password']))$error='Current password is incorrect.';elseif(strlen($new)<8||strlen($new)>72||!preg_match('/[A-Z]/',$new) || !preg_match('/[a-z]/',$new)||!preg_match('/[0-9]/',$new) || !preg_match('/[^A-Za-z0-9\s]/',$new))$error='Password must be 8–72 characters and include an uppercase letter, a lowercase letter, a number and a special symbol.';elseif($new!==($_POST['confirm_password']??''))$error='Passwords do not match.';else{$hash=password_hash($new,PASSWORD_DEFAULT);$s=$conn->prepare('UPDATE users SET password=? WHERE user_id=?');$s->bind_param('si',$hash,$u['user_id']);$s->execute();$s->close();$notice='Password updated.';}}elseif($action==='avatar'){$uploadError='';$filename=save_avatar_upload($_FILES['avatar']??null,$uploadError);if(!$filename)$error=$uploadError?:'Choose a valid image.';else{$s=$conn->prepare('UPDATE users SET profile_image=? WHERE user_id=?');$s->bind_param('si',$filename,$u['user_id']);$s->execute();$s->close();$u=user('customer');$notice='Profile photo updated.';}}}
// Load saved registration/profile values directly from the database for display.
$profileStmt=$conn->prepare('SELECT user_id, full_name, email, phone_number, profile_image, date_of_birth, gender, address FROM users WHERE user_id=? LIMIT 1');
$profileStmt->bind_param('i',$u['user_id']);$profileStmt->execute();
$freshProfile=$profileStmt->get_result()->fetch_assoc();$profileStmt->close();
if($freshProfile)$u=array_merge($u,$freshProfile);
$identity=mh_profile_identity_status($conn,(int)$u['user_id']);
begin_page('My Profile','customer',$u);?>
<div class="unified-page-heading"><span>ACCOUNT</span><h1>My Profile</h1><p>Manage your personal details, profile photo and identity verification.</p></div>
<?php if($notice):?><div class="message" role="status"><?=esc($notice)?></div><?php endif;?><?php if($error):?><div class="error" role="alert"><?=esc($error)?></div><?php endif;?>
<section class="unified-profile-card">
 <div class="unified-profile-header"><div class="unified-profile-avatar"><?php if($src=avatar_url($u,'../')):?><img src="<?=esc($src)?>" alt="Profile photo"><?php else:?><?=esc(mb_strtoupper(mb_substr($u['full_name'],0,1)))?><?php endif;?></div><div class="unified-profile-user"><strong><?=esc($u['full_name'])?></strong><span><?=esc('Guest')?> account</span></div><button type="button" class="unified-photo-btn" onclick="document.getElementById('unified-photo-input').click()">Change Photo</button></div>
 <form method="post" enctype="multipart/form-data" id="unified-photo-form"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="avatar"><input id="unified-photo-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" hidden onchange="if(this.files.length)this.form.submit()"></form>
 <h2>Personal Information</h2>
 <form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="profile">
 <div class="unified-form-grid">
 <div class="field"><label>Full Name</label><input name="full_name" maxlength="120" required value="<?=esc($u['full_name'])?>"></div>
 <div class="field"><?php mh_phone_field("phone_number",$u["phone_number"]??""); ?></div>
 <div class="field"><label>Date of Birth</label><input type="date" name="date_of_birth" max="<?=date('Y-m-d')?>" value="<?=esc($u['date_of_birth']??'')?>"></div>
 <div class="field"><label>Gender</label><select name="gender"><option value="">Select gender</option><?php foreach(['Male','Female','Other','Prefer not to say'] as $g):?><option value="<?=esc($g)?>" <?=($u['gender']??'')===$g?'selected':''?>><?=esc($g)?></option><?php endforeach;?></select></div>
 <div class="field"><label>Email Address</label><input value="<?=esc($u['email'])?>" readonly><small>Email cannot be changed here.</small></div>
 <div class="field"><label>Account Role</label><input value="<?=esc('Guest')?>" readonly></div>
 <div class="field unified-wide"><label>Location in Sabah</label><select name="area"><option value="">Select your area</option><?php foreach((require '../includes/sabah_areas.php') as $a):?><option value="<?=esc($a)?>" <?=($u['address']??'')===$a?'selected':''?>><?=esc($a)?></option><?php endforeach;?></select></div>
 </div><button type="submit">Save Profile</button></form>
</section>
<div class="unified-profile-lower"><section class="unified-profile-card unified-identity-card" id="identity-verification"><h2>IC Identity Verification</h2>
<?php if ($bookingVerificationNotice): ?><p class="note" role="status"><?= esc($bookingVerificationNotice) ?></p><?php endif; ?>
<?php mh_render_identity_form($identity); ?></section>
<?php require_once __DIR__ . '/../includes/password_visibility.php'; mh_password_visibility_assets(); ?>
<section class="unified-profile-card"><h2>Account Security</h2><p class="muted">Change your password to protect your MyHome account.</p><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="password"><div class="field"><label for="old_password">Current Password</label><div class="mh-password-field"><input id="old_password" type="password" name="old_password" autocomplete="current-password" required><?php mh_password_toggle('old_password', 'current password'); ?></div></div><div class="field"><label for="new_password">New Password</label><div class="mh-password-field"><input id="new_password" type="password" name="new_password" autocomplete="new-password" minlength="8" required><?php mh_password_toggle('new_password', 'new password'); ?></div></div><div class="field"><label for="confirm_password">Confirm New Password</label><div class="mh-password-field"><input id="confirm_password" type="password" name="confirm_password" autocomplete="new-password" minlength="8" required><?php mh_password_toggle('confirm_password', 'confirm new password'); ?></div></div><button type="submit">Change Password</button></form></section></div>
<script>
(() => {
    const input = document.getElementById('ic-number');
    if (!input) return;

    function format(digits) {
        return [digits.slice(0, 6), digits.slice(6, 8), digits.slice(8)]
            .filter(Boolean)
            .join('-');
    }

    input.addEventListener('input', () => {
        const value = input.value;
        const digits = value.replace(/[^0-9]/g, '');
        const formatted = format(digits);
        if (value === formatted) return;

        const digitsBeforeCaret = value.slice(0, input.selectionStart).replace(/[^0-9]/g, '');
        const caret = format(digitsBeforeCaret).length;
        input.value = formatted;
        input.setSelectionRange(caret, caret);
    });

    input.addEventListener('keydown', event => {
        const caret = input.selectionStart;
        if (caret !== input.selectionEnd) return;

        if (event.key === 'Backspace' && input.value[caret - 1] === '-') {
            input.setSelectionRange(caret - 1, caret - 1);
        } else if (event.key === 'Delete' && input.value[caret] === '-') {
            input.setSelectionRange(caret + 1, caret + 1);
        }
    });
})();
</script>
<?php end_page();?>