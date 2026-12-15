-- Effepi Master: listino SIM altri operatori gestito dal back office (15/12/2026).
-- Quanti operatori e quanti scaglioni si vuole; costo Effepi e margine agente restano sulle righe d'ordine per i conteggi.
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_12_11_target_fatture_agenti.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_15_000001_create_other_operators'; (deve restituire 0 righe)

create table `other_operators` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(80) not null, `quantities` varchar(255) not null, `active` tinyint(1) not null default '1', `sort_order` smallint unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `other_operators` add unique `other_operators_name_unique`(`name`);

create table `other_operator_tiers` (`id` bigint unsigned not null auto_increment primary key, `other_operator_id` bigint unsigned not null, `min_qty` int unsigned not null, `price` decimal(10, 2) not null, `cost` decimal(10, 2) not null default '0', `agent_margin` decimal(10, 2) not null default '0') default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `other_operator_tiers` add constraint `other_operator_tiers_other_operator_id_foreign` foreign key (`other_operator_id`) references `other_operators` (`id`) on delete cascade;

alter table `order_items` add `other_operator_id` bigint unsigned null after `promo_id`, add `cost` decimal(10, 2) null after `other_operator_id`, add `agent_margin` decimal(10, 2) null after `cost`;
alter table `order_items` add constraint `order_items_other_operator_id_foreign` foreign key (`other_operator_id`) references `other_operators` (`id`) on delete set null;

-- Listino di partenza (quello dell'11/12): da 1 pezzo prezzo pieno, da 51 prezzo ridotto. Poi si modifica dalla pagina "Listino altri operatori".
insert into `other_operators` (`id`, `name`, `quantities`, `active`, `sort_order`, `created_at`, `updated_at`) values
(1, 'Daily Telecom', '50,75,100,150,200', 1, 1, now(), now()),
(2, 'Italia Power', '50,75,100,150,200', 1, 2, now(), now()),
(3, 'E-mobile', '50,75,100,150,200', 1, 3, now(), now()),
(4, 'Iliad', '50,75,100,150,200', 1, 4, now(), now()),
(5, '1mobile', '50,75,100,150,200', 1, 5, now(), now());

insert into `other_operator_tiers` (`other_operator_id`, `min_qty`, `price`, `cost`, `agent_margin`) values
(1, 1, 9.00, 6.50, 1.00), (1, 51, 8.50, 6.50, 1.00),
(2, 1, 9.00, 6.00, 1.00), (2, 51, 8.50, 6.00, 1.00),
(3, 1, 9.00, 6.50, 1.00), (3, 51, 8.50, 6.50, 1.00),
(4, 1, 12.50, 8.00, 2.00), (4, 51, 12.00, 8.00, 2.00),
(5, 1, 5.00, 3.50, 1.00), (5, 51, 4.50, 3.50, 0.50);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_15_000001_create_other_operators', 9);
