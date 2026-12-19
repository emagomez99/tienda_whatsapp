{{--
    Ingreso al panel de la plataforma (Central\IngresoController). La puerta de
    atrás del local: el cartel de SOLO PERSONAL y el formulario.
--}}
@extends('central.cartel', ['cartelClase' => 'tw-cartel-personal', 'inicio' => url('/')])

@section('titulo', 'Ingresar al panel')
@section('cartel', 'SOLO PERSONAL')
@section('cartel_chico', 'autorizado')

@section('contenido')
    <form method="POST" action="{{ route('plataforma.login.enviar') }}" class="tw-ingreso" novalidate>
        @csrf
        <h1 class="tw-h3">Panel de tiendas</h1>

        @error('email')
            <p class="tw-ingreso-error" role="alert">{{ $message }}</p>
        @enderror

        <label for="email">Correo</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>

        <label for="password">Contraseña</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
        @error('password')
            <p class="tw-ingreso-error" role="alert">{{ $message }}</p>
        @enderror

        <label class="tw-ingreso-recordar">
            <input type="checkbox" name="recordarme" value="1" {{ old('recordarme') ? 'checked' : '' }}> Recordarme en esta compu
        </label>

        <button type="submit" class="tw-btn">Entrar</button>
    </form>
@endsection
