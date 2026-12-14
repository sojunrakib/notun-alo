<?php
// Run from the application directory: php database/migrate_cancellations.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';

require_once __DIR__ . '/../includes/cancellation_schema.php';
migrateCancellations($pdo);
echo "Cancellation schema ready. Review legacy delivery links and points refunds as documented in database/CANCELLATIONS.md.\n";
