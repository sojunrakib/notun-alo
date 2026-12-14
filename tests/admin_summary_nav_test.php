<?php
if (PHP_SAPI!=='cli') exit(1);
chdir(__DIR__.'/..');
session_save_path(__DIR__);
require_once 'includes/config.php';
require_once 'includes/workflow_stats.php';
$_GET=[];
foreach (['admin','agency','user'] as $testRole) {
    $_SESSION['role']=$testRole; $_SESSION['name']='Navigation test';
    ob_start(); include 'includes/navbar.php'; $navigation=ob_get_clean();
    $hasLink=str_contains($navigation,'href="cancellations.php"');
    if ($hasLink) throw new RuntimeException('Removed cancellation link is still visible for '.$testRole);
}
// Render admin cards from the actual database and check their order and totals.
$user=$pdo->query("SELECT id,name FROM users WHERE role='admin' LIMIT 1")->fetch();
$_SESSION['role']='admin'; $_SESSION['user_id']=(int)$user['id']; $_SESSION['name']=$user['name']; $_SESSION['lang']='en';
$_SERVER['REQUEST_METHOD']='GET';
ob_start(); require 'admin.php'; $html=ob_get_clean();
preg_match_all('/data-summary="([a-z]+)"/',$html,$cards);
if ($cards[1]!==['waste','users','products','pickups','orders','pending','completed','cancelled']) throw new RuntimeException('Dashboard card order incorrect');
if ($totalPickups+$totalOrders!==$totalPending+$totalCompleted+$totalCancelled) throw new RuntimeException('Dashboard status totals do not reconcile');
if (!str_contains($html,'Pending includes confirmed and assigned tasks.')) throw new RuntimeException('Pending explanation missing');
session_destroy();
echo "PASS: cancellation navigation removed, requested card order, status breakdown and reconciled totals.\n";
echo json_encode(['pickup_requests'=>$totalPickups,'shop_orders'=>$totalOrders,'pending'=>$totalPending,'completed'=>$totalCompleted,'cancelled'=>$totalCancelled,'products'=>(int)$totalProducts],JSON_PRETTY_PRINT)."\n";
