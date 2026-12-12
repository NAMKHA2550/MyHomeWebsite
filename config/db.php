<?php

// Enter the MySQL settings from your InfinityFree hosting control panel.
$host = 'sql312.infinityfree.com';
$database = 'if0_43675421_myhome_demo';
$username = 'if0_43675421';
$password = 'B5W0mGR8DHSGX';

if ($host === 'YOUR_INFINITYFREE_MYSQL_HOST') {
    http_response_code(503);
    exit('MyHome is awaiting database setup.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($host, $username, $password, $database);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $error) {
    error_log('MyHome database connection failed (MySQL code ' . $error->getCode() . ').');
    http_response_code(503);
    exit('MyHome could not connect to the database. Check the hosting database configuration.');
}
