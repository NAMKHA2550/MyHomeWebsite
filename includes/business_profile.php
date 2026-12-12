<?php
require_once __DIR__ . '/verification.php';

function mh_business_profile_fields(): array
{
    return [
        'business_name' => ['Registered business or host name', 'text', 150],
        'registration_number' => ['Company registration number (SSM)', 'text', 50],
        'business_type' => ['Business type', 'text', 80],
        'contact_person' => ['Contact person', 'text', 120],
        'business_phone' => ['Business phone number', 'tel', 30],
        'business_email' => ['Business email address', 'email', 190],
        'business_address' => ['Registered address (including postcode and state)', 'textarea', 500],
        'business_website' => ['Business website (optional)', 'url', 255],
    ];
}

function mh_business_profile(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare('SELECT * FROM owner_business WHERE user_id=?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $business = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    return $business;
}

function mh_business_submit(mysqli $conn, int $userId, array $details): array
{
    $ownerType = $_POST['owner_type'] ?? '';
    if (!in_array($ownerType, ['registered', 'individual'], true)) {
        return [false, 'Choose Registered business or Individual host.'];
    }
    if ($ownerType === 'individual') {
        $details['registration_number'] = '';
        $details['business_type'] = 'Individual host';
    }
    [$upload, $uploadError] = mh_verification_upload('registration_file', true);
    if ($uploadError) {
        return [false, $uploadError];
    }

    foreach (mh_business_profile_fields() as $key => [$label, $type, $length]) {
        $value = $details[$key];
        if (($type !== 'url' && $value === '' && ($ownerType === 'registered' || $key !== 'registration_number')) || mb_strlen($value) > $length) {
            return [false, 'Check the field for ' . strtolower($label) . '.'];
        }
    }
    if ($ownerType === 'registered' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 ()\/-]*$/D', $details['registration_number'])) {
        return [false, 'Enter a valid company registration number.'];
    }
    if (!preg_match('/^[0-9+() .-]{7,30}$/D', $details['business_phone'])
        || strlen(preg_replace('/\D/', '', $details['business_phone'])) < 7) {
        return [false, 'Enter a valid business phone number.'];
    }
    if (!filter_var($details['business_email'], FILTER_VALIDATE_EMAIL)) {
        return [false, 'Enter a valid business email address.'];
    }
    if ($details['business_website'] !== '' && (!filter_var($details['business_website'], FILTER_VALIDATE_URL)
        || !in_array(strtolower((string)parse_url($details['business_website'], PHP_URL_SCHEME)), ['http', 'https'], true))) {
        return [false, 'Enter a website address starting with https:// or http://.'];
    }

    try {
        $conn->begin_transaction();
        if (!mh_lock_verification_account($conn, $userId)) {
            $conn->rollback();
            return [false, 'Your account is no longer active.'];
        }

        $saved = mh_business_profile($conn, $userId);
        if (!mh_owner_can_submit_verification($saved['review_status'] ?? null)) {
            $conn->rollback();
            return [false, 'You can resubmit your Business Profile only after an admin rejects it.'];
        }
        $previousFile = $saved['registration_file'] ?? null;
        $file = null;
        if ($ownerType === 'registered') {
            if ($upload) {
                $file = mh_store_verification_file($conn, $userId, $upload);
            } elseif (($saved['registration_number'] ?? '') === $details['registration_number']
                && mh_has_verification_file($conn, $userId, $previousFile)) {
                $file = $previousFile;
            } else {
                $conn->rollback();
                return [false, 'Upload the registration document for this SSM number.'];
            }
        }

        mh_verification_query($conn, "INSERT INTO owner_business
            (user_id, business_name, registration_number, business_type, contact_person, business_phone, business_email,
             business_address, business_website, owner_type, registration_file, review_status, review_revision, submitted_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 1, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE business_name=VALUES(business_name), registration_number=VALUES(registration_number),
                business_type=VALUES(business_type), contact_person=VALUES(contact_person), business_phone=VALUES(business_phone),
                business_email=VALUES(business_email), business_address=VALUES(business_address), business_website=VALUES(business_website),
                owner_type=VALUES(owner_type), registration_file=VALUES(registration_file),
                review_status='pending', review_revision=review_revision+1, submitted_at=CURRENT_TIMESTAMP,
                reviewed_at=NULL, reviewed_by=NULL, review_note=NULL",
            'issssssssss', $userId, $details['business_name'], $details['registration_number'],
            $details['business_type'], $details['contact_person'], $details['business_phone'], $details['business_email'],
            $details['business_address'], $details['business_website'], $ownerType, $file)->close();
        if ($file !== $previousFile) {
            mh_delete_verification_file($conn, $userId, $previousFile);
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('MyHome business profile submission failed. Error code: ' . $e->getCode());
        return [false, 'The business profile could not be submitted. Please try again.'];
    }
    return [true, 'Business profile submitted for admin review.'];
}
