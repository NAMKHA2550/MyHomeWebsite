<?php
/**
 * MyHome - Shared Customer & Owner Layout
 *
 * Features:
 * - Customer sidebar
 * - Owner sidebar
 * - Correct navigation paths
 * - Grouped navigation
 * - Notifications
 * - Currency selector
 * - Profile display
 */

require_once __DIR__ . '/site_url.php';
require_once __DIR__ . '/avatar.php';
require_once __DIR__ . '/owner_notifications.php';
require_once __DIR__ . '/guest_preferences.php';
require_once __DIR__ . '/customer_notifications.php';
require_once __DIR__ . '/icons.php';

/* ==========================================
   NAVIGATION ICONS
========================================== */

function customer_nav_icon($href)
{
    $icons = [
        'dashboard.php'     => '⌂',
        'favourites.php'    => '♥',
        'compare.php'       => '⇄',
        'history.php'       => '▣',
        'payments.php'      => '▤',
        'messages.php'      => '✉',
        'reviews.php'       => '★',
        'notifications.php' => '♧',
        'profile.php'       => '♙',
        'preferences.php'   => '☷',
        'identity.php'      => '✓',
        'settings.php'      => '⚙',
        'help.php'          => '?',
        'about.php'         => 'ⓘ',
        'report.php'        => '▥'
    ];

    $symbol = $icons[$href] ?? '•';

    return '<span class="customer-unique-icon" aria-hidden="true">'
        . htmlspecialchars($symbol, ENT_QUOTES, 'UTF-8')
        . '</span>';
}

/* ==========================================
   NAVIGATION URL HELPER
========================================== */

function myhome_nav_url($role, $filename)
{
    $folder = $role === 'owner'
        ? 'owner'
        : 'customer';

    return myhome_url($folder . '/' . ltrim($filename, '/'));
}

/* ==========================================
   NOTIFICATION ICON
========================================== */

function myhome_notice_icon($type)
{
    return match ($type) {
        'booking' => '🗓️',
        'message' => '💬',
        'property_verification', 'accommodation_published' => '✓',
        default   => '⭐'
    };
}

/* ==========================================
   BEGIN PAGE
========================================== */

function begin_page(
    $title,
    $role,
    $u,
    $hideIntro = false
) {

    /* --------------------------------------
       CURRENT PAGE
    -------------------------------------- */

    $current = basename(
        $_SERVER['SCRIPT_NAME'] ?? ''
    );

    if (
        $role === 'customer' &&
        in_array(
            $current,
            [
                'dashboard.php',
                'profile.php',
                'compare.php'
            ],
            true
        )
    ) {
        $hideIntro = true;
    }

    /* --------------------------------------
       CUSTOMER NAVIGATION
    -------------------------------------- */

    $customerLinks = [
        'dashboard.php' => ['', 'Overview'],
        'favourites.php' => ['', 'My Favourites'],
        'compare.php' => ['', 'Compare Stays'],
        'history.php' => ['', 'My Bookings'],
        'payments.php' => ['', 'Payments & Receipts'],
        'messages.php' => ['', 'Messages'],
        'reviews.php' => ['', 'My Reviews & Ratings'],
        'spin.php' => ['', 'Spin & Win'],
        'notifications.php' => ['', 'Notifications'],
        'profile.php' => ['', 'My Profile'],
        'preferences.php' => ['', 'Stay Preferences'],
        'settings.php' => ['', 'Settings'],
        'help.php' => ['', 'Help & Support'],
        'about.php' => ['', 'About Us'],
        'report.php' => ['', 'Summary Report']
    ];

    /* --------------------------------------
       OWNER NAVIGATION
    -------------------------------------- */

    $ownerLinks = [
        'dashboard.php' => ['▦', 'Overview'],
        'profile.php' => ['♙', 'My Profile'],
        'business.php' => ['▣', 'Business Profile'],
        'identity.php' => ['✓', 'Identity Verification'],
        'manage_accomodation.php' => ['▣', 'Accommodation'],
        'history.php' => ['▤', 'Reservations'],
        'calendar.php' => ['▦', 'Availability Calendar'],
        'report.php' => ['▥', 'Sales Analytics Dashboard'],
        'messages.php' => ['✉', 'Messages'],
        'reviews.php' => ['★', 'Reviews & Ratings'],
        'feedback_analytics.php' => ['▥', 'Feedback & Improvements'],
        'invoices.php' => ['▤', 'Receipts & Invoices'],
        'notifications.php' => ['🔔', 'Notifications'],
        'growth.php' => ['▥', 'Business Growth'],
        'promotions.php' => ['%', 'Promotions'],
        'settings.php' => ['⚙', 'Settings'],
        'help.php' => ['?', 'Help & Support'],
        'about.php' => ['ⓘ', 'About Us']
    ];

    $links = $role === 'customer'
        ? $customerLinks
        : $ownerLinks;

    /* --------------------------------------
       SIDEBAR ICON MAPPING
    -------------------------------------- */

    $sidebarIcons = [
        'dashboard.php' => 'dashboard',
        'manage_accomodation.php' => 'accommodation',
        'history.php' => 'reservation',
        'calendar.php' => 'availability',
        'operations.php' => 'operations',
        'growth.php' => 'growth',
        'promotions.php' => 'growth',
        'report.php' => 'summary',
        'reviews.php' => 'review',
        'invoices.php' => 'invoice',
        'messages.php' => 'messages',
        'notifications.php' => 'notification',
        'profile.php' => 'profile',
        'business.php' => 'accommodation',
        'settings.php' => 'settings-unique',
        'about.php' => 'about',
        'favourites.php' => 'favourite',
        'compare.php' => 'compare',
        'payments.php' => 'payment',
        'preferences.php' => 'preferences',
        'identity.php' => 'identity',
        'help.php' => 'help'
    ];

    /* --------------------------------------
       NOTIFICATION DATA
    -------------------------------------- */

    $ownerNotices = [];
    $ownerUnread = 0;

    $customerNotices = [];
    $customerUnread = 0;

    $ownerTheme = 'light';

    if ($role === 'customer') {

        customer_notification_sync(
            (int)$u['user_id']
        );

        $customerNotices = customer_notification_items(
            (int)$u['user_id'],
            8
        );

        $customerUnread = customer_notification_count(
            (int)$u['user_id']
        );
    }

    if ($role === 'owner') {

        $conn = $GLOBALS['conn'];

        $table = $conn->query(
            "SHOW TABLES LIKE 'owner_portal_preferences'"
        );

        if ($table && $table->num_rows > 0) {

            $preference = owner_one(
                'SELECT theme
                 FROM owner_portal_preferences
                 WHERE owner_id = ?',
                'i',
                [(int)$u['user_id']]
            );

            $ownerTheme = $preference['theme']
                ?? 'light';
        }

        owner_notification_sync(
            (int)$u['user_id']
        );

        $ownerNotices = owner_notification_items(
            (int)$u['user_id']
        );

        $ownerUnread = owner_notification_count(
            (int)$u['user_id']
        );
    }

    /* --------------------------------------
       SIDEBAR LINK RENDERER
    -------------------------------------- */

    $sidebarLink = function ($href) use (
        $links,
        $current,
        $sidebarIcons,
        $role
    ) {

        if (!isset($links[$href])) {
            return;
        }

        $active = (
            $current === $href ||
            (
                $current === 'identity.php' &&
                $href === 'profile.php'
            )
        );

        /*
         * FIX:
         * Always use an absolute path.
         *
         * Customer payments:
         * /myhomewebsite/customer/payments.php
         */

        $url = myhome_nav_url(
            $role,
            $href
        );

        $useOwnerIcon = (
            $role === 'owner' ||
            in_array(
                $href,
                [
                    'dashboard.php',
                    'profile.php',
                    'settings.php',
                    'notifications.php',
                    'messages.php',
                    'reviews.php',
                    'report.php'
                ],
                true
            )
        );

        if ($useOwnerIcon) {

             $icon = $href === 'promotions.php'
                ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <line x1="19" y1="5" x2="5" y2="19"/>
                    <circle cx="7" cy="7" r="3"/>
                    <circle cx="17" cy="17" r="3"/>
                </svg>'
                : owner_nav_icon($sidebarIcons[$href] ?? 'dashboard');


        } else {

            $icon = customer_nav_icon($href);
        }

        ?>

        <a
            href="<?= esc($url) ?>"
            class="<?= $active ? 'active' : '' ?>"
            <?= $active ? 'aria-current="page"' : '' ?>
        >

            <span class="side-icon">
                <?= $icon ?>
            </span>

            <span>
                <?= esc($role === 'customer' ? mh_guest_text($links[$href][1]) : $links[$href][1]) ?>
            </span>

        </a>

        <?php
    };

    /* --------------------------------------
       GROUPED NAVIGATION
    -------------------------------------- */

    if ($role === 'owner') {

        $groups = [
           'Property Management' => [
            'manage_accomodation.php',
            'history.php',
            'calendar.php'
            ],

            'Business & Insights' => [
                'growth.php',
                'promotions.php',
                'feedback_analytics.php',
                'report.php',
                'invoices.php'
            ],

            'Communication' => [
                'messages.php',
                'notifications.php',
                'reviews.php'
            ],

            'Account' => [
                'profile.php',
                'business.php',
                'settings.php',
                'help.php',
                'about.php'
            ]
        ];

    } else {

        $groups = [
            'EXPLORE' => [
                'favourites.php',
                'compare.php'
            ],

            'MY BOOKINGS & TRIPS' => [
                'history.php',
                'payments.php',
                'report.php'
            ],

            'COMMUNICATION' => [
                'messages.php',
                'notifications.php',
                'reviews.php'
            ],

            'ACCOUNT' => [
                'profile.php',
                'preferences.php',
                'settings.php',
                'help.php',
                'about.php'
            ]
        ];
    }

    /* --------------------------------------
       CSS FILES
    -------------------------------------- */

    $stylesheets = [
        'accounts.css?v=20261113h',
        'accommodations.css?v=20261113h',
        'select-controls.css?v=20261113h',
        'workspace-refresh.css?v=20261114g',
        'design-refinements.css?v=20261114g',
        'brand-unified.css?v=20261114g',
        'messaging.css?v=20261114g',
        'owner-portal.css?v=20261210d',
        'owner-notification-settings.css?v=20261208',
        'owner-sidebar-scroll-fix.css?v=20261115b',
        'owner-smart.css?v=1',
        'owner-grouped-sidebar.css?v=20261116',
        'customer-portal.css?v=20261116b',
        'customer-draft-match.css?v=20261116b',
        'customer-ui-fixes.css?v=1',
        'unified-account-profile.css?v=20261212-ic-summary',
        'owner-draft-overview.css?v=1',
        'workspace-consistency.css?v=20261116',
        'shared-settings-refinement.css?v=20261210',
        'customer-owner-parity.css?v=20261116c',
        'support-refined.css?v=1',
        'currency.css',
        'approved-ui.css?v=20261122customerparity1'
    ];

    $darkClass = (
        $role === 'owner' &&
        $ownerTheme === 'dark'
    ) ? 'owner-dark' : '';

    ?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>
        <?= esc($title) ?> | MyHome
    </title>

    <?php foreach ($stylesheets as $stylesheet): ?>

        <link
            rel="stylesheet"
            href="<?= esc(myhome_url('css/' . $stylesheet)) ?>"
        >

    <?php endforeach; ?>

<link rel="stylesheet" href="<?= esc(rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/')) ?>/css/summit-sitewide.css?v=20261128fix">
<?php if ($role === 'customer'): ?>
<link rel="stylesheet" href="../css/customer-three-layer.css?v=quickcontrast2">
<?php else: ?>
<link rel="stylesheet" href="../css/owner-three-layer.css?v=20261210c">
<?php endif; ?>
<style id="mh-action-polish">
/* Midnight Slate action contrast; preserve semantic and icon controls. */
@media screen {
html body.mh-module-theme.property-body .mh-package-row .mh-package-offer {border-radius:22px!important;background:#f5f8fc!important;border:1px solid #d6e2ee!important;min-width:0;box-sizing:border-box;}
html body.mh-module-theme.property-body .mh-package-offer .mh-package-bottom {min-width:0;}
html body.mh-module-theme.property-body .mh-package-offer .mh-room-price-stack {overflow-wrap:anywhere;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.dark-button,.select-room,.search-button,.find-btn,.checkout-btn,.receipt-btn-primary,.mh-confirm-btn,.mh-success-button,.stay-modal-confirm,.bh-stay-btn,.full-button) {background:#29394F!important;color:#fff!important;border-color:#29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a):is(.btn-secondary,.secondary,.summary-contact,.mh-cancel-btn,.stay-modal-cancel,.checkout-cancel,.mh-keep-btn) {background:#fff!important;color:#29394F!important;border:1px solid #29394F!important;border-radius:999px!important;text-shadow:none!important;}
html body :is(button,a,input[type=submit]):is(.btn-primary,.primary,.submit,.summary-cta,.pay-btn,.pay-button,.select-room,.search-button,.find-btn,.checkout-btn):not(:disabled):not([aria-disabled=true]):hover {background:#40536B!important;color:#fff!important;}
html body :is(button,a,input[type=submit]):is(:disabled,[aria-disabled=true]):not(.heart):not(.detail-heart) {background:#dce2e9!important;color:#435269!important;border-color:#c5ced9!important;opacity:1!important;text-shadow:none!important;}
html body.mh-module-theme.property-body .mh-package-offer .select-room:is(.selected,.active,[aria-pressed=true]) {outline:2px solid #71859D!important;outline-offset:2px;}
html body :is(button,a,input[type=submit]):focus-visible {outline:2px solid #71859D;outline-offset:3px;}
}
</style></head>

<body
    class="account-body owner-workspace-2026 <?= $role === 'customer' ? 'customer-workspace-2026' : '' ?> <?= esc($darkClass) ?>"
    <?= $role === 'customer' ? mh_guest_currency_attributes() : '' ?>
    <?= $role === 'customer' && in_array($current, ['history.php','payments.php','report.php','receipt.php','refund_details.php','messages.php','checkout.php'], true) ? 'data-currency-fixed' : '' ?>
    data-owner-theme="<?= esc($ownerTheme) ?>"
    data-owner-design="approved-workspace-v2"
>

<main class="account-layout">

    <!-- =====================================
         SIDEBAR
    ====================================== -->

    <aside class="sidebar">

        <a
            class="sidebar-logo"
            href="<?= esc(myhome_url('index.php')) ?>"
        >

            <?php if ($role === 'customer'): ?>
                <img src="../assets/images/myhome-mark.svg" alt="" class="brand-mark"><span class="mh-home-wordmark">MyHome</span>
            <?php else: ?>
                <img src="../assets/images/myhome-mark.svg" alt="" class="brand-mark"><span class="mh-home-wordmark">MyHome</span>
            <?php endif; ?>

        </a>

        <div class="sidebar-caption">

            <?= $role === 'owner'
                ? 'OWNER WORKSPACE'
                : esc(mh_guest_text('GUEST WORKSPACE')) ?>

        </div>

        <nav
            class="side-links"
            aria-label="Account navigation"
        >

            <?php
            // Overview link
            $sidebarLink('dashboard.php');
            ?>

            <?php foreach ($groups as $heading => $pages): ?>

                <?php
                $expanded = in_array(
                    $current,
                    $pages,
                    true
                );
                ?>

                <details
                    class="owner-nav-group"
                    <?= $expanded ? 'open' : '' ?>
                >

                    <summary>

                        <?= esc($role === 'customer' ? mh_guest_text($heading) : $heading) ?>

                        <span
                            class="owner-nav-chevron"
                            aria-hidden="true"
                        >
                            ⌄
                        </span>

                    </summary>

                    <div class="owner-nav-group-links">

                        <?php foreach ($pages as $href): ?>

                            <?php $sidebarLink($href); ?>

                        <?php endforeach; ?>

                    </div>

                </details>

            <?php endforeach; ?>

        </nav>

        <!-- SIDEBAR FOOTER -->

        <?php if (false): // Workspace footer removed for both roles ?>
        <div class="sidebar-bottom">

            <a href="<?= esc(myhome_url('index.php')) ?>">
                ← Back to stays
            </a>

            <a href="<?= esc(myhome_url('logout.php')) ?>">
                Log out
            </a>

            <small>
                MyHome · Sabah
            </small>

        </div>
        <?php endif; ?>

    </aside>

    <!-- =====================================
         MAIN CONTENT
    ====================================== -->

    <div class="account-content">

        <!-- TOP BAR -->

        <header class="account-topbar">

            <?php if ($role === 'owner'): ?>
                <nav class="owner-proto-toplinks" aria-label="Owner workspace navigation">
                    <a href="<?= esc(myhome_url('index.php')) ?>">Home</a>
                    <a href="<?= esc(myhome_url('owner/dashboard.php')) ?>" class="owner-proto-dashboard">Owner dashboard</a>
                </nav>
            <?php else: ?>
                <nav class="owner-proto-toplinks" aria-label="Guest workspace navigation">
                    <a href="<?= esc(myhome_url('index.php')) ?>">Home</a>
                    <a href="<?= esc(myhome_url('customer/dashboard.php')) ?>" class="owner-proto-dashboard">Guest dashboard</a>
                </nav>
            <?php endif; ?>

            <div class="topbar-actions">

                <!-- CURRENCY -->

                <button
                    type="button"
                    class="currency-trigger"
                    data-currency-open
                >
                    MYR ▾
                </button>

                <!-- EXPLORE -->

                <?php if (false): // Hide Explore stays in customer workspace ?>

                    <a
                        class="owner-explore-link"
                        href="<?= esc(myhome_url('index.php')) ?>"
                    >
                        Explore stays ↗
                    </a>

                <?php endif; ?>

                <!-- =================================
                     CUSTOMER NOTIFICATIONS
                ================================== -->

                <?php if ($role === 'customer'): ?>

                    <div class="owner-bell-wrap customer-bell-wrap">

                        <button
                            type="button"
                            class="owner-bell"
                            id="ownerBell"
                            data-action-url="<?= esc(myhome_url('customer/notification_action.php')) ?>"
                            data-csrf="<?= esc(token()) ?>"
                            aria-expanded="false"
                            aria-controls="ownerNoticePanel"
                            aria-label="Guest notifications"
                        >

                            <svg class="mh-bell-icon" viewBox="0 0 24 24" width="19" height="19" fill="currentColor" aria-hidden="true"><path d="M12 2a2 2 0 0 0-2 2.1A7 7 0 0 0 5 11v4l-2 3v1h18v-1l-2-3v-4a7 7 0 0 0-5-6.9A2 2 0 0 0 12 2Zm-3 19a3 3 0 0 0 6 0H9Z"/></svg>

                            <span id="ownerUnreadCount">
                                <?= (int)$customerUnread ?>
                            </span>

                        </button>

                        <div
                            class="owner-notice-panel"
                            id="ownerNoticePanel"
                            hidden
                        >

                            <div class="owner-notice-header">

                                <strong>
                                    <?=esc(mh_guest_text('Notifications'))?>
                                </strong>

                                <button
                                    type="button"
                                    id="ownerMarkAll"
                                    class="owner-mark-read"
                                >
                                    <?=esc(mh_guest_text('Mark all read'))?>
                                </button>

                            </div>

                            <div class="owner-notice-scroll">

                                <?php foreach (
                                    $customerNotices as $notice
                                ): ?>

                                    <a
                                        class="owner-notice-row <?= !empty($notice['is_read']) ? '' : 'is-unread' ?>"
                                        href="<?= esc($notice['link']) ?>"
                                        data-notification-id="<?= (int)$notice['notification_id'] ?>"
                                    >

                                        <span>
                                            <?= myhome_notice_icon(
                                                $notice['event_type'] ?? ''
                                            ) ?>
                                        </span>

                                        <span>

                                            <strong>
                                                <?= esc($notice['title']) ?>
                                            </strong>

                                            <small>
                                                <?= esc($role === 'customer' ? mh_guest_date($notice['created_at']) . ' · ' . mh_guest_time($notice['created_at']) : $notice['created_at']) ?>
                                            </small>

                                        </span>

                                    </a>

                                <?php endforeach; ?>

                                <?php if (!$customerNotices): ?>

                                    <p class="owner-notice-empty">
                                        No notifications yet.
                                    </p>

                                <?php endif; ?>

                            </div>

                            <a
                                class="owner-notice-footer"
                                href="<?= esc(myhome_url('customer/notifications.php')) ?>"
                            >
                                View all notifications
                            </a>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- =================================
                     OWNER NOTIFICATIONS
                ================================== -->

                <?php if ($role === 'owner'): ?>

                    <div class="owner-bell-wrap">

                        <button
                            type="button"
                            class="owner-bell"
                            id="ownerBell"
                            data-action-url="<?= esc(myhome_url('owner/notification_action.php')) ?>"
                            data-csrf="<?= esc(token()) ?>"
                            aria-expanded="false"
                            aria-controls="ownerNoticePanel"
                        >

                            <svg class="mh-bell-icon" viewBox="0 0 24 24" width="19" height="19" fill="currentColor" aria-hidden="true"><path d="M12 2a2 2 0 0 0-2 2.1A7 7 0 0 0 5 11v4l-2 3v1h18v-1l-2-3v-4a7 7 0 0 0-5-6.9A2 2 0 0 0 12 2Zm-3 19a3 3 0 0 0 6 0H9Z"/></svg>

                            <span id="ownerUnreadCount">
                                <?= (int)$ownerUnread ?>
                            </span>

                        </button>

                        <div
                            class="owner-notice-panel"
                            id="ownerNoticePanel"
                            hidden
                        >

                            <div class="owner-notice-header">

                                <strong>
                                    Notifications
                                </strong>

                                <button
                                    type="button"
                                    id="ownerMarkAll"
                                    class="owner-mark-read"
                                >
                                    Mark all read
                                </button>

                            </div>

                            <div class="owner-notice-scroll">

                                <?php foreach (
                                    $ownerNotices as $notice
                                ): ?>

                                    <a
                                        class="owner-notice-row <?= !empty($notice['is_read']) ? '' : 'is-unread' ?>"
                                        href="<?= esc($notice['link']) ?>"
                                        data-notification-id="<?= (int)$notice['notification_id'] ?>"
                                    >

                                        <span>
                                            <?= myhome_notice_icon(
                                                $notice['event_type'] ?? ''
                                            ) ?>
                                        </span>

                                        <span>

                                            <strong>
                                                <?= esc($notice['title']) ?>
                                            </strong>

                                            <small>
                                                <?= esc($role === 'customer' ? mh_guest_date($notice['created_at']) . ' · ' . mh_guest_time($notice['created_at']) : $notice['created_at']) ?>
                                            </small>

                                        </span>

                                    </a>

                                <?php endforeach; ?>

                                <?php if (!$ownerNotices): ?>

                                    <p class="owner-notice-empty">
                                        No notifications yet.
                                    </p>

                                <?php endif; ?>

                            </div>

                            <a
                                class="owner-notice-footer"
                                href="<?= esc(myhome_url('owner/notifications.php')) ?>"
                            >
                                View all notifications
                            </a>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- =================================
                     PROFILE AVATAR
                ================================== -->

                <div class="mini-avatar">

                    <?php
                    $avatarSrc = avatar_url(
                        $u,
                        '../'
                    );
                    ?>

                    <?php if ($avatarSrc): ?>

                        <img
                            src="<?= esc($avatarSrc) ?>"
                            alt="Avatar"
                        >

                    <?php else: ?>

                        <?= esc(
                            mb_strtoupper(
                                mb_substr(
                                    $u['full_name'],
                                    0,
                                    1
                                )
                            )
                        ) ?>

                    <?php endif; ?>

                </div>

                <div>

                    <strong>
                        <?= esc($u['full_name']) ?>
                    </strong>

                    <small>

                        <?= $role === 'owner'
                            ? 'Property owner'
                            : esc(mh_guest_text('Guest')) ?>

                    </small>

                </div>

            </div>

        </header>

        <!-- =====================================
             PAGE CONTENT
        ====================================== -->

        <div class="account-page">

            <?php if (!$hideIntro): ?>

                <div class="page-intro">

                    <span class="section-kicker">

                        <?= $role === 'owner'
                            ? 'OWNER ACCOUNT'
                            : esc(mh_guest_text('GUEST ACCOUNT')) ?>

                    </span>

                    <h1>
                        <?= esc($title) ?>
                    </h1>

                    <p class="muted">
                        <?= $role === 'customer' ? esc(mh_guest_text('Welcome back')) : 'Welcome back' ?>,
                        <?= esc($u['full_name']) ?>.
                    </p>

                </div>

            <?php endif; ?>

<?php
}

/* ==========================================
   END PAGE
========================================== */

function end_page()
{
    ?>
    <script>{const theme=document.querySelector('link[href*="customer-three-layer.css"],link[href*="owner-three-layer.css"]');if(theme)document.head.appendChild(theme);}</script>

        </div>

    </div>

</main>

<!-- ==========================================
     EXISTING MYHOME JAVASCRIPT
========================================== -->

<script src="../js/currency.js?v=20261204settings"></script>

<script src="<?= esc(myhome_url('js/profile-menu.js?v=20261116final')) ?>"></script>

<script src="<?= esc(myhome_url('js/owner-notifications.js?v=2')) ?>"></script>

<script>
document.addEventListener(
    'DOMContentLoaded',
    function () {

        const theme = document.body.dataset.ownerTheme;

        if (
            theme === 'system' &&
            window.matchMedia(
                '(prefers-color-scheme: dark)'
            ).matches
        ) {
            document.body.classList.add('owner-dark');
        }

    }
);
</script>

<?php include __DIR__."/myhome_assistant.php"; ?>

<!-- MYHOME ANIMATED LOADING SCREEN -->
<?php require_once __DIR__ . '/loading.php'; ?>

</body>
</html>

<?php
}
?>
