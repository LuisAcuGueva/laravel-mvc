@extends('layouts.app')

@use('App\Support\Audit\AuditLabels')

@section('title', 'Auditoría')

@section('content')
    <div class="card">
        <h1>Auditoría</h1>

        <form method="GET" action="{{ route('audit.index') }}" class="filters">
            <div class="field">
                <label for="user">Usuario</label>
                <select id="user" name="user">
                    <option value="">Todos</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected(($filters['user'] ?? null) == $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="event">Acción</label>
                <select id="event" name="event">
                    <option value="">Todas</option>
                    @foreach ($events as $event)
                        <option value="{{ $event }}" @selected(($filters['event'] ?? null) === $event)>{{ AuditLabels::event($event) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="subject_type">Entidad</label>
                <select id="subject_type" name="subject_type">
                    <option value="">Todas</option>
                    @foreach (array_keys(\Illuminate\Database\Eloquent\Relations\Relation::morphMap()) as $type)
                        <option value="{{ $type }}" @selected(($filters['subject_type'] ?? null) === $type)>{{ AuditLabels::subjectType($type) }}</option>
                    @endforeach
                </select>
                @error('subject_type')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="subject_id">Id de entidad</label>
                <input id="subject_id" name="subject_id" type="number" min="1" value="{{ $filters['subject_id'] ?? '' }}">
            </div>
            <div class="field">
                <label for="from">Desde</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}">
                @error('from')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="to">Hasta</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}">
                @error('to')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="session">Sesión</label>
                <input id="session" name="session" type="text" value="{{ $filters['session'] ?? '' }}">
                @error('session')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="actions">
                <button class="btn" type="submit">Filtrar</button>
                <a class="btn btn-secondary" href="{{ route('audit.index') }}">Limpiar</a>
            </div>
        </form>

        @if ($activities->isEmpty())
            <p class="muted">No hay registros con esos filtros.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Usuario</th>
                    <th>Acción</th>
                    <th>Entidad</th>
                    <th>IP</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($activities as $activity)
                    <tr>
                        <td>{{ $activity->created_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $activity->causer?->name ?? '—' }}</td>
                        <td>{{ AuditLabels::event($activity->event) }}</td>
                        <td>{{ AuditLabels::subject($activity) }}</td>
                        <td>{{ $activity->ip_address ?? '—' }}</td>
                        <td><a class="btn btn-secondary" href="{{ route('audit.show', $activity) }}">Ver</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{ $activities->links() }}
        @endif
    </div>
@endsection
