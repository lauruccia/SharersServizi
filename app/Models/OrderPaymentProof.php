<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Contabile del bonifico caricata dal dealer (o da chi segue l'ordine): vale per tutto il carrello. File in archivio privato. */
class OrderPaymentProof extends Model
{
    public const DIR = 'order-payment-proofs';

    public const MAX_FILES = 5;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleted(fn (self $proof) => Storage::disk('local')->delete($proof->path));
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** La contabile riporta il totale del carrello: la vede chi l'ha caricata o chi vede tutte le parti dell'ordine. */
    public function visibleTo(User $user): bool
    {
        if ($this->uploaded_by === $user->id) {
            return true;
        }
        $all = Order::query()->inGroup($this->order_ref)->count();

        return $all > 0 && Order::query()->inGroup($this->order_ref)->visibleTo($user)->count() === $all;
    }

    /** Finché l'ordine è da pagare: il back office, il dealer dell'ordine o chi l'ha caricata. */
    public function deletableBy(User $user): bool
    {
        $unpaid = Order::query()->inGroup($this->order_ref)->notCancelled()->where('payment_status', '!=', 'pagato')->exists();

        return $unpaid && ($user->isBackOffice() || $this->uploaded_by === $user->id || ($user->role === User::ROLE_DEALER && $this->visibleTo($user)));
    }
}
