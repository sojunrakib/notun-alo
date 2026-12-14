-- patch_missing_tables.sql
-- Adds emission_factors, category_averages view, and user_rank_cache
-- Safe to run multiple times (IF NOT EXISTS / INSERT IGNORE / CREATE OR REPLACE)

USE `notun_alo`;

CREATE TABLE IF NOT EXISTS `emission_factors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category` varchar(50) NOT NULL,
  `subcategory` varchar(100) NOT NULL,
  `co2_sa_adjusted` decimal(6,4) NOT NULL,
  `water_liters_per_kg` decimal(8,2) NOT NULL,
  `energy_kwh_per_kg` decimal(6,4) NOT NULL,
  `co2_equivalent_label` varchar(200) DEFAULT NULL,
  `is_ewaste` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category`),
  KEY `idx_subcategory` (`subcategory`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `emission_factors`
  (`id`,`category`,`subcategory`,`co2_sa_adjusted`,`water_liters_per_kg`,`energy_kwh_per_kg`,`co2_equivalent_label`,`is_ewaste`)
VALUES
(1,'Paper','Mixed paper',2.6800,26.40,17.0000,'1kg Mixed paper recycled = 13 km car journey saved',0),
(2,'Paper','Newspaper',2.4300,22.10,14.5000,'1kg Newspaper recycled = 12 km car journey saved',0),
(3,'Paper','Cardboard / OCC',2.8200,28.70,18.2000,'1kg Cardboard / OCC recycled = 13 km car journey saved',0),
(4,'Paper','Office paper (HGP)',3.4100,33.20,21.0000,'1kg Office paper (HGP) recycled = 16 km car journey saved',0),
(5,'Plastic','Mixed plastic',1.3000,5.80,82.0000,'1kg Mixed plastic recycled = 6 km car journey saved',0),
(6,'Plastic','PET (#1 bottles)',1.9000,8.10,84.0000,'1kg PET (#1 bottles) recycled = 9 km car journey saved',0),
(7,'Plastic','HDPE (#2 bottles)',1.5500,6.40,78.0000,'1kg HDPE (#2 bottles) recycled = 7 km car journey saved',0),
(8,'Plastic','PP (#5)',1.4700,5.90,76.0000,'1kg PP (#5) recycled = 7 km car journey saved',0),
(9,'Plastic','PVC (#3)',0.8300,4.20,61.0000,'1kg PVC (#3) recycled = 4 km car journey saved',0),
(10,'Plastic','LDPE (#4 film)',1.4000,5.50,80.0000,'1kg LDPE (#4 film) recycled = 7 km car journey saved',0),
(11,'Metal','Mixed metal',3.5700,8.10,14.0000,'1kg Mixed metal recycled = 17 km car journey saved',0),
(12,'Metal','Aluminium cans',7.7400,14.30,42.0000,'1kg Aluminium cans recycled = 37 km car journey saved',0),
(13,'Metal','Steel / Iron',1.5100,5.20,8.5000,'1kg Steel / Iron recycled = 7 km car journey saved',0),
(14,'Metal','Copper wire',3.2600,9.80,22.0000,'1kg Copper wire recycled = 16 km car journey saved',0),
(15,'Glass','Mixed glass',0.2600,2.10,2.8000,'1kg Mixed glass recycled = 1 km car journey saved',0),
(16,'Glass','Clear glass',0.2800,2.30,3.1000,'1kg Clear glass recycled = 1 km car journey saved',0),
(17,'Glass','Coloured glass',0.2300,1.90,2.5000,'1kg Coloured glass recycled = 1 km car journey saved',0),
(18,'E-waste','Mixed WEEE',2.7200,180.00,38.0000,'1kg Mixed WEEE recycled = 13 km car journey saved',1),
(19,'E-waste','Mobile phones',37.4000,910.00,99.9999,'1kg Mobile phones recycled = 178 km car journey saved',1),
(20,'E-waste','Laptops / PCs',23.8000,580.00,99.9999,'1kg Laptops / PCs recycled = 113 km car journey saved',1),
(21,'E-waste','Circuit boards (PCB)',15.7000,320.00,95.0000,'1kg Circuit boards (PCB) recycled = 75 km car journey saved',1),
(22,'Organic','Food waste (compost)',0.4900,0.00,0.5000,'1kg Food waste (compost) recycled = 2 km car journey saved',0),
(23,'Organic','Garden / yard waste',0.1800,0.00,0.3000,'1kg Garden / yard waste recycled = 1 km car journey saved',0),
(24,'Textile','Mixed clothing',3.4000,35.00,28.0000,'1kg Mixed clothing recycled = 16 km car journey saved',0),
(25,'Textile','Cotton',3.2300,38.00,25.0000,'1kg Cotton recycled = 15 km car journey saved',0),
(26,'Rubber','Tyres / rubber',1.0600,3.50,15.0000,'1kg Tyres / rubber recycled = 5 km car journey saved',0),
(27,'Wood','Dimensional lumber',0.4600,1.80,4.5000,'1kg Dimensional lumber recycled = 2 km car journey saved',0),
(28,'Wood','Mixed wood / furniture',0.3700,1.40,3.8000,'1kg Mixed wood / furniture recycled = 2 km car journey saved',0);

CREATE OR REPLACE VIEW `category_averages` AS
  SELECT `category`,
         ROUND(AVG(`co2_sa_adjusted`),4)       AS `avg_co2`,
         ROUND(AVG(`water_liters_per_kg`),2)    AS `avg_water_liters_per_kg`,
         ROUND(AVG(`energy_kwh_per_kg`),4)      AS `avg_energy_kwh_per_kg`
  FROM `emission_factors`
  GROUP BY `category`;

CREATE TABLE IF NOT EXISTS `user_rank_cache` (
  `user_id`       INT PRIMARY KEY,
  `percentile`    INT NOT NULL DEFAULT 0,
  `city`          VARCHAR(100) NOT NULL DEFAULT '',
  `total_in_city` INT NOT NULL DEFAULT 0,
  `metric`        VARCHAR(50) NOT NULL DEFAULT 'co2_prevented',
  `calculated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_calculated` (`calculated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT CONCAT('emission_factors rows: ', COUNT(*)) AS status FROM `emission_factors`;
SELECT 'patch_missing_tables.sql applied OK' AS migration_status;
