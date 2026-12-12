{{--
    El menú ⋮ de un pedido en la lista, como en Tiendanube: el pago, confirmar,
    pasarlo al paso siguiente sin tocar el stock, verlo y cancelarlo. Cada acción vuelve a
    la lista con sus filtros (volver=lista). Lo que mueve stock pide confirmación.

    Recibe $pedido y $estados (todos, en orden).
--}}
@php
    // Los pasos que siguen en la lista, de su misma etapa (pasar a ésos no mueve el
    // stock). Volver atrás ("Marcar como confirmado" a uno entregado) confundía: para
    // corregir un error está "¿En qué paso está?" en el pedido.
    $enOrden = $estados->values();
    $posicion = $enOrden->search(function ($e) use ($pedido) { return $e->id === $pedido->pedido_estado_id; });
    $otrosEstados = $pedido->esCancelado() || $posicion === false
        ? collect()
        : $enOrden->slice($posicion + 1)->where('etapa', $pedido->estado);
    $cliente = trim($pedido->nombre . ' ' . $pedido->apellido);
@endphp
<div class="dropdown">
    {{-- strategy fixed: si no, la tabla (con scroll de costado) cortaba el menú. --}}
    <button type="button" class="btn btn-sm boton-acciones" data-bs-toggle="dropdown" aria-expanded="false"
            data-bs-popper-config='{"strategy":"fixed"}' title="Acciones" aria-label="Acciones del pedido #{{ $pedido->id }}">
        <i class="bi bi-three-dots-vertical"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end menu-acciones">
        <li>
            <form method="POST" action="{{ route('admin.pedidos.pagado', $pedido) }}" class="m-0">
                @csrf @method('PATCH')
                <input type="hidden" name="volver" value="lista">
                <input type="hidden" name="pagado" value="{{ $pedido->estaPagado() ? 0 : 1 }}">
                <button class="dropdown-item">
                    <i class="bi bi-currency-dollar"></i> {{ $pedido->estaPagado() ? 'Quitar la marca de pagado' : 'Marcar pago como recibido' }}
                </button>
            </form>
        </li>

        @if($pedido->esPendiente() || $otrosEstados->isNotEmpty())
            <li><hr class="dropdown-divider"></li>
        @endif
        @if($pedido->esPendiente())
            <li>
                <form method="POST" action="{{ route('admin.pedidos.confirmar', $pedido) }}" class="m-0"
                      data-confirmar="¿Confirmás el pedido #{{ $pedido->id }}{{ $cliente !== '' ? ' de ' . $cliente : '' }}?"
                      data-confirmar-detalle="Se descuenta del stock." data-confirmar-boton="Sí, confirmar" data-confirmar-tipo="exito">
                    @csrf
                    <input type="hidden" name="volver" value="lista">
                    <button class="dropdown-item"><i class="bi bi-check-circle"></i> Confirmar pedido</button>
                </form>
            </li>
        @endif
        @foreach($otrosEstados as $otro)
            <li>
                <form method="POST" action="{{ route('admin.pedidos.estado', $pedido) }}" class="m-0">
                    @csrf @method('PATCH')
                    <input type="hidden" name="volver" value="lista">
                    <input type="hidden" name="pedido_estado_id" value="{{ $otro->id }}">
                    <button class="dropdown-item">
                        <i class="bi {{ App\Models\PedidoEstado::iconoValido($otro->icono) }}"></i>
                        Marcar como {{ mb_strtolower(mb_substr($otro->nombre, 0, 1)) . mb_substr($otro->nombre, 1) }}
                    </button>
                </form>
            </li>
        @endforeach

        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="{{ route('admin.pedidos.show', $pedido) }}"><i class="bi bi-eye"></i> Ver pedido</a></li>
        @unless($pedido->esCancelado())
            <li>
                <form method="POST" action="{{ route('admin.pedidos.cancelar', $pedido) }}" class="m-0"
                      data-confirmar="¿Cancelás el pedido #{{ $pedido->id }}?"
                      data-confirmar-detalle="{{ $pedido->esConfirmado() ? 'Lo que se descontó vuelve al stock.' : 'Todavía no descontó stock: el stock no cambia.' }}"
                      data-confirmar-boton="Sí, cancelar">
                    @csrf
                    <input type="hidden" name="volver" value="lista">
                    <button class="dropdown-item text-danger"><i class="bi bi-x-circle"></i> Cancelar</button>
                </form>
            </li>
        @endunless
    </ul>
</div>
