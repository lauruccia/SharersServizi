<?php

namespace App\Console\Commands;

use App\Services\GoogleOAuth;
use App\Services\GoogleSync;
use Illuminate\Console\Command;

/** Allinea le call del portale con i Google Calendar di Roberto e Stefania (vedi GoogleSync). */
class SyncGoogleCalendars extends Command
{
    protected $signature = 'google:sync';

    protected $description = 'Allinea le call con Google Calendar: annullamenti, spostamenti, eventi mancanti';

    public function handle(GoogleOAuth $google, GoogleSync $sync): int
    {
        if (! $google->configured()) {
            return self::SUCCESS;
        }
        $r = $sync->syncAll();
        $this->info("Controllate {$r['checked']} call: {$r['cancelled']} annullate, {$r['moved']} spostate, {$r['created']} eventi creati.");

        return self::SUCCESS;
    }
}
