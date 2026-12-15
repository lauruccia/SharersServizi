-- Effepi Master: richieste del cliente dell'11/12/2026.
-- Regime di fatturazione dell'agente, target mensili (Master e agenti), fatture Optima → Effepi (fatturato del Master).
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_11_30_sincronizzazione_google.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_11_000001_create_targets_and_master_invoices'; (deve restituire 0 righe)

alter table `agents` add `billing_regime` varchar(30) null after `region`;

create table `targets` (`id` bigint unsigned not null auto_increment primary key, `month` date not null, `agent_id` bigint unsigned null, `productive_dealers` int unsigned null, `sim` int unsigned null, `sim_mnp` int unsigned null, `luce_gas` int unsigned null, `fibra` int unsigned null, `updated_by` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `targets` add constraint `targets_agent_id_foreign` foreign key (`agent_id`) references `agents` (`id`) on delete cascade;
alter table `targets` add constraint `targets_updated_by_foreign` foreign key (`updated_by`) references `users` (`id`) on delete set null;
alter table `targets` add index `targets_month_index`(`month`);
alter table `targets` add index `targets_month_agent_id_index`(`month`, `agent_id`);

create table `master_invoice_imports` (`id` bigint unsigned not null auto_increment primary key, `month` date not null, `filename` varchar(255) not null, `rows_count` int unsigned not null default '0', `total_cents` bigint not null default '0', `user_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `master_invoice_imports` add constraint `master_invoice_imports_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `master_invoice_imports` add index `master_invoice_imports_month_index`(`month`);

create table `master_invoice_rows` (`id` bigint unsigned not null auto_increment primary key, `master_invoice_import_id` bigint unsigned not null, `month` date not null, `dealer_id` bigint unsigned null, `dealer_name` varchar(255) not null, `group_id` varchar(30) null, `contract_id` varchar(30) null, `signed_at` date null, `customer_id` varchar(30) null, `customer_name` varchar(255) null, `is_consumer` tinyint(1) not null default '1', `contract_type` varchar(40) not null, `service_type` varchar(20) not null, `sims` smallint unsigned not null default '0', `amount_cents` int not null, `note` varchar(255) null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `master_invoice_rows` add constraint `master_invoice_rows_master_invoice_import_id_foreign` foreign key (`master_invoice_import_id`) references `master_invoice_imports` (`id`) on delete cascade;
alter table `master_invoice_rows` add constraint `master_invoice_rows_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete set null;
alter table `master_invoice_rows` add index `master_invoice_rows_month_index`(`month`);
alter table `master_invoice_rows` add index `master_invoice_rows_contract_id_index`(`contract_id`);
alter table `master_invoice_rows` add index `master_invoice_rows_service_type_index`(`service_type`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_11_000001_create_targets_and_master_invoices', 8);
