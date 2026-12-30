-- Effepi Master: titolare, dipendenti, competitor e linee di business nella scheda del dealer (30/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file (il portale di adesso continua a funzionare anche con le colonne in più).
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_30_000010_add_profile_and_business_lines_to_dealers'; (deve restituire 0 righe)

ALTER TABLE `dealers`
  ADD `owner_name` varchar(190) NULL,
  ADD `owner_birth_date` date NULL,
  ADD `employees_count` int unsigned NULL,
  ADD `competitors` text NULL,
  ADD `competitor_energy` int unsigned NULL,
  ADD `competitor_sim` int unsigned NULL,
  ADD `competitor_fiber` int unsigned NULL,
  ADD `line_optima` tinyint(1) NOT NULL DEFAULT '0',
  ADD `line_sharers` tinyint(1) NOT NULL DEFAULT '0',
  ADD `line_operators` tinyint(1) NOT NULL DEFAULT '0',
  ADD INDEX `dealers_line_optima_index` (`line_optima`),
  ADD INDEX `dealers_line_sharers_index` (`line_sharers`),
  ADD INDEX `dealers_line_operators_index` (`line_operators`);

-- I dealer già in archivio partono dalle linee su cui risultano attivi (poi si correggono da Rete, pulsante Gestisci).
UPDATE `dealers` SET `line_optima` = 1 WHERE `external_code` IS NOT NULL
  OR `id` IN (SELECT `dealer_id` FROM `production_rows` WHERE `dealer_id` IS NOT NULL)
  OR `id` IN (SELECT `dealer_id` FROM `orders` WHERE `dealer_id` IS NOT NULL AND `type` = 'optima' AND `cancelled_at` IS NULL);

UPDATE `dealers` SET `line_sharers` = 1 WHERE `has_sharers_store` = 1 OR `sharers_since` IS NOT NULL;

UPDATE `dealers` SET `line_operators` = 1
WHERE `id` IN (SELECT `dealer_id` FROM `operator_contracts` WHERE `dealer_id` IS NOT NULL)
  OR `id` IN (SELECT `dealer_id` FROM `orders` WHERE `dealer_id` IS NOT NULL AND `type` = 'altri_operatori' AND `cancelled_at` IS NULL);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_30_000010_add_profile_and_business_lines_to_dealers', 24);
