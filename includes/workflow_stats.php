<?php
/** Count customer pickup requests separately from shop delivery tasks. */
function getAdminWorkflowStats(PDO $pdo): array {
    $pickups = $pdo->query("SELECT COUNT(*) AS total,
        COALESCE(SUM(status='completed'),0) AS completed,
        COALESCE(SUM(status='cancelled'),0) AS cancelled,
        COALESCE(SUM(status='pending'),0) AS pending,
        COALESCE(SUM(status='assigned'),0) AS assigned
        FROM pickups WHERE COALESCE(task_type,'pickup') <> 'delivery'")->fetch();
    $orders = $pdo->query("SELECT COUNT(*) AS total,
        COALESCE(SUM(status='delivered'),0) AS delivered,
        COALESCE(SUM(status='cancelled'),0) AS cancelled,
        COALESCE(SUM(status='pending'),0) AS pending,
        COALESCE(SUM(status='confirmed'),0) AS confirmed,
        COALESCE(SUM(status='assigned'),0) AS assigned
        FROM orders")->fetch();
    return ['pickups'=>array_map('intval',$pickups),'orders'=>array_map('intval',$orders)];
}
