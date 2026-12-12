<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/site_url.php';
require_once __DIR__ . '/business_profile.php';
require_once __DIR__ . '/profile_identity.php';
require_once __DIR__ . '/property_publication.php';

function mh_admin_user(): array
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . myhome_url('auth/login.php?admin=1'));
        exit;
    }
    $admin = user('admin');
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    return $admin;
}

function mh_admin_review_query(mysqli $conn, string $type): array
{
    if ($type === 'property') {
        $active = mh_accommodation_has_deleted_at($conn) ? ' AND a.deleted_at IS NULL' : '';
        return ['mh_property_verification', 'review_status', 'evidence_file', 'accommodation_id',
            'JOIN accommodations a ON a.accommodation_id=r.accommodation_id JOIN users u ON u.user_id=a.owner_id',
            "u.role='owner'$active", 'a.accommodation_name', 'a.address'];
    }
    $users = 'JOIN users u ON u.user_id=r.user_id';
    return $type === 'business'
        ? ['owner_business', 'review_status', 'review_revision', 'user_id', $users, "u.role='owner'", 'r.business_name', "''"]
        : ['identity_verifications', 'status', 'front_file', 'user_id', $users, "u.role IN ('owner','customer')", "''", "''"];
}

function mh_admin_review_scope(string $statusColumn, string $roles, string $status, array $filters): array
{
    $where = ["r.$statusColumn IS NOT NULL", $roles, 'u.email_verified=1'];
    $types = '';
    $params = [];
    if ($status !== 'all') {
        $where[] = "r.$statusColumn=?";
        $types .= 's';
        $params[] = $status;
    }
    if (isset($filters['role'])) {
        $where[] = 'u.role=?';
        $types .= 's';
        $params[] = $filters['role'];
    }
    if (isset($filters['date'])) {
        $where[] = 'r.submitted_at>=? AND r.submitted_at<DATE_ADD(?, INTERVAL 1 DAY)';
        $types .= 'ss';
        $params[] = $filters['date'];
        $params[] = $filters['date'];
    }

    return [$where, $types, $params];
}

function mh_admin_escape_review_term(string $term): string
{
    return strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
}

function mh_admin_review_list(mysqli $conn, string $type, string $status, int $offset, array $filters = []): array
{
    [$table, $statusColumn, , $id, $joins, $roles, $name] = mh_admin_review_query($conn, $type);
    [$where, $types, $params] = mh_admin_review_scope($statusColumn, $roles, $status, $filters);
    if (($filters['q'] ?? '') !== '') {
        $pattern = '%' . mh_admin_escape_review_term($filters['q']) . '%';
        $matches = ["u.full_name LIKE ? ESCAPE '!'"];
        if ($type !== 'identity') {
            $matches[] = "$name LIKE ? ESCAPE '!'";
        }
        if ($type !== 'property') {
            $active = mh_accommodation_has_deleted_at($conn) ? ' AND a.deleted_at IS NULL' : '';
            $matches[] = "EXISTS (SELECT 1 FROM accommodations a WHERE a.owner_id=u.user_id
                AND a.accommodation_name LIKE ? ESCAPE '!'$active)";
        }
        $where[] = '(' . implode(' OR ', $matches) . ')';
        $types .= str_repeat('s', count($matches));
        array_push($params, ...array_fill(0, count($matches), $pattern));
    }
    $whereSql = implode(' AND ', $where);
    $params[] = $offset;
    $stmt = mh_verification_query($conn, "SELECT r.$id AS record_id, r.submitted_at, u.full_name, u.role,
            r.$statusColumn AS decision_status, $name AS subject_name
        FROM $table r $joins WHERE $whereSql
        ORDER BY r.submitted_at DESC, r.$id DESC LIMIT 21 OFFSET ?", $types . 'i', ...$params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function mh_admin_review_suggestions(mysqli $conn, string $type, string $status, array $filters): array
{
    [$table, $statusColumn, , , $joins, $roles, $name] = mh_admin_review_query($conn, $type);
    [$where, $types, $params] = mh_admin_review_scope($statusColumn, $roles, $status, $filters);
    $whereSql = implode(' AND ', $where);
    $sources = ["SELECT full_name AS name, 'User' AS kind, role, '' AS holder FROM eligible"];
    if ($type === 'business') {
        $sources[] = "SELECT subject_name, 'Business profile', role, full_name FROM eligible";
    }
    if ($type === 'property') {
        $sources[] = "SELECT subject_name, 'Accommodation', role, full_name FROM eligible";
    } else {
        $active = mh_accommodation_has_deleted_at($conn) ? ' WHERE a.deleted_at IS NULL' : '';
        $sources[] = "SELECT a.accommodation_name, 'Accommodation', e.role, e.full_name
            FROM eligible e JOIN accommodations a ON a.owner_id=e.account_id$active";
    }
    $union = implode(' UNION ', $sources);
    $term = mh_admin_escape_review_term($filters['q'] ?? '');
    array_push($params, '%' . $term . '%', $term . '%');
    $stmt = mh_verification_query($conn, "WITH eligible AS (
            SELECT DISTINCT u.user_id AS account_id, u.full_name, u.role, $name AS subject_name
            FROM $table r $joins WHERE $whereSql
        )
        SELECT name, kind, role, holder FROM ($union) AS suggestions
        WHERE name<>'' AND name LIKE ? ESCAPE '!'
        ORDER BY (name LIKE ? ESCAPE '!') DESC, name, kind, role, holder
        LIMIT 12", $types . 'ss', ...$params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return array_map(static function (array $row): array {
        $role = $row['role'] === 'owner' ? 'Property Owner' : 'Guest';
        $details = $row['holder'] === '' ? $role : $role . ' ' . $row['holder'];
        return ['name' => $row['name'], 'details' => $row['kind'] . ' · ' . $details];
    }, $rows);
}

function mh_admin_review_record(mysqli $conn, string $type, int $id): ?array
{
    [$table, $statusColumn, $version, $idColumn, $joins, $roles, $name, $address] = mh_admin_review_query($conn, $type);
    return mh_verification_row($conn, "SELECT r.*, r.$idColumn AS record_id, r.$statusColumn AS decision_status,
            r.$version AS submission_version, u.user_id AS account_id, u.full_name, u.role, u.email,
            $name AS subject_name, $address AS current_address
        FROM $table r $joins WHERE r.$idColumn=? AND r.$statusColumn IS NOT NULL AND $roles AND u.email_verified=1", 'i', $id);
}

function mh_admin_document_columns(string $type): array
{
    return match ($type) {
        'identity' => ['front_file' => 'IC front', 'back_file' => 'IC back'],
        'property' => ['evidence_file' => 'Property evidence'],
        default => ['registration_file' => 'Business registration document'],
    };
}

function mh_admin_can_view_document(mysqli $conn, int $userId, ?string $filename): bool
{
    if (mh_has_verification_file($conn, $userId, $filename)) {
        return true;
    }
    $path = $filename ? mh_identity_document_path($filename) : null;
    return $path !== null && is_file($path) && is_readable($path);
}

function mh_admin_review_history(mysqli $conn, string $type, int $id): array
{
    $stmt = mh_verification_query($conn, 'SELECT review_status,review_note,reviewed_at
        FROM mh_verification_decisions WHERE review_type=? AND record_id=? ORDER BY decision_id DESC LIMIT 20', 'si', $type, $id);
    $results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $results;
}

function mh_admin_can_reject_stale_approval(mysqli $conn, string $type, array $record): bool
{
    if ($record['decision_status'] !== 'approved') {
        return false;
    }
    if ($type === 'property') {
        return $record['submitted_address'] !== $record['current_address'];
    }
    return $type === 'business' && $record['owner_type'] === 'registered'
        && !mh_has_verification_file($conn, (int)$record['account_id'], $record['registration_file']);
}

function mh_admin_review_save(mysqli $conn, string $type, array $record, int $adminId): array
{
    $version = $_POST['version'] ?? null;
    $stale = 'This submission changed or was already reviewed. Open the latest submission to continue.';
    $decision = $_POST['decision'] ?? null;
    $rejectStale = $decision === 'reject' && mh_admin_can_reject_stale_approval($conn, $type, $record);
    if ((!$rejectStale && $record['decision_status'] !== 'pending') || $version !== (string)$record['submission_version']) {
        return [false, $stale];
    }

    $note = trim(is_string($_POST['review_note'] ?? null) ? $_POST['review_note'] : '');
    if (!in_array($decision, ['approve', 'reject'], true)) {
        return [false, 'Choose Approve or Reject.'];
    }
    if (($decision === 'reject' && $note === '') || mb_strlen($note) > 500) {
        return [false, 'Enter a rejection reason of up to 500 characters.'];
    }
    if ($decision === 'approve') {
        if ($type === 'property' && $record['submitted_address'] !== $record['current_address']) {
            return [false, 'The property address changed. Request evidence for the current address.'];
        }
        if ($type !== 'business' || $record['owner_type'] === 'registered') {
            foreach (mh_admin_document_columns($type) as $column => $label) {
                if (!mh_admin_can_view_document($conn, (int)$record['account_id'], $record[$column])) {
                    return [false, $label . ' must be available for approval.'];
                }
            }
        }
    }

    [$table, $statusColumn, $versionColumn, $id, $joins, $roles] = mh_admin_review_query($conn, $type);
    $status = $decision === 'reject' ? 'rejected' : ($type === 'identity' ? 'verified' : 'approved');
    $note = $decision === 'reject' ? $note : null;
    $addressCheck = $type === 'property' && $decision === 'approve' ? ' AND BINARY a.address=BINARY r.submitted_address' : '';
    if ($rejectStale) {
        $addressCheck = $type === 'property'
            ? ' AND BINARY a.address<>BINARY r.submitted_address'
            : " AND r.owner_type='registered' AND NOT EXISTS (
                SELECT 1 FROM mh_verification_files f WHERE f.user_id=r.user_id AND f.file_id=r.registration_file)";
    }
    $expectedStatus = $rejectStale ? 'approved' : 'pending';
    $recordId = (int)$record['record_id'];
    $userId = (int)$record['account_id'];
    try {
        $conn->begin_transaction();
        if (!mh_lock_verification_account($conn, $userId)) {
            $conn->rollback();
            return [false, $stale];
        }
        $stmt = mh_verification_query($conn, "UPDATE $table r $joins
            SET r.$statusColumn=?, r.review_note=?, r.reviewed_at=CURRENT_TIMESTAMP, r.reviewed_by=?
            WHERE r.$id=? AND r.$statusColumn=? AND r.$versionColumn=? AND $roles AND u.email_verified=1$addressCheck",
            'ssiiss', $status, $note, $adminId, $recordId, $expectedStatus, $version);
        $updated = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$updated) {
            $conn->rollback();
            return [false, $stale];
        }
        mh_verification_query($conn, 'INSERT INTO mh_verification_decisions
            (review_type,record_id,user_id,reviewed_by,review_status,review_note) VALUES (?,?,?,?,?,?)',
            'siiiss', $type, $recordId, $userId, $adminId, $status, $note)->close();
        if ($decision === 'approve' && $record['role'] === 'owner') {
            mh_publish_approved_requests($conn, $userId);
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('MyHome verification decision failed. Error code: ' . $e->getCode());
        return [false, 'Could not save the decision. Please try again.'];
    }
    return [true, $decision === 'approve' ? 'Submission approved.' : 'Submission rejected. The account holder can see your feedback.'];
}
