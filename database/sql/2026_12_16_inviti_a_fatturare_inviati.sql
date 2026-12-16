-- Effepi Master: invio degli inviti a fatturare ai dealer (area riservata, email, WhatsApp).
-- Da lanciare in phpMyAdmin una sola volta, DOPO 2026_12_16_anagrafica_rimandata.sql.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_16_000004_create_billing_invite_sends'; (deve restituire 0 righe)

create table `billing_invite_sends` (`id` bigint unsigned not null auto_increment primary key, `dealer_id` bigint unsigned not null, `month` date not null, `reference` varchar(30) not null, `regime` varchar(30) null, `taxable_cents` int not null, `vat_cents` int not null, `withholding_cents` int not null, `net_cents` int not null, `payload` json not null, `version` smallint unsigned not null default '1', `sent_by` bigint unsigned null, `sent_at` timestamp not null, `email_to` varchar(255) null, `emailed_at` timestamp null, `email_error` varchar(255) null, `whatsapp_to` varchar(40) null, `whatsapp_at` timestamp null, `viewed_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `billing_invite_sends` add constraint `billing_invite_sends_dealer_id_foreign` foreign key (`dealer_id`) references `dealers` (`id`) on delete cascade;
alter table `billing_invite_sends` add constraint `billing_invite_sends_sent_by_foreign` foreign key (`sent_by`) references `users` (`id`) on delete set null;
alter table `billing_invite_sends` add unique `billing_invite_sends_dealer_id_month_unique`(`dealer_id`, `month`);
alter table `billing_invite_sends` add index `billing_invite_sends_month_index`(`month`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_16_000004_create_billing_invite_sends', 15);
