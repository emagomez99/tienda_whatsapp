{{--
    Ingreso al panel de la plataforma, segundo paso: el código que llegó al correo
    (Central\IngresoController@codigo). Variables: $correo, $minutos.
--}}
@extends('central.cartel', ['cartelClase' => 'tw-cartel-personal', 'inicio' => url('/')])

@section('titulo', 'Código para entrar')
@section('cartel', 'SOLO PERSONAL')
@section('cartel_chico', 'autorizado')

@section('contenido')
    <form method="POST" action="{{ route('plataforma.login.confirmar') }}" class="tw-ingreso" novalidate>
        @csrf
        <h1 class="tw-h3">Revisá tu correo</h1>

        @if(session('aviso'))
            <p class="tw-ingreso-aviso" role="status">{{ session('aviso') }}</p>
        @endif
        <p class="tw-ingreso-nota">Te mandamos un código de 6 números a <strong>{{ $correo }}</strong>. Vence en {{ $minutos }} minutos.</p>

        <label for="codigo">Código</label>
        @error('codigo')
            <p class="tw-ingreso-error" role="alert">{{ $message }}</p>
        @enderror
        <input type="text" id="codigo" name="codigo" class="tw-ingreso-codigo" inputmode="numeric" autocomplete="one-time-code"
               maxlength="6" placeholder="000000" required autofocus>

        <button type="submit" class="tw-btn">Entrar</button>
        <p class="tw-ingreso-nota">¿No te llegó? Fijate en correo no deseado, o <a href="{{ route('plataforma.login') }}">volvé a escribir tu contraseña</a> para recibir otro.</p>
    </form>
@endsection
