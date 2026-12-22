<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Manager\ImpersonationController;
use App\Mail\AppointmentConfirmedMail;
use App\Mail\AppointmentManagerMail;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\User;
use App\Services\CalendarGateway;
use App\Services\VideocallSlots;
use App\Support\Region;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * /prenota-call è l'unica pagina per prenotare una call con Roberto o Stefania.
 * Il tipo di call non si sceglie: i candidati (non loggati) prenotano la call di
 * conoscenza lasciando i propri dati (la richiesta parte da RegistrationController);
 * dealer, agenti e capoarea loggati prenotano la call di allineamento, con dati precompilati.
 */
class AppointmentController extends Controller
{
    public function __construct(private VideocallSlots $slots, private CalendarGateway $calendar) {}

    public function index()
    {
        $user = auth()->user();
        if (! $user) {
            return view('appointments.public');
        }
        // Staff, utenti disattivati o con password da cambiare: passano dalla loro area.
        // Con «Accedi come» la password da cambiare non conta (come in EnsurePasswordChanged).
        $passwordPending = $user->must_change_password && ! session()->has(ImpersonationController::SESSION_KEY);
        $canBook = $user->active && ! $passwordPending
            && in_array($user->role, [User::ROLE_DEALER, User::ROLE_AGENT, User::ROLE_AREA_HEAD], true);
        if (! $canBook) {
            return redirect()->route($user->homeRoute());
        }
        $region = $user->bookingRegion();

        return view('appointments.index', [
            'user' => $user,
            'region' => $region,
            'phone' => $user->bookingPhone(),
            'manager' => $region ? $this->slots->managerFor($region) : null,
            'upcoming' => $user->appointments()->upcoming()->with('manager')->orderBy('meeting_at')->get(),
            'history' => $user->appointments()->with('manager')
                ->where(fn ($q) => $q->where('status', Appointment::CANCELLED)->orWhere('meeting_at', '<=', now()))
                ->orderByDesc('meeting_at')->limit(5)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $knownRegion = $user->bookingRegion();
        $data = $request->validate([
            'meeting_date' => ['required', 'date_format:Y-m-d'],
            'meeting_time' => ['required', 'date_format:H:i'],
            // La regione la decide la scheda dell'utente; si chiede solo se manca.
            'region' => [$knownRegion ? 'nullable' : 'required', Rule::in(Region::ALL)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $region = $knownRegion ?: $data['region'];

        if ($user->appointments()->upcoming()->exists()) {
            return back()->withErrors(['meeting_time' => 'Hai già una call prenotata: annullala prima di prenotarne un\'altra.'])->withInput();
        }

        $day = CarbonImmutable::parse($data['meeting_date']);
        $appointment = DB::transaction(function () use ($data, $day, $user, $region) {
            // Ricontrollo al salvataggio: lo stesso orario non può essere preso da due persone.
            $this->slots->lockManager($region);
            if (! in_array($data['meeting_time'], $this->slots->available($day, $region), true)) {
                throw ValidationException::withMessages(['meeting_time' => 'Questo orario non è più disponibile: scegline un altro.']);
            }

            return Appointment::query()->create([
                'user_id' => $user->id,
                'manager_id' => $this->slots->managerFor($region)?->id,
                'type' => Appointment::TYPE_ALIGNMENT,
                'meeting_at' => $day->setTimeFromTimeString($data['meeting_time']),
                'region' => $region,
                'note' => $data['note'] ?? null,
            ]);
        });

        $appointment->load(['user', 'manager']);
        $meeting = $this->calendar->createAppointment($appointment);
        $appointment->update(['google_event_id' => $meeting['event_id'], 'meet_url' => $meeting['meet_url']]);
        ActivityLog::record('appointment.created', $appointment);

        Mail::to($user->email)->send(new AppointmentConfirmedMail($appointment));
        Mail::to($appointment->manager?->email ?? config('effepi.mail.backoffice'))->send(new AppointmentManagerMail($appointment));

        return redirect()->route('appointments.index')->with('status', 'Call prenotata per '.$appointment->meeting_at->isoFormat('dddd D MMMM').' alle '.$appointment->meeting_at->format('H:i').'. Ti abbiamo mandato la conferma via email.');
    }

    public function cancel(Request $request, Appointment $appointment)
    {
        abort_unless($appointment->user_id === $request->user()->id, 403);
        abort_unless($appointment->isCancellable(), 409, 'Questa call non si può più annullare.');

        $appointment->update(['status' => Appointment::CANCELLED]);
        $this->calendar->cancelEvent($appointment->manager, $appointment->google_event_id);
        ActivityLog::record('appointment.cancelled', $appointment);
        Mail::to($appointment->manager?->email ?? config('effepi.mail.backoffice'))->send(new AppointmentManagerMail($appointment, cancelled: true));

        return redirect()->route('appointments.index')->with('status', 'Call annullata: l\'orario torna disponibile.');
    }
}
