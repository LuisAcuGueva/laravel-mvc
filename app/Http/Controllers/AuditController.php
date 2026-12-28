<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterAuditRequest;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/** Consulta de la auditoría. Solo lectura: el registro no se modifica ni se borra. */
class AuditController extends Controller
{
    public function index(FilterAuditRequest $request): View
    {
        $filters = array_filter($request->validated(), fn ($value): bool => $value !== null);

        $activities = Activity::query()
            ->with('causer')
            ->when($filters['user'] ?? null, fn ($query, $id) => $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))
            ->when($filters['event'] ?? null, fn ($query, $event) => $query->where('event', $event))
            ->when($filters['subject_type'] ?? null, fn ($query, $type) => $query->where('subject_type', $type))
            ->when($filters['subject_id'] ?? null, fn ($query, $id) => $query->where('subject_id', $id))
            ->when($filters['session'] ?? null, fn ($query, $session) => $query->where('session_id', $session))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('created_at', '>=', $this->day($date)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('created_at', '<=', $this->day($date)->endOfDay()->utc()))
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('audit.index', [
            'activities' => $activities,
            'filters' => $filters,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'events' => Activity::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event'),
        ]);
    }

    public function show(Activity $activity): View
    {
        return view('audit.show', ['activity' => $activity->load('causer')]);
    }

    /** Las fechas del filtro son días en la zona que ve el usuario; en la base están en UTC. */
    private function day(string $date): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $date, config('app.display_timezone'));
    }
}
