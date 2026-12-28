@extends('layouts.app')

@section('title', $client->name)

@section('content')
    <div class="card">
        <h1>{{ $client->name }}</h1>

        <dl>
            <dt>Email</dt>
            <dd>{{ $client->email }}</dd>

            <dt>Teléfono</dt>
            <dd>{{ $client->phone ?? '—' }}</dd>

            <dt>Dirección</dt>
            <dd>{{ $client->address ?? '—' }}</dd>

            <dt>Creado</dt>
            <dd>{{ $client->created_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</dd>
        </dl>

        <div class="actions detail-actions">
            @can('clients.update')
                <a class="btn" href="{{ route('clients.edit', $client) }}">Editar</a>
            @endcan
            <a class="btn btn-secondary" href="{{ route('clients.index') }}">Volver</a>
            @can('audit.view')
                <a class="btn btn-secondary" href="{{ route('audit.index', ['subject_type' => 'client', 'subject_id' => $client->id]) }}">Ver historial</a>
            @endcan

            @can('clients.delete')
                <form method="POST" action="{{ route('clients.destroy', $client) }}"
                      data-confirm="¿Eliminar este cliente?">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-danger" type="submit">Eliminar</button>
                </form>
            @endcan
        </div>
    </div>
@endsection
