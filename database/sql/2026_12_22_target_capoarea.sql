-- Effepi Master: compensi dei capoarea (target del capoarea). Il piano compensi capoarea lo crea il portale da solo al primo uso.
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file della patch del 22/12 sui piani capoarea
-- (il portale di adesso continua a funzionare anche con la colonna in più; il nuovo senza la colonna dà errore).
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_22_000001_add_area_head_to_targets'; (deve restituire 0 righe)

alter table `targets` add `area_head_id` bigint unsigned null after `agent_id`;
alter table `targets` add constraint `targets_area_head_id_foreign` foreign key (`area_head_id`) references `area_heads` (`id`) on delete cascade;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_22_000001_add_area_head_to_targets', 18);
