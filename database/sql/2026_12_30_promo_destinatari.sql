-- Effepi Master: promo riservate ad alcuni destinatari, con categoria e descrizione (30/12/2026).
-- Da lanciare in phpMyAdmin una sola volta (MySQL), PRIMA di pubblicare i file: il portale di adesso continua a funzionare.
-- Le promo già pubblicate restano visibili a tutti.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_30_000060_add_audience_to_promos'; (deve restituire 0 righe)

ALTER TABLE `promos`
  ADD `category` VARCHAR(60) NULL AFTER `name`,
  ADD `description` VARCHAR(500) NULL AFTER `category`,
  ADD `audience` JSON NULL AFTER `ends_at`;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_30_000060_add_audience_to_promos', 30);
