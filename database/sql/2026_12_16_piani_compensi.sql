-- Effepi Master: piani compensi componibili (voci, scaglioni, regole di conteggio, assegnazioni).
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_12_15_compensi_operatori.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_16_000001_create_pay_plans'; (deve restituire 0 righe)
-- I piani di prima (dealer Optima, altri operatori, agenti) li converte il portale da solo al primo uso dopo l'aggiornamento:
-- basta aprire una volta Area manager > Piani compensi. Le vecchie tabelle restano com'erano (non vanno cancellate).

create table `pay_plans` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(120) not null, `kind` varchar(10) not null default 'dealer', `compensation_operator_id` bigint unsigned null, `active` tinyint(1) not null default '1', `additive` tinyint(1) not null default '0', `valid_from` date not null, `valid_to` date null, `params` json null, `note` varchar(190) null, `created_by` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `pay_plans` add constraint `pay_plans_compensation_operator_id_foreign` foreign key (`compensation_operator_id`) references `compensation_operators` (`id`) on delete set null;
alter table `pay_plans` add constraint `pay_plans_created_by_foreign` foreign key (`created_by`) references `users` (`id`) on delete set null;
alter table `pay_plans` add index `pay_plans_kind_active_valid_from_index`(`kind`, `active`, `valid_from`);

create table `pay_plan_items` (`id` bigint unsigned not null auto_increment primary key, `pay_plan_id` bigint unsigned not null, `position` smallint unsigned not null default '0', `label` varchar(120) not null, `category` varchar(30) not null, `services` json null, `customer` varchar(10) not null default 'all', `offer_mode` varchar(10) not null default 'all', `offer_codes` json null, `portability` varchar(10) not null default 'any', `unit` varchar(10) not null default 'contract', `tier_group` varchar(40) null, `tier_basis` varchar(10) not null default 'qty', `tier_mode` varchar(12) not null default 'retroactive', `extras` json null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `pay_plan_items` add constraint `pay_plan_items_pay_plan_id_foreign` foreign key (`pay_plan_id`) references `pay_plans` (`id`) on delete cascade;

create table `pay_plan_tiers` (`id` bigint unsigned not null auto_increment primary key, `pay_plan_item_id` bigint unsigned not null, `min_qty` decimal(10, 2) not null, `max_qty` decimal(10, 2) null, `amount` decimal(10, 2) not null default '0', `mnp_amount` decimal(10, 2) not null default '0', `bonus` decimal(10, 2) not null default '0') default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `pay_plan_tiers` add constraint `pay_plan_tiers_pay_plan_item_id_foreign` foreign key (`pay_plan_item_id`) references `pay_plan_items` (`id`) on delete cascade;

create table `pay_plan_assignments` (`id` bigint unsigned not null auto_increment primary key, `pay_plan_id` bigint unsigned not null, `scope` varchar(12) not null, `scope_id` bigint unsigned null, `scope_value` varchar(60) null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `pay_plan_assignments` add constraint `pay_plan_assignments_pay_plan_id_foreign` foreign key (`pay_plan_id`) references `pay_plans` (`id`) on delete cascade;
alter table `pay_plan_assignments` add index `pay_plan_assignments_scope_scope_id_index`(`scope`, `scope_id`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_16_000001_create_pay_plans', 12);
