<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $categories = config('effepi.ticket_categories');
        $category = array_key_exists((string) $request->query('tipo'), $categories) ? $request->query('tipo') : null;

        return view('manager.tickets', [
            'tickets' => Ticket::query()->with(['user', 'dealer'])
                ->when($category, fn ($q) => $q->where('category', $category))
                ->orderByRaw("case status when 'open' then 0 when 'answered' then 1 else 2 end")
                ->latest('last_message_at')->limit(200)->get(),
            'categories' => $categories,
            'category' => $category,
            'openByCategory' => Ticket::query()->where('status', Ticket::OPEN)->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category'),
        ]);
    }
}
