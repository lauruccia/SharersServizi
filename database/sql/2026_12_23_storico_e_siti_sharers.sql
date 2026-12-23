-- Effepi Master: tabelle per lo storico del cliente (Analisi portafoglio, Analisi punto vendita, Produttività della rete)
-- e per i siti Sharers dei clienti con i loro ordini (23/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file nuovi.
-- Prima seleziona il database del portale nella colonna di sinistra, poi apri la scheda SQL.
-- Va lanciato dopo 2026_12_22_inviti_agenti_capoarea.sql. Crea solo tabelle nuove: non cancella e non cambia nessun dato.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_23_000001_create_history_and_sharers_sites'; (deve restituire 0 righe)
-- I dati storici del cliente sono in un file a parte, che non sta nel repository.

create table `history_shops` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `dealer_id` bigint unsigned null, `link_locked` tinyint(1) not null default '0', `portfolio` varchar(60) null, `region` varchar(60) null, `city` varchar(120) null, `province` varchar(5) null, `code_date` date null, `in_dashboard` tinyint(1) not null default '1', `agent_name` varchar(120) null, `referent` varchar(120) null, `phone` varchar(60) null, `note` text null, `reversals` int unsigned not null default '0', `products` text null, `unit_prices` text null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `history_shops` add constraint `history_shops_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete set null;
alter table `history_shops` add unique `history_shops_name_unique`(`name`);
alter table `history_shops` add unique `history_shops_dealer_id_unique`(`dealer_id`);
create table `history_months` (`id` bigint unsigned not null auto_increment primary key, `history_shop_id` bigint unsigned not null, `month` date not null, `master_cents` int not null default '0', `shop_cents` int not null default '0', `sim` int not null default '0', `sim_cents` int not null default '0', `luce` int not null default '0', `luce_cents` int not null default '0', `gas` int not null default '0', `gas_cents` int not null default '0', `fibra` int not null default '0', `fibra_cents` int not null default '0') default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `history_months` add constraint `history_months_history_shop_id_foreign` foreign key (`history_shop_id`) references `history_shops` (`id`) on delete cascade;
alter table `history_months` add unique `history_months_history_shop_id_month_unique`(`history_shop_id`, `month`);
alter table `history_months` add index `history_months_month_index`(`month`);
create table `history_totals` (`id` bigint unsigned not null auto_increment primary key, `kind` varchar(20) not null, `month` date null, `portfolio` varchar(60) null, `product` varchar(20) null, `segment` varchar(1) null, `pieces` int not null default '0', `cents` int not null default '0', `shop_cents` int not null default '0') default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `history_totals` add index `history_totals_kind_month_index`(`kind`, `month`);
create table `sharers_sites` (`id` bigint unsigned not null auto_increment primary key, `data_import_id` bigint unsigned null, `dealer_id` bigint unsigned null, `customer_name` varchar(255) not null, `joined_at` date null, `site` varchar(190) not null, `subscribers` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `sharers_sites` add constraint `sharers_sites_data_import_id_foreign` foreign key (`data_import_id`) references `data_imports` (`id`) on delete cascade;
alter table `sharers_sites` add constraint `sharers_sites_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete set null;
alter table `sharers_sites` add index `sharers_sites_joined_at_index`(`joined_at`);
alter table `sharers_sites` add unique `sharers_sites_site_unique`(`site`);
create table `sharers_site_orders` (`id` bigint unsigned not null auto_increment primary key, `data_import_id` bigint unsigned null, `site` varchar(190) not null, `ordered_at` date not null, `number` varchar(80) null, `amount_cents` int not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `sharers_site_orders` add constraint `sharers_site_orders_data_import_id_foreign` foreign key (`data_import_id`) references `data_imports` (`id`) on delete cascade;
alter table `sharers_site_orders` add index `sharers_site_orders_site_index`(`site`);
alter table `sharers_site_orders` add index `sharers_site_orders_ordered_at_index`(`ordered_at`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_23_000001_create_history_and_sharers_sites', 22);
