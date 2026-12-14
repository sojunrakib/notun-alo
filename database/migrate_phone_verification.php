<?php
// Run from the application directory: php database/migrate_phone_verification.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';

// Drop "-- ..." comments first (they may contain ';'), then run each statement.
$sql = preg_replace('/--[^\n]*/', '', file_get_contents(__DIR__ . '/phone_verification.sql'));
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    $pdo->exec($statement);
}
echo "Phone verification tables ready: phone_verifications, otp_requests, applink_subscription_events.\n";
