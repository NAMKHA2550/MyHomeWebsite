<?php
$mh_role = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
$mh_page = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($mh_role === 'customer' && in_array($mh_page, ['history.php', 'report.php'], true)) {
    require __DIR__ . '/report_page_booking_3.php';
} else {
    require __DIR__ . '/report_page_original.php';
}
