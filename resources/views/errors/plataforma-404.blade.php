{{--
    Una página que no existe en un dominio central (tiendawa.com.ar/algo): la
    plataforma, no una tienda (ver App\Exceptions\Handler). El cartel de NO HAY,
    como el del kiosco.
--}}
@extends('central.cartel', ['cartelClase' => 'tw-cartel-nohay', 'inicio' => url('/')])

@section('titulo', 'Esta página no existe')
@section('cartel', 'NO HAY')
@section('cartel_chico', '(esta página)')

@section('contenido')
    <h1 class="tw-h2">Esta página no existe</h1>
    <p class="tw-lead">Puede que el enlace esté mal escrito o que la página ya no esté.</p>
    <div class="tw-perdido-senal">
        <a href="{{ url('/') }}" class="tw-btn">Volver al inicio</a>
    </div>
@endsection
