<?php
require_once __DIR__ . '/../includes/admin_review.php';

$admin = mh_admin_user();
$sections = ['identity' => 'IC Verification', 'business' => 'Business Profiles', 'property' => 'Property Evidence'];
$type = $_GET['type'] ?? 'identity';
if (!is_string($type) || !isset($sections[$type])) {
    $type = 'identity';
}
$approvedStatus = $type === 'identity' ? 'verified' : 'approved';
$statuses = ['all', 'pending', $approvedStatus, 'rejected'];
$status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : 'pending';
$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 150, 'UTF-8') : '';
$role = in_array($_GET['role'] ?? '', ['owner', 'customer'], true) ? $_GET['role'] : '';
$date = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $dateParts)
    || !checkdate((int)$dateParts[2], (int)$dateParts[3], (int)$dateParts[1])
    || (int)$dateParts[1] < 1000 || $date === '9999-12-31') {
    $date = '';
}
$filters = array_filter(['q' => $q, 'role' => $role, 'date' => $date], static fn(string $value): bool => $value !== '');
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['suggest'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(mh_admin_review_suggestions($conn, $type, $status, $filters), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$reviewUrl = static fn(string $sectionType, string $statusFilter, int $pageNumber = 1): string =>
    'dashboard.php?' . http_build_query(['type' => $sectionType, 'status' => $statusFilter, 'page' => $pageNumber] + $filters);
$record = $userId ? mh_admin_review_record($conn, $type, $userId) : null;
$queueUrl = $reviewUrl($type, $status, $page);
$message = $_SESSION['review_message'] ?? '';
unset($_SESSION['review_message']);
$error = '';

if (isset($_GET['id']) && !$record) {
    http_response_code(404);
    $error = 'This submission is no longer available.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    if ($record) {
        [$saved, $feedback] = mh_admin_review_save($conn, $type, $record, (int)$admin['user_id']);
        if ($saved) {
            $_SESSION['review_message'] = $feedback;
            header('Location: ' . $queueUrl . '&id=' . $userId, true, 303);
            exit;
        }
        $error = $feedback;
    } elseif (!$error) {
        http_response_code(400);
        $error = 'Select a submission before making a decision.';
    }
}

$rows = $record ? [] : mh_admin_review_list($conn, $type, $status, ($page - 1) * 20, $filters);
$section = $sections[$type];
$history = $record ? mh_admin_review_history($conn, $type, $userId) : [];
$roleLabel = static fn(string $role): string => $role === 'owner' ? 'Property Owner' : 'Guest';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verification Review | MyHome Admin</title>
    <link rel="stylesheet" href="../css/admin-review.css?v=20261212-suggestions">
    <script src="../js/accommodation-name-search.js?v=20261212-admin" defer></script>
</head>
<body>
<header class="admin-header">
    <a class="admin-brand" href="dashboard.php"><img src="../assets/images/myhome-mark.svg" alt="">MyHome</a>
    <span>Admin</span>
    <a href="../auth/logout.php" class="admin-sign-out">Log out</a>
</header>
<main>
    <h1>Verification Review</h1>
    <nav class="admin-tabs" aria-label="Review type">
        <?php foreach ($sections as $key => $label): ?>
            <a href="<?= esc($reviewUrl($key, match ($status) {
                'approved', 'verified' => $key === 'identity' ? 'verified' : 'approved',
                default => $status,
            })) ?>" <?= $type === $key ? 'aria-current="page"' : '' ?>><?= esc($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($message): ?><p class="admin-notice" role="status"><?= esc($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="admin-error" role="alert"><?= esc($error) ?></p><?php endif; ?>

    <?php if (!$record): ?>
        <section class="admin-panel admin-workspace">
            <h2><?= esc($section) ?></h2>
            <form method="get" action="dashboard.php" class="admin-card admin-search" aria-label="Search submissions">
                <input type="hidden" name="type" value="<?= esc($type) ?>">
                <input type="hidden" name="status" value="<?= esc($status) ?>">
                <div class="admin-search-name">
                    <label for="search-name">Accommodation, business or user name</label>
                    <div class="admin-search-combobox">
                        <input id="search-name" type="search" name="q" maxlength="150" value="<?= esc($q) ?>" autocomplete="off"
                            data-name-suggestions="admin-name-suggestions" data-name-endpoint="dashboard.php"
                            data-name-show-all="Show all submissions" data-name-submit-on-select="false">
                        <button type="button" class="admin-search-clear-name" data-name-clear aria-label="Clear name" hidden>×</button>
                        <button type="button" class="mh-name-search-toggle" aria-label="Show name suggestions" hidden></button>
                        <ul id="admin-name-suggestions" class="admin-name-suggestions" role="listbox" aria-label="Name suggestions" hidden></ul>
                    </div>
                </div>
                <label for="search-role">User type
                    <select id="search-role" name="role">
                        <option value="">All user types</option>
                        <option value="customer" <?= $role === 'customer' ? 'selected' : '' ?>>Guest</option>
                        <option value="owner" <?= $role === 'owner' ? 'selected' : '' ?>>Property Owner</option>
                    </select>
                </label>
                <label for="search-date">Submission date
                    <input id="search-date" type="date" name="date" value="<?= esc($date) ?>">
                </label>
                <div class="admin-search-actions">
                    <button type="submit">Search</button>
                    <?php if ($filters): ?>
                        <a href="<?= esc('dashboard.php?' . http_build_query(['type' => $type, 'status' => $status])) ?>">Clear</a>
                    <?php endif; ?>
                </div>
            </form>
            <nav class="admin-filters" aria-label="Review status">
                <?php foreach ($statuses as $filter): ?>
                    <a href="<?= esc($reviewUrl($type, $filter)) ?>" <?= $status === $filter ? 'aria-current="page"' : '' ?>>
                        <?= esc($filter === 'all' ? 'All statuses' : mh_review_status_label($filter)) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <?php if (!$rows): ?>
                <p class="admin-card admin-empty"><?= $filters ? 'No submissions match your search.' : 'No submissions with this status.' ?></p>
            <?php else: ?>
                <div class="admin-card admin-table-scroll" tabindex="0" role="region" aria-label="<?= esc($section) ?> submissions">
                    <table>
                        <thead><tr>
                            <th scope="col">Account holder</th>
                            <th scope="col">Role</th>
                            <?php if ($type !== 'identity'): ?><th scope="col">Submission</th><?php endif; ?>
                            <th scope="col">Submitted</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach (array_slice($rows, 0, 20) as $row): ?>
                            <tr>
                                <td><?= esc($row['full_name']) ?></td>
                                <td><?= esc($roleLabel($row['role'])) ?></td>
                                <?php if ($type !== 'identity'): ?><td><?= esc($row['subject_name']) ?></td><?php endif; ?>
                                <td><?= esc($row['submitted_at']) ?></td>
                                <td><span class="admin-review-status" data-status="<?= esc($row['decision_status']) ?>"><?= esc(mh_review_status_label($row['decision_status'])) ?></span></td>
                                <td><a href="<?= esc($queueUrl . '&id=' . (int)$row['record_id']) ?>" aria-label="Open submission from <?= esc($row['full_name']) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if ($page > 1 || count($rows) > 20): ?>
                <nav class="admin-filters" aria-label="Submission pages">
                    <?php if ($page > 1): ?><a href="<?= esc($reviewUrl($type, $status, $page - 1)) ?>">Previous page</a><?php endif; ?>
                    <?php if (count($rows) > 20): ?><a href="<?= esc($reviewUrl($type, $status, $page + 1)) ?>">Next page</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <p class="admin-back"><a href="<?= esc($queueUrl) ?>">Back to <?= esc($section) ?></a></p>
        <article class="admin-workspace admin-detail" aria-labelledby="submission-title">
            <header class="admin-card admin-summary">
                <div>
                    <h2 id="submission-title"><?= esc($type === 'identity' ? 'IC submission' : $record['subject_name']) ?></h2>
                    <p class="admin-review-status" data-status="<?= esc($record['decision_status']) ?>"><?= esc(mh_review_status_label($record['decision_status'])) ?></p>
                </div>
                <dl class="admin-dates">
                    <div><dt>Submitted</dt><dd><?= esc($record['submitted_at']) ?></dd></div>
                    <?php if ($record['reviewed_at']): ?>
                        <div><dt>Reviewed</dt><dd><?= esc($record['reviewed_at']) ?></dd></div>
                    <?php endif; ?>
                </dl>
            </header>

            <div class="admin-detail-columns">
                <section class="admin-card">
                    <h3>Account details</h3>
                    <dl class="admin-details">
                        <div><dt>Account holder</dt><dd><?= esc($record['full_name']) ?></dd></div>
                        <div><dt>Role</dt><dd><?= esc($roleLabel($record['role'])) ?></dd></div>
                        <div class="admin-field-wide"><dt>Account email</dt><dd><?= esc($record['email']) ?></dd></div>
                    </dl>
                </section>
                <section class="admin-card">
                    <h3><?= esc(match ($type) {
                        'business' => 'Business details',
                        'property' => 'Property details',
                        default => 'Identity details',
                    }) ?></h3>
                    <dl class="admin-details">
                        <?php if ($type === 'business'): ?>
                            <div><dt>Host type</dt><dd><?= $record['owner_type'] === 'individual' ? 'Individual host' : 'Registered business' ?></dd></div>
                            <?php foreach (mh_business_profile_fields() as $field => [$label]): ?>
                                <div<?= $field === 'business_address' ? ' class="admin-field-wide"' : '' ?>><dt><?= esc($label) ?></dt><dd><?= nl2br(esc($record[$field] ?: '—'), false) ?></dd></div>
                            <?php endforeach; ?>
                        <?php elseif ($type === 'property'): ?>
                            <div><dt>Evidence type</dt><dd><?= $record['evidence_type'] === 'ownership' ? 'Proof of ownership' : 'Signed authorization' ?></dd></div>
                            <div><dt>Submitted address</dt><dd><?= esc($record['submitted_address']) ?></dd></div>
                            <?php if ($record['submitted_address'] !== $record['current_address']): ?>
                                <div class="admin-field-wide"><dt>Current address</dt><dd><?= esc($record['current_address']) ?></dd></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="admin-field-wide"><dt>IC number</dt><dd><?= esc($record['ic_number']) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                </section>
            </div>

            <?php if ($type !== 'business' || $record['owner_type'] === 'registered'): ?>
                <section class="admin-card">
                    <h3>Supporting documents</h3>
                    <div class="admin-documents">
                        <?php foreach (mh_admin_document_columns($type) as $column => $label): ?>
                            <section>
                                <h4><?= esc($label) ?></h4>
                                <?php if (mh_admin_can_view_document($conn, (int)$record['account_id'], $record[$column])): ?>
                                    <?php $url = 'identity_document.php?' . http_build_query(['type' => $type, 'id' => $userId,
                                        'version' => $record['submission_version'], 'document' => $column]); ?>
                                    <a class="<?= $type === 'identity' ? 'admin-document-preview' : 'admin-pill' ?>" href="<?= esc($url) ?>" target="_blank" rel="noopener noreferrer">
                                        <?php if ($type === 'identity'): ?>
                                            <img src="<?= esc($url) ?>" alt="Open <?= esc($label) ?> image in a new tab">
                                        <?php else: ?>
                                            Open <?= esc(strtolower($label)) ?>
                                        <?php endif; ?>
                                    </a>
                                <?php else: ?>
                                    <p>Document unavailable. Ask the account holder to submit it again.</p>
                                <?php endif; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($record['review_note']): ?>
                <section class="admin-card admin-rejection">
                    <h3>Rejection reason</h3>
                    <p><?= nl2br(esc($record['review_note']), false) ?></p>
                </section>
            <?php endif; ?>
            <?php if ($record['decision_status'] === 'pending' || mh_admin_can_reject_stale_approval($conn, $type, $record)): ?>
                <form method="post" action="<?= esc($queueUrl . '&id=' . $userId) ?>" class="admin-card admin-decision">
                    <h3>Review decision</h3>
                    <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
                    <input type="hidden" name="version" value="<?= esc($record['submission_version']) ?>">
                    <label for="review-note">Reason for rejection</label>
                    <textarea id="review-note" name="review_note" rows="3" maxlength="500" aria-describedby="review-note-help"></textarea>
                    <p id="review-note-help">Required when rejecting. The account holder will see this reason.</p>
                    <div class="admin-actions">
                        <?php if ($record['decision_status'] === 'pending'): ?>
                            <button type="submit" name="decision" value="approve">Approve</button>
                        <?php endif; ?>
                        <button type="submit" name="decision" value="reject" class="admin-secondary">Reject</button>
                    </div>
                </form>
            <?php endif; ?>
            <section class="admin-card">
                <h3>Review history</h3>
                <?php if ($history): ?>
                    <ol class="admin-history">
                        <?php foreach ($history as $entry): ?>
                            <li>
                                <div class="admin-history-heading">
                                    <span class="admin-review-status" data-status="<?= esc($entry['review_status']) ?>"><?= esc(mh_review_status_label($entry['review_status'])) ?></span>
                                    <span><?= esc($entry['reviewed_at']) ?></span>
                                </div>
                                <?php if ($entry['review_note']): ?><p><?= nl2br(esc($entry['review_note']), false) ?></p><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php else: ?>
                    <p class="admin-empty">No review decisions yet.</p>
                <?php endif; ?>
            </section>
        </article>
    <?php endif; ?>
</main>
</body>
</html>
