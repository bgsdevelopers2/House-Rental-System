<?php
header('Content-Type: application/json');
require_once __DIR__ . '/db_connect.php';

$dbOk = false;
$dbError = null;
$res = $conn->query('SELECT 1 AS ok');
if ($res instanceof D1Result && $res->num_rows > 0) {
    $dbOk = true;
} else {
    $dbError = $conn->error ?: 'Database query failed';
}

http_response_code($dbOk ? 200 : 503);
echo json_encode([
    'status' => $dbOk ? 'ok' : 'degraded',
    'database' => $dbOk ? 'connected' : 'error',
    'error' => $dbError,
]);
