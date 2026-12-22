<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\ContractRequestController as DealerContractController;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ContractRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pratiche inviate dai dealer: il back office le lavora e, a pratica chiusa, cancella i documenti dei clienti. */
class ContractRequestController extends Controller
{
    public function index(Request $request)
    {
        $status = array_key_exists((string) $request->query('stato'), ContractRequest::STATUSES) ? $request->query('stato') : null;
        $search = trim((string) $request->query('q'));

        return view('manager.contracts', [
            'contracts' => ContractRequest::query()->with(['dealer'])->withCount('files')
                ->when($status, fn ($q) => $q->where('status', $status))
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('customer_name', 'like', "%$search%")
                    ->orWhereHas('dealer', fn ($d) => $d->where('business_name', 'like', "%$search%"))))
                ->orderByRaw("case status when 'ricevuta' then 0 when 'in_lavorazione' then 1 when 'da_integrare' then 2 else 3 end")
                ->orderBy('call_at')->paginate(50)->withQueryString(),
            'status' => $status,
            'q' => $search,
            'counts' => ContractRequest::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'toPurge' => ContractRequest::query()->whereIn('status', ['completata', 'annullata'])->whereNull('documents_deleted_at')->count(),
        ]);
    }

    public function show(ContractRequest $contract)
    {
        return view('contracts.show', ['contract' => $contract->load('files', 'dealer.agent.user', 'user', 'handler'), 'back' => true]);
    }

    public function update(Request $request, ContractRequest $contract)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ContractRequest::STATUSES))],
            'staff_note' => ['nullable', 'required_if:status,da_integrare', 'string', 'max:1000'],
        ], ['staff_note.required_if' => 'Scrivi al dealer cosa manca.']);
        $changed = $contract->status !== $data['status'] || $contract->staff_note !== ($data['staff_note'] ?? null);
        $contract->update(['status' => $data['status'], 'staff_note' => $data['staff_note'] ?? null, 'handled_by' => $request->user()->id]);
        if (! $changed) {
            return back()->with('status', 'Nessuna modifica.');
        }
        ActivityLog::record('contract.status', $contract, ['status' => $contract->status]);
        $sent = DealerContractController::notify($contract, false, match ($contract->status) {
            'da_integrare' => 'Mancano dei documenti',
            'completata' => 'Pratica completata',
            'annullata' => 'Pratica annullata',
            default => 'Aggiornamento sulla tua pratica',
        });

        return back()->with('status', 'Pratica aggiornata: '.mb_strtolower($contract->statusLabel()).'. '
            .($sent ? 'Il dealer è stato avvisato per email.' : 'L\'email al dealer non è partita: lo vede comunque nel portale.'));
    }

    public function purge(ContractRequest $contract)
    {
        abort_if(in_array($contract->status, ContractRequest::OPEN, true), 409, 'Prima chiudi la pratica (completata o annullata).');
        $contract->purgeDocuments();
        ActivityLog::record('contract.documents_deleted', $contract);

        return back()->with('status', 'Documenti e IBAN del cliente cancellati: la pratica resta come storico.');
    }
}
