<?php
// Uses connection-scoped temporary tables; application records are never changed.
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/workflow_stats.php';
$pdo->exec("CREATE TEMPORARY TABLE pickups (id INT PRIMARY KEY,task_type VARCHAR(20),status VARCHAR(20));
    CREATE TEMPORARY TABLE orders (id INT PRIMARY KEY,status VARCHAR(20))");
$expectedEmpty=['pickups'=>['total'=>0,'completed'=>0,'cancelled'=>0,'pending'=>0,'assigned'=>0],
    'orders'=>['total'=>0,'delivered'=>0,'cancelled'=>0,'pending'=>0,'confirmed'=>0,'assigned'=>0]];
if (getAdminWorkflowStats($pdo)!==$expectedEmpty) throw new RuntimeException('Empty totals should be zero.');
$pdo->exec("INSERT INTO pickups VALUES (1,NULL,'pending'),(2,'pickup','completed'),(3,'pickup','cancelled'),(4,'pickup','assigned'),
    (5,'delivery','completed'),(6,'delivery','cancelled'),(7,'delivery','assigned');
    INSERT INTO orders VALUES (1,'pending'),(2,'confirmed'),(3,'assigned'),(4,'delivered'),(5,'cancelled')");
$stats=getAdminWorkflowStats($pdo);
if ($stats['pickups']!==['total'=>4,'completed'=>1,'cancelled'=>1,'pending'=>1,'assigned'=>1]) throw new RuntimeException('Pickup status breakdown is incorrect.');
if ($stats['orders']!==['total'=>5,'delivered'=>1,'cancelled'=>1,'pending'=>1,'confirmed'=>1,'assigned'=>1]) throw new RuntimeException('Order status breakdown is incorrect.');
foreach ($stats as $group) {
    $total=$group['total']; unset($group['total']);
    if ($total!==array_sum($group)) throw new RuntimeException('Status totals do not reconcile.');
}
echo "PASS: empty totals, legacy pickups, delivery exclusion, all status counts, and reconciled totals.\n";
