<?php
require_once __DIR__ . '/account_deletion.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/password_visibility.php';
require_once __DIR__ . '/owner_listing_pause.php';

header('Cache-Control: private, no-store');
$accountType = $role === 'owner' ? 'Owner' : 'Guest';
$actionLabel = 'Deactivate';
$confirmationWord = 'DEACTIVATE';
$column = mh_account_deactivation_column($role);
if (($_SESSION['account_deleted_notice'] ?? '') === $role) {
    unset($_SESSION['account_deleted_notice']);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Account deactivated | MyHome</title>
        <style>
            * { box-sizing: border-box; }
            body {
                min-height: 100vh;
                margin: 0;
                padding: clamp(1rem, 3vw, 2rem);
                display: grid;
                grid-template-rows: auto 1fr;
                gap: 2rem;
                background: #29394f url('../assets/approved-kinabalu-summit.png') center / cover no-repeat;
                color: #29394f;
                font: 1rem/1.55 Inter, Arial, sans-serif;
            }
            header {
                padding: .85rem 1.4rem;
                border: 1px solid #ffffff44;
                border-radius: 1.5rem;
                background: #29394f;
            }
            .brand {
                display: inline-flex;
                align-items: center;
                gap: .55rem;
                color: #fff;
                font: 700 1.65rem Georgia, serif;
                text-decoration: none;
            }
            .brand img { width: 1.65rem; height: 1.65rem; }
            main {
                align-self: center;
                justify-self: center;
                width: min(100%, 34rem);
                padding: clamp(1.5rem, 5vw, 2.75rem);
                border: 1px solid #fff;
                border-radius: 1.5rem;
                background: linear-gradient(145deg, #f7faff, #e1eaf5);
                box-shadow: 0 1rem 3rem #14263b50;
                text-align: center;
            }
            .confirmation-mark {
                display: grid;
                place-items: center;
                width: 3rem;
                height: 3rem;
                margin: 0 auto 1rem;
                border-radius: 50%;
                background: #dcefe7;
                color: #205644;
                font-size: 1.6rem;
            }
            h1 { margin: 0; font: 700 clamp(1.7rem, 5vw, 2.25rem)/1.2 Georgia, serif; }
            p { margin: .9rem 0 1.5rem; }
            .return-link {
                display: inline-block;
                padding: .7rem 1.4rem;
                border-radius: 999px;
                background: #29394f;
                color: #fff;
                font-weight: 700;
                text-decoration: none;
            }
            .return-link:hover { background: #40536b; }
            a:focus-visible { outline: 3px solid #71859d; outline-offset: 4px; }
        </style>
    </head>
    <body>
        <header>
            <a class="brand" href="../index.php"><img src="../assets/images/myhome-mark.svg" alt="">MyHome</a>
        </header>
        <main>
            <span class="confirmation-mark" aria-hidden="true">✓</span>
            <h1>Your <?= esc(strtolower($accountType)) ?> account has been deactivated.</h1>
            <p>You have been signed out. You can sign in and verify your email to reactivate within one year.</p>
            <a class="return-link" href="../auth/login.php">Sign in to reactivate</a>
            <a class="return-link" href="../index.php">Return to MyHome</a>
        </main>
    </body>
    </html>
    <?php
    exit;
}

$account = user($role);
$id = (int)$account['user_id'];
$error = '';
$migration = $role === 'owner' ? 'MYHOME_OWNER_DEACTIVATION.sql' : 'MYHOME_GUEST_DEACTIVATION.sql';
$blocks = array_key_exists($column, $account)
    ? null
    : ["Account deactivation is unavailable. Import sql/$migration to enable it."];
if ($blocks === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $password = $_POST['current_password'] ?? null;
    $attempts = $_SESSION['account_delete_attempts'] ?? [];
    if (time() >= ($attempts['retry_after'] ?? 0)) $attempts = [];

    if (($_POST['confirm_delete'] ?? '') !== $confirmationWord) {
        $error = "Type $confirmationWord to confirm.";
    } elseif (!is_string($password) || $password === '' || strlen($password) > 4096) {
        $error = 'Enter your current password.';
    } elseif (($attempts['count'] ?? 0) >= 5) {
        $error = 'Too many password attempts. Try again in 5 minutes.';
    } else {
        $transaction = false;
        try {
            if ($role === 'customer' && !mh_lock_guest_checkout($conn, $id)) {
                throw new RuntimeException('A checkout is being processed. Please try again.');
            }
            $conn->begin_transaction();
            $transaction = true;
            $record = stay_rows('SELECT * FROM users WHERE user_id=? AND role=? FOR UPDATE', 'is', [$id, $role])[0] ?? null;
            if (!$record || mh_guest_account_deleted($record) || mh_account_deactivated($record)
                || !password_verify($password, $record['password'])) {
                $_SESSION['account_delete_attempts'] = ['count' => ($attempts['count'] ?? 0) + 1, 'retry_after' => time() + 300];
                $error = 'The current password is incorrect.';
            } else {
                unset($_SESSION['account_delete_attempts']);
                if ($role === 'owner') {
                    stay_rows('SELECT accommodation_id FROM accommodations WHERE owner_id=? FOR UPDATE', 'i', [$id]);
                }
                $blocks = mh_account_deletion_blocks($id, $role, true);
                if ($blocks) {
                    // Persist any payment expirations reconciled by the eligibility check.
                    $conn->commit();
                    $transaction = false;
                } else {
                    if ($role === 'owner') {
                        mh_pause_owner_listings($conn, $id);
                    }
                    stay_execute("UPDATE users SET $column=UTC_TIMESTAMP() WHERE user_id=?", 'i', [$id]);
                    $conn->commit();
                    $transaction = false;
                    $_SESSION = [];
                    session_regenerate_id(true);
                    $_SESSION['account_deleted_notice'] = $role;
                    header('Location: delete_account.php', true, 303);
                    exit;
                }
            }
        } catch (mysqli_sql_exception $e) {
            error_log('Account deletion: ' . $e->getMessage());
            $error = 'Couldn’t ' . strtolower($actionLabel) . ' your account. Please try again.';
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        } finally {
            if ($transaction) $conn->rollback();
        }
    }
}
if ($blocks === null) {
    try {
        $blocks = mh_account_deletion_blocks($id, $role);
    } catch (Throwable $e) {
        error_log('Account deletion eligibility: ' . $e->getMessage());
        $error = 'Couldn’t check your bookings and payments. Please try again.';
    }
}

begin_page("$actionLabel account", $role, $account);
?>
<link rel="stylesheet" href="../css/account-deletion.css?v=20261212">
<?php mh_password_visibility_assets(); ?>
<section class="panel danger account-deletion-panel">
    <h2><?= esc("$actionLabel $accountType Account") ?></h2>
    <?php if ($error): ?><p class="account-deletion-error" role="alert"><?= esc($error) ?></p><?php endif; ?>
    <?php if ($blocks): ?>
        <?php foreach ($blocks as $block): ?><p><?= esc($block) ?></p><?php endforeach; ?>
        <a class="button" href="history.php"><?= $role === 'owner' ? 'View Reservations' : 'View My Bookings' ?></a>
        <a class="button secondary" href="<?= $role === 'owner' ? 'invoices.php' : 'payments.php' ?>">View Payments</a>
    <?php elseif ($blocks === []): ?>
        <p>Deactivation signs you out and pauses account access. For one year, you can sign in to reactivate using a code sent to your email.</p>
        <?php if ($role === 'owner'): ?>
            <p>Your available listings will be paused until you reactivate. After one year, MyHome closes the account and removes your sign-in and personal profile details. Guest booking and payment history is kept.</p>
        <?php else: ?>
            <p>If you leave your account deactivated, MyHome permanently deletes it and its records after one year.</p>
        <?php endif; ?>
        <form method="post" class="account-deletion-form">
            <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
            <div>
                <label for="current-password">Confirm your password</label>
                <div class="mh-password-field">
                    <input type="password" id="current-password" name="current_password" autocomplete="current-password" required>
                    <?php mh_password_toggle('current-password', 'password'); ?>
                </div>
            </div>
            <div>
                <label for="confirm-delete">Type <?= esc($confirmationWord) ?> to confirm</label>
                <input type="text" id="confirm-delete" name="confirm_delete" autocomplete="off" spellcheck="false" required>
            </div>
            <button type="submit" class="account-deletion-submit"><?= esc("$actionLabel $accountType Account") ?></button>
        </form>
    <?php endif; ?>
    <p class="account-deletion-back"><a href="settings.php#<?= $role === 'owner' ? 'account' : 'security' ?>">← Back to Settings</a></p>
</section>
<?php end_page(); ?>
