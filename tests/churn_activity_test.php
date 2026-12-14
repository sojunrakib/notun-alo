<?php
// All fixtures and cached scores live in connection-scoped temporary tables.
if (PHP_SAPI !== 'cli') exit(1);
session_save_path(__DIR__);
require_once __DIR__ . '/../includes/config.php';
$pdo->exec("CREATE TEMPORARY TABLE users (id INT PRIMARY KEY,name VARCHAR(100),email VARCHAR(100),role VARCHAR(20),created_at DATETIME,last_login_at DATETIME,last_activity_at DATETIME);
    CREATE TEMPORARY TABLE pickups (id INT PRIMARY KEY,user_id INT,task_type VARCHAR(20),status VARCHAR(20),created_at DATETIME,completed_at DATETIME);
    CREATE TEMPORARY TABLE orders (id INT PRIMARY KEY,user_id INT,status VARCHAR(20),created_at DATETIME,delivered_at DATETIME);
    CREATE TEMPORARY TABLE user_ml_scores (user_id INT PRIMARY KEY,churn_score DECIMAL(6,5),risk_label VARCHAR(20),updated_at DATETIME)");
$checks=0;
function verifyChurn(bool $condition,string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
$insert=$pdo->prepare("INSERT INTO users VALUES (?,?,'fixture@example.test','user',?,NULL,NULL)");
$dates=[
    1=>'2026-10-16 12:00:00',2=>'2026-04-16 12:00:01',3=>'2026-04-16 12:00:00',
    4=>'2026-04-16 11:59:59',5=>'2025-10-16 12:00:00',6=>'2025-10-16 11:59:59',7=>'2023-01-01 00:00:00',
];
foreach ($dates as $id=>$date) $insert->execute([$id,'Fixture '.$id,$date]);
for ($id=8;$id<=16;$id++) $insert->execute([$id,'Fixture '.$id,'2024-01-01 00:00:00']);
$pdo->exec("UPDATE users SET last_login_at='2026-10-01' WHERE id=8;
    UPDATE users SET last_activity_at='2026-10-02' WHERE id=9;
    UPDATE users SET role='admin' WHERE id=16;
    INSERT INTO pickups VALUES (1,10,'pickup','pending','2026-09-01',NULL),
        (2,11,'pickup','completed','2024-01-01','2026-09-02'),
        (3,14,'delivery','assigned','2026-10-01',NULL),
        (4,15,'pickup','cancelled','2024-01-01',NULL);
    INSERT INTO orders VALUES (1,12,'pending','2026-09-03',NULL),(2,13,'delivered','2024-01-01','2026-09-04')");
$rows=refreshChurnScores($pdo,'2026-10-16 12:00:00');
$byId=array_column($rows,null,'id');
foreach ([1=>'low',2=>'low',3=>'medium',4=>'medium',5=>'medium',6=>'high',7=>'high',
    8=>'low',9=>'low',10=>'low',11=>'low',12=>'low',13=>'low',14=>'high',15=>'high'] as $id=>$expected) {
    verifyChurn($byId[$id]['risk_label']===$expected,'Incorrect risk for fixture '.$id);
}
verifyChurn(!isset($byId[16]),'Admins must not be scored');
verifyChurn((float)$byId[1]['churn_score']===0.0,'New account should start healthy');
verifyChurn((float)$byId[7]['churn_score']===1.0,'Long inactivity should reach maximum score');
verifyChurn($byId[8]['last_activity']==='2026-10-01 00:00:00','Latest login is used');
verifyChurn($byId[13]['last_activity']==='2026-09-04 00:00:00','Delivery completion is used');
foreach ($rows as $row) {
    $score=(float)$row['churn_score'];
    verifyChurn(match($row['risk_label']) {'low'=>$score<0.4,'medium'=>$score>=0.4 && $score<=0.7,'high'=>$score>0.7 && $score<=1.0},'Score and risk disagree');
}
verifyChurn((float)$byId[2]['churn_score'] <= (float)$byId[3]['churn_score']
    && (float)$byId[5]['churn_score'] < (float)$byId[6]['churn_score'],'Scores rise across calendar cutoffs');
verifyChurn((int)$pdo->query('SELECT COUNT(*) FROM user_ml_scores')->fetchColumn()===15,'Scores persisted for every customer');
// Verify calendar arithmetic at a leap-year month end, not an assumed 180 days.
$pdo->exec("UPDATE users SET created_at='2024-02-29 12:00:00' WHERE id=1");
$leap=array_column(refreshChurnScores($pdo,'2024-08-31 12:00:00'),null,'id');
verifyChurn($leap[1]['risk_label']==='medium','Six calendar months at month end');
recordUserActivity($pdo,7,true);
$user=$pdo->query('SELECT last_login_at,last_activity_at FROM users WHERE id=7')->fetch();
verifyChurn($user['last_login_at']!==null && $user['last_login_at']===$user['last_activity_at'],'Successful login records activity');
$afterLogin=array_column(refreshChurnScores($pdo),null,'id');
verifyChurn($afterLogin[7]['risk_label']==='low','Returning user becomes healthy');
recordUserActivity($pdo,6);
verifyChurn($pdo->query('SELECT last_activity_at FROM users WHERE id=6')->fetchColumn()!==null,'Authenticated activity recorded');
verifyChurn($pdo->query('SELECT last_login_at FROM users WHERE id=6')->fetchColumn()===null,'Page visit is distinct from login');
recordUserActivity($pdo,16,true);
verifyChurn($pdo->query('SELECT last_login_at FROM users WHERE id=16')->fetchColumn()===null,'Admin excluded from tracking');
session_destroy();
echo "PASS: $checks churn checks, using only temporary fixtures.\n";
