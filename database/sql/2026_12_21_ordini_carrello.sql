-- Effepi Master: ordini come un negozio online (carrello unico, indirizzo di consegna, stato della spedizione).
-- Da lanciare in phpMyAdmin una sola volta, DOPO aver caricato i file della patch del 21/12.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_21_000001_add_cart_and_shipping_to_orders'; (deve restituire 0 righe)

alter table `orders`
  add `cart_ref` varchar(20) null after `number`,
  add `submission_token` varchar(40) null after `cart_ref`,
  add `delivery_zip` varchar(10) null after `delivery_address`,
  add `delivery_city` varchar(120) null after `delivery_zip`,
  add `delivery_province` varchar(4) null after `delivery_city`,
  add `delivery_phone` varchar(40) null after `delivery_province`,
  add `delivery_contact` varchar(120) null after `delivery_phone`,
  add `status` varchar(20) not null default 'ricevuto' after `payment_status`,
  add `carrier` varchar(60) null after `status`,
  add `tracking_number` varchar(100) null after `carrier`,
  add `shipped_at` timestamp null after `tracking_number`,
  add `delivered_at` timestamp null after `shipped_at`,
  add `cancelled_at` timestamp null after `delivered_at`,
  add `cancel_reason` varchar(255) null after `cancelled_at`,
  add `status_changed_by` bigint unsigned null after `cancel_reason`;
alter table `orders` add index `orders_cart_ref_index`(`cart_ref`);
alter table `orders` add index `orders_submission_token_index`(`submission_token`);
alter table `orders` add index `orders_status_index`(`status`);
alter table `orders` add constraint `orders_status_changed_by_foreign` foreign key (`status_changed_by`) references `users` (`id`) on delete set null;

alter table `order_items`
  add `kind` varchar(20) null after `order_id`,
  add `face_value` decimal(10, 2) null after `kind`;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_21_000001_add_cart_and_shipping_to_orders', 17);
