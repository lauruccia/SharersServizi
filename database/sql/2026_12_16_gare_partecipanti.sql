-- Effepi Master: extra gare solo per alcuni dealer (regioni, aree, capoarea, agenti, dealer scelti).
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_12_16_piani_compensi.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_16_000002_add_participants_to_contests'; (deve restituire 0 righe)

alter table `contests` add `participants` json null after `prize`;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_16_000002_add_participants_to_contests', 13);
