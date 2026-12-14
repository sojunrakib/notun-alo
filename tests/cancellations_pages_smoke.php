<?php
// Read-only rendering checks against a configured application database.
// Explicit opt-in: CANCELLATION_SMOKE_TEST=1 php tests/cancellations_pages_smoke.php admin_orders
if (PHP_SAPI !== 'cli' || getenv('CANCELLATION_SMOKE_TEST') !== '1') exit(1);
chdir(__DIR__ . '/..');
// Keep test sessions inside the writable workspace rather than XAMPP's system temp directory.
session_save_path(__DIR__);
require_once 'includes/config.php';
$pages = [
    'admin_dashboard'=>['admin','admin.php','Order and request totals'],
    'admin_report'=>['admin','cancellations.php','Cancellation history'],
    'admin_orders'=>['admin','admin_orders.php','statusFilter'],
    'admin_pickups'=>['admin','admin_pickups.php','statusFilter'],
    'agency'=>['agency','agency.php','class="agent-history"'],
    'customer_activity'=>['user','user_recent_activity.php','cancellationReason'],
];
[$role,$file,$marker] = $pages[$argv[1] ?? ''] ?? throw new RuntimeException('Select a supported page.');
$stmt = $pdo->prepare('SELECT id,name FROM users WHERE role=? LIMIT 1');
$stmt->execute([$role]);
$fixtureUser = $stmt->fetch();
if (!$fixtureUser) throw new RuntimeException('No fixture user for the selected role.');
startSession();
$_SESSION['user_id']=(int)$fixtureUser['id'];
$_SESSION['name']=$fixtureUser['name'];
$_SESSION['role']=$role;
$_SERVER['REQUEST_METHOD']='GET';
ob_start();
require $file;
$html=ob_get_clean();
if (!str_contains($html,$marker)) throw new RuntimeException('Expected page content not rendered.');
session_destroy();
echo 'PASS: ' . $argv[1] . " renders.\n";
