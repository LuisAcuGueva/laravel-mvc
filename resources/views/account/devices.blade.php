@extends('layouts.app')

@section('title', 'Mis dispositivos')

@section('content')
    <div class="card">
        <div class="actions toolbar">
            <h1>Mis dispositivos</h1>
            @if ($sessions->count() > 1)
                <form method="POST" action="{{ route('account.devices.destroy-others') }}"
                      data-confirm="¿Cerrar todas las demás sesiones?">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger" type="submit">Cerrar las demás</button>
                </form>
            @endif
        </div>

        <table>
            <thead>
            <tr>
                <th>Dispositivo</th>
                <th>IP</th>
                <th>Inicio</th>
                <th>Último uso</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($sessions as $session)
                <tr>
                    <td class="wrap">{{ $session->user_agent ?: 'Desconocido' }}</td>
                    <td>{{ $session->ip_address ?? '—' }}</td>
                    <td>{{ $session->created_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</td>
                    <td>{{ $session->last_used_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</td>
                    <td>
                        @if ($session->id === $currentId)
                            <strong>Este dispositivo</strong>
                        @else
                            <form method="POST" action="{{ route('account.devices.destroy', $session->id) }}"
                                  data-confirm="¿Cerrar esta sesión?">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-secondary" type="submit">Cerrar</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
