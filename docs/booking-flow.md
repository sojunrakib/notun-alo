# Pickup booking pipeline

Both `chatbot.php` and `frontend/index.php` send chat messages to the authenticated `chatbot_api.php` endpoint. The standalone frontend previously used the RAG `/chat` endpoint directly, which has no database booking action. Document uploads still use the RAG upload service.

Booking runs locally before caching, RAG, or hosted model calls. The flow asks for a preferred date, a daily time range, material, estimated weight, full pickup address, and Bangladesh mobile number. Details supplied together are retained. Review and explicit confirmation are required before saving.

Dates use Asia/Dhaka. “Tomorrow” means the next calendar day; “day after tomorrow” means two days later. Today, past dates, and invalid calendar dates are rejected. Draft dates are checked again at confirmation in case a draft has expired overnight.

The collection window begins on the requested date and ends the following day. The customer chooses morning (09:00–13:00), afternoon (13:00–18:00), or flexible (09:00–18:00) as a preferred daily range. These are requested availability windows, not a promise of agency capacity or arrival. The agency must contact the customer to confirm arrival.

The application automatically adds nullable `schedule_date_end`, `schedule_window_start`, `schedule_window_end`, `pickup_address`, and `pickup_phone` columns to `pickups` on startup. The database account needs ALTER permission for that first run. Legacy/form requests keep their existing date and show “Time to be arranged” rather than receiving invented time ranges.

A transaction locks the user/session draft, inserts a pending pickup, and consumes the draft together. A failed insert rolls back; duplicate confirmations cannot consume the same draft twice. Only a committed insert produces a saved response and request ID. Automatic agency assignment runs afterward; assignment failure leaves a real pending request.

Admin Manage Pickups displays the saved ID, address, phone, date range, and daily hours. Its Tomorrow/date filter includes requests whose collection windows cover the selected day, for every status. Status filters can narrow this to pending or assigned requests. Agency tasks and chat pickup history show the same saved window. Saved contact details take priority over mutable profile contacts.

Run isolated integration checks in PowerShell:

```powershell
$env:BOOKING_TEST_DSN='mysql:host=127.0.0.1;port=3306;charset=utf8mb4'
$env:BOOKING_TEST_USER='root'
php tests/chatbot_booking_test.php
```

The DSN must omit `dbname`. The test creates a randomly named `codex_booking_test_*` database and removes that database in a finally block. It does not load application configuration or use the application database. It checks English/Bengali flows, timezone boundaries, relative dates, validation, corrections, user/session isolation, persistence, duplicate confirmations, cancellation, and rollback after a simulated database failure.
