<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/completion_schema.php';
migrateCompletionDates($pdo);
echo "Completion timestamps ready. Historical completion dates remain NULL.\n";
