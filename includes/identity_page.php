<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/profile_identity.php';

if (!in_array($role ?? '', ['owner', 'customer'], true)) {
    http_response_code(404);
    exit;
}

$u = user($role);
$setup = isset($_GET['setup']) || isset($_POST['setup']);
$nextPage = $role === 'owner' ? 'welcome.php' : 'dashboard.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    [$saved, $feedback] = mh_profile_identity_submit($conn, (int)$u['user_id']);
    if ($saved) {
        if ($setup) {
            header('Location: ' . $nextPage, true, 303);
        } else {
            $_SESSION['identity_profile_message'] = $feedback;
            header('Location: profile.php#identity-verification', true, 303);
        }
        exit;
    }
    $error = $feedback;
} elseif (!$setup) {
    header('Location: profile.php#identity-verification');
    exit;
}

$identity = mh_profile_identity_status($conn, (int)$u['user_id']);
begin_page('Identity verification', $role, $u);
?>
<section class="unified-profile-card">
    <h2>Verify your identity</h2>
    <?php if ($error): ?><div class="error" role="alert"><?= esc($error) ?></div><?php endif; ?>
    <?php mh_render_identity_form($identity, $setup); ?>
    <?php if ($setup): ?><p><a class="button secondary" href="<?= esc($nextPage) ?>">Skip for now</a></p><?php endif; ?>
</section>
<?php end_page(); ?>
