<?php
function migrateCompletionDates(PDO $pdo): void {
    foreach (['pickups'=>'completed_at','orders'=>'delivered_at'] as $table=>$column) {
        $check=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $check->execute([$table,$column]);
        if (!$check->fetchColumn()) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` DATETIME NULL DEFAULT NULL");
    }
}
