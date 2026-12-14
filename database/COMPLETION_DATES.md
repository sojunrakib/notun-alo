# Request and completion dates

Run `php database/migrate_completion_dates.php` before deploying the updated agency and admin pages. New installations also apply this migration through `init_db.php`.

- `pickups.created_at`: when a pickup request or delivery task was created.
- `pickups.schedule_date`: scheduled service date, not the completion date.
- `pickups.completed_at`: successful pickup collection or delivery task completion time, saved by both completion paths in `agency.php`.
- `orders.created_at`: when the customer placed the shop order.
- `orders.delivered_at`: successful delivery time, saved together with its exact linked delivery task in one transaction.
- `task_cancellations.cancelled_at`: when an agent cancelled a task.

The new completion columns are nullable. Earlier completed records retain NULL because their actual completion times were never recorded. Admin lists display “Historical date not recorded” for those records. Cancellation does not set completion timestamps.

The admin dashboard uses matching cards in this order: waste collected, registered users, products, pickup requests, orders, pending, completed, cancelled. Cancelled, pending, and completed combine customer pickups and shop orders, with a separate pickup/order breakdown below each count. Pending includes confirmed and assigned tasks that are still unfinished. Completed includes collected pickups and delivered orders. Pickup counts exclude delivery tasks (including legacy NULL task types as pickups); shop order counts come directly from `orders`, so a delivery task does not inflate the totals. The displayed equation is pickups + orders = pending + completed + cancelled. Existing documentation and leaderboard sections remain in place.

Validation: `php tests/workflow_stats_test.php` checks the aggregate queries using temporary tables without changing application records. For a read-only dashboard rendering check, set `CANCELLATION_SMOKE_TEST=1` and run `php tests/cancellations_pages_smoke.php admin_dashboard`.
