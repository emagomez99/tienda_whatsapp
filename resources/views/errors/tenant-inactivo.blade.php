{{--
    Una tienda dada de baja (App\Http\Middleware\CheckTenantActivo, 503): la ven sus
    clientes. El cartel de CERRADO; si es el dueño, el contacto de la plataforma.
--}}
@php
    $telefono = preg_replace('/\D/', '', (string) config('plataforma.whatsapp'));
    $whatsapp = $telefono !== '' ? 'https://wa.me/' . $telefono . '?text=' . rawurlencode('¡Hola! Quiero volver a abrir mi tienda ' . request()->getHost() . '.') : null;
@endphp
@extends('central.cartel', ['cartelClase' => 'tw-cartel-cerrado'])

@section('titulo', 'Esta tienda está cerrada')
@section('cartel', 'CERRADO')
@section('cartel_chico', 'por ahora')

@section('contenido')
    <h1 class="tw-h2">Esta tienda está cerrada por ahora</h1>
    <p class="tw-lead">Volvé a pasar más adelante.</p>

    <div class="tw-perdido-senal">
        <p class="tw-mano">¿sos el dueño?</p>
        @if($whatsapp)
            <a href="{{ $whatsapp }}" class="tw-btn tw-btn--fluo" target="_blank" rel="noopener">Escribinos para volver a abrirla</a>
        @else
            <p class="tw-lead" style="margin:0;">Escribinos para volver a abrirla.</p>
        @endif
    </div>
@endsection
