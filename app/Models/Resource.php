<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Modulo, grafica, video, listino o guida messo a disposizione da Effepi (file caricato o link). */
class Resource extends Model
{
    public const KINDS = [
        'moduli' => 'Moduli e contratti',
        'grafica' => 'Grafiche e locandine',
        'listini' => 'Listini e offerte',
        'guide' => 'Guide e procedure',
        'video' => 'Video',
    ];

    /** Operatore del materiale; null = materiale generale di Effepi. */
    public const OPERATORS = [
        'optima' => 'Optima',
        'sharers' => 'Sharers',
        'rapicom' => 'Rapicom',
        'altri' => 'Altri operatori mobile',
    ];

    public const AUDIENCES = [
        'all' => 'Dealer, agenti e capoarea',
        'dealer' => 'Solo dealer',
        'agent' => 'Solo agenti e capoarea',
    ];

    /** Estensioni accettate nel caricamento. */
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'mp4'];

    /** Giorni in cui un materiale nuovo ha l'etichetta "Nuovo". */
    public const NEW_DAYS = 14;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'featured' => 'boolean'];
    }

    /** Operatori che si possono scegliere (quelli nascosti con effepi.hidden_services restano solo per il back office). */
    public static function visibleOperators(): array
    {
        return array_diff_key(self::OPERATORS, array_flip((array) config('effepi.hidden_services', [])));
    }

    /** Materiali che l'utente può vedere: attivi, del suo pubblico e non di un servizio nascosto. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isBackOffice()) {
            return $query;
        }
        $hidden = (array) config('effepi.hidden_services', []);
        $audiences = $user->role === User::ROLE_DEALER ? ['all', 'dealer'] : ['all', 'agent'];

        return $query->where('active', true)
            ->whereIn('audience', $audiences)
            ->when($hidden, fn ($q) => $q->where(fn ($q) => $q->whereNull('operator')->orWhereNotIn('operator', $hidden)));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            foreach (preg_split('/\s+/', $term) as $word) {
                $like = '%'.$word.'%';
                $q->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('description', 'like', $like)->orWhere('file_name', 'like', $like));
            }
        });
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('featured')->orderBy('position')->orderByDesc('id');
    }

    /** Indirizzo diretto del file o del link (si apre nel browser). */
    public function href(): ?string
    {
        return $this->file_path ? Storage::disk('uploads')->url($this->file_path) : $this->url;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ($this->kind === 'rapicom' ? 'Grafiche e locandine' : Str::ucfirst($this->kind));
    }

    public function operatorLabel(): ?string
    {
        return $this->operator ? (self::OPERATORS[$this->operator] ?? $this->operator) : null;
    }

    public function isFile(): bool
    {
        return (bool) $this->file_path;
    }

    public function extension(): string
    {
        return strtolower(pathinfo((string) ($this->file_name ?: $this->file_path), PATHINFO_EXTENSION));
    }

    public function isImage(): bool
    {
        return $this->isFile() && in_array($this->extension(), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    /** Si può aprire nel browser senza scaricare (PDF, immagini, video). */
    public function opensInBrowser(): bool
    {
        return $this->isFile() && in_array($this->extension(), ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4'], true);
    }

    /** Codice del video YouTube, per l'anteprima. */
    public function youtubeId(): ?string
    {
        if (! $this->url) {
            return null;
        }

        return preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $this->url, $m) ? $m[1] : null;
    }

    public function isPdf(): bool
    {
        return $this->isFile() && $this->extension() === 'pdf';
    }

    /** PDF che non ha ancora l'immagine della prima pagina: la disegna il browser (vedi js/app.js). */
    public function needsPdfPreview(): bool
    {
        return $this->isPdf() && ! $this->preview_path;
    }

    /**
     * Indirizzo del PDF sullo stesso dominio della pagina (serve al browser per leggerlo e disegnare l'anteprima,
     * senza contare un download).
     */
    public function pdfSourceUrl(): ?string
    {
        return $this->isPdf() ? asset('uploads/'.$this->file_path) : null;
    }

    /** Immagine di anteprima, se c'è: la grafica stessa, la prima pagina del PDF o la copertina del video YouTube. */
    public function previewUrl(): ?string
    {
        if ($this->isImage()) {
            return $this->href();
        }
        if ($this->preview_path) {
            return Storage::disk('uploads')->url($this->preview_path);
        }
        $yt = $this->youtubeId();

        return $yt ? "https://img.youtube.com/vi/{$yt}/hqdefault.jpg" : null;
    }

    /** Etichetta del formato: PDF, WORD, EXCEL, IMMAGINE, VIDEO, LINK... */
    public function formatLabel(): string
    {
        if (! $this->isFile()) {
            return $this->youtubeId() || $this->kind === 'video' ? 'Video' : 'Link';
        }

        return match ($this->extension()) {
            'pdf' => 'PDF',
            'doc', 'docx' => 'Word',
            'xls', 'xlsx' => 'Excel',
            'ppt', 'pptx' => 'PowerPoint',
            'jpg', 'jpeg', 'png', 'gif', 'webp' => 'Immagine',
            'zip' => 'ZIP',
            'mp4' => 'Video',
            default => strtoupper($this->extension()) ?: 'File',
        };
    }

    /** Colore della tessera di anteprima quando non c'è un'immagine. */
    public function formatTone(): string
    {
        return match ($this->formatLabel()) {
            'PDF' => 'red',
            'Word' => 'blue',
            'Excel' => 'green',
            'PowerPoint' => 'orange',
            'Video' => 'magenta',
            default => 'grey',
        };
    }

    public function sizeLabel(): ?string
    {
        if (! $this->file_size) {
            return null;
        }

        return $this->file_size >= 1048576
            ? number_format($this->file_size / 1048576, 1, ',', '.').' MB'
            : max(1, (int) round($this->file_size / 1024)).' KB';
    }

    public function isNew(): bool
    {
        return $this->created_at && $this->created_at->gt(now()->subDays(self::NEW_DAYS));
    }

    /** Nome con cui il file viene salvato sul telefono o sul computer. */
    public function downloadName(): string
    {
        $ext = $this->extension();
        $base = Str::slug($this->title) ?: 'materiale';

        return $ext ? "{$base}.{$ext}" : $base;
    }
}
