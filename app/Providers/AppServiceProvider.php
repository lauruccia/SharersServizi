<?php

namespace App\Providers;

use App\Services\CalendarGateway;
use App\Services\FaqAssistant;
use App\Services\GoogleCalendar;
use App\Services\GoogleOAuth;
use App\Services\KeywordFaqAssistant;
use App\Services\LocalCalendar;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Calendario dei manager: Google Calendar e Meet se le chiavi sono nel .env, altrimenti solo il portale.
        $this->app->bind(CalendarGateway::class, fn ($app) => $app->make(GoogleOAuth::class)->configured()
            ? $app->make(GoogleCalendar::class)
            : $app->make(LocalCalendar::class));
        // Assistente: oggi ricerca sulle FAQ; per passare a un'API di IA basta cambiare questa riga.
        $this->app->bind(FaqAssistant::class, KeywordFaqAssistant::class);
    }

    public function boot(): void
    {
        Carbon::setLocale('it');
        CarbonImmutable::setLocale('it');
        // Paginazione con le classi del portale (quella di default usa Tailwind, che qui non c'è).
        Paginator::defaultView('vendor.pagination.ef');
    }
}
