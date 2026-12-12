<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$aboutWorkspaceRole = 'owner';
$u = user($aboutWorkspaceRole);
require __DIR__ . '/../about.php';
