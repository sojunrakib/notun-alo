<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/churn.php';
$users=refreshChurnScores($pdo);
$counts=array_count_values(array_column($users,'risk_label'));
echo 'Scored ' . count($users) . ' users: ' . ($counts['high'] ?? 0) . ' high, '
    . ($counts['medium'] ?? 0) . ' medium, ' . ($counts['low'] ?? 0) . " low risk.\n";
