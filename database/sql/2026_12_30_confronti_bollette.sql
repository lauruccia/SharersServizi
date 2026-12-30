-- Effepi Master: confronti salvati dal comparatore bollette (30/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file (il portale di adesso continua a funzionare).
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_30_000070_create_bill_comparisons'; (deve restituire 0 righe)

CREATE TABLE `bill_comparisons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` bigint unsigned NULL,
  `dealer_id` bigint unsigned NULL,
  `agent_id` bigint unsigned NULL,
  `contract_request_id` bigint unsigned NULL,
  `segment` varchar(10) NOT NULL,
  `customer_name` varchar(190) NULL,
  `customer_phone` varchar(40) NULL,
  `inputs` json NOT NULL,
  `result` json NOT NULL,
  `year_saving` decimal(12,2) NULL,
  `created_at` timestamp NULL,
  `updated_at` timestamp NULL,
  CONSTRAINT `bill_comparisons_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bill_comparisons_dealer_id_foreign` FOREIGN KEY (`dealer_id`) REFERENCES `dealers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bill_comparisons_agent_id_foreign` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bill_comparisons_contract_request_id_foreign` FOREIGN KEY (`contract_request_id`) REFERENCES `contract_requests` (`id`) ON DELETE SET NULL,
  INDEX `bill_comparisons_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_30_000070_create_bill_comparisons', 31);
