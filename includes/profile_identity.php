<?php
require_once __DIR__ . '/verification.php';

function mh_profile_identity_status(mysqli $conn, int $userId): array
{
    return mh_verification_row($conn, "SELECT status, review_note, LEFT(REPLACE(ic_number, '-', ''), 8) AS ic_prefix,
        front_file, back_file, submitted_at, reviewed_at FROM identity_verifications WHERE user_id=?", 'i', $userId) ?? [];
}

function mh_identity_document_path(string $filename): ?string
{
    if (!preg_match('/^[a-f0-9]{40}\.(jpg|png)$/D', $filename)) {
        return null;
    }
    return dirname(__DIR__) . '/private/identity/' . $filename;
}

function mh_profile_identity_submit(mysqli $conn, int $userId): array
{
    $ic = is_string($_POST['ic_number'] ?? null) ? trim($_POST['ic_number']) : '';
    if (!preg_match('/^[0-9]{6}(?:-[0-9]{2}-[0-9]{4}|[0-9]{6})$/D', $ic)) {
        return [false, 'Enter a valid 12-digit Malaysian IC number.'];
    }
    $digits = str_replace('-', '', $ic);
    $ic = substr($digits, 0, 6) . '-' . substr($digits, 6, 2) . '-' . substr($digits, 8);
    $files = [];
    foreach (['front', 'back'] as $side) {
        [$upload, $error] = mh_verification_upload($side, false);
        if ($error || !$upload) {
            return [false, $error ?? 'Upload both IC images.'];
        }
        $files[$side] = $upload;
    }

    try {
        $conn->begin_transaction();
        if (!mh_lock_verification_account($conn, $userId)) {
            throw new RuntimeException('Account is no longer active.');
        }
        $previous = mh_verification_row($conn, 'SELECT status, front_file, back_file
            FROM identity_verifications WHERE user_id=? FOR UPDATE', 'i', $userId);
        if (($previous['status'] ?? null) === 'pending') {
            $conn->rollback();
            return [false, 'Your IC submission is pending approval. Wait for the admin decision before submitting again.'];
        }

        $names = [];
        foreach ($files as $side => $upload) {
            $names[$side] = mh_store_verification_file($conn, $userId, $upload);
        }
        $oldFiles = array_unique(array_filter([$previous['front_file'] ?? null, $previous['back_file'] ?? null]));
        $stmt = $conn->prepare("INSERT INTO identity_verifications
            (user_id, ic_number, front_file, back_file, status)
            VALUES (?, ?, ?, ?, 'pending')
            ON DUPLICATE KEY UPDATE ic_number=VALUES(ic_number), front_file=VALUES(front_file), back_file=VALUES(back_file),
                status='pending', submitted_at=CURRENT_TIMESTAMP, reviewed_at=NULL, reviewed_by=NULL, review_note=NULL");
        $stmt->bind_param('isss', $userId, $ic, $names['front'], $names['back']);
        $stmt->execute();
        $stmt->close();
        foreach ($oldFiles as $filename) {
            mh_delete_verification_file($conn, $userId, $filename);
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('MyHome identity submission failed. Error code: ' . $e->getCode());
        return [false, 'Identity documents could not be submitted. Please try again.'];
    }

    foreach ($oldFiles as $filename) {
        $path = mh_identity_document_path($filename);
        if ($path && is_file($path)) {
            @unlink($path);
        }
    }
    return [true, 'Identity documents submitted. Your verification is pending approval.'];
}

function mh_render_identity_form(array $identity, bool $setup = false): void
{
    $status = $identity['status'] ?? null;
    ?>
    <div class="mh-identity-summary">
        <div class="mh-identity-summary-header">
            <h3><?= $identity ? 'Submitted details' : 'Verification status' ?></h3>
            <strong class="mh-identity-status" data-status="<?= esc($status ?? '') ?>"><?= esc(mh_owner_review_label($status)) ?></strong>
        </div>
        <?php if ($identity): ?>
            <div class="mh-identity-submission">
                <dl class="mh-identity-facts">
                    <div>
                        <dt>Submitted IC number</dt>
                        <?php $prefix = $identity['ic_prefix'] ?? ''; ?>
                        <dd class="mh-identity-number"><?= preg_match('/^[0-9]{8}$/D', $prefix) ? esc(substr($prefix, 0, 6) . '-' . substr($prefix, 6)) . '-••••' : 'Unavailable' ?></dd>
                    </div>
                </dl>
                <dl class="mh-identity-facts">
                    <div><dt>IC front</dt><dd><?= empty($identity['front_file']) ? 'No document recorded' : 'Submitted' ?></dd></div>
                    <div><dt>IC back</dt><dd><?= empty($identity['back_file']) ? 'No document recorded' : 'Submitted' ?></dd></div>
                </dl>
                <dl class="mh-identity-facts">
                    <div><dt>Submitted on</dt><dd><?= esc($identity['submitted_at'] ?? 'Unavailable') ?></dd></div>
                    <?php if (!empty($identity['reviewed_at'])): ?>
                        <div><dt>Reviewed on</dt><dd><?= esc($identity['reviewed_at']) ?></dd></div>
                    <?php endif; ?>
                </dl>
            </div>
        <?php endif; ?>
        <?php if ($status === 'pending'): ?>
            <p class="mh-identity-summary-note">Your submission is read-only while the admin reviews it.</p>
        <?php elseif ($status === 'rejected' && !empty($identity['review_note'])): ?>
            <p class="mh-identity-summary-note"><strong>Admin feedback</strong><br><?= nl2br(esc($identity['review_note']), false) ?></p>
        <?php endif; ?>
    </div>
    <?php if ($status === 'pending'): ?>
        <?php return; ?>
    <?php endif; ?>
    <?php if ($status === 'verified'): ?>
        <details class="mh-identity-update"<?= ($_POST['action'] ?? null) === 'identity' ? ' open' : '' ?>>
            <summary>Update IC details</summary>
            <p class="muted">Submitting changes puts your IC back into pending approval. Features that require verified identity will need admin approval again.</p>
    <?php elseif ($status === 'rejected'): ?>
        <p class="muted">Correct your submission and upload both IC images again.</p>
    <?php endif; ?>
    <p class="muted">Upload the front and back of your IC for an admin to review. Use sample documents for project testing.</p>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <input type="hidden" name="action" value="identity">
        <?php if ($setup): ?><input type="hidden" name="setup" value="1"><?php endif; ?>
        <div class="field">
            <label for="ic-number">IC number</label>
            <input id="ic-number" name="ic_number" required inputmode="numeric" autocomplete="off" maxlength="14"
                   placeholder="e.g. 990101-12-3456" pattern="[0-9]{6}(?:-[0-9]{2}-[0-9]{4}|[0-9]{6})">
        </div>
        <div class="unified-form-grid">
            <div class="field">
                <label for="ic-front">IC front (JPG/PNG, max 2 MB)</label>
                <input id="ic-front" type="file" name="front" accept="image/jpeg,image/png" required>
            </div>
            <div class="field">
                <label for="ic-back">IC back (JPG/PNG, max 2 MB)</label>
                <input id="ic-back" type="file" name="back" accept="image/jpeg,image/png" required>
            </div>
        </div>
        <button type="submit"><?= $status === 'rejected' ? 'Resubmit for approval' : 'Submit for approval' ?></button>
    </form>
    <?php if ($status === 'verified'): ?></details><?php endif; ?>
    <?php
}
