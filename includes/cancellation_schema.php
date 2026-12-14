<?php
function migrateCancellations(PDO $pdo): void {
    // Metadata checks make repeated execution safe on MySQL and MariaDB.
    foreach (['pickups' => ['order_id' => 'INT NULL'], 'orders' => ['points_paid' => 'INT UNSIGNED NULL']] as $table => $columns) {
        foreach ($columns as $column => $definition) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
            $check->execute([$table, $column]);
            if (!$check->fetchColumn()) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }
    $checkIndex = $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pickups' AND INDEX_NAME='uq_delivery_order'");
    if (!$checkIndex->fetchColumn()) $pdo->exec('ALTER TABLE pickups ADD UNIQUE KEY uq_delivery_order (order_id)');
    $pdo->exec("ALTER TABLE pickups MODIFY status ENUM('pending','assigned','completed','cancelled') NOT NULL DEFAULT 'pending'");
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_cancellations (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        pickup_id INT NOT NULL,
        order_id INT NULL,
        user_id INT NOT NULL,
        agency_id INT NOT NULL,
        task_type VARCHAR(20) NOT NULL,
        reason_code VARCHAR(50) NOT NULL,
        reason_label VARCHAR(255) NOT NULL,
        reason_details TEXT NOT NULL,
        points_refunded INT NULL,
        refund_status VARCHAR(30) NOT NULL,
        cancelled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_cancelled_pickup (pickup_id),
        UNIQUE KEY uq_cancelled_order (order_id),
        KEY idx_cancellation_reason (reason_code,cancelled_at),
        KEY idx_cancellation_agency (agency_id,cancelled_at),
        KEY idx_cancellation_user (user_id,cancelled_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Link only unambiguous legacy deliveries. Never guess among multiple orders.
    $pdo->exec("UPDATE pickups p
        JOIN (SELECT user_id,agency_id,MIN(id) AS order_id FROM orders
              WHERE status='assigned' GROUP BY user_id,agency_id HAVING COUNT(*)=1) o
          ON o.user_id=p.user_id AND o.agency_id=p.agency_id
        JOIN (SELECT user_id,agency_id FROM (SELECT * FROM pickups) legacy
              WHERE task_type='delivery' AND status='assigned'
              GROUP BY user_id,agency_id HAVING COUNT(*)=1) single_task
          ON single_task.user_id=p.user_id AND single_task.agency_id=p.agency_id
        SET p.order_id=o.order_id
        WHERE p.task_type='delivery' AND p.status='assigned' AND p.order_id IS NULL
          AND NOT EXISTS (SELECT 1 FROM (SELECT order_id FROM pickups WHERE order_id IS NOT NULL GROUP BY order_id) linked WHERE linked.order_id=o.order_id)");
}

