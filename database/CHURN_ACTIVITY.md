# Activity-based churn policy

Apply `php database/migrate_churn_activity.php` before deploying the updated PHP files. This adds nullable `users.last_login_at` and `users.last_activity_at`, ensures the completion timestamp columns and score cache exist, and refreshes all customer scores. The normal `init_db.php` flow also installs the tracking columns.

Risk uses the latest of registration, successful login, authenticated customer activity, pickup request creation, successful pickup completion, shop order creation, or successful delivery. An agent-created delivery task and admin-awarded bonus do not count as customer activity. Failed logins do not count. Old scheduled pickup dates are not assumed to be activity dates.

- Green / low: active less than six calendar months ago.
- Orange / medium: inactive for at least six calendar months, up to and including one year.
- Red / high: inactive for more than one calendar year.

Registration is the fallback for accounts without other activity. Historical login times are unknown and remain NULL. Existing request and completion records supply known historical activity; the system does not pretend every account logged in during migration.

The displayed churn percentage is an inactivity index, **not a predicted probability**. It rises with inactivity: green 0–39%, orange 40–70%, red 71–100%. Both colors and filters use the actual calendar-based risk label, rather than rounded percentage comparisons.

The dashboard refreshes the persisted `user_ml_scores` from the shared SQL policy on every visit, including customers without a preexisting score. `php database/refresh_churn_scores.php` can be scheduled for other cache consumers. The existing `python score_users.py` entry point delegates to that same PHP command (set `PHP_BINARY` when necessary), so an old trained model cannot overwrite the new rules. Model training files remain available as historical experiments.

Customer login and authenticated requests record activity immediately. Page activity writes are throttled to once per minute per user. Risk is recomputed when the monitor or scoring command runs, so returning customers return to green on the next refresh.

Run `php tests/churn_activity_test.php` for boundary, leap-year, recency-source, persisted-score, and activity-tracking checks. Fixtures use only temporary tables and never change application customers. Run the existing read-only admin dashboard rendering check afterward.
