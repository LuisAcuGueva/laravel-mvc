@extends('layouts.app')

@use('App\Support\Audit\AuditLabels')

@section('title', 'Detalle de auditoría')

@section('content')
    @php
        $new = $activity->properties?->get('attributes', []) ?? [];
        $old = $activity->properties?->get('old', []) ?? [];
        $fields = array_keys($new + $old);
    @endphp

    <div class="card">
        <h1>{{ AuditLabels::event($activity->event) }} · {{ AuditLabels::subject($activity) }}</h1>

        <dl>
            <dt>Fecha</dt>
            <dd>{{ $activity->created_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i:s') }}</dd>

            <dt>Usuario</dt>
            <dd>{{ $activity->causer?->name ?? '—' }}</dd>

            <dt>IP</dt>
            <dd>{{ $activity->ip_address ?? '—' }}</dd>

            <dt>Sesión</dt>
            <dd>
                @if ($activity->session_id)
                    <a href="{{ route('audit.index', ['session' => $activity->session_id]) }}">{{ $activity->session_id }}</a>
                @else
                    —
                @endif
            </dd>

            <dt>Id de petición</dt>
            <dd>{{ $activity->request_id ?? '—' }}</dd>
        </dl>

        @if ($fields === [])
            <p class="muted">Este registro no tiene cambios de campos.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Campo</th>
                    <th>Valor anterior</th>
                    <th>Valor nuevo</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($fields as $field)
                    <tr>
                        <td>{{ $field }}</td>
                        <td class="wrap">{{ AuditLabels::value($old[$field] ?? null) }}</td>
                        <td class="wrap">{{ AuditLabels::value($new[$field] ?? null) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        <div class="actions detail-actions">
            <a class="btn btn-secondary" href="{{ route('audit.index') }}">Volver</a>
        </div>
    </div>
@endsection
