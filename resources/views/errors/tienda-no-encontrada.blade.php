{{--
    Un dominio que no es de ninguna tienda (App\Exceptions\Handler::dominioSinTienda).
    Con el subdominio comodín, cualquier nombre mal escrito (algo.tiendawa.com.ar) cae
    acá. Un local vacío con el cartel de SE ALQUILA: primero, que revisen la
    dirección; después, un enlace suave a la landing para abrir una tienda.

    Variables: $host (lo que escribieron), $nombre (de la plataforma), $landing (URL o null).
--}}
@extends('central.cartel', ['cartelClase' => 'tw-cartel-alquila', 'inicio' => $landing ?? null])

@section('titulo', 'No encontramos esta tienda')
@section('cartel', 'SE ALQUILA')
@section('cartel_chico', 'este local está vacío')

@section('contenido')
    <h1 class="tw-h2">No encontramos esta tienda</h1>
    <p class="tw-lead">
        En <b class="tw-perdido-host">{{ $host ?? request()->getHost() }}</b> no hay ninguna tienda.<br>
        Revisá que la dirección esté bien escrita.
    </p>

    @if($landing ?? null)
        <div class="tw-perdido-senal">
            <p class="tw-mano">¿o será una señal para abrir la tuya?
                <svg viewBox="0 0 60 50" width="46" height="38" aria-hidden="true"><path d="M8 8C40 4 52 26 20 44"/><path d="M31 47l-11-3 4-10"/></svg>
            </p>
            <a href="{{ $landing }}" class="tw-btn tw-btn--fluo">Conocé {{ $nombre ?? config('plataforma.nombre') }}</a>
        </div>
    @endif
@endsection
