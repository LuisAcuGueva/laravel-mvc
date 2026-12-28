@extends('layouts.app')

@section('title', 'Cambiar contraseña')

@section('content')
    <div class="card narrow">
        <h1>Cambiar contraseña</h1>
        <p class="muted">Mínimo 12 caracteres, con mayúsculas, minúsculas y números. Se cerrarán tus otras sesiones.</p>
        <form method="POST" action="{{ route('account.password.update') }}">
            @csrf
            @method('PUT')
            <input type="text" autocomplete="username" value="{{ auth()->user()->email }}" readonly hidden>
            <div class="field">
                <label for="current_password">Contraseña actual</label>
                <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                @error('current_password')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password">Contraseña nueva</label>
                <input id="password" name="password" type="password" autocomplete="new-password" required>
                @error('password')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password_confirmation">Repite la contraseña nueva</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            </div>
            <button class="btn" type="submit">Guardar</button>
        </form>
    </div>
@endsection
