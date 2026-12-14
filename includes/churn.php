<?php
/** Successful authenticated customer requests count as activity; admin bonuses do not. */
function recordUserActivity(PDO $pdo, int $userId, bool $login = false): void {
    $sql = $login
        ? "UPDATE users SET last_login_at=NOW(),last_activity_at=NOW() WHERE id=? AND role='user'"
        : "UPDATE users SET last_activity_at=NOW() WHERE id=? AND role='user'
            AND (last_activity_at IS NULL OR last_activity_at < DATE_SUB(NOW(),INTERVAL 1 MINUTE))";
    $pdo->prepare($sql)->execute([$userId]);
}

function refreshChurnScores(PDO $pdo, ?string $asOf = null): array {
    $sql = file_get_contents(__DIR__ . '/../database/churn_activity_query.sql');
    if ($sql === false) throw new RuntimeException('Churn activity query is unavailable.');
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$asOf ?? $pdo->query('SELECT NOW()')->fetchColumn()]);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $upsert = $pdo->prepare('INSERT INTO user_ml_scores (user_id,churn_score,risk_label,updated_at)
        VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE churn_score=VALUES(churn_score),risk_label=VALUES(risk_label),updated_at=NOW()');
    foreach ($users as $user) $upsert->execute([$user['id'],$user['churn_score'],$user['risk_label']]);
    return $users;
}
