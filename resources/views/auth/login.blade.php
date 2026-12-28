@extends('layouts.app')

@section('title', 'Iniciar sesión')

@section('content')
    <div class="card narrow">
        <h1>Iniciar sesión</h1>
        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ is_string(old('email')) ? old('email') : '' }}" autocomplete="username" required autofocus>
                @error('email')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="password">Contraseña</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required>
                @error('password')<div class="error">{{ $message }}</div>@enderror
            </div>
            <button class="btn" type="submit">Entrar</button>
        </form>
    </div>
@endsection
