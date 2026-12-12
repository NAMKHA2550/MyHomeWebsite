<?php
require_once __DIR__ . '/../includes/admin_review.php';

mh_admin_user();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$type = $_GET['type'] ?? 'identity';
$column = $_GET['document'] ?? match ($_GET['side'] ?? '') {
    'front' => 'front_file',
    'back' => 'back_file',
    default => '',
};
$version = $_GET['version'] ?? '';
$record = $id && in_array($type, ['identity','business','property'], true)
    ? mh_admin_review_record($conn, $type, $id) : null;
if (!$record || $version !== (string)$record['submission_version'] || !is_string($column)
    || !isset(mh_admin_document_columns($type)[$column]) || !$record[$column]) {
    http_response_code(404);
    exit('Document not found.');
}

$filename = $record[$column];
$document = mh_verification_row($conn, 'SELECT mime_type,contents FROM mh_verification_files WHERE file_id=? AND user_id=?',
    'si', $filename, (int)$record['account_id']);
if (!$document && $type === 'identity') {
    $path = mh_identity_document_path($filename);
    if ($path && is_file($path) && ($contents = @file_get_contents($path)) !== false) {
        $document = ['mime_type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg', 'contents' => $contents];
    }
}
$extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'application/pdf' => 'pdf'];
$mime = $document['mime_type'] ?? '';
if (!isset($extensions[$mime])) {
    http_response_code(404);
    exit('Document not found.');
}

header('Content-Type: ' . $mime);
header('Content-Disposition: ' . ($mime === 'application/pdf' ? 'attachment' : 'inline')
    . '; filename="verification.' . $extensions[$mime] . '"');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
session_write_close();
echo $document['contents'];
