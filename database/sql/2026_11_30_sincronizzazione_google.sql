-- Effepi Master: sincronizzazione con Google Calendar (30/11/2026).
-- Da lanciare in phpMyAdmin DOPO 2026_11_30_calendario_google.sql. Eseguirlo una sola volta.

-- 1. Quando il portale ha controllato per l'ultima volta il calendario del manager.
alter table `google_accounts` add `last_synced_at` datetime null after `revoked_at`;

-- 2. Call di un candidato tolta dal calendario Google: l'orario torna libero.
alter table `registration_requests` add `meeting_cancelled_at` datetime null after `meet_url`;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_11_30_000002_add_google_sync_columns', 7);
