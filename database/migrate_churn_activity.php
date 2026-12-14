<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/completion_schema.php';
require_once __DIR__ . '/../includes/churn_schema.php';
require_once __DIR__ . '/../includes/churn.php';
migrateCompletionDates($pdo);
migrateChurnActivity($pdo);
$users=refreshChurnScores($pdo);
echo 'Activity tracking ready; refreshed ' . count($users) . " customer scores.\n";
