<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public const STATES = [Ticket::OPEN => 'In attesa', Ticket::ANSWERED => 'Risposte', Ticket::CLOSED => 'Chiuse'];

    public function index(Request $request)
    {
        $categories = Ticket::categories();
        $category = array_key_exists((string) $request->query('tipo'), $categories) ? $request->query('tipo') : null;
        $state = array_key_exists((string) $request->query('stato'), self::STATES) ? $request->query('stato') : null;
        $q = trim((string) $request->query('q', ''));

        return view('manager.tickets', [
            'tickets' => Ticket::query()->with(['user', 'dealer'])
                ->when($category, fn ($w) => $w->where('category', $category))
                ->when($state, fn ($w) => $w->where('status', $state))
                ->when($q !== '', fn ($w) => $w->search($q))
                ->orderByRaw("case status when 'open' then 0 when 'answered' then 1 else 2 end")
                ->latest('last_message_at')->paginate(30)->withQueryString(),
            'categories' => $categories,
            'category' => $category,
            'state' => $state,
            'q' => $q,
            'openByCategory' => Ticket::query()->where('status', Ticket::OPEN)->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category'),
            'byState' => Ticket::query()->when($category, fn ($w) => $w->where('category', $category))->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }
}
