{{--
    Eliminar una tienda, segundo paso: se escribe el código que llegó al correo
    (Central\TenantController@eliminar; ver App\Services\CodigoParaEliminarTienda).
    Variables: $tienda, $correo (el del administrador), $minutos.
--}}
@extends('layouts.plataforma')

@section('title', 'Eliminar ' . $tienda->nombre)
@section('migas')
    <li><a href="{{ route('plataforma.panel') }}">Tiendas</a></li>
    <li><a href="{{ route('plataforma.tiendas.edit', $tienda) }}">{{ $tienda->nombre }}</a></li>
    <li aria-current="page">Eliminar</li>
@endsection

@section('content')
<div class="row justify-content-center">
    <div class="col-md-9 col-lg-6">
        <div class="card border-danger-subtle">
            <div class="card-header bg-light text-danger"><i class="bi bi-trash"></i> Eliminar «{{ $tienda->nombre }}»</div>
            <div class="card-body">
                @if(session('aviso'))
                    <div class="alert alert-warning py-2 small">{{ session('aviso') }}</div>
                @endif
                <p>Te mandamos un código de 6 números a <strong>{{ $correo }}</strong>. Escribilo acá para eliminar la tienda. Vence en {{ $minutos }} minutos.</p>
                <p class="small text-muted">Se borra <code>{{ $tienda->id }}</code> con toda su base: productos, pedidos, usuarios, fotos y planillas. <strong>No se puede deshacer.</strong></p>

                <form method="POST" action="{{ route('plataforma.tiendas.destroy', $tienda) }}" novalidate>
                    @csrf
                    @method('DELETE')
                    <label class="form-label" for="codigo">Código</label>
                    <input type="text" name="codigo" id="codigo" class="form-control form-control-lg text-center cifras @error('codigo') is-invalid @enderror"
                           inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" style="letter-spacing: .4em;" required autofocus>
                    @error('codigo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
                        <a href="{{ route('plataforma.tiendas.edit', $tienda) }}" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-danger"><i class="bi bi-trash"></i> Eliminar la tienda</button>
                    </div>
                </form>
            </div>
            <div class="card-footer bg-transparent small text-muted">
                ¿No te llegó? Fijate en correo no deseado. Se puede pedir otro código a la hora del anterior.
            </div>
        </div>
    </div>
</div>
@endsection
