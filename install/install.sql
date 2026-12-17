CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_pluginconfig` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(191) NOT NULL DEFAULT '',
    `value` TEXT DEFAULT NULL,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_categorymanagers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `itilcategories_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `users_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `itilcategories_id` (`itilcategories_id`),
    KEY `users_id` (`users_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_managernotifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tickets_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `users_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ticket_user` (`tickets_id`, `users_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_sncategories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `itilcategories_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `itilcategories_id` (`itilcategories_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_positions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(255) NOT NULL DEFAULT '',
    `comment` TEXT DEFAULT NULL,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_resolutiontypes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(255) NOT NULL DEFAULT '',
    `comment` TEXT DEFAULT NULL,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_labourtypes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(255) NOT NULL DEFAULT '',
    `comment` TEXT DEFAULT NULL,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_warrantyanswers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(255) NOT NULL DEFAULT '',
    `comment` TEXT DEFAULT NULL,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_computerfields` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `itemtype` VARCHAR(100) NOT NULL DEFAULT 'Computer',
    `items_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `computers_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `acquisition_date` DATE DEFAULT NULL,
    `acquisition_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `warranty_months` INT NOT NULL DEFAULT 0,
    `warranty_expiry_date` DATE DEFAULT NULL,
    `position_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `asset_uniq` (`itemtype`, `items_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_ticketinterventions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tickets_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `resolution_type` VARCHAR(255) DEFAULT NULL,
    `labour_type` VARCHAR(20) NOT NULL DEFAULT '',
    `parts_supplier` VARCHAR(190) DEFAULT NULL,
    `parts_product_code` VARCHAR(120) DEFAULT NULL,
    `labour_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `labour_hours` DECIMAL(6,2) NOT NULL DEFAULT 0,
    `labour_hourly_rate` DECIMAL(8,2) NOT NULL DEFAULT 0,
    `partner_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `partner_name` VARCHAR(190) DEFAULT NULL,
    `partner_invoice_no` VARCHAR(120) DEFAULT NULL,
    `travel_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `travel_distance_km` DECIMAL(8,2) NOT NULL DEFAULT 0,
    `covered_by_warranty` TINYINT(1) NOT NULL DEFAULT 0,
    `total_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `tickets_id` (`tickets_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_replacedparts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(255) NOT NULL DEFAULT '',
    `comment` TEXT DEFAULT NULL,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_categoryreplacedparts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `itilcategories_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `replacedparts_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `category_part` (`itilcategories_id`, `replacedparts_id`),
    KEY `itilcategories_id` (`itilcategories_id`),
    KEY `replacedparts_id` (`replacedparts_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `glpi_plugin_auchanequipment_ticketreplacedparts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tickets_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `replacedparts_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `date_creation` TIMESTAMP NULL DEFAULT NULL,
    `date_mod` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ticket_part` (`tickets_id`, `replacedparts_id`),
    KEY `tickets_id` (`tickets_id`),
    KEY `replacedparts_id` (`replacedparts_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
