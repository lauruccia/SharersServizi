-- Effepi Master: avviso al dealer per gli ordini dell'agente, prezzi con carta, contabili dei bonifici (30/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di aggiornare i file, con il database del portale selezionato a sinistra.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_30_000020_add_card_prices_seen_and_payment_proofs_to_orders'; (deve restituire 0 righe)

alter table `orders` add `dealer_seen_at` timestamp null after `emailed_at`;
update `orders` set `dealer_seen_at` = now() where `payment_status` = 'pagato' or `status` != 'ricevuto';

alter table `order_items` add `card_extra` decimal(10, 2) null after `unit_price`;

create table `order_payment_proofs` (
  `id` bigint unsigned not null auto_increment primary key,
  `order_ref` varchar(20) not null,
  `uploaded_by` bigint unsigned null,
  `path` varchar(255) not null,
  `original_name` varchar(255) not null,
  `created_at` timestamp null,
  `updated_at` timestamp null
) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `order_payment_proofs` add index `order_payment_proofs_order_ref_index`(`order_ref`);
alter table `order_payment_proofs` add constraint `order_payment_proofs_uploaded_by_foreign` foreign key (`uploaded_by`) references `users` (`id`) on delete set null;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_30_000020_add_card_prices_seen_and_payment_proofs_to_orders', 26);
