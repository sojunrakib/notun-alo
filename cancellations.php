<?php
require_once 'includes/config.php';
require_once 'includes/cancellations.php';
requireRole('admin');
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['admin','agency','user'], true)) { http_response_code(403); exit; }
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$flash = null;
// Explicit reconciliation for old tasks whose exact order cannot be inferred safely.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($role !== 'admin' || !hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403); exit('Invalid request.');
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT * FROM pickups WHERE id=? AND task_type='delivery' AND status='assigned' AND order_id IS NULL FOR UPDATE");
        $stmt->execute([(int)($_POST['pickup_id'] ?? 0)]);
        $task = $stmt->fetch();
        if (!$task) throw new DomainException('This task no longer needs linking.');
        $stmt = $pdo->prepare("SELECT id FROM orders WHERE id=? AND user_id=? AND agency_id=? AND status='assigned' FOR UPDATE");
        $stmt->execute([(int)($_POST['order_id'] ?? 0), $task['user_id'], $task['agency_id']]);
        $orderId = $stmt->fetchColumn();
        if (!$orderId) throw new DomainException('Choose an assigned order for the same customer and agency.');
        $stmt = $pdo->prepare('SELECT id FROM pickups WHERE order_id=?');
        $stmt->execute([$orderId]);
        if ($stmt->fetchColumn()) throw new DomainException('That order already has a delivery task.');
        $pdo->prepare('UPDATE pickups SET order_id=? WHERE id=?')->execute([$orderId,$task['id']]);
        $pdo->commit();
        $flash = 'Delivery linked successfully.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[Legacy delivery link] ' . $e->getMessage());
        $flash = $e instanceof DomainException ? $e->getMessage() : 'Could not link this delivery.';
    }
}
$where = [];
$params = [];
if ($role !== 'admin') {
    $where[] = $role === 'agency' ? 'c.agency_id=?' : 'c.user_id=?';
    $params[] = (int)$_SESSION['user_id'];
}
$reason = (string)($_GET['reason'] ?? '');
$type = (string)($_GET['type'] ?? '');
$from = (string)($_GET['from'] ?? '');
$to = (string)($_GET['to'] ?? '');
if (isset(cancellationReasons()[$reason])) { $where[] = 'c.reason_code=?'; $params[] = $reason; }
if (in_array($type, ['pickup','delivery'], true)) { $where[] = 'c.task_type=?'; $params[] = $type; }
foreach (['from' => $from, 'to' => $to] as $key => $date) {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($parsed && $parsed->format('Y-m-d') === $date) {
        $where[] = $key === 'from' ? 'c.cancelled_at >= ?' : 'c.cancelled_at < DATE_ADD(?, INTERVAL 1 DAY)';
        $params[] = $date;
    }
}
$stmt = $pdo->prepare('SELECT c.*,u.name AS customer,a.name AS agent FROM task_cancellations c
    LEFT JOIN users u ON u.id=c.user_id LEFT JOIN users a ON a.id=c.agency_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.cancelled_at DESC,c.id DESC');
$stmt->execute($params);
$rows = $stmt->fetchAll();
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cancellations.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Task ID','Order ID','Type','Customer','Agent','Reason code','Reason','Details','Cancelled at','Points refunded','Refund status']);
    foreach ($rows as $row) {
        $values = array_map(static function ($value) {
            $value = (string)$value;
            return preg_match('/^[\s]*[=+@\-]/u', $value) ? "'" . $value : $value;
        }, [$row['pickup_id'],$row['order_id'],$row['task_type'],$row['customer'],$row['agent'],$row['reason_code'],$row['reason_label'],$row['reason_details'],$row['cancelled_at'],$row['points_refunded'],$row['refund_status']]);
        fputcsv($out, $values);
    }
    fclose($out); exit;
}
$pickupsCount = count(array_filter($rows, static fn($row) => $row['task_type'] === 'pickup'));
$reasonCounts = [];
foreach ($rows as $row) $reasonCounts[$row['reason_label']] = ($reasonCounts[$row['reason_label']] ?? 0) + 1;
$legacy = $role === 'admin' ? $pdo->query("SELECT p.id,p.user_id,p.agency_id,p.category,u.name AS customer FROM pickups p
    JOIN users u ON u.id=p.user_id WHERE p.task_type='delivery' AND p.status='assigned' AND p.order_id IS NULL")->fetchAll() : [];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cancellations — Notun Alo</title><link rel="stylesheet" href="assets/css/style.css"></head>
<body><?php include 'includes/navbar.php'; ?>
<main class="main-content"><div class="container" style="padding:24px;">
<h1>Cancellation history</h1>
<p>Cancelled pickups, parcels and orders, with the reasons saved by agents.</p>
<?php if ($flash): ?><p role="status"><?= e($flash) ?></p><?php endif; ?>
<form method="GET" class="card" style="display:flex;gap:12px;flex-wrap:wrap;padding:16px;align-items:end;">
    <label>Type <select name="type"><option value="">All tasks</option><?php foreach (['pickup'=>'Pickups','delivery'=>'Deliveries / orders'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $type===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label>Reason <select name="reason"><option value="">All reasons</option><?php foreach (cancellationReasons() as $value=>$label): ?><option value="<?= e($value) ?>" <?= $reason===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
    <button class="btn btn-primary">Filter</button><button class="btn" name="export" value="1">Export CSV</button><a href="cancellations.php">Reset</a>
</form>
<p><strong><?= count($rows) ?> cancellations</strong> · <?= $pickupsCount ?> pickups · <?= count($rows)-$pickupsCount ?> deliveries / orders</p>
<p>A cancelled delivery and its linked order count as one cancellation.</p>
<?php foreach ($reasonCounts as $label=>$count): ?><p><?= e($label) ?>: <strong><?= $count ?></strong></p><?php endforeach; ?>
<div class="card" style="overflow-x:auto;padding:16px;"><table class="data-table"><thead><tr><th>Task / order</th><th>Customer</th><th>Agent</th><th>Reason and details</th><th>Cancelled at</th><th>Points refund</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="6">No cancellations found.</td></tr><?php endif; ?>
<?php foreach ($rows as $row): ?><tr>
<td><?= e(ucfirst($row['task_type'])) ?> #<?= (int)$row['pickup_id'] ?><?php if ($row['order_id']): ?><br>Order #<?= (int)$row['order_id'] ?><?php endif; ?></td>
<td><?= e($row['customer'] ?? 'Deleted customer') ?></td><td><?= e($row['agent'] ?? 'Deleted agent') ?></td>
<td><strong><?= e($row['reason_label']) ?></strong><?php if ($row['reason_details'] !== ''): ?><br><?= nl2br(e($row['reason_details'])) ?><?php endif; ?></td>
<td><?= e($row['cancelled_at']) ?></td><td><?= $row['refund_status'] === 'refunded' ? (int)$row['points_refunded'].' points returned' : ($row['refund_status'] === 'review_required' ? 'Admin review required: original points charge unavailable' : 'Not applicable') ?></td>
</tr><?php endforeach; ?></tbody></table></div>
<?php if ($legacy): ?><section class="card" style="padding:16px;margin-top:20px;"><h2>Older deliveries needing an order link</h2><p>Verify the original order before linking. Each order can have one delivery task.</p>
<?php foreach ($legacy as $task): ?>
<form method="POST" style="margin:12px 0;">
<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="pickup_id" value="<?= (int)$task['id'] ?>">
<label>Task #<?= (int)$task['id'] ?> — <?= e($task['customer']) ?> — <?= e($task['category']) ?>
<select name="order_id" required><option value="">Select the exact order</option>
<?php $options=$pdo->prepare("SELECT o.id,p.name FROM orders o JOIN products p ON p.id=o.product_id WHERE o.user_id=? AND o.agency_id=? AND o.status='assigned' AND NOT EXISTS (SELECT 1 FROM pickups linked WHERE linked.order_id=o.id)"); $options->execute([$task['user_id'],$task['agency_id']]); foreach ($options->fetchAll() as $option): ?><option value="<?= (int)$option['id'] ?>">Order #<?= (int)$option['id'] ?> — <?= e($option['name']) ?></option><?php endforeach; ?>
</select></label> <button class="btn btn-primary">Save order link</button></form>
<?php endforeach; ?></section><?php endif; ?>
</div></main></body></html>
