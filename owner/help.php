<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/support_center.php';
$u = user('owner');
begin_page('Help & Support', 'owner', $u);
mh_support_center('owner');
end_page();
