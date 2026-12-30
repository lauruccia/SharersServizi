<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingInviteController;
use App\Http\Controllers\ComparatorController;
use App\Http\Controllers\ContestController;
use App\Http\Controllers\ContractRequestController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Manager\AgentPlanController;
use App\Http\Controllers\Manager\AreaHeadPlanController;
use App\Http\Controllers\Manager\BillingInviteSendController;
use App\Http\Controllers\Manager\BusinessLineController;
use App\Http\Controllers\Manager\ComparatorRateController;
use App\Http\Controllers\Manager\CompensationOperatorController;
use App\Http\Controllers\Manager\ContentController;
use App\Http\Controllers\Manager\ContractRequestController as ManagerContractController;
use App\Http\Controllers\Manager\DashboardController;
use App\Http\Controllers\Manager\DataImportController;
use App\Http\Controllers\Manager\DirectoryController;
use App\Http\Controllers\Manager\GoogleController;
use App\Http\Controllers\Manager\ImpersonationController;
use App\Http\Controllers\Manager\MaintenanceController;
use App\Http\Controllers\Manager\MasterEarningsController;
use App\Http\Controllers\Manager\MasterInvoiceController;
use App\Http\Controllers\Manager\NetworkController;
use App\Http\Controllers\Manager\OptimaInviteController;
use App\Http\Controllers\Manager\OrderController as ManagerOrderController;
use App\Http\Controllers\Manager\OrderExportController;
use App\Http\Controllers\Manager\OrderPriceController;
use App\Http\Controllers\Manager\OtherOperatorController;
use App\Http\Controllers\Manager\PayPlanController;
use App\Http\Controllers\Manager\ProductionImportController;
use App\Http\Controllers\Manager\ProductionRowController;
use App\Http\Controllers\Manager\PortfolioAnalysisController;
use App\Http\Controllers\Manager\PromoController;
use App\Http\Controllers\PromoPageController;
use App\Http\Controllers\Manager\RegistryController as ManagerRegistryController;
use App\Http\Controllers\Manager\RequestController;
use App\Http\Controllers\Manager\ReversalController;
use App\Http\Controllers\Manager\TargetController;
use App\Http\Controllers\Manager\TicketController as ManagerTicketController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RegistryController;
use App\Http\Controllers\ShopAnalysisController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TierProgressController;
use App\Services\DataFileImporter;
use Illuminate\Support\Facades\Route;

// --- Sito pubblico ---------------------------------------------------------
Route::get('/', HomeController::class)->name('home');
Route::view('/privacy', 'privacy')->name('privacy');
Route::get('/videocall/orari', [RegistrationController::class, 'slots'])->name('videocall.slots');
Route::get('/videocall/giorni', [RegistrationController::class, 'days'])->name('videocall.days');
Route::middleware('throttle:10,10')->group(function () {
    Route::post('/prenota-call/candidato', [RegistrationController::class, 'storeCandidate'])->name('registration.book');
    Route::post('/registrazione/dealer', [RegistrationController::class, 'storeDealer'])->name('registration.dealer');
    Route::post('/registrazione/agente', [RegistrationController::class, 'storeAgent'])->name('registration.agent');
});
// Unica pagina per prenotare una call: ai candidati mostra i moduli, a chi è loggato la prenotazione con i suoi dati.
Route::get('/prenota-call', [AppointmentController::class, 'index'])->name('appointments.index');
Route::get('/richiesta-inviata', [RegistrationController::class, 'sent'])->name('registration.sent');

// --- Accesso ---------------------------------------------------------------
// Recupero accesso del back office: esiste solo se nel .env c'è RECOVERY_KEY (altrimenti 404).
Route::get('/recupero-accesso', [RecoveryController::class, 'show'])->name('recovery');
Route::middleware('throttle:5,10')->post('/recupero-accesso', [RecoveryController::class, 'unlock'])->name('recovery.unlock');
Route::middleware('throttle:10,10')->group(function () {
    Route::post('/recupero-accesso/utenti/{user}', [RecoveryController::class, 'reset'])->whereNumber('user')->name('recovery.reset');
    Route::post('/recupero-accesso/superadmin', [RecoveryController::class, 'createSuperadmin'])->name('recovery.superadmin');
});

Route::middleware('guest')->group(function () {
    Route::get('/accedi', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/accedi', [AuthController::class, 'login'])->middleware('throttle:8,1');
    Route::get('/password/dimenticata', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/password/dimenticata', [AuthController::class, 'sendReset'])->middleware('throttle:5,10')->name('password.email');
    Route::get('/password/reimposta/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/password/reimposta', [AuthController::class, 'reset'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/esci', [AuthController::class, 'logout'])->name('logout');
    Route::get('/password/cambia', [AuthController::class, 'showChange'])->name('password.change');
    Route::post('/password/cambia', [AuthController::class, 'change']);
    // Fine dell'accesso come altro utente (chi lo ha avviato è un admin: il controllo è nel controller).
    Route::post('/torna-al-mio-account', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
});

// --- Aree riservate (solo dopo aver cambiato la password provvisoria) ---------
// Webhook di Stripe: senza login e senza CSRF (bootstrap/app.php), verificato con la firma.
Route::post('/stripe/webhook', \App\Http\Controllers\StripeWebhookController::class)->middleware('throttle:120,1')->name('stripe.webhook');

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::get('/dealer', [AreaController::class, 'dealer'])->middleware('role:dealer')->name('dealer.area');
    Route::get('/agente', [AreaController::class, 'agent'])->middleware('role:agent')->name('agent.area');
    Route::get('/capoarea', [AreaController::class, 'areaHead'])->middleware('role:capoarea')->name('areahead.area');
    // Ordini: dealer per sé, agente per conto di un dealer del suo portafoglio.
    // L'elenco ordini lo vede anche il capoarea (solo i suoi agenti).
    Route::get('/ordini', [OrderController::class, 'index'])->middleware('role:dealer,agent,capoarea')->name('orders.index');
    // "Acquista adesso" (richiesta del cliente 11/12/2026): anche il back office ordina per un dealer.
    // Dal 22/12/2026 anche il capoarea, per tutti i dealer dei suoi agenti.
    // Negozio (21/12/2026): catalogo unico → carrello → cassa → conferma. I vecchi /ordini/nuovo/{slug} portano al catalogo.
    Route::middleware('role:dealer,agent,capoarea,admin,superadmin')->group(function () {
        Route::get('/ordini/nuovo', [OrderController::class, 'shop'])->name('orders.shop');
        Route::get('/ordini/nuovo/{slug}', [OrderController::class, 'create'])->whereIn('slug', array_keys(OrderController::SLUGS))->name('orders.create');
        Route::post('/ordini/carrello', [OrderController::class, 'updateCart'])->middleware('throttle:60,10')->name('orders.cart.update');
        Route::post('/ordini/carrello/svuota', [OrderController::class, 'clearCart'])->name('orders.cart.clear');
        Route::get('/ordini/cassa', [OrderController::class, 'checkout'])->name('orders.checkout');
        Route::post('/ordini/cassa', [OrderController::class, 'place'])->middleware('throttle:20,10')->name('orders.place');
        Route::post('/ordini/gruppo/{ref}/riordina', [OrderController::class, 'reorder'])->name('orders.reorder');
        Route::post('/ordini/gruppo/{ref}/paga', [OrderController::class, 'pay'])->middleware('throttle:10,10')->name('orders.pay');
        Route::post('/ordini/gruppo/{ref}/bonifico', [OrderController::class, 'payByTransfer'])->middleware('throttle:10,10')->name('orders.transfer');
    });
    Route::get('/ordini/gruppo/{ref}', [OrderController::class, 'group'])->name('orders.group');
    Route::get('/ordini/gruppo/{ref}/stampa', [OrderController::class, 'print'])->name('orders.print');
    Route::post('/ordini/gruppo/{ref}/contabile', [\App\Http\Controllers\OrderPaymentProofController::class, 'store'])->middleware('throttle:20,10')->name('orders.proofs.store');
    Route::get('/ordini/contabili/{proof}', [\App\Http\Controllers\OrderPaymentProofController::class, 'show'])->whereNumber('proof')->name('orders.proofs.show');
    Route::post('/ordini/contabili/{proof}/elimina', [\App\Http\Controllers\OrderPaymentProofController::class, 'destroy'])->whereNumber('proof')->name('orders.proofs.destroy');
    Route::get('/ordini/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');

    // Nuova anagrafica dealer: solo l'agente.
    Route::middleware('role:agent')->group(function () {
        Route::get('/agente/anagrafica/{dealer?}', [RegistryController::class, 'create'])->whereNumber('dealer')->name('registry.create');
        Route::post('/agente/anagrafica/{dealer?}', [RegistryController::class, 'store'])->whereNumber('dealer')->name('registry.store');
    });

    // Call di allineamento con Roberto o Stefania: dealer, agenti e capoarea (la pagina /prenota-call è pubblica, vedi sopra).
    Route::middleware('role:dealer,agent,capoarea')->group(function () {
        Route::post('/prenota-call', [AppointmentController::class, 'store'])->middleware('throttle:10,10')->name('appointments.store');
        Route::post('/prenota-call/{appointment}/annulla', [AppointmentController::class, 'cancel'])->whereNumber('appointment')->name('appointments.cancel');
    });

    // Materiali (moduli, grafiche, listini, guide, video): ricerca, filtri e download contato.
    Route::middleware('role:dealer,agent,capoarea,admin,superadmin')->group(function () {
        Route::get('/materiali', [MaterialController::class, 'index'])->name('materials.index');
        Route::get('/materiali/{resource}/scarica', [MaterialController::class, 'download'])->whereNumber('resource')->name('materials.download');
    });

    // Promo Dedicate: ognuno vede quelle per tutti e quelle riservate a lui.
    Route::get('/promo', PromoPageController::class)->middleware('role:dealer,agent,capoarea')->name('promos.index');

    // Assistente e FAQ.
    Route::get('/assistente', AssistantController::class)->middleware('role:dealer,agent')->name('assistant');

    // Segnalazioni al back office (i manager rispondono dalla stessa pagina).
    Route::get('/segnalazioni/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('/segnalazioni/{ticket}/rispondi', [TicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:30,10')->name('tickets.reply');
    Route::post('/segnalazioni/{ticket}/chiudi', [TicketController::class, 'close'])->whereNumber('ticket')->name('tickets.close');
    Route::middleware('role:dealer,agent')->group(function () {
        Route::get('/segnalazioni', [TicketController::class, 'index'])->name('tickets.index');
        Route::get('/segnalazioni/nuova', [TicketController::class, 'create'])->name('tickets.create');
        Route::post('/segnalazioni', [TicketController::class, 'store'])->middleware('throttle:10,10')->name('tickets.store');
    });

    // Comparatore bollette del cliente: confronto, confronti salvati, stampa. I prezzi li aggiorna il back office.
    Route::get('/comparatore-bollette', [ComparatorController::class, 'index'])->name('tools.comparatore');
    Route::post('/comparatore-bollette', [ComparatorController::class, 'store'])->middleware('throttle:60,10')->name('comparator.store');
    Route::get('/comparatore-bollette/salvati', [ComparatorController::class, 'saved'])->name('comparator.saved');
    Route::get('/comparatore-bollette/{comparison}', [ComparatorController::class, 'show'])->whereNumber('comparison')->name('comparator.show');
    Route::get('/comparatore-bollette/{comparison}/stampa', [ComparatorController::class, 'print'])->whereNumber('comparison')->name('comparator.print');
    Route::post('/comparatore-bollette/{comparison}/elimina', [ComparatorController::class, 'destroy'])->whereNumber('comparison')->name('comparator.destroy');

    // Invio documenti per contratti: il dealer manda la pratica, il back office la lavora (sotto /manager).
    Route::get('/documenti-contratti/file/{file}', [ContractRequestController::class, 'file'])->whereNumber('file')->middleware('role:dealer,admin,superadmin')->name('contracts.file');
    Route::middleware('role:dealer')->group(function () {
        Route::get('/documenti-contratti', [ContractRequestController::class, 'index'])->name('contracts.index');
        Route::get('/documenti-contratti/nuovo', [ContractRequestController::class, 'create'])->name('contracts.create');
        Route::post('/documenti-contratti', [ContractRequestController::class, 'store'])->middleware('throttle:20,10')->name('contracts.store');
        Route::get('/documenti-contratti/{contract}', [ContractRequestController::class, 'show'])->whereNumber('contract')->name('contracts.show');
        Route::post('/documenti-contratti/{contract}/documenti', [ContractRequestController::class, 'addFiles'])->whereNumber('contract')->middleware('throttle:20,10')->name('contracts.files');
    });

    // Produzione, compensi ed extra gare: ognuno vede i dealer che stanno sotto di lui.
    Route::middleware('role:dealer,agent,capoarea,admin,superadmin')->group(function () {
        Route::get('/produzione', [ProductionController::class, 'index'])->name('production.index');
        Route::get('/produzione/dealer/{dealer}', [ProductionController::class, 'dealer'])->whereNumber('dealer')->name('production.dealer');
        Route::get('/avanzamento-scaglioni', [TierProgressController::class, 'index'])->name('progress.index');
        Route::get('/analisi-punto-vendita', ShopAnalysisController::class)->name('shop-analysis');
        Route::get('/gare', [ContestController::class, 'index'])->name('contests.index');
        // Inviti a fatturare del mese (pagina da stampare o salvare in PDF).
        Route::get('/inviti/agente/{agent}/{month}', [BillingInviteController::class, 'agent'])->whereNumber('agent')->name('invites.agent');
        Route::get('/inviti/capoarea/{areaHead}/{month}', [BillingInviteController::class, 'areaHead'])->whereNumber('areaHead')->middleware('role:capoarea,admin,superadmin')->name('invites.area-head');
        Route::get('/inviti/dealer/{dealer}/{month}', [BillingInviteController::class, 'dealer'])->whereNumber('dealer')->name('invites.dealer');
        Route::get('/inviti/dealer-del-mese/{month}', [BillingInviteController::class, 'dealersMonth'])->middleware('role:agent,capoarea,admin,superadmin')->name('invites.dealers-month');
        // Inviti a fatturare inviati dal back office (copia salvata): il dealer li riceve qui, per email e su WhatsApp.
        Route::get('/inviti-a-fatturare', [BillingInviteController::class, 'index'])->name('billing-invites.index');
        Route::get('/inviti-a-fatturare/{send}', [BillingInviteController::class, 'show'])->whereNumber('send')->name('billing-invites.show');
    });

    Route::get('/in-arrivo/{feature}', [AreaController::class, 'comingSoon'])->middleware('role:dealer,agent')->name('coming-soon');

    Route::prefix('manager')->name('manager.')->middleware('role:admin,superadmin')->group(function () {
        Route::get('/panoramica', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/', [RequestController::class, 'index'])->name('requests');
        Route::post('/richieste/{registration}/approva', [RequestController::class, 'approve'])->name('requests.approve');
        Route::post('/richieste/{registration}/informazioni', [RequestController::class, 'askInfo'])->name('requests.info');
        Route::post('/richieste/{registration}/rifiuta', [RequestController::class, 'reject'])->name('requests.reject');

        Route::middleware('role:superadmin')->group(function () {
            Route::get('/manutenzione', [MaintenanceController::class, 'index'])->name('maintenance');
            Route::post('/manutenzione', [MaintenanceController::class, 'update'])->name('maintenance.update');
        });

        Route::get('/google', [GoogleController::class, 'index'])->name('google');
        Route::get('/google/collega', [GoogleController::class, 'connect'])->name('google.connect');
        Route::get('/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
        Route::post('/google/scollega', [GoogleController::class, 'disconnect'])->name('google.disconnect');
        Route::post('/google/aggiorna', [GoogleController::class, 'sync'])->name('google.sync');

        Route::get('/prezzi-comparatore', [ComparatorRateController::class, 'index'])->name('comparator');
        Route::post('/prezzi-comparatore/indici', [ComparatorRateController::class, 'indexes'])->name('comparator.indexes');
        Route::post('/prezzi-comparatore/tariffe', [ComparatorRateController::class, 'values'])->name('comparator.values');

        Route::get('/promo', [PromoController::class, 'index'])->name('promos');
        Route::post('/promo', [PromoController::class, 'store'])->name('promos.store');
        Route::get('/promo/nuova', [PromoController::class, 'create'])->name('promos.create');
        Route::post('/promo/azioni', [PromoController::class, 'bulk'])->name('promos.bulk');
        Route::get('/promo/destinatari', [PromoController::class, 'audience'])->name('promos.audience');
        Route::post('/promo/destinatari', [PromoController::class, 'saveAudience'])->name('promos.audience.save');
        Route::post('/promo/destinatari/anteprima', [PromoController::class, 'reach'])->name('promos.reach');
        Route::get('/promo/{promo}/modifica', [PromoController::class, 'edit'])->whereNumber('promo')->name('promos.edit');
        Route::post('/promo/{promo}', [PromoController::class, 'update'])->whereNumber('promo')->name('promos.update');
        Route::post('/promo/{promo}/chiudi', [PromoController::class, 'close'])->name('promos.close');
        Route::post('/catalogo-sharers', [PromoController::class, 'saveShowcase'])->name('showcase.save');

        Route::get('/ordini', [ManagerOrderController::class, 'index'])->name('orders');
        Route::post('/ordini/{order}/pagato', [ManagerOrderController::class, 'markPaid'])->name('orders.paid');
        Route::post('/ordini/{order}/stato', [ManagerOrderController::class, 'updateStatus'])->name('orders.status');
        Route::post('/ordini/{order}/email', [ManagerOrderController::class, 'resendEmail'])->name('orders.email');
        Route::get('/ordini/fatturazione', [OrderExportController::class, 'index'])->name('orders.export');
        Route::post('/ordini/fatturazione', [OrderExportController::class, 'download'])->name('orders.export.download');
        Route::post('/ordini/{order}/da-esportare', [OrderExportController::class, 'reset'])->name('orders.export.reset');

        Route::get('/anagrafiche', [ManagerRegistryController::class, 'index'])->name('registries');
        Route::get('/anagrafiche/documenti/{document}', [ManagerRegistryController::class, 'document'])->name('registries.document');
        Route::post('/anagrafiche/{dealer}/attiva', [ManagerRegistryController::class, 'activate'])->name('registries.activate');
        Route::post('/anagrafiche/{dealer}/rimanda', [ManagerRegistryController::class, 'returnToAgent'])->name('registries.return');

        Route::get('/segnalazioni', [ManagerTicketController::class, 'index'])->name('tickets');

        Route::get('/materiali', [ContentController::class, 'index'])->name('content');
        Route::post('/materiali', [ContentController::class, 'storeResource'])->name('content.resource.store');
        Route::post('/materiali/azioni', [ContentController::class, 'bulkResources'])->name('content.resource.bulk');
        Route::post('/materiali/{resource}', [ContentController::class, 'updateResource'])->whereNumber('resource')->name('content.resource.update');
        Route::post('/materiali/{resource}/visibile', [ContentController::class, 'toggleResource'])->whereNumber('resource')->name('content.resource.toggle');
        Route::post('/materiali/{resource}/anteprima', [ContentController::class, 'storePreview'])->whereNumber('resource')->middleware('throttle:120,1')->name('content.resource.preview');
        Route::post('/materiali/{resource}/sposta', [ContentController::class, 'moveResource'])->whereNumber('resource')->name('content.resource.move');
        Route::post('/materiali/{resource}/elimina', [ContentController::class, 'destroyResource'])->name('content.resource.destroy');
        Route::post('/faq', [ContentController::class, 'storeFaq'])->name('content.faq.store');
        Route::post('/faq/{faq}', [ContentController::class, 'updateFaq'])->name('content.faq.update');
        Route::post('/faq/{faq}/elimina', [ContentController::class, 'destroyFaq'])->name('content.faq.destroy');

        Route::get('/produzione', [ProductionImportController::class, 'index'])->name('production.import');
        Route::post('/produzione', [ProductionImportController::class, 'store'])->middleware('throttle:10,10')->name('production.import.store');
        Route::post('/produzione/righe/{row}/forza', [ProductionImportController::class, 'force'])->whereNumber('row')->name('production.force');
        Route::get('/produzione/righe/nuova', [ProductionRowController::class, 'create'])->name('production.row.create');
        Route::post('/produzione/righe', [ProductionRowController::class, 'store'])->name('production.row.store');
        Route::get('/produzione/righe/{row}/modifica', [ProductionRowController::class, 'edit'])->whereNumber('row')->name('production.row.edit');
        Route::post('/produzione/righe/{row}', [ProductionRowController::class, 'update'])->whereNumber('row')->name('production.row.update');
        Route::post('/produzione/righe/{row}/elimina', [ProductionRowController::class, 'destroy'])->whereNumber('row')->name('production.row.destroy');
        Route::post('/produzione/rettifiche', [ProductionRowController::class, 'storeAdjustment'])->name('production.adjust.store');
        Route::post('/produzione/rettifiche/{adjustment}/elimina', [ProductionRowController::class, 'destroyAdjustment'])->whereNumber('adjustment')->name('production.adjust.destroy');
        Route::get('/fatture', [MasterInvoiceController::class, 'index'])->name('invoices');
        Route::post('/fatture', [MasterInvoiceController::class, 'store'])->middleware('throttle:10,10')->name('invoices.store');
        Route::post('/fatture/{import}/elimina', [MasterInvoiceController::class, 'destroy'])->whereNumber('import')->name('invoices.destroy');
        Route::get('/storni', [ReversalController::class, 'index'])->name('reversals');
        Route::get('/documenti-contratti', [ManagerContractController::class, 'index'])->name('contracts');
        Route::get('/documenti-contratti/{contract}', [ManagerContractController::class, 'show'])->whereNumber('contract')->name('contracts.show');
        Route::post('/documenti-contratti/{contract}', [ManagerContractController::class, 'update'])->whereNumber('contract')->name('contracts.update');
        Route::post('/documenti-contratti/{contract}/cancella-documenti', [ManagerContractController::class, 'purge'])->whereNumber('contract')->name('contracts.purge');

        // Dati di Sharers e Fidelity Card (22/12/2026): file con scelta delle colonne o inserimento a mano.
        Route::prefix('dati')->name('data')->group(function () {
            Route::get('/{area}', [DataImportController::class, 'index'])->whereIn('area', array_keys(DataImportController::AREAS));
            Route::post('/{area}/abbina', [DataImportController::class, 'match'])->whereIn('area', array_keys(DataImportController::AREAS))->name('.match');
            Route::post('/file/{kind}', [DataImportController::class, 'upload'])->whereIn('kind', array_keys(DataFileImporter::KINDS))->middleware('throttle:20,10')->name('.upload');
            Route::get('/file/{kind}/colonne', [DataImportController::class, 'mapping'])->whereIn('kind', array_keys(DataFileImporter::KINDS))->name('.mapping');
            Route::post('/file/{kind}/importa', [DataImportController::class, 'import'])->whereIn('kind', array_keys(DataFileImporter::KINDS))->name('.import');
            Route::post('/caricamenti/{import}/elimina', [DataImportController::class, 'destroy'])->whereNumber('import')->name('.destroy');
            Route::post('/sharers/acquisti', [DataImportController::class, 'storePurchase'])->name('.purchase');
            Route::post('/sharers/acquisti/{purchase}/elimina', [DataImportController::class, 'destroyPurchase'])->whereNumber('purchase')->name('.purchase.destroy');
            Route::post('/sharers/rivenditori', [DataImportController::class, 'reseller'])->name('.reseller');
            Route::post('/sharers/target', [DataImportController::class, 'sharersTarget'])->name('.sharers-target');
            Route::post('/sharers/siti', [DataImportController::class, 'storeSite'])->name('.site');
            Route::post('/sharers/siti/{site}/elimina', [DataImportController::class, 'destroySite'])->whereNumber('site')->name('.site.destroy');
            Route::post('/sharers/ordini-siti', [DataImportController::class, 'storeSiteOrder'])->name('.site-order');
            Route::post('/sharers/ordini-siti/{order}/elimina', [DataImportController::class, 'destroySiteOrder'])->whereNumber('order')->name('.site-order.destroy');
            Route::post('/fidelity/carte', [DataImportController::class, 'storeCard'])->name('.card');
            Route::post('/fidelity/punti', [DataImportController::class, 'storeMovement'])->name('.movement');
        });
        Route::get('/analisi', [PortfolioAnalysisController::class, 'index'])->name('analysis');
        Route::get('/analisi/negozi', [PortfolioAnalysisController::class, 'shops'])->name('analysis.shops');
        Route::post('/analisi/negozi/{shop}', [PortfolioAnalysisController::class, 'link'])->whereNumber('shop')->name('analysis.link');
        Route::get('/guadagni-master', [MasterEarningsController::class, 'index'])->name('master-earnings');
        Route::get('/guadagni-master/piano', [MasterEarningsController::class, 'plan'])->name('master-plan');
        Route::post('/guadagni-master/piano', [MasterEarningsController::class, 'update'])->name('master-plan.update');
        Route::post('/guadagni-master/piano/elimina', [MasterEarningsController::class, 'destroy'])->name('master-plan.destroy');
        Route::get('/inviti-a-fatturare', [BillingInviteSendController::class, 'index'])->name('billing-invites');
        Route::post('/inviti-a-fatturare/invia', [BillingInviteSendController::class, 'send'])->middleware('throttle:20,10')->name('billing-invites.send');
        Route::post('/inviti-a-fatturare/{send}/whatsapp', [BillingInviteSendController::class, 'whatsapp'])->whereNumber('send')->name('billing-invites.whatsapp');
        Route::get('/inviti-optima', [OptimaInviteController::class, 'index'])->name('optima-invites');
        Route::post('/inviti-optima', [OptimaInviteController::class, 'store'])->middleware('throttle:10,10')->name('optima-invites.store');
        Route::get('/inviti-optima/{invite}', [OptimaInviteController::class, 'show'])->whereNumber('invite')->name('optima-invites.show');
        Route::post('/inviti-optima/{invite}/elimina', [OptimaInviteController::class, 'destroy'])->whereNumber('invite')->name('optima-invites.destroy');
        Route::get('/target', [TargetController::class, 'index'])->name('targets');
        Route::post('/target', [TargetController::class, 'update'])->name('targets.update');
        Route::post('/target/copia', [TargetController::class, 'copyPrevious'])->name('targets.copy');
        Route::get('/compensi-agenti', [AgentPlanController::class, 'index'])->name('agent-plan');
        Route::get('/compensi-agenti/{agent}', [AgentPlanController::class, 'show'])->whereNumber('agent')->name('agent-plan.show');
        Route::get('/compensi-capoarea', [AreaHeadPlanController::class, 'index'])->name('area-head-plan');
        Route::get('/compensi-capoarea/{areaHead}', [AreaHeadPlanController::class, 'show'])->whereNumber('areaHead')->name('area-head-plan.show');
        Route::get('/altri-operatori', [OtherOperatorController::class, 'index'])->name('other-operators');
        Route::post('/altri-operatori', [OtherOperatorController::class, 'store'])->name('other-operators.store');
        Route::post('/altri-operatori/{operator}', [OtherOperatorController::class, 'update'])->whereNumber('operator')->name('other-operators.update');
        Route::post('/altri-operatori/{operator}/elimina', [OtherOperatorController::class, 'destroy'])->whereNumber('operator')->name('other-operators.destroy');
        Route::get('/prezzi-ordini', [OrderPriceController::class, 'index'])->name('order-prices');
        Route::post('/prezzi-ordini', [OrderPriceController::class, 'update'])->name('order-prices.update');
        Route::get('/compensi-operatori', [CompensationOperatorController::class, 'index'])->name('compensation-operators');
        Route::post('/compensi-operatori', [CompensationOperatorController::class, 'store'])->name('compensation-operators.store');
        Route::get('/compensi-operatori/{operator}', [CompensationOperatorController::class, 'show'])->whereNumber('operator')->name('compensation-operators.show');
        Route::post('/compensi-operatori/{operator}', [CompensationOperatorController::class, 'update'])->whereNumber('operator')->name('compensation-operators.update');
        Route::post('/compensi-operatori/{operator}/file', [CompensationOperatorController::class, 'upload'])->whereNumber('operator')->middleware('throttle:20,10')->name('compensation-operators.upload');
        Route::get('/compensi-operatori/{operator}/colonne', [CompensationOperatorController::class, 'mapping'])->whereNumber('operator')->name('compensation-operators.mapping');
        Route::post('/compensi-operatori/{operator}/importa', [CompensationOperatorController::class, 'import'])->whereNumber('operator')->name('compensation-operators.import');
        Route::post('/compensi-operatori/{operator}/import/{import}/elimina', [CompensationOperatorController::class, 'destroyImport'])->whereNumber(['operator', 'import'])->name('compensation-operators.import.destroy');
        // Piani compensi componibili (16/12/2026). Il vecchio indirizzo del piano Optima porta qui.
        Route::redirect('/compensi', '/manager/piani-compensi')->name('plan');
        Route::get('/piani-compensi', [PayPlanController::class, 'index'])->name('pay-plans');
        Route::get('/piani-compensi/nuovo', [PayPlanController::class, 'create'])->name('pay-plans.create');
        Route::post('/piani-compensi', [PayPlanController::class, 'store'])->name('pay-plans.store');
        Route::get('/piani-compensi/{plan}', [PayPlanController::class, 'edit'])->whereNumber('plan')->name('pay-plans.edit');
        Route::post('/piani-compensi/{plan}', [PayPlanController::class, 'update'])->whereNumber('plan')->name('pay-plans.update');
        Route::post('/piani-compensi/{plan}/stato', [PayPlanController::class, 'toggle'])->whereNumber('plan')->name('pay-plans.toggle');
        Route::post('/piani-compensi/{plan}/elimina', [PayPlanController::class, 'destroy'])->whereNumber('plan')->name('pay-plans.destroy');
        Route::post('/gare', [ContestController::class, 'store'])->name('contests.store');
        Route::post('/gare/{contest}/chiudi', [ContestController::class, 'close'])->name('contests.close');

        // Gli elenchi sono confluiti nella pagina Rete: i vecchi indirizzi rimandano alle schede.
        Route::get('/elenchi/{tab?}', fn (?string $tab = null) => redirect()->route('manager.network', $tab && isset(NetworkController::TABS[$tab]) ? ['tab' => $tab] : []))
            ->where('tab', 'dealer|aree|ambassador|agenti|capoarea')->name('directory');
        Route::post('/elenchi/dealer', [DirectoryController::class, 'storeDealer'])->name('directory.dealer.store');
        Route::post('/elenchi/dealer/{dealer}', [DirectoryController::class, 'updateDealer'])->name('directory.dealer.update');
        Route::post('/elenchi/dealer/{dealer}/elimina', [DirectoryController::class, 'destroyDealer'])->name('directory.dealer.destroy');
        Route::post('/elenchi/aree', [DirectoryController::class, 'storeArea'])->name('directory.area.store');
        Route::post('/elenchi/aree/{area}', [DirectoryController::class, 'updateArea'])->name('directory.area.update');
        Route::post('/elenchi/aree/{area}/elimina', [DirectoryController::class, 'destroyArea'])->name('directory.area.destroy');
        Route::post('/elenchi/ambassador', [DirectoryController::class, 'storeAmbassador'])->name('directory.ambassador.store');
        Route::post('/elenchi/ambassador/{ambassador}', [DirectoryController::class, 'updateAmbassador'])->name('directory.ambassador.update');
        Route::post('/elenchi/ambassador/{ambassador}/elimina', [DirectoryController::class, 'destroyAmbassador'])->name('directory.ambassador.destroy');
        Route::post('/elenchi/agenti', [DirectoryController::class, 'storeAgent'])->name('directory.agent.store');
        Route::post('/elenchi/agenti/{agent}', [DirectoryController::class, 'updateAgent'])->name('directory.agent.update');
        Route::post('/elenchi/capoarea/{areaHead}', [DirectoryController::class, 'updateAreaHead'])->name('directory.areahead.update');

        Route::get('/rete/{tab?}', [NetworkController::class, 'index'])->where('tab', implode('|', array_keys(NetworkController::TABS)))->name('network');
        Route::post('/accedi-come/{user}', [ImpersonationController::class, 'start'])->whereNumber('user')->name('impersonate.start');
        Route::post('/rete/agenti/{agent}/capoarea', [NetworkController::class, 'assignAreaHead'])->name('network.area-head');
        Route::post('/rete/staff', [NetworkController::class, 'storeStaff'])->name('network.staff');
        Route::post('/rete/linee', [BusinessLineController::class, 'store'])->name('business-lines.store');
        Route::post('/rete/linee/{line}', [BusinessLineController::class, 'update'])->name('business-lines.update');
        Route::post('/rete/linee/{line}/elimina', [BusinessLineController::class, 'destroy'])->name('business-lines.destroy');
        Route::get('/rete/dealer/esporta', [NetworkController::class, 'exportDealers'])->name('network.export');
        Route::post('/rete/dealer/esporta', [NetworkController::class, 'exportSelected'])->name('network.export-selected');
        Route::post('/rete/dealer/{dealer}/agente', [NetworkController::class, 'assign'])->name('network.assign');
        Route::get('/rete/dealer/{dealer}/anagrafica', [RegistryController::class, 'create'])->name('network.registry');
        Route::post('/rete/dealer/{dealer}/anagrafica', [RegistryController::class, 'store'])->name('network.registry.store');
        Route::post('/rete/dealer/{dealer}/store-sharers', [NetworkController::class, 'setSharersStore'])->name('network.sharers-store');
        Route::post('/rete/dealer/{dealer}/accesso', [NetworkController::class, 'createDealerAccess'])->name('network.dealer-access');
        Route::post('/rete/utenti/{user}/password', [NetworkController::class, 'resendPassword'])->name('network.password');
        Route::post('/rete/utenti/{user}/stato', [NetworkController::class, 'toggleActive'])->name('network.toggle');
    });
});
