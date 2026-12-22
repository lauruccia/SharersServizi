-- Effepi Master: quali dealer hanno lo store online Sharers (spunta nella pagina Rete, scheda Dealer).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file (il portale di adesso continua a funzionare anche con la colonna in più).
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_22_000005_add_sharers_store_to_dealers'; (deve restituire 0 righe)

alter table `dealers` add `has_sharers_store` tinyint(1) not null default '0';

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_22_000005_add_sharers_store_to_dealers', 19);
