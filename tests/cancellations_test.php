<?php
// Integration tests; use an explicitly configured empty, disposable database.
require_once __DIR__ . '/../includes/cancellations.php';
require_once __DIR__ . '/../includes/cancellation_schema.php';
$dsn = getenv('CANCELLATION_TEST_DSN');
if (!$dsn || PHP_SAPI !== 'cli') throw new RuntimeException('Set CANCELLATION_TEST_DSN to an empty disposable MySQL database.');
$pdo = new PDO($dsn, getenv('CANCELLATION_TEST_USER') ?: 'root', getenv('CANCELLATION_TEST_PASS') ?: '', [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false,
]);
if ($pdo->query('SHOW TABLES')->fetch()) throw new RuntimeException('Refusing to use a nonempty test database.');
$checks = 0;
function check(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function rejected(callable $fn, string $message): void {
    try { $fn(); } catch (DomainException $e) { check(true, $message); return; }
    throw new RuntimeException($message);
}
$pdo->exec("CREATE TABLE pickups (id INT PRIMARY KEY,user_id INT NOT NULL,agency_id INT NULL,category VARCHAR(50),task_type VARCHAR(20),status ENUM('pending','assigned','completed') NOT NULL DEFAULT 'pending') ENGINE=InnoDB;
    CREATE TABLE orders (id INT PRIMARY KEY,user_id INT NOT NULL,agency_id INT,product_id INT,payment_type VARCHAR(20),status VARCHAR(20)) ENGINE=InnoDB;
    CREATE TABLE products (id INT PRIMARY KEY,stock INT,price_points INT) ENGINE=InnoDB;
    CREATE TABLE rewards (user_id INT PRIMARY KEY,total_points INT,lifetime_points INT) ENGINE=InnoDB;
    INSERT INTO products VALUES (1,3,999);
    INSERT INTO rewards VALUES (10,20,500);
    INSERT INTO pickups VALUES (1,10,2,'Paper','pickup','assigned'),(2,10,3,'Metal','pickup','assigned'),(3,10,2,'Paper','pickup','completed'),
      (4,10,2,'Paper','pickup','pending'),(5,11,2,'Product','delivery','assigned'),
      (6,12,2,'Product','delivery','assigned'),(7,12,2,'Product','delivery','assigned');
    INSERT INTO orders VALUES (5,11,2,1,'cash','assigned'),(6,12,2,1,'cash','assigned'),(7,12,2,1,'cash','assigned')");
migrateCancellations($pdo);
migrateCancellations($pdo);
check((int)$pdo->query('SELECT order_id FROM pickups WHERE id=5')->fetchColumn()===5, 'Unambiguous legacy delivery linked');
check($pdo->query('SELECT order_id FROM pickups WHERE id=6')->fetchColumn()===null, 'Ambiguous legacy delivery untouched');
rejected(fn()=>validateCancellationReason('', ''), 'Reason required');
rejected(fn()=>validateCancellationReason('invented', ''), 'Preset validated');
rejected(fn()=>validateCancellationReason('other', " \n "), 'Other requires details');
rejected(fn()=>validateCancellationReason('other', str_repeat('a',2001)), 'Details bounded');
check(validateCancellationReason('other','  Customer moved  ')==='Customer moved', 'Details trimmed');
rejected(fn()=>cancelAssignedTask($pdo,2,2,'unreachable',''), 'Another agency cannot cancel');
rejected(fn()=>cancelAssignedTask($pdo,3,2,'unreachable',''), 'Completed task protected');
rejected(fn()=>cancelAssignedTask($pdo,4,2,'unreachable',''), 'Pending task protected');
rejected(fn()=>cancelAssignedTask($pdo,404,2,'unreachable',''), 'Missing task protected');
rejected(fn()=>cancelAssignedTask($pdo,6,2,'unreachable',''), 'Unlinked delivery protected');
cancelAssignedTask($pdo,1,2,'unsupported_items','Furniture is not accepted');
check($pdo->query('SELECT status FROM pickups WHERE id=1')->fetchColumn()==='cancelled', 'Pickup cancelled');
$audit=$pdo->query('SELECT * FROM task_cancellations WHERE pickup_id=1')->fetch();
check($audit['reason_details']==='Furniture is not accepted' && $audit['reason_code']==='unsupported_items' && $audit['cancelled_at']!==null, 'Audit records reason and time');
check((int)$pdo->query('SELECT total_points FROM rewards WHERE user_id=10')->fetchColumn()===20, 'Cancelled pickup awards no points');
rejected(fn()=>cancelAssignedTask($pdo,1,2,'other','Retry'), 'Duplicate cancellation rejected');
check((int)$pdo->query('SELECT COUNT(*) FROM task_cancellations WHERE pickup_id=1')->fetchColumn()===1, 'One audit per cancellation');
cancelAssignedTask($pdo,5,2,'customer_unavailable','');
check($pdo->query('SELECT status FROM orders WHERE id=5')->fetchColumn()==='cancelled', 'Cash order cancelled');
check((int)$pdo->query('SELECT stock FROM products WHERE id=1')->fetchColumn()===4, 'Stock restored');
check($pdo->query('SELECT status FROM orders WHERE id=6')->fetchColumn()==='assigned', 'Unrelated order unchanged');
$pdo->exec("INSERT INTO orders (id,user_id,agency_id,product_id,payment_type,status,points_paid) VALUES
    (8,10,2,1,'points','assigned',70),(9,10,2,1,'points','assigned',NULL),(10,10,2,1,'points','assigned',50);
    INSERT INTO pickups (id,user_id,agency_id,category,task_type,status,order_id) VALUES
    (8,10,2,'Product','delivery','assigned',8),(9,10,2,'Product','delivery','assigned',9),(10,10,2,'Product','delivery','assigned',10)");
cancelAssignedTask($pdo,8,2,'other','Wrong parcel');
check((int)$pdo->query('SELECT total_points FROM rewards WHERE user_id=10')->fetchColumn()===90, 'Refund original charge, not current price');
check((int)$pdo->query('SELECT lifetime_points FROM rewards WHERE user_id=10')->fetchColumn()===500, 'Refund preserves lifetime impact');
rejected(fn()=>cancelAssignedTask($pdo,8,2,'other','Retry'), 'Duplicate refund rejected');
check((int)$pdo->query('SELECT stock FROM products WHERE id=1')->fetchColumn()===5, 'Stock returned once');
cancelAssignedTask($pdo,9,2,'description_mismatch','');
check($pdo->query('SELECT refund_status FROM task_cancellations WHERE pickup_id=9')->fetchColumn()==='review_required', 'Legacy points charge flagged for review');
check((int)$pdo->query('SELECT total_points FROM rewards WHERE user_id=10')->fetchColumn()===90, 'Legacy refund never guessed');
// Force a late audit failure to prove preceding order/stock/refund writes roll back.
$pdo->exec("CREATE TRIGGER reject_test_audit BEFORE INSERT ON task_cancellations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulated audit failure'");
try { cancelAssignedTask($pdo,10,2,'unreachable',''); throw new RuntimeException('Expected audit failure'); }
catch (PDOException $e) { check(true, 'Audit failure raised'); }
check($pdo->query('SELECT status FROM pickups WHERE id=10')->fetchColumn()==='assigned', 'Failed cancellation rolls back task');
check($pdo->query('SELECT status FROM orders WHERE id=10')->fetchColumn()==='assigned', 'Failed cancellation rolls back order');
check((int)$pdo->query('SELECT stock FROM products WHERE id=1')->fetchColumn()===6, 'Failed cancellation rolls back stock');
check((int)$pdo->query('SELECT total_points FROM rewards WHERE user_id=10')->fetchColumn()===90, 'Failed cancellation rolls back refund');
check(!$pdo->inTransaction(), 'No transaction left open');
$pdo->exec('DROP TRIGGER reject_test_audit');
echo "PASS: $checks cancellation integration checks.\n";
