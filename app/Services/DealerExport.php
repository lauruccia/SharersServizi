<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Dealer;
use App\Support\DealerFilters;
use App\Support\Region;

/** Anagrafiche dei dealer in tabella (prima riga = intestazioni), ordinate per agente e territorio. Solo per il back office: contiene IBAN e dati del titolare. */
class DealerExport
{
    private const STATES = ['completa' => 'Completa', 'in_verifica' => 'Da verificare', 'da_completare' => 'Da completare'];

    /** @param DealerFilters|list<int> $which i dealer che rispettano i filtri, oppure quelli spuntati nella pagina Rete */
    public function rows(DealerFilters|array $which): array
    {
        $dealers = (is_array($which) ? Dealer::query()->whereKey($which) : $which->apply(Dealer::query()))
            ->with(['user', 'agent.user', 'agent.areaHead.user', 'productsAgent.user', 'area', 'ambassador', 'customLines'])->get()
            ->sortBy(fn (Dealer $d) => [
                $d->agent ? 0 : 1, mb_strtolower((string) $d->agent?->user?->name), $d->region ? 0 : 1,
                (string) Region::clean($d->region), mb_strtolower((string) $d->municipality), mb_strtolower($d->business_name),
            ]);

        $header = ['Ragione sociale', 'Codice Optima', 'Linea Optima', 'Linea Sharers', 'Linea altri operatori', 'Altre linee', 'Agente Optima', 'Agente Sharers e altri operatori', 'Capoarea',
            'Regione', 'Comune', 'Area', 'Ambassador', 'Titolare', 'Data di nascita titolare', 'Dipendenti', 'Referente', 'Telefono', 'Cellulare legale rappresentante',
            'Email', 'PEC', 'Partita IVA', 'Codice SDI', 'IBAN', 'Regime di fatturazione', 'Sede legale', 'Sede operativa', 'Competitor',
            'Attivazioni mensili competitor: luce', 'Attivazioni mensili competitor: SIM', 'Attivazioni mensili competitor: fibra',
            'Previsione mensile SIM', 'Previsione mensile energy', 'Previsione mensile fibra', 'Anagrafica', 'Attivo dal', 'Store Sharers', 'Accesso al portale'];

        return [$header, ...$dealers->map(fn (Dealer $d) => [
            $d->business_name, $d->external_code, $this->yes($d->line_optima), $this->yes($d->line_sharers), $this->yes($d->line_operators),
            $d->customLines->sortBy('name')->pluck('name')->implode(', '),
            $d->agent?->user?->name, $d->agentForProducts()?->user?->name, $d->agent?->areaHead?->user?->name,
            Region::clean($d->region), $d->municipality, $d->area?->name, $d->ambassador?->name,
            $d->owner_name, $d->owner_birth_date?->format('d/m/Y'), $d->employees_count, $d->contact_name, $d->phone, $d->legal_rep_mobile,
            $d->email, $d->pec, $d->vat_number, $d->sdi_code, $d->iban, Agent::BILLING_REGIMES[$d->billing_regime] ?? null, $d->legal_address, $d->operating_address,
            implode(', ', $d->competitors ?? []), $d->competitor_energy, $d->competitor_sim, $d->competitor_fiber,
            $d->expected_sim, $d->expected_energy, $d->expected_fiber,
            self::STATES[$d->registryState()], $d->registry_completed_at?->format('d/m/Y'), $this->yes($d->has_sharers_store),
            $d->user ? ($d->user->active ? 'Attivo' : 'Sospeso') : 'No',
        ])->values()->all()];
    }

    private function yes(bool $value): string
    {
        return $value ? 'Sì' : 'No';
    }
}
