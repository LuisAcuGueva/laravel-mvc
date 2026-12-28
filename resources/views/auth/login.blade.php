@extends('layouts.app')
@section('content')
<form method="POST" action="{{ route('login.store') }}">@csrf<input name="email"><input name="password" type="password"><button>Entrar</button></form>
@endsection
