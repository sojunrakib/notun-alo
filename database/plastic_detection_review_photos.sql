CREATE TABLE IF NOT EXISTS `plastic_detection_review_photos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `review_id` BIGINT UNSIGNED NOT NULL,
  `photo_path` VARCHAR(500) NOT NULL,
  `preview_path` VARCHAR(500) NOT NULL,
  `detections_json` LONGTEXT NOT NULL,
  `transparent_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `colored_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_plastic_review_photos_review` (`review_id`,`id`),
  CONSTRAINT `fk_plastic_review_photos_review` FOREIGN KEY (`review_id`)
    REFERENCES `plastic_detection_reviews` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
