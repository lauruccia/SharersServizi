-- Effepi Master: piani compensi dealer per gli altri operatori (scaglioni inseriti a mano) e contratti importati dai loro file.
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_12_15_inviti_optima_dealer.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_15_000003_create_operator_compensation'; (deve restituire 0 righe)

create table `compensation_operators` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(80) not null, `active` tinyint(1) not null default '1', `mapping` text null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `compensation_operators` add unique `compensation_operators_name_unique`(`name`);

create table `compensation_tiers` (`id` bigint unsigned not null auto_increment primary key, `compensation_operator_id` bigint unsigned not null, `product` varchar(20) not null, `min_qty` int unsigned not null, `amount` decimal(10, 2) not null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `compensation_tiers` add constraint `compensation_tiers_compensation_operator_id_foreign` foreign key (`compensation_operator_id`) references `compensation_operators` (`id`) on delete cascade;
alter table `compensation_tiers` add index `compensation_tiers_compensation_operator_id_product_index`(`compensation_operator_id`, `product`);

create table `operator_contract_imports` (`id` bigint unsigned not null auto_increment primary key, `compensation_operator_id` bigint unsigned not null, `filename` varchar(255) not null, `rows_count` int unsigned not null default '0', `unmatched_count` int unsigned not null default '0', `user_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `operator_contract_imports` add constraint `operator_contract_imports_compensation_operator_id_foreign` foreign key (`compensation_operator_id`) references `compensation_operators` (`id`) on delete cascade;
alter table `operator_contract_imports` add constraint `operator_contract_imports_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;

create table `operator_contracts` (`id` bigint unsigned not null auto_increment primary key, `compensation_operator_id` bigint unsigned not null, `operator_contract_import_id` bigint unsigned not null, `dealer_id` bigint unsigned null, `dealer_name` varchar(255) not null, `contract_id` varchar(60) null, `signed_at` date not null, `product` varchar(20) not null, `quantity` int unsigned not null default '1', `reported_cents` int null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `operator_contracts` add constraint `operator_contracts_compensation_operator_id_foreign` foreign key (`compensation_operator_id`) references `compensation_operators` (`id`) on delete cascade;
alter table `operator_contracts` add constraint `operator_contracts_operator_contract_import_id_foreign` foreign key (`operator_contract_import_id`) references `operator_contract_imports` (`id`) on delete cascade;
alter table `operator_contracts` add constraint `operator_contracts_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete set null;
alter table `operator_contracts` add index `operator_contracts_signed_at_index`(`signed_at`);
alter table `operator_contracts` add index `operator_contracts_compensation_operator_id_contract_id_index`(`compensation_operator_id`, `contract_id`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_15_000003_create_operator_compensation', 11);
