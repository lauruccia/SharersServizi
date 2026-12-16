-- Effepi Master: inviti a fatturare di Optima ai dealer (import da PDF, Excel o CSV e confronto con i compensi calcolati).
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_12_15_listino_altri_operatori.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_15_000002_create_optima_dealer_invites'; (deve restituire 0 righe)

create table `optima_dealer_invites` (`id` bigint unsigned not null auto_increment primary key, `month` date not null, `dealer_id` bigint unsigned null, `dealer_name` varchar(255) not null, `invite_number` varchar(30) null, `filename` varchar(255) not null, `format` varchar(10) not null, `rows_count` int unsigned not null default '0', `total_cents` bigint not null default '0', `declared_cents` bigint null, `user_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `optima_dealer_invites` add constraint `optima_dealer_invites_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete set null;
alter table `optima_dealer_invites` add constraint `optima_dealer_invites_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `optima_dealer_invites` add index `optima_dealer_invites_month_index`(`month`);

create table `optima_dealer_invite_rows` (`id` bigint unsigned not null auto_increment primary key, `optima_dealer_invite_id` bigint unsigned not null, `contract_id` varchar(30) null, `signed_at` date null, `customer_id` varchar(30) null, `customer_name` varchar(255) null, `is_consumer` tinyint(1) not null default '1', `contract_type` varchar(40) not null, `service_type` varchar(20) not null, `amount_cents` int not null, `note` varchar(255) null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `optima_dealer_invite_rows` add constraint `optima_dealer_invite_rows_optima_dealer_invite_id_foreign` foreign key (`optima_dealer_invite_id`) references `optima_dealer_invites` (`id`) on delete cascade;
alter table `optima_dealer_invite_rows` add index `optima_dealer_invite_rows_contract_id_index`(`contract_id`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_15_000002_create_optima_dealer_invites', 10);
