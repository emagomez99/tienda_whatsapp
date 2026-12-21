{{-- Texto plano: sin escapar (un & tiene que llegar como &, no como &amp;). --}}
Hola {!! $nombre !!},

{!! $pedido !!} Para confirmarlo, escribí este código:

{!! $codigo !!}

Vence en {!! $minutos !!} minutos.{!! $detalle !== '' ? ' ' . $detalle : '' !!}

¿No fuiste vos? {!! $siNoFuisteVos !!}
