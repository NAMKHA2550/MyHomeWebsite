<?php
// Safe avatar storage and rendering. Use random filenames, never user-supplied paths.
function avatar_url($user, $prefix = '') {
    $file = basename((string)($user['profile_image'] ?? ''));
    if ($file && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)) return $prefix . 'uploads/avatars/' . $file;
    return '';
}
function save_avatar_upload($upload, &$error) {
    if (!isset($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 2097152 || $upload['size'] < 1) { $error = 'Profile picture must be smaller than 2 MB.'; return false; }
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($types[$mime]) || !@getimagesize($upload['tmp_name'])) { $error='Upload a valid JPG, PNG or WebP photo.'; return false; }
    $folder=__DIR__.'/../uploads/avatars';
    if (!is_dir($folder) && !mkdir($folder,0755,true)) { $error='Unable to create avatar folder.'; return false; }
    $filename=bin2hex(random_bytes(16)).'.'.$types[$mime];
    if (!move_uploaded_file($upload['tmp_name'],$folder.'/'.$filename)) { $error='Unable to save your photo.'; return false; }
    return $filename;
}
