@extends('layouts.app')

@section('title', 'Clientes')

@section('content')
    <div class="card">
        <div class="actions toolbar">
            <h1>Clientes</h1>
            @can('clients.create')
                <a class="btn" href="{{ route('clients.create') }}">Nuevo cliente</a>
            @endcan
        </div>

        @if ($clients->isEmpty())
            <p class="muted">Todavía no hay clientes registrados.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Email</th>
                    <th>Teléfono</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($clients as $client)
                    <tr>
                        <td>{{ $client->name }}</td>
                        <td>{{ $client->email }}</td>
                        <td>{{ $client->phone ?? '—' }}</td>
                        <td>
                            <div class="actions">
                                <a class="btn btn-secondary" href="{{ route('clients.show', $client) }}">Ver</a>
                                @can('clients.update')
                                    <a class="btn" href="{{ route('clients.edit', $client) }}">Editar</a>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{ $clients->links() }}
        @endif
    </div>
@endsection
