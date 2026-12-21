<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Support\DominioDeLaPlataforma;

/**
 * La portada del dominio central (tiendawa.com.ar): presenta el producto. Es pública;
 * la consola de la plataforma está aparte (config plataforma.ruta), con su ingreso.
 */
class LandingController extends Controller
{
    public function __invoke()
    {
        abort_unless(config('plataforma.landing'), 404);   // instancia de pruebas: NO HAY

        $nombre = (string) config('plataforma.nombre');
        $telefono = preg_replace('/\D/', '', (string) config('plataforma.whatsapp'));
        $email = trim((string) config('plataforma.email'));

        // El botón principal: WhatsApp si hay número, si no el correo.
        $mensaje = '¡Hola! Quiero saber más sobre ' . $nombre . ' para mi negocio.';
        $whatsapp = $telefono !== '' ? 'https://wa.me/' . $telefono . '?text=' . rawurlencode($mensaje) : null;
        $correo = $email !== '' ? 'mailto:' . $email . '?subject=' . rawurlencode('Quiero mi tienda en ' . $nombre) : null;

        // La firma del pie: quién hizo la plataforma y cómo hablarle.
        $creador = (array) config('plataforma.creador');
        $telefonoCreador = preg_replace('/\D/', '', (string) ($creador['whatsapp'] ?? ''));
        $creador['whatsapp_url'] = $telefonoCreador !== '' ? 'https://wa.me/' . $telefonoCreador : null;

        return view('central.landing', [
            'nombre'   => $nombre,
            'whatsapp' => $whatsapp,
            'correo'   => $correo,
            'email'    => $email,
            'contacto' => $whatsapp ?: $correo,
            'creador'  => $creador,
            // Para los ejemplos (tunegocio.tiendawa.com.ar): el del .env, o donde se la está viendo.
            'dominio'  => DominioDeLaPlataforma::actual() ?: request()->getHost(),
        ]);
    }
}
