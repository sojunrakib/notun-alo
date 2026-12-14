-- Phone verification with Applink OTP (registration).
-- Adds three new tables; existing tables are not changed. Safe to run more than once.

CREATE TABLE IF NOT EXISTS phone_verifications (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    phone VARCHAR(20) NOT NULL,
    subscriber_id VARCHAR(1024) NOT NULL,         -- exactly as Applink returned it (masked IDs are long)
    subscription_status VARCHAR(30) NOT NULL,     -- REGISTERED / UNREGISTERED / INITIAL ...
    verified_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_phone_verification_user (user_id),
    KEY idx_phone_verification_subscriber (subscriber_id(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per OTP sent, for rate limiting. The number is stored only as a SHA-256 hash.
CREATE TABLE IF NOT EXISTS otp_requests (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    phone_hash CHAR(64) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_otp_phone (phone_hash, requested_at),
    KEY idx_otp_ip (ip, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Applink subscription notifications, de-duplicated on subscriber + status + timestamp.
CREATE TABLE IF NOT EXISTS applink_subscription_events (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    subscriber_id VARCHAR(1024) NOT NULL,
    status VARCHAR(30) NOT NULL,
    event_time_stamp VARCHAR(20) NOT NULL,
    frequency VARCHAR(20) NULL,
    received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_applink_event (subscriber_id(191), status, event_time_stamp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
