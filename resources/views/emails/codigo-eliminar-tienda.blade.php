{{-- El código para eliminar una tienda (App\Mail\CorreoConCodigoParaEliminar). --}}
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:12px;padding:28px;">
        <p style="margin:0 0 16px;font-size:15px;">Hola {{ $admin->nombre }},</p>
        <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">
            Pediste eliminar la tienda <strong>{{ $tienda->nombre }}</strong> ({{ $tienda->id }}) desde la consola de {{ config('plataforma.nombre') }}.
            Para confirmarlo, escribí este código:
        </p>
        <p style="margin:0 0 16px;font-size:34px;font-weight:700;letter-spacing:8px;text-align:center;font-family:'Courier New',monospace;">{{ $codigo }}</p>
        <p style="margin:0 0 16px;font-size:14px;line-height:1.5;color:#4b5563;">
            Vence en {{ $minutos }} minutos. Eliminar la tienda borra toda su base (productos, pedidos, usuarios, fotos) y no se puede deshacer.
        </p>
        <p style="margin:0;padding:12px 14px;background:#fef3c7;border-radius:8px;font-size:14px;line-height:1.5;">
            <strong>¿No fuiste vos?</strong> Alguien entró a la consola con tu usuario. No le pases este código a nadie y cambiá tu contraseña.
        </p>
    </div>
</body>
</html>
