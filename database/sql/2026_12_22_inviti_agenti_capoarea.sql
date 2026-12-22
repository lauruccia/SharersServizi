-- Effepi Master: inviti a fatturare anche per agenti e capoarea, regime fiscale del capoarea, storni nei compensi (22/12/2026).
-- Da lanciare in phpMyAdmin una sola volta, PRIMA di pubblicare i file nuovi.
-- Prima seleziona il database del portale nella colonna di sinistra, poi apri la scheda SQL.
-- Va lanciato dopo 2026_12_22_richieste_cliente.sql. Non cancella e non cambia nessun dato.
-- Verifica prima: SELECT * FROM `migrations` WHERE `migration` = '2026_12_22_000006_add_network_billing_invites'; (deve restituire 0 righe)

alter table `area_heads` add `billing_regime` varchar(30) null after `region`;
alter table `billing_invite_sends` modify `dealer_id` bigint unsigned null;
alter table `billing_invite_sends` add `agent_id` bigint unsigned null after `dealer_id`, add `area_head_id` bigint unsigned null after `agent_id`;
alter table `billing_invite_sends` add constraint `billing_invite_sends_agent_id_foreign` foreign key (`agent_id`) references `agents` (`id`) on delete cascade;
alter table `billing_invite_sends` add constraint `billing_invite_sends_area_head_id_foreign` foreign key (`area_head_id`) references `area_heads` (`id`) on delete cascade;
alter table `billing_invite_sends` add unique `billing_invite_sends_agent_id_month_unique`(`agent_id`, `month`);
alter table `billing_invite_sends` add unique `billing_invite_sends_area_head_id_month_unique`(`area_head_id`, `month`);
alter table `master_invoice_rows` add index `master_invoice_rows_amount_cents_index`(`amount_cents`);

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_22_000006_add_network_billing_invites', 21);
