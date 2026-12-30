-- Effepi Master: il numerino rosso degli ordini sparisce per chi li ha aperti (30/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di aggiornare i file, con il database del portale selezionato a sinistra.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_30_000040_create_order_views'; (deve restituire 0 righe)

create table `order_views` (
  `order_id` bigint unsigned not null,
  `user_id` bigint unsigned not null,
  `seen_at` timestamp null,
  primary key (`order_id`, `user_id`),
  constraint `order_views_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade,
  constraint `order_views_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade
) engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci;

insert into `order_views` (`order_id`, `user_id`, `seen_at`)
select `orders`.`id`, `users`.`id`, current_timestamp from `orders` cross join `users` where `users`.`role` in ('superadmin', 'admin');

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_30_000040_create_order_views', 28);
