{{-- Texto plano: sin escapar (un & tiene que llegar como &, no como &amp;). --}}
Hola {!! $admin->nombre !!},

Pediste eliminar la tienda {!! $tienda->nombre !!} ({!! $tienda->id !!}) desde la consola de {!! config('plataforma.nombre') !!}. Para confirmarlo, escribí este código:

{!! $codigo !!}

Vence en {!! $minutos !!} minutos. Eliminar la tienda borra toda su base (productos, pedidos, usuarios, fotos) y no se puede deshacer.

¿No fuiste vos? Alguien entró a la consola con tu usuario. No le pases este código a nadie y cambiá tu contraseña.
