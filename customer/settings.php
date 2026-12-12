<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/guest_preferences.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['display_currency'] ?? null) === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    $currency = mh_guest_preferences_for_session()['currency'] ?? '';
    if (!in_array($currency, ['MYR', 'USD', 'SGD', 'CNY', 'EUR', 'GBP'], true)) {
        echo '{}';
        exit;
    }
    echo json_encode(['currency' => $currency, 'account' => (int)$_SESSION['user_id']]);
    exit;
}

require_once __DIR__ . '/../includes/layout.php';
$u = user('customer');
$uid = (int)$u['user_id'];
$message = $_SESSION['guest_settings_notice'] ?? '';
unset($_SESSION['guest_settings_notice']);
$error = '';

$defaults = mh_guest_defaults();
$preferences = [
    'currency' => ['MYR', 'USD', 'SGD', 'CNY', 'EUR', 'GBP'],
    'date_format' => ['DD/MM/YYYY', 'YYYY-MM-DD', 'MM/DD/YYYY'],
    'time_format' => ['12', '24'],
];
$toggles = ['booking_reminders', 'checkin_reminders', 'payment_alerts', 'message_alerts', 'review_reminders'];

$prefs = $defaults;
$tableReady = false;
try {
    $conn->query("CREATE TABLE IF NOT EXISTS customer_portal_preferences (
        customer_id INT NOT NULL PRIMARY KEY,
        theme VARCHAR(12) NOT NULL DEFAULT 'light',
        language VARCHAR(12) NOT NULL DEFAULT 'en',
        currency VARCHAR(8) NOT NULL DEFAULT 'MYR',
        date_format VARCHAR(16) NOT NULL DEFAULT 'DD/MM/YYYY',
        time_format VARCHAR(2) NOT NULL DEFAULT '12',
        booking_reminders TINYINT(1) NOT NULL DEFAULT 1,
        checkin_reminders TINYINT(1) NOT NULL DEFAULT 1,
        payment_alerts TINYINT(1) NOT NULL DEFAULT 1,
        message_alerts TINYINT(1) NOT NULL DEFAULT 1,
        review_reminders TINYINT(1) NOT NULL DEFAULT 1
    )");
    $columns = $conn->query("SHOW COLUMNS FROM customer_portal_preferences LIKE 'time_format'");
    if (!$columns->num_rows) {
        try {
            $conn->query("ALTER TABLE customer_portal_preferences ADD COLUMN time_format VARCHAR(2) NOT NULL DEFAULT '12'");
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() !== 1060) throw $e;
        }
    }
    $columns->free();
    $stmt = $conn->prepare('SELECT * FROM customer_portal_preferences WHERE customer_id=?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $prefs = array_replace($defaults, $stmt->get_result()->fetch_assoc() ?: []);
    $stmt->close();
    $tableReady = true;
} catch (Throwable $e) {
    error_log('Guest settings setup: ' . $e->getMessage());
    $error = 'Guest settings couldn’t be loaded.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $values = [];
    foreach ($preferences as $key => $allowed) {
        $value = $_POST[$key] ?? null;
        if (!in_array($value, $allowed, true)) {
            $error = 'Please choose valid settings.';
            break;
        }
        $values[$key] = $value;
    }

    if ($tableReady && $error === '') {
        foreach ($toggles as $key) {
            $values[$key] = ($_POST[$key] ?? '') === '1' ? 1 : 0;
        }
        try {
            $stmt = $conn->prepare('INSERT INTO customer_portal_preferences (
                customer_id,currency,date_format,time_format,booking_reminders,checkin_reminders,
                payment_alerts,message_alerts,review_reminders
            ) VALUES (?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE currency=VALUES(currency),
                date_format=VALUES(date_format),time_format=VALUES(time_format),booking_reminders=VALUES(booking_reminders),
                checkin_reminders=VALUES(checkin_reminders),payment_alerts=VALUES(payment_alerts),
                message_alerts=VALUES(message_alerts),review_reminders=VALUES(review_reminders)');
            $stmt->bind_param('isssiiiii', $uid, ...array_values($values));
            $stmt->execute();
            $stmt->close();
            $_SESSION['guest_settings_notice'] = 'Your preferences have been saved.';
            $pane = $_POST['settings_pane'] ?? 'general';
            if (!in_array($pane, ['general', 'booking', 'notifications', 'security'], true)) $pane = 'general';
            header('Location: settings.php#' . $pane, true, 303);
            exit;
        } catch (Throwable $e) {
            error_log('Guest settings save: ' . $e->getMessage());
            $error = 'Could not save your preferences.';
        }
    }
}

function customer_setting_select(string $key, array $options, array $prefs): void
{
    $selected = (string)($prefs[$key] ?? '');
    echo '<select id="' . esc($key) . '" name="' . esc($key) . '">';
    foreach ($options as $value => $label) {
        $value = (string)$value;
        echo '<option value="' . esc($value) . '"' . ($selected === $value ? ' selected' : '') . '>'
            . esc(mh_guest_text($label)) . '</option>';
    }
    echo '</select>';
}

function customer_setting_toggle(string $key, string $label, array $prefs): void
{
    $keyAttr = esc($key);
    $checked = !empty($prefs[$key]) ? ' checked' : '';
    echo '<div class="owner-switch-row"><label for="' . $keyAttr . '">' . esc(mh_guest_text($label)) . '</label>'
        . '<label class="owner-switch"><input id="' . $keyAttr . '" type="checkbox" name="' . $keyAttr
        . '" value="1"' . $checked . '><span class="owner-switch-track"></span></label></div>';
}

begin_page('Settings','customer',$u);
?>
<style>
    .owner-settings-tab .ui-icon {
        width: 1em;
        height: 1em;
        vertical-align: -0.14em;
    }
</style>
<?php if($message):?><div class="message" role="status"><?=esc(mh_guest_text($message))?></div>
<script>try { sessionStorage.removeItem('myhome-currency-<?= (int)$uid ?>-<?=esc($prefs['currency'])?>'); } catch {}</script>
<?php endif;?>
<?php if($error):?><div class="error" role="alert"><?=esc($error)?></div><?php endif;?>
<div class="panel unified-settings-panel">
<div class="owner-settings-tabs" role="tablist" aria-label="Guest settings sections">
<button type="button" class="owner-settings-tab active" data-customer-tab="general" role="tab" aria-selected="true">⚙ <?=esc(mh_guest_text('General'))?></button>
<button type="button" class="owner-settings-tab" data-customer-tab="booking" role="tab" aria-selected="false">▦ <?=esc(mh_guest_text('Booking Preferences'))?></button>
<button type="button" class="owner-settings-tab" data-customer-tab="notifications" role="tab" aria-selected="false"><?= ui_icon('bell') ?> <?=esc(mh_guest_text('Notifications'))?></button>
<button type="button" class="owner-settings-tab" data-customer-tab="security" role="tab" aria-selected="false">♙ <?=esc(mh_guest_text('Account'))?></button>
</div>
<form method="post"><input type="hidden" name="settings_pane" value="general"><input type="hidden" name="csrf" value="<?=esc(token())?>">
<section class="owner-settings-pane customer-settings-pane" id="customer-tab-general" role="tabpanel"><h3><?=esc(mh_guest_text('General Preferences'))?></h3><div class="unified-settings-grid"><div class="field"><label for="currency"><?=esc(mh_guest_text('Preferred currency'))?></label><?php customer_setting_select('currency',['MYR'=>'MYR','USD'=>'USD','SGD'=>'SGD','CNY'=>'CNY','EUR'=>'EUR','GBP'=>'GBP'],$prefs);?></div><div class="field"><label for="date_format"><?=esc(mh_guest_text('Date format'))?></label><?php customer_setting_select('date_format',['DD/MM/YYYY'=>'DD/MM/YYYY','YYYY-MM-DD'=>'YYYY-MM-DD','MM/DD/YYYY'=>'MM/DD/YYYY'],$prefs);?></div><div class="field"><label for="time_format"><?=esc(mh_guest_text('Time format'))?></label><?php customer_setting_select('time_format',['12'=>'12-hour','24'=>'24-hour'],$prefs);?></div></div><p class="owner-settings-note">Exchange rates are for display. Payments use MYR.</p></section>
<section class="owner-settings-pane customer-settings-pane" id="customer-tab-booking" role="tabpanel" hidden><h3><?=esc(mh_guest_text('Booking Preferences'))?></h3><?php customer_setting_toggle('booking_reminders','Booking status reminders',$prefs);customer_setting_toggle('checkin_reminders','Upcoming check-in reminders',$prefs);?><p class="owner-settings-note"><?=esc(mh_guest_text('Reminders appear in your MyHome Notification Centre.'))?></p><p><a href="preferences.php"><?=esc(mh_guest_text('Manage accommodation preferences'))?> →</a></p></section>
<section class="owner-settings-pane customer-settings-pane" id="customer-tab-notifications" role="tabpanel" hidden><h3><?=esc(mh_guest_text('Notification Preferences'))?></h3><?php customer_setting_toggle('payment_alerts','Payment status alerts',$prefs);customer_setting_toggle('message_alerts','Messages from owners',$prefs);customer_setting_toggle('review_reminders','Review reminders after checkout',$prefs);?><p class="owner-settings-note"><?=esc(mh_guest_text('Reminders appear in your MyHome Notification Centre.'))?></p></section>
<section class="owner-settings-pane customer-settings-pane" id="customer-tab-security" role="tabpanel" hidden><h3><?=esc(mh_guest_text('Account Management'))?></h3><p><?=esc(mh_guest_text('Personal details, identity verification and password are managed in My Profile.'))?> <a href="profile.php"><?=esc(mh_guest_text('My Profile'))?> →</a></p><p><a class="owner-delete-button" href="delete_account.php"><?=esc(mh_guest_text('Deactivate account'))?> →</a></p></section>
<p class="unified-settings-submit"><button type="submit" <?=!$tableReady?'disabled':''?>><?=esc(mh_guest_text('Save Preferences'))?></button></p>
</form></div>
<script>(function(){const buttons=document.querySelectorAll('[data-customer-tab]');const panes=document.querySelectorAll('.customer-settings-pane');function show(tab){document.querySelector('[name=settings_pane]').value=tab;document.querySelector('.unified-settings-submit').hidden=tab==='security';buttons.forEach(b=>{const active=b.dataset.customerTab===tab;b.classList.toggle('active',active);b.setAttribute('aria-selected',active?'true':'false')});panes.forEach(p=>p.hidden=p.id!=='customer-tab-'+tab);history.replaceState(null,'','#'+tab)}buttons.forEach(b=>b.addEventListener('click',()=>show(b.dataset.customerTab)));const hash=location.hash.slice(1);if(['general','booking','notifications','security'].includes(hash))show(hash)})();</script>
<?php end_page(); ?>
