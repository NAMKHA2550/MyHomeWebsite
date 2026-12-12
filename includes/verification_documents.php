<?php

function mh_verification_query(mysqli $conn, string $sql, string $types, mixed ...$parameters): mysqli_stmt
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$parameters);
    $stmt->execute();
    return $stmt;
}

function mh_verification_row(mysqli $conn, string $sql, string $types, mixed ...$parameters): ?array
{
    $stmt = mh_verification_query($conn, $sql, $types, ...$parameters);
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

function mh_verification_upload(string $field, bool $allowPdf): array
{
    $file = $_FILES[$field] ?? [];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || $file['size'] <= 0
        || $file['size'] > 2000000 || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'Each document must be 2 MB or smaller.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
    if ($allowPdf) {
        $extensions['application/pdf'] = 'pdf';
    }
    if (!isset($extensions[$mime]) || ($mime !== 'application/pdf' && !@getimagesize($file['tmp_name']))) {
        return [null, $allowPdf ? 'Choose a valid JPG, PNG or PDF document.' : 'Choose a valid JPG or PNG image.'];
    }
    $contents = file_get_contents($file['tmp_name']);
    if ($contents === false) {
        return [null, 'The uploaded file could not be read.'];
    }
    return [[bin2hex(random_bytes(20)) . '.' . $extensions[$mime], $mime, $contents], null];
}

function mh_store_verification_file(mysqli $conn, int $userId, array $upload): string
{
    [$id, $mime, $contents] = $upload;
    mh_verification_query($conn, 'INSERT INTO mh_verification_files (file_id,user_id,mime_type,contents) VALUES (?,?,?,?)',
        'siss', $id, $userId, $mime, $contents)->close();
    return $id;
}

function mh_delete_verification_file(mysqli $conn, int $userId, ?string $id): void
{
    if ($id !== null) {
        mh_verification_query($conn, 'DELETE FROM mh_verification_files WHERE user_id=? AND file_id=?', 'is', $userId, $id)->close();
    }
}

function mh_has_verification_file(mysqli $conn, int $userId, ?string $id): bool
{
    return $id !== null && mh_verification_row($conn,
        'SELECT file_id FROM mh_verification_files WHERE user_id=? AND file_id=?', 'is', $userId, $id) !== null;
}
