<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderPaymentProof;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Contabile del bonifico: si carica dalla pagina dell'ordine, il back office la controlla e poi segna pagato. */
class OrderPaymentProofController extends Controller
{
    public function store(Request $request, string $ref)
    {
        $orders = Order::query()->inGroup($ref)->visibleTo($request->user())->orderBy('id')->get();
        abort_if($orders->isEmpty(), 404);
        abort_unless($orders->contains(fn (Order $o) => ! $o->isPaid() && ! $o->isCancelled()), 422, 'Questo ordine non è da pagare.');

        $max = (int) config('effepi.upload_max_kb', 8192);
        $request->validate(['proof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:'.$max]], [
            'proof.required' => 'Scegli il file della contabile.',
            'proof.uploaded' => 'Il file non è arrivato: probabilmente è troppo grande.',
            'proof.mimes' => 'La contabile deve essere un PDF o una foto (JPG, PNG, WEBP).',
            'proof.max' => 'Il file è troppo grande: al massimo '.intdiv($max, 1024).' MB.',
        ]);
        if (OrderPaymentProof::query()->where('order_ref', $ref)->count() >= OrderPaymentProof::MAX_FILES) {
            return back()->withErrors(['proof' => 'Per questo ordine ci sono già '.OrderPaymentProof::MAX_FILES.' file: eliminane uno prima di caricarne un altro.']);
        }

        $file = $request->file('proof');
        OrderPaymentProof::query()->create([
            'order_ref' => $ref,
            'uploaded_by' => $request->user()->id,
            'path' => $file->store(OrderPaymentProof::DIR.'/'.$ref, 'local'),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
        ]);
        ActivityLog::record('order.proof_uploaded', $orders->first());

        return redirect()->route('orders.group', $ref)->with('status', 'Contabile caricata: il back office la controlla e segna l\'ordine come pagato.');
    }

    public function show(Request $request, OrderPaymentProof $proof)
    {
        abort_unless($proof->visibleTo($request->user()), 403);
        abort_unless(Storage::disk('local')->exists($proof->path), 404);

        return Storage::disk('local')->response($proof->path, $proof->original_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Request $request, OrderPaymentProof $proof)
    {
        abort_unless($proof->deletableBy($request->user()), 403);
        $order = Order::query()->inGroup($proof->order_ref)->orderBy('id')->first();
        $proof->delete();
        ActivityLog::record('order.proof_deleted', $order);

        return redirect()->route('orders.group', $proof->order_ref)->with('status', 'Contabile eliminata.');
    }
}
