<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/avatar.php';
$role = basename(dirname($_SERVER['SCRIPT_FILENAME']));
if (!in_array($role, ['customer','owner'], true)) { http_response_code(403); exit('Invalid account type'); }
$u = user($role);
$notice = ''; $error = '';
$areas = require __DIR__ . '/sabah_areas.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $action = $_POST['action'] ?? '';
    if ($action === 'profile') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $dob = trim((string)($_POST['date_of_birth'] ?? ''));
        $gender = trim((string)($_POST['gender'] ?? ''));
        $area = trim((string)($_POST['area'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || !preg_match('/^[0-9+()\-\s]{7,30}$/', $phone)) $error='Please enter a valid name and phone number.';
        elseif ($dob !== '' && (!DateTime::createFromFormat('!Y-m-d',$dob) || DateTime::createFromFormat('!Y-m-d',$dob)->format('Y-m-d') !== $dob || $dob > date('Y-m-d'))) $error='Please enter a valid birth date.';
        elseif (!in_array($gender,['','Male','Female','Other','Prefer not to say'],true)) $error='Please choose a valid gender.';
        elseif (!in_array($area,$areas,true)) $error='Please choose a valid area.';
        else {
            // Keep residential information in the existing address column; no database migration required.
            $location = $area;
            $dobValue = $dob !== '' ? $dob : null;
            $genderValue = $gender !== '' ? $gender : null;
            $stmt=$conn->prepare('UPDATE users SET full_name=?,phone_number=?,date_of_birth=?,gender=?,address=? WHERE user_id=?');
            $stmt->bind_param('sssssi',$name,$phone,$dobValue,$genderValue,$location,$u['user_id']);
            if ($stmt->execute()) { $notice='Personal information saved successfully.'; $_SESSION['full_name']=$name; $u=user($role); }
            else $error='Could not save your profile.';
            $stmt->close();
        }
    } elseif ($action === 'avatar') {
        $avatarError=''; $filename=save_avatar_upload($_FILES['avatar'] ?? null,$avatarError);
        if ($filename === false || $filename === null) $error=$avatarError ?: 'Please choose an image.';
        else {
            $stmt=$conn->prepare('UPDATE users SET profile_image=? WHERE user_id=?');
            $stmt->bind_param('si',$filename,$u['user_id']);$stmt->execute();$stmt->close();
            $notice='Profile picture updated successfully.';$u=user($role);
        }
    } elseif ($action === 'remove_avatar') {
        $stmt=$conn->prepare('UPDATE users SET profile_image=NULL WHERE user_id=?');$stmt->bind_param('i',$u['user_id']);$stmt->execute();$stmt->close();
        $notice='Profile picture removed.';$u=user($role);
    } elseif ($action === 'password') {
        $old=(string)($_POST['current_password']??''); $new=(string)($_POST['new_password']??''); $confirm=(string)($_POST['confirm_password']??'');
        if (!password_verify($old,$u['password'])) $error='Your current password is incorrect.';
        elseif (strlen($new)<8 || strlen($new)>72 || !preg_match('/[A-Z]/',$new) || !preg_match('/[a-z]/',$new) || !preg_match('/[0-9]/',$new) || !preg_match('/[^A-Za-z0-9\s]/',$new)) $error='Password must be 8–72 characters and include an uppercase letter, a lowercase letter, a number and a special symbol.';
        elseif ($new!==$confirm) $error='New passwords do not match.';
        else { $hash=password_hash($new,PASSWORD_DEFAULT);$stmt=$conn->prepare('UPDATE users SET password=? WHERE user_id=?');$stmt->bind_param('si',$hash,$u['user_id']);$stmt->execute();$stmt->close();$notice='Password changed successfully.'; }
    } else $error='Unknown action.';
}
$selectedArea=(string)($u['address']??'');
$isOwner=$role==='owner';
begin_page('Account settings',$role,$u);
?>
<div class="settings-heading"><div><span class="section-kicker">MY ACCOUNT</span><h2>A little more you.</h2><p class="muted">Manage your profile, security and account preferences.</p></div><span class="role-chip"><?= $isOwner?'Accommodation owner':'Guest account' ?></span></div>
<?php if($notice):?><div class="message" role="status"><?=esc($notice)?></div><?php endif;?>
<?php if($error):?><div class="error" role="alert"><?=esc($error)?></div><?php endif;?>
<div class="settings-grid">
<div class="settings-main">
<section class="panel settings-card" id="personal"><div class="card-heading"><h3>Personal profile</h3><span class="soft-pill">MyHome member</span></div>
<div class="profile-banner"><div class="avatar"><?php if($avatarSrc=avatar_url($u,"../")):?><img src="<?=esc($avatarSrc)?>" alt="Profile picture"><?php else:?><?=esc(mb_strtoupper(mb_substr($u['full_name'],0,1)))?><?php endif;?></div><div><strong><?=esc($u['full_name'])?></strong><span><?=esc($u['email'])?></span></div><a href="identity.php" class="identity-link">Identity details →</a></div>
<form method="post" enctype="multipart/form-data" class="avatar-upload"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="avatar"><label for="avatar">Change profile picture</label><input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp" required><button type="submit">Upload photo</button></form><form method="post" class="avatar-remove"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="remove_avatar"><button type="submit">Remove photo</button></form><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="profile">
<div class="grid"><div class="field"><label for="full_name">Full name</label><input id="full_name" name="full_name" required maxlength="120" value="<?=esc($u['full_name'])?>"></div><div class="field"><label>Email address</label><input type="email" value="<?=esc($u['email'])?>" disabled><small>Email changes are not enabled yet.</small></div>
<div class="field"><label for="phone">Phone number</label><input id="phone" name="phone" required maxlength="30" value="<?=esc($u['phone_number'])?>"></div><div class="field"><label for="date_of_birth">Birthday</label><input id="date_of_birth" type="date" name="date_of_birth" required max="<?=date('Y-m-d')?>" value="<?=esc($u['date_of_birth']??'')?>"></div>
<div class="field"><label for="gender">Gender</label><select id="gender" name="gender" required><?php foreach([''=>'Select gender','Male'=>'Male','Female'=>'Female','Other'=>'Other','Prefer not to say'=>'Prefer not to say'] as $value=>$label):?><option value="<?=esc($value)?>" <?=($u['gender']??'')===$value?'selected':''?>><?=esc($label)?></option><?php endforeach;?></select></div><div class="field"><label>IC number</label><input value="<?=esc($u['identity_number']??'Not submitted')?>" disabled><small>Manage identity documents on the verification page.</small></div>
</div><div class="field"><label for="area">Location in Sabah</label><select id="area" name="area" required><option value="">Select your area</option><?php foreach($areas as $a):?><option value="<?=esc($a)?>" <?=$selectedArea===$a?'selected':''?>><?=esc($a)?></option><?php endforeach;?></select></div>
<button type="submit">Save profile changes →</button></form></section>
<?php if(!$isOwner):?><section class="panel settings-card"><div class="card-heading"><h3>Stay preferences</h3></div><p class="muted">Tell MyHome what kind of accommodation feels like home to you.</p><a class="button" href="preferences.php">Edit stay preferences →</a></section><?php endif;?></div>
<div class="settings-aside"><section class="panel settings-card"><h3>Password &amp; security</h3><p class="muted">Keep your MyHome account secure.</p><form method="post"><input type="hidden" name="csrf" value="<?=esc(token())?>"><input type="hidden" name="action" value="password"><div class="field"><label for="current_password">Current password</label><input id="current_password" type="password" name="current_password" autocomplete="current-password" required></div><div class="field"><label for="new_password">New password</label><input id="new_password" type="password" name="new_password" autocomplete="new-password" minlength="8" required></div><div class="field"><label for="confirm_password">Confirm new password</label><input id="confirm_password" type="password" name="confirm_password" autocomplete="new-password" minlength="8" required></div><button class="full-button" type="submit">Update password →</button></form></section>
<section class="panel settings-card info-card"><h3><?= $isOwner?'Your hosting account':'Your stay preferences' ?></h3><p><?= $isOwner?'Keep your owner details current to make hosting easier.':'Your favourite stay types help personalise your experience.' ?></p><a class="button secondary" href="<?= $isOwner?'profile.php':'preferences.php' ?>"><?= $isOwner?'My Profile':'Change preferences' ?> →</a></section>
<section class="panel settings-card"><h3>Close your account</h3><p class="muted">Deleting your account is permanent and may affect your booking history.</p><a class="button delete-link" href="delete_account.php">Request account deletion</a><small>Account deletion requires a review of related bookings and records.</small></section></div></div>
<?php end_page(); ?>
