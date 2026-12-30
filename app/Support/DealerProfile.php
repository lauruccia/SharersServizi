<?php

namespace App\Support;

use App\Models\BusinessLine;
use App\Models\Dealer;
use Illuminate\Validation\Rule;

/** Titolare, dipendenti, competitor e linee di business del dealer: stesse regole nell'anagrafica dell'agente e nella pagina Rete. */
class DealerProfile
{
    /** Attivazioni mensili fatte con altri: colonna => etichetta. */
    public const COMPETITOR_VOLUMES = ['competitor_energy' => 'Luce', 'competitor_sim' => 'SIM', 'competitor_fiber' => 'Fibra'];

    /**
     * @param  bool  $required  anagrafica nuova: titolare, dipendenti e almeno una linea sono obbligatori; i competitor mai
     * @param  bool  $newLines  chi compila può aggiungere una linea con un nome nuovo (solo il back office)
     */
    public static function rules(bool $required, bool $newLines = false): array
    {
        $need = $required ? 'required' : 'nullable';
        $rules = [
            'owner_name' => [$need, 'string', 'max:190'],
            'owner_birth_date' => [$need, 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'employees_count' => [$need, 'integer', 'min:0', 'max:100000'],
            'competitors' => ['nullable', 'string', 'max:2000'],
            'business_lines_present' => ['nullable'],
            'business_lines' => [$required && $newLines ? 'required_without:new_business_line' : $need, 'array'],
            'business_lines.*' => [Rule::in(array_keys(BusinessLine::options()))],
            'new_business_line' => $newLines ? ['nullable', 'string', 'max:60'] : ['exclude'],
        ];
        foreach (array_keys(self::COMPETITOR_VOLUMES) as $name) {
            $rules[$name] = ['nullable', 'integer', 'min:0', 'max:100000'];
        }

        return $rules;
    }

    public static function messages(): array
    {
        return [
            'owner_name.required' => 'Scrivi nome e cognome del titolare.',
            'owner_birth_date.required' => 'Indica la data di nascita del titolare.',
            'owner_birth_date.date_format' => 'La data di nascita del titolare non è valida.',
            'owner_birth_date.before' => 'La data di nascita del titolare deve essere nel passato.',
            'owner_birth_date.after' => 'La data di nascita del titolare non è valida.',
            'employees_count.required' => 'Indica il numero di dipendenti (0 se lavora solo il titolare).',
            'business_lines.required_without' => 'Scegli almeno una linea di business.',
            'business_lines.required' => 'Scegli almeno una linea di business.',
        ];
    }

    /** Colonne da salvare: solo quelle presenti nel modulo inviato, così una scheda ridotta non svuota le altre. */
    public static function columns(array $data): array
    {
        $names = ['owner_name', 'owner_birth_date', 'employees_count', ...array_keys(self::COMPETITOR_VOLUMES)];
        $columns = array_intersect_key($data, array_flip($names));
        if (array_key_exists('competitors', $data)) {
            $columns['competitors'] = self::names($data['competitors']) ?: null;
        }
        // Senza spunte il browser non manda nulla: il campo nascosto dice che le linee c'erano nel modulo.
        if (isset($data['business_lines_present']) || isset($data['business_lines'])) {
            foreach (Dealer::BUSINESS_LINES as $line => $label) {
                $columns['line_'.$line] = in_array($line, $data['business_lines'] ?? [], true);
            }
        }

        return $columns;
    }

    /** Linee aggiunte dal back office: si salvano dopo il dealer. Un nome nuovo diventa una linea, già spuntata su questo dealer. */
    public static function syncLines(Dealer $dealer, array $data): void
    {
        $keys = $data['business_lines'] ?? [];
        if (trim((string) ($data['new_business_line'] ?? '')) !== '') {
            $keys[] = $key = BusinessLine::keyForName($data['new_business_line']);
            if (isset(Dealer::BUSINESS_LINES[$key])) {
                $dealer->update(['line_'.$key => true]);
            }
        } elseif (! isset($data['business_lines_present']) && ! isset($data['business_lines'])) {
            return;
        }
        $ids = array_values(array_filter(array_map(fn (string $k) => BusinessLine::idFromKey($k), $keys)));
        isset($data['business_lines_present']) || isset($data['business_lines']) ? $dealer->customLines()->sync($ids) : $dealer->customLines()->syncWithoutDetaching($ids);
        $dealer->unsetRelation('customLines');
    }

    /** Toglie dai dati validati i campi della scheda che non sono colonne. */
    public static function without(array $data): array
    {
        return array_diff_key($data, self::rules(false));
    }

    /** @return list<string> nomi dei competitor, uno per riga (o separati da virgola), senza doppioni */
    private static function names(?string $text): array
    {
        return collect(preg_split('/[\r\n,;]+/', (string) $text))->map(fn ($n) => trim($n))->filter(fn ($n) => $n !== '')
            ->unique(fn ($n) => mb_strtolower($n))->values()->all();
    }
}
