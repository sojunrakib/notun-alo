-- Fix: Applink masked subscriber IDs are longer than 100 characters.
-- Run once on databases created with the first version of phone_verification.sql.
ALTER TABLE phone_verifications
    DROP INDEX idx_phone_verification_subscriber,
    MODIFY subscriber_id VARCHAR(1024) NOT NULL,
    ADD KEY idx_phone_verification_subscriber (subscriber_id(191));

ALTER TABLE applink_subscription_events
    DROP INDEX uq_applink_event,
    MODIFY subscriber_id VARCHAR(1024) NOT NULL,
    ADD UNIQUE KEY uq_applink_event (subscriber_id(191), status, event_time_stamp);
