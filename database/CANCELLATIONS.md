# Cancellation tracking

Apply the additive, repeatable migration before deploying these PHP files:

```powershell
C:\xampp\php\php.exe database/migrate_cancellations.php
```

It uses the existing `.env` connection. The existing `init_db.php` setup flow also applies this migration for new installations. No credentials belong in this document.

Agents cancel only their assigned tasks from **My Tasks**. A preset reason is mandatory; **Other** also requires written details. Completed and cancelled tasks cannot be cancelled again. Cancellation and the linked order update, inventory restoration, points refund, and audit insertion run in one transaction. No collection rewards are awarded for cancellation. Existing photo reviews remain available as historical evidence; cancelled tasks cannot confirm them.

**Cancellations** is an admin-only report displaying counts, saved reasons, agent, customer, timestamp, refund status, filters, and CSV export. It appears only in the admin navigation, and the page requires the admin role. Agents retain the cancellation action on assigned tasks, and customers retain their own status/reason details in recent activity. Delivery plus linked order is one cancellation, so it is not counted twice. Existing cancelled orders without historical reason data remain in Manage Orders; no reason or audit record is fabricated for them.

The `task_cancellations` table stores `pickup_id`, optional `order_id`, `task_type`, `user_id`, `agency_id`, `reason_code`, a snapshot `reason_label`, free text `reason_details`, `cancelled_at`, `points_refunded`, and `refund_status`. Audit IDs deliberately have no cascading foreign keys so deleting an account does not erase its cancellation record.

Example reporting queries:

```sql
SELECT task_type, COUNT(*) AS cancellations
FROM task_cancellations GROUP BY task_type;

SELECT reason_code, reason_label, COUNT(*) AS cancellations
FROM task_cancellations GROUP BY reason_code, reason_label;

SELECT * FROM task_cancellations
WHERE cancelled_at >= '2026-10-01' AND cancelled_at < '2026-11-01'
ORDER BY cancelled_at DESC;

-- Status totals also include legacy cancelled orders without saved reasons.
SELECT COUNT(*) FROM orders WHERE status = 'cancelled';
SELECT COUNT(*) FROM pickups
WHERE status = 'cancelled' AND COALESCE(task_type, 'pickup') <> 'delivery';
```

## Legacy data

Earlier deliveries had no exact order ID. Migration links a delivery automatically only when its customer and agency have exactly one assigned order and exactly one assigned delivery. Other deliveries appear in the admin cancellation page under **Older deliveries needing an order link**. Verify and select the original order there before the agent completes or cancels the delivery. A unique index prevents sharing one order between delivery tasks.

Earlier points orders did not store the original charge. New purchases save `orders.points_paid` and cancellation returns that exact amount without changing lifetime recycling points. Older points orders can still be cancelled and their inventory is restored, but the refund is marked `review_required`; an administrator must reconcile the original deduction and refund it manually. Do not infer the original charge from today's product price. If the original charge is independently verified before cancellation, populate `orders.points_paid` with that verified amount to allow automatic refund.

## Verification

`tests/cancellations_test.php` uses an explicitly supplied **empty test database** via `CANCELLATION_TEST_DSN`, `CANCELLATION_TEST_USER`, and `CANCELLATION_TEST_PASS`. It refuses a nonempty database and does not read `.env`. It exercises real MySQL/MariaDB transactions, repeatable migrations, reason validation, agency ownership, terminal states, exact order isolation, stock restoration, original points refunds, duplicate prevention, rollback after audit failure, and legacy reconciliation. The script leaves fixtures in the test database for inspection.
