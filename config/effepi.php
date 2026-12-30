<?php

return [
    // Regioni di competenza.
    'regions' => [
        'Abruzzo', 'Basilicata', 'Calabria', 'Lazio', 'Marche',
        'Molise', 'Puglia', 'Sardegna', 'Sicilia', 'Umbria',
    ],

    // Chi segue le videocall, per regione (nome utente del manager).
    'manager_by_region' => [
        'Lazio' => 'stefania',
        'Sardegna' => 'stefania',
    ],
    'default_manager' => 'roberto',

    'activity_types' => [
        'Negozio di telefonia multibrand',
        'Specialista dell\'energia',
        'CAF',
        'Agenzia immobiliare',
        'Altro',
    ],

    // Videocall di presentazione: lunedì, mercoledì, venerdì dalle 14 alle 19, 30 minuti.
    'videocall' => [
        'weekdays' => [1, 3, 5], // ISO: 1 = lunedì
        'start' => '14:00',
        'end' => '19:00',
        'slot_minutes' => 30,
        'min_notice_hours' => 12,
        'max_days_ahead' => 45,
    ],

    // Tipo di call: lo decide il sistema, non l'utente. Chi non ha ancora l'accesso (candidato) fa la call
    // di conoscenza; chi è già registrato prenota quella di allineamento.
    'meeting_types' => [
        'conoscenza' => 'Call di conoscenza',
        'allineamento' => 'Call di allineamento',
    ],

    // Durate ammesse per le Promo Dedicate (ore => etichetta).
    'promo_durations' => [
        24 => '24 ore',
        48 => '48 ore',
        72 => '72 ore',
        168 => '1 settimana',
    ],

    'mail' => [
        'backoffice' => env('EFFEPI_MAIL_BACKOFFICE', 'backoffice@effepimaster.it'),
        'orders' => env('EFFEPI_MAIL_ORDERS', 'gestioneordini@sharers.it'),
        'affiliations' => env('EFFEPI_MAIL_AFFILIATIONS', 'affiliazioni@effepimaster.it'),
        'info' => 'info@effepimaster.it',
    ],

    'ticket_categories' => [
        'ordini' => 'Ordini e pagamenti',
        'anagrafica' => 'Anagrafica dealer',
        'accesso' => 'Accesso e password',
        'offerte' => 'Offerte e prezzi',
        'optima' => 'Optima',
        'fidelity' => 'Fidelity Card',
        'altro' => 'Altro',
    ],

    'links' => [
        'optimaster' => env('EFFEPI_LINK_OPTIMASTER', '#'),
        'sharers' => 'https://sharers.it',
        'sharers_admin' => 'https://sharers.it/admin', // dove i negozi gestiscono i loro store
        'rapicom' => 'https://www.rapicom.it',
    ],

    // Numeri della home (ultimi 12 mesi): valori iniziali, modificabili dalla tabella settings.
    'home_numbers' => [
        'dealer' => 180,
        'sim' => 26000,
        'luce_gas' => 2000,
        'fibra' => 1000,
    ],

    // Intestazione di Effepi negli inviti a fatturare (da completare nel .env).
    'company' => [
        'name' => env('EFFEPI_COMPANY_NAME', 'Effepi Telefonia'),
        'vat' => env('EFFEPI_COMPANY_VAT'),
        'address' => env('EFFEPI_COMPANY_ADDRESS'),
    ],

    // Coordinate per il bonifico, mostrate nella conferma e nell'email dell'ordine.
    'bank' => [
        'holder' => env('EFFEPI_BANK_HOLDER'),
        'iban' => env('EFFEPI_BANK_IBAN'),
    ],

    // Carta (Stripe Checkout): compare da sola quando nel .env c'è STRIPE_SECRET (docs/06-integrazioni.md).
    'payment_methods' => env('STRIPE_SECRET') ? ['bonifico', 'carta'] : ['bonifico'],

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    // Carrello unico degli ordini (21/12/2026). Con single_shipping = true un carrello con SIM Optima e
    // SIM altri operatori paga un solo trasporto (il più alto) invece di uno per tipo: da decidere con Effepi.
    'cart' => [
        'single_shipping' => (bool) env('EFFEPI_CART_SINGLE_SHIPPING', false),
        'max_promo_pieces' => 999,
        'max_generic_quantity' => 9999,
    ],

    // Stati della spedizione di un ordine (il pagamento ha il suo stato a parte).
    'order_statuses' => [
        'ricevuto' => 'Ricevuto',
        'spedito' => 'Spedito',
        'consegnato' => 'Consegnato',
        'annullato' => 'Annullato',
    ],

    'vat_note_art74' => 'Operazione non soggetta a IVA ai sensi dell\'art. 74 DPR 633/72.',

    // Export degli ordini per la fatturazione (16/12/2026, da confermare col commercialista di Effepi):
    // ordini Optima e SIM altri operatori fuori campo IVA (art. 74, natura N2.2), Promo Dedicate e generici
    // con prezzi IVA compresa all'aliquota indicata (imponibile e IVA si ricavano per scorporo).
    'invoicing' => [
        'art74_types' => ['optima', 'altri_operatori'],
        'art74_nature' => 'N2.2',
        'vat_rate' => 22,
    ],

    // Caricamenti dell'anagrafica dealer (kilobyte).
    'upload_max_kb' => 8192,

    // Schede della Panoramica admin nascoste, oltre a quelle dei servizi in hidden_services.
    // Per nasconderne una basta scrivere qui la sua chiave (es. 'promo').
    'hidden_dashboard_tabs' => [],

    // Sharers: percentuale dell'imponibile (trasporto escluso) degli acquisti del dealer riconosciuta al suo agente.
    'sharers' => ['agent_rate' => 1],

    // Servizi nascosti a dealer, agenti, capoarea e nella home pubblica (decisione di Laura, 16/12/2026;
    // Sharers di nuovo visibile dal 22/12/2026, con i link a sharers.it e alla gestione degli store):
    // schede delle aree, catalogo Sharers nelle Promo, brand nella home. Per riattivarli basta toglierli da qui.
    // Fidelity Card in sospeso dal 23/12/2026, fino al via di Laura: via menu e pagina dei dati, scheda della Panoramica
    // e tipo di segnalazione. I dati già caricati restano nel database.
    'hidden_services' => ['rapicom', 'fidelity'],

    // Regole di prezzo degli ordini (docs/04-ordini-e-prezzi.md).
    // Valori di partenza: quelli in uso si cambiano dal portale (Prezzi degli ordini, App\Services\OrderPrices).
    'pricing' => [
        'plafond' => [
            'min' => 100, 'max' => 1500, 'threshold' => 300, 'discount_low' => 4, 'discount_high' => 6,
            // Tagli proposti nel modulo: da confermare con Effepi.
            'amounts' => [100, 200, 300, 400, 500, 600, 700, 800, 900, 1000, 1200, 1500],
        ],
        'sim_optima' => ['max_quantity' => 400, 'multiple' => 20, 'threshold' => 40, 'price_low_qty' => 3.50, 'price_high_qty' => 2.50, 'shipping' => 6.00],
        // SIM altri operatori: operatori, pacchetti e scaglioni si gestiscono dal back office (pagina "Altri operatori",
        // tabelle other_operators e other_operator_tiers). Qui restano solo le spese di trasporto per ordine.
        'sim_altri' => [
            'shipping' => 8.00,
            'shipping_code' => 'NS74',
        ],
        // Prezzi di chi paga con carta (cliente, 30/12/2026): sconto del plafond più basso, aumento a pezzo sulle SIM altri
        // operatori; SIM Optima invariate. Oltre la soglia due punti in meno (deciso da Laura il 30/12).
        'card' => ['plafond_discount_low' => 2, 'plafond_discount_high' => 4, 'sim_altri_extra' => 0.20],
    ],

    // Recupero accesso senza terminale: attivo solo se nel .env c'è RECOVERY_KEY (almeno 20 caratteri). Da togliere a lavoro finito.
    'recovery_key' => env('RECOVERY_KEY'),
];
