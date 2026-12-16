-- Effepi Master: il back office può rimandare un'anagrafica all'agente con una nota.
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_12_16_gare_partecipanti.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_16_000003_add_registry_return_to_dealers'; (deve restituire 0 righe)

alter table `dealers` add `registry_returned_at` timestamp null after `registry_submitted_at`, add `registry_returned_by` bigint unsigned null after `registry_returned_at`, add `registry_return_note` text null after `registry_returned_by`;
alter table `dealers` add constraint `dealers_registry_returned_by_foreign` foreign key (`registry_returned_by`) references `users` (`id`) on delete set null;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_16_000003_add_registry_return_to_dealers', 14);
