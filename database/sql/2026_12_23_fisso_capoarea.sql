-- Effepi Master: fisso mensile dei capoarea a 2 € invece di 2.000 €, come nel file del cliente (23/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, con il database del portale selezionato nella colonna di sinistra.
-- Cambia solo il piano "Capoarea" creato dal portale, e solo se il fisso è ancora 2.000: se lo hai già modificato a mano non tocca niente.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_23_000002_set_area_head_fixed_amount'; (deve restituire 0 righe)

UPDATE `pay_plans` SET `params` = JSON_SET(`params`, '$.fixed', 2)
WHERE `kind` = 'area_head' AND `name` = 'Capoarea' AND JSON_EXTRACT(`params`, '$.fixed') = 2000;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_23_000002_set_area_head_fixed_amount', 23);
