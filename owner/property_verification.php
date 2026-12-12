<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/site_url.php';
require_once __DIR__ . '/../includes/verification.php';
require_once __DIR__ . '/../includes/accommodation_deletion.php';

$u = user('owner');
$userId = (int)$u['user_id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$deletionFilter = mh_accommodation_has_deleted_at($conn) ? ' AND deleted_at IS NULL' : '';
$propertySql = 'SELECT address FROM accommodations WHERE accommodation_id=? AND owner_id=?' . $deletionFilter;
$property = $id ? mh_verification_row($conn, $propertySql, 'ii', $id, $userId) : null;
if (!$property) {
    http_response_code(404);
    exit('Accommodation not found.');
}
$returnUrl = myhome_url('owner/business.php?property_id=' . $id . '#property-evidence');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $returnUrl);
    exit;
}

check_token();
$type = $_POST['evidence_type'] ?? '';
[$upload, $error] = mh_verification_upload('evidence', true);
if (!$error && (!$upload || !in_array($type, ['ownership','authorization'], true))) {
    $error = 'Choose an evidence type and upload the supporting document.';
}
if (!$error) {
    try {
        $conn->begin_transaction();
        $lockedProperty = mh_lock_verification_account($conn, $userId)
            ? mh_verification_row($conn, $propertySql . ' FOR UPDATE', 'ii', $id, $userId) : null;
        if (!$lockedProperty || $lockedProperty['address'] !== ($_POST['address'] ?? '')) {
            throw new RuntimeException('Listing changed during submission.');
        }
        $previous = mh_property_approval($conn, $id);
        if (!mh_owner_can_submit_verification($previous['review_status'] ?? null)) {
            throw new DomainException('You can resubmit property evidence only after an admin rejects it.');
        }
        $file = mh_store_verification_file($conn, $userId, $upload);
        mh_verification_query($conn, "INSERT INTO mh_property_verification
            (accommodation_id,evidence_type,evidence_file,submitted_address)
            VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE evidence_type=VALUES(evidence_type),
            evidence_file=VALUES(evidence_file), submitted_address=VALUES(submitted_address),
            review_status='pending', submitted_at=CURRENT_TIMESTAMP, reviewed_at=NULL, reviewed_by=NULL, review_note=NULL",
            'isss', $id, $type, $file, $lockedProperty['address'])->close();
        mh_delete_verification_file($conn, $userId, $previous['evidence_file'] ?? null);
        $conn->commit();
        $_SESSION['property_evidence_feedback'] = [
            'user_id' => $userId, 'property_id' => $id, 'message' => 'Property evidence submitted for admin review.',
        ];
        header('Location: ' . $returnUrl, true, 303);
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e instanceof DomainException ? $e->getMessage() : 'Could not submit this document. Reload the page and confirm the current property address.';
    }
}

$_SESSION['property_evidence_feedback'] = [
    'user_id' => $userId, 'property_id' => $id, 'error' => $error,
    'evidence_type' => in_array($type, ['ownership', 'authorization'], true) ? $type : '',
];
header('Location: ' . $returnUrl, true, 303);
exit;
