-- Effepi Master: richieste del cliente del 22/12/2026 (agente degli altri prodotti, documenti per contratti, Sharers, Fidelity Card).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file della patch 2026-12-22-richieste-cliente.
-- Prima seleziona il database del portale nella colonna di sinistra, poi apri la scheda SQL.
-- Va lanciato dopo 2026_12_22_store_sharers.sql.
-- Il portale di adesso continua a funzionare anche con le tabelle in più; il nuovo senza queste tabelle dà errore.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_22_000002_add_second_agent_contracts_sharers_fidelity'; (deve restituire 0 righe)

alter table `dealers` add `products_agent_mode` varchar(10) not null default 'same' after `agent_id`;
alter table `dealers` add `products_agent_id` bigint unsigned null after `products_agent_mode`;
alter table `dealers` add constraint `dealers_products_agent_id_foreign` foreign key (`products_agent_id`) references `agents` (`id`) on delete set null;
alter table `dealers` add `sharers_since` date null;
create table `contract_requests` (`id` bigint unsigned not null auto_increment primary key, `dealer_id` bigint unsigned not null, `user_id` bigint unsigned null, `is_business` tinyint(1) not null default '0', `customer_name` varchar(190) not null, `sdi_code` varchar(7) null, `phone` varchar(40) not null, `email` varchar(190) not null, `services` json not null, `payment` varchar(20) not null, `iban` text null, `identity_document` varchar(20) not null, `call_at` datetime not null, `notes` varchar(2000) null, `status` varchar(20) not null default 'ricevuta', `staff_note` varchar(1000) null, `handled_by` bigint unsigned null, `authorized_at` timestamp null, `documents_deleted_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `contract_requests` add constraint `contract_requests_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete cascade;
alter table `contract_requests` add constraint `contract_requests_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `contract_requests` add constraint `contract_requests_handled_by_foreign` foreign key (`handled_by`) references `users` (`id`) on delete set null;
alter table `contract_requests` add index `contract_requests_status_index`(`status`);
create table `contract_request_files` (`id` bigint unsigned not null auto_increment primary key, `contract_request_id` bigint unsigned not null, `type` varchar(30) not null, `path` varchar(255) not null, `original_name` varchar(255) not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `contract_request_files` add constraint `contract_request_files_contract_request_id_foreign` foreign key (`contract_request_id`) references `contract_requests` (`id`) on delete cascade;
create table `data_imports` (`id` bigint unsigned not null auto_increment primary key, `kind` varchar(30) not null, `filename` varchar(255) not null, `user_id` bigint unsigned null, `rows_count` int unsigned not null default '0', `skipped_count` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `data_imports` add constraint `data_imports_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `data_imports` add index `data_imports_kind_index`(`kind`);
create table `sharers_purchases` (`id` bigint unsigned not null auto_increment primary key, `data_import_id` bigint unsigned null, `dealer_id` bigint unsigned null, `dealer_name` varchar(255) not null, `agent_id` bigint unsigned null, `purchased_at` date not null, `reference` varchar(80) null, `taxable_cents` int not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `sharers_purchases` add constraint `sharers_purchases_data_import_id_foreign` foreign key (`data_import_id`) references `data_imports` (`id`) on delete cascade;
alter table `sharers_purchases` add constraint `sharers_purchases_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete set null;
alter table `sharers_purchases` add constraint `sharers_purchases_agent_id_foreign` foreign key (`agent_id`) references `agents` (`id`) on delete set null;
alter table `sharers_purchases` add index `sharers_purchases_purchased_at_index`(`purchased_at`);
alter table `sharers_purchases` add index `sharers_purchases_reference_index`(`reference`);
create table `fidelity_cards` (`id` bigint unsigned not null auto_increment primary key, `data_import_id` bigint unsigned null, `dealer_id` bigint unsigned null, `dealer_name` varchar(255) not null, `number` varchar(60) not null, `customer_name` varchar(190) null, `type` varchar(10) not null default 'fisica', `activated_at` date null, `active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `fidelity_cards` add constraint `fidelity_cards_data_import_id_foreign` foreign key (`data_import_id`) references `data_imports` (`id`) on delete cascade;
alter table `fidelity_cards` add constraint `fidelity_cards_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete set null;
alter table `fidelity_cards` add unique `fidelity_cards_number_unique`(`number`);
create table `fidelity_movements` (`id` bigint unsigned not null auto_increment primary key, `data_import_id` bigint unsigned null, `fidelity_card_id` bigint unsigned not null, `moved_at` date not null, `issued` int not null default '0', `redeemed` int not null default '0', `reference` varchar(80) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `fidelity_movements` add constraint `fidelity_movements_data_import_id_foreign` foreign key (`data_import_id`) references `data_imports` (`id`) on delete cascade;
alter table `fidelity_movements` add constraint `fidelity_movements_fidelity_card_id_foreign` foreign key (`fidelity_card_id`) references `fidelity_cards` (`id`) on delete cascade;
alter table `fidelity_movements` add index `fidelity_movements_moved_at_index`(`moved_at`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_22_000002_add_second_agent_contracts_sharers_fidelity', 20);
