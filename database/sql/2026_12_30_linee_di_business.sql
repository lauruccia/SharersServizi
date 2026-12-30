-- Effepi Master: linee di business con un nome a scelta, da spuntare sui dealer (30/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file (il portale di adesso continua a funzionare).
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_30_000030_create_business_lines'; (deve restituire 0 righe)

CREATE TABLE `business_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` varchar(60) NOT NULL,
  `created_at` timestamp NULL,
  `updated_at` timestamp NULL,
  UNIQUE KEY `business_lines_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE `business_line_dealer` (
  `business_line_id` bigint unsigned NOT NULL,
  `dealer_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`business_line_id`, `dealer_id`),
  CONSTRAINT `business_line_dealer_business_line_id_foreign` FOREIGN KEY (`business_line_id`) REFERENCES `business_lines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `business_line_dealer_dealer_id_foreign` FOREIGN KEY (`dealer_id`) REFERENCES `dealers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_30_000030_create_business_lines', 27);
