<?php
// Keep the root URL working when Apache rewrites are unavailable.
$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: auth/login.php' . ($query !== '' ? '?' . $query : ''), true, 307);
exit;
