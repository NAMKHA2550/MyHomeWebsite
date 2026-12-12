<?php
require_once __DIR__ . '/_portal.php';
require_once __DIR__ . '/../includes/support_center.php';
begin_page('Help & Support', 'customer', $u);
mh_support_center('customer');
end_page();
