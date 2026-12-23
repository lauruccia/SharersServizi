<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cliente che ha aderito a Sharers con un proprio sito. */
class SharersSite extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['joined_at' => 'date:Y-m-d'];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    /** "https://www.Negozio.it/" → "negozio.it": lo stesso sito scritto in modi diversi resta uno solo. */
    public static function normalize(?string $site): string
    {
        return mb_substr(rtrim(preg_replace('#^(https?://)?(www\.)?#', '', mb_strtolower(trim((string) $site))), '/'), 0, 190);
    }
}
