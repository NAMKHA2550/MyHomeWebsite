<?php
require_once '../includes/auth.php';
require_once '../includes/layout.php';
require_once '../includes/business_profile.php';
require_once '../includes/property_publication.php';
require_once '../includes/property_evidence_display.php';

$u = user('owner');
$userId = (int)$u['user_id'];
$business = mh_business_profile($conn, $userId);
$fields = mh_business_profile_fields();
$details = $business;
$canSubmitBusiness = mh_owner_can_submit_verification($business['review_status'] ?? null);
$requestedProperty = filter_input(INPUT_GET, 'property_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$ownerType = $_POST['owner_type'] ?? $business['owner_type'] ?? 'registered';
$error = '';
$message = $_SESSION['business_profile_message'] ?? '';
unset($_SESSION['business_profile_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    foreach ($fields as $key => $field) {
        $details[$key] = trim(is_string($_POST[$key] ?? null) ? $_POST[$key] : '');
    }
    [$saved, $feedback] = mh_business_submit($conn, $userId, $details);
    if ($saved) {
        $_SESSION['business_profile_message'] = $feedback;
        $return = $requestedProperty ? 'business.php?property_id=' . $requestedProperty . '#property-evidence' : 'business.php';
        header('Location: ' . $return, true, 303);
        exit;
    }
    $error = $feedback;
    $business = mh_business_profile($conn, $userId);
    $canSubmitBusiness = mh_owner_can_submit_verification($business['review_status'] ?? null);
    if (!$canSubmitBusiness) {
        $details = $business;
        $ownerType = $business['owner_type'] ?? 'registered';
    }
}

$activeOnly = mh_accommodation_has_deleted_at($conn) ? ' AND a.deleted_at IS NULL' : '';
$publicationColumns = '';
$publicationJoin = '';
if (mh_publication_ready($conn)) {
    $publicationColumns = ',pub.request_id AS pending_publication';
    $publicationJoin = ' LEFT JOIN mh_accommodation_publish_requests pub ON pub.accommodation_id=a.accommodation_id AND pub.ready_for_review=1';
}
$stmt = mh_verification_query($conn, 'SELECT a.accommodation_id,a.accommodation_name,a.address,a.district,a.accommodation_type,
        pv.evidence_type,pv.submitted_address,pv.review_status,pv.review_note' . $publicationColumns . '
    FROM accommodations a
    LEFT JOIN mh_property_verification pv ON pv.accommodation_id=a.accommodation_id
    ' . $publicationJoin . ' WHERE a.owner_id=?' . $activeOnly . ' ORDER BY a.accommodation_name,a.accommodation_id', 'i', $userId);
$properties = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), null, 'accommodation_id');
$stmt->close();
$invalidProperty = isset($_GET['property_id']) && !isset($properties[$requestedProperty]);
$selected = $invalidProperty ? null : ($requestedProperty ? $properties[$requestedProperty] : (reset($properties) ?: null));
$propertyId = (int)($selected['accommodation_id'] ?? 0);
$awaitingPublication = !empty($selected['pending_publication']);
$publicationNotice = $_SESSION['publication_notice'] ?? [];
unset($_SESSION['publication_notice']);
$showPublicationDialog = $awaitingPublication
    && ($publicationNotice['owner_id'] ?? null) === $userId && ($publicationNotice['property_id'] ?? null) === $propertyId;
$propertyFeedback = $_SESSION['property_evidence_feedback'] ?? [];
unset($_SESSION['property_evidence_feedback']);
if (($propertyFeedback['user_id'] ?? null) !== $userId || ($propertyFeedback['property_id'] ?? null) !== $propertyId) {
    $propertyFeedback = [];
}
$evidenceType = $propertyFeedback['evidence_type'] ?? $selected['evidence_type'] ?? '';
$canSubmitEvidence = $selected && mh_owner_can_submit_verification($selected['review_status']);
$addressChanged = $selected && $selected['review_status'] !== null && $selected['submitted_address'] !== $selected['address'];

begin_page('Business Profile', 'owner', $u, true);
?>
<link rel="stylesheet" href="../css/owner-search.css?v=20261210d">
<link rel="stylesheet" href="../css/owner-property-verification.css?v=20261212-status-colors">
<style>
#business-profile [data-registered-field][hidden] { display: none !important; }
</style>
<div class="unified-page-heading">
    <h1>Business Profile</h1>
    <p>Submit a registered business or individual host profile for admin review.</p>
</div>
<section class="unified-profile-card mh-business-details">
    <h2 id="business-details">Business Details</h2>
    <?php mh_render_verification_status($business['review_status'] ?? null, $business['review_note'] ?? null, true); ?>
    <?php if ($message): ?><div class="message" role="status"><?= esc($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error" role="alert"><?= esc($error) ?></div><?php endif; ?>
    <?php if (!$canSubmitBusiness): ?>
        <p class="note">Your submitted details are read-only. You can resubmit if the admin rejects this profile.</p>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" id="business-profile">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <fieldset class="mh-business-fields" <?= $canSubmitBusiness ? '' : 'disabled' ?>>
        <div class="field">
            <label for="owner-type">Host type</label>
            <select id="owner-type" name="owner_type">
                <option value="registered" <?= $ownerType === 'registered' ? 'selected' : '' ?>>Registered business</option>
                <option value="individual" <?= $ownerType === 'individual' ? 'selected' : '' ?>>Individual host</option>
            </select>
            <small>Individual hosts can submit a profile without an SSM number.</small>
        </div>
        <div class="unified-form-grid">
            <?php foreach ($fields as $key => [$label, $type, $length]): ?>
                <div <?= in_array($key, ['registration_number', 'business_type'], true) ? 'data-registered-field' : '' ?> class="field<?= $type === 'textarea' || $type === 'url' ? ' unified-wide' : '' ?>">
                    <label for="<?= esc($key) ?>"><?= esc($label) ?></label>
                    <?php if ($type === 'textarea'): ?>
                        <textarea id="<?= esc($key) ?>" name="<?= esc($key) ?>" rows="3" maxlength="<?= $length ?>" required><?= esc($details[$key] ?? '') ?></textarea>
                    <?php else: ?>
                        <input id="<?= esc($key) ?>" name="<?= esc($key) ?>" type="<?= esc($type) ?>" maxlength="<?= $length ?>"
                               value="<?= esc($details[$key] ?? '') ?>" <?= $type !== 'url' && !in_array($key, ['registration_number','business_type'], true) ? 'required' : '' ?>>
                    <?php endif; ?>
                    <?php if ($key === 'business_type'): ?><small>For example, sole proprietorship, partnership or Sdn. Bhd.</small><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($canSubmitBusiness): ?>
        <div class="field" data-registered-field>
            <label for="registration-file">Business registration document (JPG, PNG or PDF, max 2 MB)</label>
            <input type="file" id="registration-file" name="registration_file" accept="image/jpeg,image/png,application/pdf"
                   aria-describedby="registration-file-example">
            <small id="registration-file-example">For example, upload your SSM registration certificate. The registered name and SSM number should match the details above.</small>
            <?php if (!empty($business['registration_file'])): ?><small>A document has been submitted. Choose a file to replace it.</small><?php endif; ?>
        </div>
        <?php endif; ?>
        </fieldset>
        <?php if ($canSubmitBusiness): ?>
            <button type="submit"><?= ($business['review_status'] ?? null) === 'rejected' ? 'Resubmit for approval' : 'Submit for approval' ?></button>
        <?php endif; ?>
    </form>
</section>
<?php require __DIR__ . '/../includes/property_verification_overview.php'; ?>
<section class="unified-profile-card" id="property-evidence" aria-labelledby="property-evidence-heading">
    <h2 id="property-evidence-heading">Property Evidence</h2>
    <p class="muted">Submit proof of ownership or authorization for each accommodation you want to publish.</p>
    <?php if (!$properties): ?>
        <p>Save an accommodation as a draft to submit evidence for it.</p>
        <a class="button secondary" href="<?= esc(myhome_url('accommodation/add_accommodation.php')) ?>">Add accommodation</a>
    <?php else: ?>
        <?php if ($invalidProperty): ?><p class="error" role="alert">Accommodation not found. Choose one of your properties below.</p><?php endif; ?>
        <form method="get" class="mh-evidence-picker" action="business.php#property-evidence">
            <div class="field">
                <label for="property-select">Accommodation</label>
                <select id="property-select" name="property_id" required>
                    <?php if (!$selected): ?><option value="">Choose accommodation</option><?php endif; ?>
                    <?php foreach ($properties as $id => $property): ?>
                        <?php $status = mh_evidence_statuses()[mh_evidence_status($property)]; ?>
                        <option value="<?= (int)$id ?>" <?= (int)$id === $propertyId ? 'selected' : '' ?>>
                            <?= esc($property['accommodation_name'] . ' · ' . $status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <noscript><button type="submit">View property evidence</button></noscript>
        </form>
        <?php if ($selected): ?>
            <div class="mh-proof-summary">
                <div>
                    <strong>Property address</strong>
                    <p><?= nl2br(esc($selected['address']), false) ?></p>
                </div>
                <div>
                    <strong>Evidence status</strong>
                    <p><?php mh_evidence_badge(mh_evidence_status($selected)); ?></p>
                </div>
            </div>
            <?php if ($awaitingPublication): ?>
                <p class="note"><strong>Awaiting approval.</strong> MyHome will publish this accommodation once your
                    <a href="<?= esc(myhome_url('owner/profile.php#identity-verification')) ?>">IC</a>,
                    <a href="#business-details">Business Profile</a> and property evidence are approved.</p>
            <?php endif; ?>
            <?php if ($addressChanged): ?>
                <p class="note"><?= $canSubmitEvidence ? 'Upload evidence for the current address.' : 'The property address has changed. Contact the admin to reject the earlier evidence before you upload a replacement.' ?></p>
            <?php endif; ?>
            <?php if ($selected['review_status'] === 'rejected' && $selected['review_note']): ?>
                <p class="note"><strong>Admin feedback</strong><br><?= nl2br(esc($selected['review_note']), false) ?></p>
            <?php endif; ?>
            <?php if (!empty($propertyFeedback['message'])): ?>
                <p class="message" role="status"><?= esc($propertyFeedback['message']) ?></p>
            <?php endif; ?>
            <?php if (!empty($propertyFeedback['error'])): ?>
                <p class="error" role="alert"><?= esc($propertyFeedback['error']) ?></p>
            <?php endif; ?>
            <?php if ($canSubmitEvidence): ?>
                <form method="post" enctype="multipart/form-data" action="property_verification.php?id=<?= $propertyId ?>" class="mh-proof-form">
                    <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
                    <input type="hidden" name="address" value="<?= esc($selected['address']) ?>">
                    <div class="mh-proof-inputs">
                        <div class="field">
                            <label for="evidence-type">Evidence type</label>
                            <select id="evidence-type" name="evidence_type">
                                <option value="ownership">Proof of ownership</option>
                                <option value="authorization" <?= $evidenceType === 'authorization' ? 'selected' : '' ?>>Signed authorization to manage the property</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="evidence">Supporting document</label>
                            <input type="file" id="evidence" name="evidence" accept="image/jpeg,image/png,application/pdf"
                                   aria-describedby="evidence-document-examples" required>
                            <small>JPG, PNG or PDF, up to 2 MB.</small>
                        </div>
                    </div>
                    <div class="mh-proof-examples" id="evidence-document-examples">
                        <h3>What to upload</h3>
                        <div><strong>Proof of ownership</strong><p>Upload a property title showing your name and the property address.</p></div>
                        <div><strong>Signed authorization</strong><p>Upload a letter signed by the property owner that shows the property address, names you or your company, and gives permission to list the accommodation.</p></div>
                    </div>
                    <div class="mh-proof-actions">
                        <button type="submit"><?= $selected['review_status'] === 'rejected' ? 'Resubmit property evidence' : 'Submit property evidence' ?></button>
                        <a class="button secondary" href="<?= esc(myhome_url('accommodation/edit_accommodation.php?id=' . $propertyId)) ?>">Edit accommodation</a>
                    </div>
                </form>
            <?php else: ?>
                <p class="note">Your evidence is read-only. You can resubmit if the admin rejects it.</p>
                <?php if ($selected['review_status'] === 'pending'): ?>
                    <p class="muted">Accommodation editing is locked until the admin finishes reviewing this evidence.</p>
                <?php else: ?>
                    <a class="button secondary" href="<?= esc(myhome_url('accommodation/edit_accommodation.php?id=' . $propertyId)) ?>">Edit accommodation</a>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php if ($showPublicationDialog):
    $identity = mh_verification_row($conn, 'SELECT status FROM identity_verifications WHERE user_id=?', 'i', $userId);
    $businessStatus = $business['review_status'] ?? null;
    $businessLabel = mh_owner_review_label($businessStatus);
    if ($businessStatus === 'approved' && ($business['owner_type'] ?? '') === 'registered'
        && !mh_has_verification_file($conn, $userId, $business['registration_file'] ?? null)) {
        $businessLabel = 'Document required';
    }
    $nextSection = $businessLabel === 'Approved' ? '#property-evidence' : '#business-details';
    ?>
    <dialog class="mh-publication-dialog" id="mh-publication-dialog" aria-labelledby="mh-publication-title">
        <h2 id="mh-publication-title">Verification required</h2>
        <p><strong><?= esc($selected['accommodation_name']) ?></strong> has been saved. MyHome will publish it automatically once the admin approves the following.</p>
        <dl>
            <div><dt><a href="<?= esc(myhome_url('owner/profile.php#identity-verification')) ?>">IC Identity Verification</a></dt><dd><?= esc(mh_review_status_label($identity['status'] ?? null)) ?></dd></div>
            <div><dt>Business Profile</dt><dd><?= esc($businessLabel) ?></dd></div>
            <div><dt>Property Evidence</dt><dd><?= esc($addressChanged ? 'Address changed' : mh_owner_review_label($selected['review_status'])) ?></dd></div>
        </dl>
        <div class="mh-publication-actions">
            <a class="button" data-close-publication-dialog href="<?= esc($nextSection) ?>">Complete verification</a>
            <a class="button secondary" href="<?= esc(myhome_url('accommodation/manage_accomodation.php')) ?>">Continue later</a>
        </div>
    </dialog>
<?php endif; ?>
<script>
(() => {
    const publicationDialog = document.querySelector('#mh-publication-dialog');
    if (publicationDialog) {
        publicationDialog.querySelector('[data-close-publication-dialog]').addEventListener('click', () => publicationDialog.close());
        publicationDialog.showModal();
    }
    const propertySelect = document.querySelector('#property-select');
    propertySelect?.addEventListener('change', () => propertySelect.form.requestSubmit());

    const form = document.querySelector('#business-profile');
    const ownerType = form.elements.owner_type;
    const toggleRegisteredFields = () => {
        form.querySelectorAll('[data-registered-field]').forEach(field => {
            field.hidden = ownerType.value === 'individual';
            field.querySelector('input').disabled = field.hidden;
        });
    };
    ownerType.addEventListener('change', toggleRegisteredFields);
    toggleRegisteredFields();
})();
</script>
<?php end_page(); ?>
