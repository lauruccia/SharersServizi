<?php

namespace App\Services;

use App\Models\ContractRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Documenti di una pratica già caricati: se un campo è sbagliato e il modulo torna indietro non vanno ricaricati.
 * Come RegistryDrafts, ma con più file per tipo (fronte e retro, pagine delle fatture). Archivio privato, 24 ore.
 */
class ContractDrafts
{
    private const DIR = 'contract-drafts';

    private const KEEP_HOURS = 24;

    public const MAX_FILES = 6;

    public static function rules(): array
    {
        return ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.config('effepi.upload_max_kb')];
    }

    public function key(Request $request): string
    {
        $key = $request->input('draft');

        return is_string($key) && Str::isUuid($key) ? $key : (string) Str::uuid();
    }

    /** @return array<string, list<array{path: string, name: string}>> tipo di documento => file messi da parte */
    public function files(string $key): array
    {
        $out = [];
        foreach ((array) session('contract_drafts.'.$key, []) as $type => $files) {
            $files = array_values(array_filter($files, fn ($f) => Storage::disk('local')->exists($f['path'])));
            if ($files) {
                $out[$type] = $files;
            }
        }

        return $out;
    }

    /** Mette da parte i file validi; chi sceglie di nuovo un tipo di documento sostituisce quelli di prima. */
    public function keep(Request $request, string $key): void
    {
        $this->prune();
        $kept = $this->files($key);
        foreach (array_keys(ContractRequest::DOCUMENTS) as $type) {
            $new = [];
            foreach (array_slice(self::uploads($request, $type), 0, self::MAX_FILES) as $file) {
                if (Validator::make(['f' => $file], ['f' => self::rules()])->passes()) {
                    $new[] = ['path' => $file->store(self::DIR.'/'.$key, 'local'), 'name' => mb_substr($file->getClientOriginalName(), 0, 200)];
                }
            }
            if ($new) {
                Storage::disk('local')->delete(array_column($kept[$type] ?? [], 'path'));
                $kept[$type] = $new;
            }
        }
        session(['contract_drafts.'.$key => $kept]);
    }

    /** Copia nella pratica i documenti dei tipi che servono (non quelli di un servizio poi tolto dal modulo). */
    public function attach(string $key, ContractRequest $contract, array $types): void
    {
        foreach (array_intersect_key($this->files($key), array_flip($types)) as $type => $files) {
            foreach ($files as $file) {
                $path = 'contract-requests/'.$contract->id.'/'.basename($file['path']);
                Storage::disk('local')->copy($file['path'], $path);
                $contract->files()->create(['type' => $type, 'path' => $path, 'original_name' => $file['name']]);
            }
        }
    }

    public function forget(string $key): void
    {
        Storage::disk('local')->deleteDirectory(self::DIR.'/'.$key);
        session()->forget('contract_drafts.'.$key);
    }

    /** @return list<UploadedFile> */
    public static function uploads(Request $request, string $type): array
    {
        return array_values(array_filter((array) $request->file('documents.'.$type), fn ($f) => $f instanceof UploadedFile));
    }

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
