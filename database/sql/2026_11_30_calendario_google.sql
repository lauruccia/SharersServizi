-- Effepi Master: calendario con Google Calendar e Meet (30/11/2026).
-- Da lanciare in phpMyAdmin DOPO gli SQL precedenti. Eseguirlo una sola volta.

-- 1. Account Google collegati da Roberto e da Stefania.
create table `google_accounts` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `google_email` varchar(255) not null, `refresh_token` text not null, `access_token` text null, `access_token_expires_at` datetime null, `revoked_at` datetime null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `google_accounts` add constraint `google_accounts_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `google_accounts` add unique `google_accounts_user_id_unique`(`user_id`);

-- 2. Call di allineamento prenotate dagli utenti già registrati.
create table `appointments` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `manager_id` bigint unsigned null, `type` varchar(20) not null default 'allineamento', `status` varchar(20) not null default 'confermato', `meeting_at` datetime not null, `region` varchar(60) null, `note` text null, `google_event_id` varchar(255) null, `meet_url` varchar(255) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
alter table `appointments` add constraint `appointments_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `appointments` add constraint `appointments_manager_id_foreign` foreign key (`manager_id`) references `users` (`id`) on delete set null;
alter table `appointments` add index `appointments_status_index`(`status`);
alter table `appointments` add index `appointments_manager_id_meeting_at_index`(`manager_id`, `meeting_at`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_11_30_000001_create_google_accounts_and_appointments', 6);
