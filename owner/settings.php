<?php
require_once '../includes/owner_notifications.php';require_once '../includes/layout.php';$u=user('owner');$id=(int)$u['user_id'];$ready=false;$check=$conn->query("SHOW TABLES LIKE 'owner_portal_preferences'");$ready=$check&&$check->num_rows>0;$notice='';$error='';
// Independent preferences table: does not modify existing bookings or payments.
$bookingPrefsReady=false;
try {
    $conn->query('CREATE TABLE IF NOT EXISTS owner_booking_preferences (owner_id INT NOT NULL PRIMARY KEY, cancellation_alerts TINYINT(1) NOT NULL DEFAULT 1, advance_days TINYINT UNSIGNED NOT NULL DEFAULT 1, same_day_booking TINYINT(1) NOT NULL DEFAULT 0, preparation_hours TINYINT UNSIGNED NOT NULL DEFAULT 4, unpaid_alerts TINYINT(1) NOT NULL DEFAULT 1, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $bookingPrefsReady=true;
} catch(Throwable $e) { error_log('Owner booking preferences schema: '.$e->getMessage()); }
$bookingDefaults=['cancellation_alerts'=>1,'advance_days'=>1,'same_day_booking'=>0,'preparation_hours'=>4,'unpaid_alerts'=>1];
$bookingPrefs=$bookingDefaults;
if($bookingPrefsReady){$b=owner_one('SELECT * FROM owner_booking_preferences WHERE owner_id=?','i',[$id]);if($b)$bookingPrefs=array_merge($bookingPrefs,$b);}
$defaults=['currency'=>'MYR','date_format'=>'DD/MM/YYYY','time_format'=>'12','booking_confirmation'=>'manual','booking_reminders'=>1,'notify_reservations'=>1,'notify_messages'=>1,'notify_reviews'=>1,'notify_payments'=>1,'email_frequency'=>'weekly'];$prefs=$defaults;
if($ready){$existing=owner_one('SELECT * FROM owner_portal_preferences WHERE owner_id=?','i',[$id]);if($existing)$prefs=array_merge($prefs,$existing);}
if($_SERVER['REQUEST_METHOD']==='POST'){check_token();if(!$ready)$error='Import sql/OWNER_NOTIFICATIONS_AND_SETTINGS.sql before saving.';else{$allowed=['currency'=>['MYR','USD','SGD','CNY','EUR','GBP'],'date_format'=>['DD/MM/YYYY','YYYY-MM-DD','MM/DD/YYYY'],'time_format'=>['12','24'],'booking_confirmation'=>['manual','automatic'],'email_frequency'=>['daily','twice','weekly','never']];foreach($allowed as $key=>$values){$value=(string)($_POST[$key]??$defaults[$key]);$prefs[$key]=in_array($value,$values,true)?$value:$defaults[$key];}foreach(['booking_reminders','notify_reservations','notify_messages','notify_reviews','notify_payments'] as $key)$prefs[$key]=isset($_POST[$key])?1:0;$sql='INSERT INTO owner_portal_preferences (owner_id,currency,date_format,time_format,booking_confirmation,booking_reminders,notify_reservations,notify_messages,notify_reviews,notify_payments,email_frequency) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE currency=VALUES(currency),date_format=VALUES(date_format),time_format=VALUES(time_format),booking_confirmation=VALUES(booking_confirmation),booking_reminders=VALUES(booking_reminders),notify_reservations=VALUES(notify_reservations),notify_messages=VALUES(notify_messages),notify_reviews=VALUES(notify_reviews),notify_payments=VALUES(notify_payments),email_frequency=VALUES(email_frequency)';$s=$conn->prepare($sql);$s->bind_param('issssiiiiis',$id,$prefs['currency'],$prefs['date_format'],$prefs['time_format'],$prefs['booking_confirmation'],$prefs['booking_reminders'],$prefs['notify_reservations'],$prefs['notify_messages'],$prefs['notify_reviews'],$prefs['notify_payments'],$prefs['email_frequency']);$s->execute();$s->close();
if($bookingPrefsReady){
    foreach(['cancellation_alerts','same_day_booking','unpaid_alerts'] as $k)$bookingPrefs[$k]=isset($_POST[$k])?1:0;
    $bookingPrefs['advance_days']=in_array((int)($_POST['advance_days']??1),[0,1,2,3],true)?(int)$_POST['advance_days']:1;
    $bookingPrefs['preparation_hours']=in_array((int)($_POST['preparation_hours']??4),[0,4,12,24,48],true)?(int)$_POST['preparation_hours']:4;
    $bs=$conn->prepare('INSERT INTO owner_booking_preferences(owner_id,cancellation_alerts,advance_days,same_day_booking,preparation_hours,unpaid_alerts) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE cancellation_alerts=VALUES(cancellation_alerts),advance_days=VALUES(advance_days),same_day_booking=VALUES(same_day_booking),preparation_hours=VALUES(preparation_hours),unpaid_alerts=VALUES(unpaid_alerts)');
    $bs->bind_param('iiiiii',$id,$bookingPrefs['cancellation_alerts'],$bookingPrefs['advance_days'],$bookingPrefs['same_day_booking'],$bookingPrefs['preparation_hours'],$bookingPrefs['unpaid_alerts']);$bs->execute();$bs->close();
}
$notice='Settings saved successfully.';}}
function setting_select($name, $options, $prefs) {
    echo '<select id="' . esc($name) . '" name="' . esc($name) . '">';
    foreach ($options as $value => $label) {
        $selected = (string)($prefs[$name] ?? '') === (string)$value ? ' selected' : '';
        echo '<option value="' . esc($value) . '"' . $selected . '>' . esc($label) . '</option>';
    }
    echo '</select>';
}

function setting_check($key, $label, $prefs) {
    $checked = !empty($prefs[$key]) ? ' checked' : '';
    echo '<div class="owner-switch-row"><label for="' . esc($key) . '">' . esc($label) . '</label>'
        . '<label class="owner-switch"><input type="checkbox" id="' . esc($key) . '" name="' . esc($key)
        . '" value="1"' . $checked . '><span class="owner-switch-track"></span></label></div>';
}

$tabs = [
    'general' => '⚙ General',
    'booking' => '▦ Booking Preferences',
    'notifications' => 'Notifications',
    'account' => '♙ Account',
];
$activeTab = $_POST['settings_pane'] ?? 'general';
if (!is_string($activeTab) || !isset($tabs[$activeTab])) {
    $activeTab = 'general';
}
begin_page('Settings', 'owner', $u);
?>
<style>
html body.account-body.owner-workspace-2026 .account-page .panel.unified-settings-panel {
    border-radius: 18px !important;
}
    .owner-settings-tab .ui-icon {
        width: 1em;
        height: 1em;
        vertical-align: -0.14em;
    }
</style>
<?php if ($notice): ?><div class="message" role="status"><?= esc($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="error" role="alert"><?= esc($error) ?></div><?php endif; ?>
<?php if (!$ready): ?><div class="notice">Import <code>sql/OWNER_NOTIFICATIONS_AND_SETTINGS.sql</code> into your MyHome database to save preferences.</div><?php endif; ?>
<div class="panel unified-settings-panel">
    <div class="owner-settings-tabs" role="tablist" aria-label="Owner settings sections">
        <?php foreach ($tabs as $tab => $label): ?>
            <button type="button" class="owner-settings-tab<?= $tab === $activeTab ? ' active' : '' ?>"
                id="owner-tab-<?= esc($tab) ?>" role="tab" data-pane="<?= esc($tab) ?>"
                aria-controls="settings-<?= esc($tab) ?>" aria-selected="<?= $tab === $activeTab ? 'true' : 'false' ?>"
                tabindex="<?= $tab === $activeTab ? '0' : '-1' ?>"><?php if ($tab === 'notifications') echo ui_icon('bell') . ' '; ?><?= esc($label) ?></button>
        <?php endforeach; ?>
    </div>
    <form method="post" id="owner-settings-form">
        <input type="hidden" name="csrf" value="<?= esc(token()) ?>">
        <input type="hidden" name="settings_pane" value="<?= esc($activeTab) ?>">
        <section class="owner-settings-pane" id="settings-general" role="tabpanel" aria-labelledby="owner-tab-general" <?= $activeTab === 'general' ? '' : 'hidden' ?>>
            <h3>General Preferences</h3>
            <div class="unified-settings-grid">
                <div class="field"><label for="currency">Preferred currency</label><?php setting_select('currency', ['MYR'=>'MYR','USD'=>'USD','SGD'=>'SGD','CNY'=>'CNY','EUR'=>'EUR','GBP'=>'GBP'], $prefs); ?></div>
                <div class="field"><label for="date_format">Date format</label><?php setting_select('date_format', ['DD/MM/YYYY'=>'DD/MM/YYYY','YYYY-MM-DD'=>'YYYY-MM-DD','MM/DD/YYYY'=>'MM/DD/YYYY'], $prefs); ?></div>
                <div class="field"><label for="time_format">Time format</label><?php setting_select('time_format', ['12'=>'12-hour','24'=>'24-hour'], $prefs); ?></div>
            </div>
            <p class="owner-settings-note">Financial records remain in MYR.</p>
        </section>
        <section class="owner-settings-pane" id="settings-booking" role="tabpanel" aria-labelledby="owner-tab-booking" <?= $activeTab === 'booking' ? '' : 'hidden' ?>>
            <h3>Booking Preferences</h3>
            <div class="unified-settings-grid">
                <div class="field"><label for="booking_confirmation">Default booking confirmation</label><?php setting_select('booking_confirmation', ['manual'=>'Manual confirmation','automatic'=>'Automatic (future integration)'], $prefs); ?></div>
                <div class="field"><label for="advance_days">Minimum advance booking notice</label><?php setting_select('advance_days', ['0'=>'No minimum notice','1'=>'1 day before check-in','2'=>'2 days before check-in','3'=>'3 days before check-in'], $bookingPrefs); ?></div>
                <div class="field"><label for="preparation_hours">Booking preparation time</label><?php setting_select('preparation_hours', ['0'=>'No preparation buffer','4'=>'4 hours','12'=>'12 hours','24'=>'1 day','48'=>'2 days'], $bookingPrefs); ?></div>
            </div>
            <?php
            setting_check('same_day_booking', 'Allow same-day booking', $bookingPrefs);
            setting_check('booking_reminders', 'Upcoming check-in reminders', $prefs);
            setting_check('cancellation_alerts', 'Booking cancellation alerts', $bookingPrefs);
            setting_check('unpaid_alerts', 'Unpaid booking alerts', $bookingPrefs);
            ?>
            <p class="owner-settings-note">Advance notice and same-day booking rules apply to nightly stays. Preparation time and reminder choices are saved as preferences.</p>
        </section>
        <section class="owner-settings-pane" id="settings-notifications" role="tabpanel" aria-labelledby="owner-tab-notifications" <?= $activeTab === 'notifications' ? '' : 'hidden' ?>>
            <h3>Notification Preferences</h3>
            <?php
            setting_check('notify_reservations', 'New reservation requests', $prefs);
            setting_check('notify_messages', 'New guest messages', $prefs);
            setting_check('notify_payments', 'Payment updates', $prefs);
            setting_check('notify_reviews', 'New guest reviews', $prefs);
            ?>
            <div class="unified-settings-grid">
                <div class="field"><label for="email_frequency">Email summary frequency</label><?php setting_select('email_frequency', ['daily'=>'Daily','twice'=>'Twice weekly','weekly'=>'Weekly','never'=>'Never'], $prefs); ?></div>
            </div>
            <p class="owner-settings-note">In-app alerts appear in your Notification Centre. Email summary frequency is saved as a preference.</p>
        </section>
        <section class="owner-settings-pane" id="settings-account" role="tabpanel" aria-labelledby="owner-tab-account" <?= $activeTab === 'account' ? '' : 'hidden' ?>>
            <h3>Account Management</h3>
            <p>Manage your personal details, identity verification and password in <a href="profile.php">My Profile →</a></p>
            <p><a class="owner-delete-button" href="delete_account.php">Deactivate account →</a></p>
        </section>
        <p class="unified-settings-submit" <?= $activeTab === 'account' ? 'hidden' : '' ?>><button type="submit" <?= !$ready ? 'disabled' : '' ?>>Save Preferences</button></p>
    </form>
</div>
<script>
(() => {
    const form = document.getElementById('owner-settings-form');
    const buttons = [...document.querySelectorAll('[data-pane][role="tab"]')];
    function show(button) {
        for (const tab of buttons) {
            const active = tab === button;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            document.getElementById(tab.getAttribute('aria-controls')).hidden = !active;
        }
        form.elements.settings_pane.value = button.dataset.pane;
        form.querySelector('.unified-settings-submit').hidden = button.dataset.pane === 'account';
        history.replaceState(null, '', '#' + button.dataset.pane);
    }
    for (const button of buttons) {
        button.addEventListener('click', () => show(button));
        button.addEventListener('keydown', event => {
            const steps = {ArrowLeft: -1, ArrowRight: 1};
            if (!(event.key in steps) && event.key !== 'Home' && event.key !== 'End') return;
            event.preventDefault();
            let index = 0;
            if (event.key === 'End') index = buttons.length - 1;
            if (event.key in steps) index = (buttons.indexOf(button) + steps[event.key] + buttons.length) % buttons.length;
            buttons[index].focus();
            show(buttons[index]);
        });
    }
    const fromHash = buttons.find(button => button.dataset.pane === location.hash.slice(1));
    if (fromHash) show(fromHash);

})();
</script>
<?php end_page(); ?>
