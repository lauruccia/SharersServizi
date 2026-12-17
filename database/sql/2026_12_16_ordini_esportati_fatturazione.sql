-- Effepi Master: export degli ordini per la fatturazione (ordini segnati come "esportati").
-- Da lanciare in phpMyAdmin una sola volta. Non dipende dagli altri SQL del 16/12.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_16_000010_add_invoice_export_to_orders'; (deve restituire 0 righe)

alter table `orders` add `invoice_exported_at` timestamp null after `paid_marked_by`, add `invoice_exported_by` bigint unsigned null after `invoice_exported_at`;
alter table `orders` add index `orders_invoice_exported_at_index`(`invoice_exported_at`);
alter table `orders` add constraint `orders_invoice_exported_by_foreign` foreign key (`invoice_exported_by`) references `users` (`id`) on delete set null;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_16_000010_add_invoice_export_to_orders', 16);
