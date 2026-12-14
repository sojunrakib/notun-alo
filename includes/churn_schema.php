<?php
function migrateChurnActivity(PDO $pdo): void {
    foreach (['last_login_at','last_activity_at'] as $column) {
        $check=$pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME=?");
        $check->execute([$column]);
        if (!$check->fetchColumn()) $pdo->exec("ALTER TABLE users ADD COLUMN `$column` DATETIME NULL DEFAULT NULL");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_ml_scores (
        user_id INT NOT NULL PRIMARY KEY,churn_score DECIMAL(6,5) NOT NULL,
        risk_label ENUM('low','medium','high') NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_user_ml_scores_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
}
