<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\DealerDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Allegati dell'anagrafica già scelti: se un campo è sbagliato e il modulo torna indietro, i file validi restano da parte
 * (archivio privato, legati alla sessione di chi compila) e non vanno ricaricati.
 * Ogni modulo aperto ha il suo codice (campo nascosto "draft"): i documenti di un dealer non finiscono in quelli di un altro.
 */
class RegistryDrafts
{
    private const DIR = 'registry-drafts';

    private const KEEP_HOURS = 24;

    public static function newKey(): string
    {
        return (string) Str::uuid();
    }

    /** Codice del modulo inviato (uno nuovo se manca o non è valido). */
    public function key(Request $request): string
    {
        $key = $request->input('draft');

        return is_string($key) && Str::isUuid($key) ? $key : self::newKey();
    }

    /** @return array<string, array{path: string, name: string}> tipo di documento => file messo da parte */
    public function files(string $key): array
    {
        return array_filter((array) session('registry_drafts.'.$key, []), fn ($f) => Storage::disk('local')->exists($f['path']));
    }

    /** Mette da parte i file validi appena caricati; quelli non validi li segnala la validazione del modulo. */
    public function keep(Request $request, string $key, array $rules): void
    {
        $this->prune();
        $files = $this->files($key);
        foreach (array_keys(DealerDocument::TYPES) as $type) {
            $file = $request->file('documents.'.$type);
            if (! $file instanceof UploadedFile || Validator::make(['f' => $file], ['f' => $rules])->fails()) {
                continue;
            }
            if (isset($files[$type])) {
                Storage::disk('local')->delete($files[$type]['path']);
            }
            $files[$type] = ['path' => $file->store(self::DIR.'/'.$key, 'local'), 'name' => mb_substr($file->getClientOriginalName(), 0, 200)];
        }
        session(['registry_drafts.'.$key => $files]);
    }

    /** L'anagrafica è valida: i file diventano i documenti del dealer, al posto di quelli dello stesso tipo. */
    public function attach(string $key, Dealer $dealer, User $user): void
    {
        foreach ($this->files($key) as $type => $file) {
            $path = 'dealer-documents/'.$dealer->id.'/'.basename($file['path']);
            Storage::disk('local')->copy($file['path'], $path);
            $old = $dealer->documents()->where('type', $type)->get();
            // Archivio privato: i documenti non stanno mai nella cartella pubblica.
            $dealer->documents()->create(['type' => $type, 'path' => $path, 'original_name' => $file['name'], 'uploaded_by' => $user->id]);
            $old->each->delete();
        }
    }

    public function forget(string $key): void
    {
        Storage::disk('local')->deleteDirectory(self::DIR.'/'.$key);
        session()->forget('registry_drafts.'.$key);
    }

    /** Moduli mai completati: i file si cancellano dopo un giorno (sono documenti d'identità). */
    private function prune(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->directories(self::DIR) as $dir) {
            $times = array_map(fn ($f) => $disk->lastModified($f), $disk->files($dir));
            if ($times && max($times) < now()->subHours(self::KEEP_HOURS)->getTimestamp()) {
                $disk->deleteDirectory($dir);
            }
        }
    }
}
