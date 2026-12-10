<?php

namespace App\Support;

/**
 * Modalità manutenzione senza terminale.
 * Attiva se esiste il file storage/app/maintenance.json: lo crea il pulsante nell'area manager
 * (solo superadmin) oppure, a mano dal File Manager di cPanel, un file con quel nome (anche vuoto).
 * Si disattiva cancellando il file. Il file non finisce su Git, quindi un "Deploy" non lo tocca.
 */
class Maintenance
{
    public static function path(): string
    {
        return storage_path('app/maintenance.json');
    }

    public static function active(): bool
    {
        return is_file(self::path());
    }

    /** @return array{message: ?string, since: ?string, by: ?string} */
    public static function data(): array
    {
        $data = [];
        if (self::active()) {
            $decoded = json_decode((string) @file_get_contents(self::path()), true);
            $data = is_array($decoded) ? $decoded : [];
        }

        return [
            'message' => $data['message'] ?? null,
            'since' => $data['since'] ?? null,
            'by' => $data['by'] ?? null,
        ];
    }

    public static function enable(?string $message, ?string $by): void
    {
        file_put_contents(self::path(), json_encode([
            'message' => $message ?: null,
            'since' => now()->toIso8601String(),
            'by' => $by,
        ], JSON_UNESCAPED_UNICODE));
    }

    public static function disable(): void
    {
        if (is_file(self::path())) {
            @unlink(self::path());
        }
    }
}
