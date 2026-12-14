<?php
/** Shared cancellation rules. Call only after authenticating the agency. */
function cancellationReasons(): array {
    return [
        'unreachable' => 'Unable to reach the pickup or delivery location',
        'customer_unavailable' => 'Customer unavailable or could not be contacted',
        'unsupported_items' => 'Items are not accepted by our service',
        'description_mismatch' => 'Items do not match the request description',
        'customer_declined' => 'Customer no longer wants the pickup or delivery',
        'unsafe_location' => 'Location is unsafe or inaccessible',
        'other' => 'Other reason',
    ];
}

function validateCancellationReason(string $code, string $details): string {
    $reasons = cancellationReasons();
    if (!isset($reasons[$code])) throw new DomainException('Select a cancellation reason.');
    $details = trim($details);
    if (strlen($details) > 2000) throw new DomainException('Additional details must be at most 2000 bytes.');
    if ($code === 'other' && $details === '') throw new DomainException('Enter a reason when selecting Other.');
    return $details;
}

function cancelAssignedTask(PDO $pdo, int $pickupId, int $agencyId, string $code, string $details): void {
    $details = validateCancellationReason($code, $details);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM pickups WHERE id=? AND agency_id=? FOR UPDATE');
        $stmt->execute([$pickupId, $agencyId]);
        $pickup = $stmt->fetch();
        if (!$pickup || $pickup['status'] !== 'assigned') {
            throw new DomainException('This task is no longer assigned to you or has already ended.');
        }
        $orderId = null;
        $refund = null;
        if (($pickup['task_type'] ?? '') === 'delivery') {
            $orderId = $pickup['order_id'];
            if (!$orderId) throw new DomainException('This older delivery needs an exact order link. Ask an administrator to link it before cancelling.');
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id=? AND agency_id=? AND user_id=? FOR UPDATE');
            $stmt->execute([$orderId, $agencyId, $pickup['user_id']]);
            $order = $stmt->fetch();
            if (!$order || $order['status'] !== 'assigned') throw new DomainException('The linked order is no longer assigned to you.');
            $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=?")->execute([$orderId]);
            // The purchase flow reserves one item per order.
            $pdo->prepare('UPDATE products SET stock=stock+1 WHERE id=?')->execute([$order['product_id']]);
            if ($order['payment_type'] === 'points' && $order['points_paid'] !== null) {
                $refund = (int)$order['points_paid'];
                $pdo->prepare('INSERT INTO rewards (user_id,total_points,lifetime_points) VALUES (?,?,0)
                    ON DUPLICATE KEY UPDATE total_points=total_points+VALUES(total_points)')
                    ->execute([$order['user_id'], $refund]);
            }
        }
        $pdo->prepare("UPDATE pickups SET status='cancelled' WHERE id=? AND agency_id=? AND status='assigned'")
            ->execute([$pickupId, $agencyId]);
        $pdo->prepare('INSERT INTO task_cancellations
            (pickup_id,order_id,user_id,agency_id,task_type,reason_code,reason_label,reason_details,points_refunded,refund_status)
            VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$pickupId, $orderId, $pickup['user_id'], $agencyId,
                ($pickup['task_type'] ?? '') === 'delivery' ? 'delivery' : 'pickup',
                $code, cancellationReasons()[$code], $details, $refund,
                isset($order) && $order['payment_type'] === 'points' ? ($refund === null ? 'review_required' : 'refunded') : 'not_applicable']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
