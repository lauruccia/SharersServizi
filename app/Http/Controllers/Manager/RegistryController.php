<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Mail\CredentialsMail;
use App\Models\ActivityLog;
use App\Models\Dealer;
use App\Models\DealerDocument;
use App\Models\User;
use App\Services\AccountProvisioner;
use App\Support\DealerFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Verifica delle anagrafiche inviate dagli agenti e attivazione dei dealer. */
class RegistryController extends Controller
{
    public function index(Request $request)
    {
        $with = ['agent.user', 'user', 'documents', 'customLines'];
        $q = trim((string) $request->query('q', ''));
        $like = '%'.$q.'%';

        return view('manager.registries', [
            'filterOptions' => DealerFilters::options(),
            'pending' => Dealer::query()->with($with)->whereNotNull('registry_submitted_at')->whereNull('registry_completed_at')->orderBy('registry_submitted_at')->get(),
            'returned' => Dealer::query()->with(['agent.user'])->whereNotNull('registry_returned_at')->whereNull('registry_submitted_at')->whereNull('registry_completed_at')->latest('registry_returned_at')->get(),
            // Dealer attivi: tutti, a pagine da 30, con ricerca per negozio, partita IVA o agente.
            'completed' => Dealer::query()->with($with)->whereNotNull('registry_completed_at')
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('business_name', 'like', $like)->orWhere('vat_number', 'like', $like)
                    ->orWhereHas('agent.user', fn ($u) => $u->where('name', 'like', $like))))
                ->latest('registry_completed_at')->paginate(30)->withQueryString(),
            'q' => $q,
        ]);
    }

    public function document(DealerDocument $document)
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        ActivityLog::record('registry.document_opened', $document->dealer, ['type' => $document->type]);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function activate(Dealer $dealer, AccountProvisioner $provisioner)
    {
        abort_if($dealer->registry_submitted_at === null, 409, 'Anagrafica non ancora inviata.');
        abort_if($dealer->registry_completed_at !== null, 409, 'Dealer già attivo.');

        $message = $dealer->business_name.' attivato: ora può ordinare.';
        if (! $dealer->user_id) {
            if (User::query()->where('email', $dealer->email)->exists()) {
                return back()->withErrors(['activate' => 'Esiste già un accesso con l\'email '.$dealer->email.': correggi l\'anagrafica prima di attivare.']);
            }
            // Dealer inserito direttamente dall'agente: gli serve un accesso.
            [$user, $password] = $provisioner->createForDealer($dealer);
            Mail::to($user->email)->send(new CredentialsMail($user, $password));
            $message .= ' Credenziali inviate a '.$user->email.' (nome utente: '.$user->username.').';
        }
        $dealer->update(['registry_completed_at' => now()]);
        ActivityLog::record('registry.activated', $dealer);

        return back()->with('status', $message);
    }

    /** Rimanda l'anagrafica all'agente con una nota: torna "da completare" finché l'agente non la invia di nuovo. */
    public function returnToAgent(Request $request, Dealer $dealer)
    {
        abort_if($dealer->registry_submitted_at === null, 409, 'Anagrafica non ancora inviata.');
        abort_if($dealer->registry_completed_at !== null, 409, 'Dealer già attivo.');
        $note = $request->validate(
            ['note' => ['required', 'string', 'max:1000']],
            ['note.required' => 'Scrivi cosa deve correggere l\'agente.'],
        )['note'];

        $dealer->update([
            'registry_submitted_at' => null,
            'registry_returned_at' => now(),
            'registry_returned_by' => auth()->id(),
            'registry_return_note' => $note,
        ]);
        ActivityLog::record('registry.returned', $dealer, ['note' => $note]);

        $who = $dealer->agent?->user?->name;

        return back()->with('status', 'Anagrafica di '.$dealer->business_name.' rimandata '.($who ? 'a '.$who : 'all\'agente').': la vedrà nella sua area con la tua nota.');
    }
}
