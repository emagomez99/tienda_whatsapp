<?php

namespace App\Console\Commands;

use App\Models\Administrador;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Crea un administrador de la plataforma, o le cambia la contraseña si ya existe:
 *
 *   php artisan plataforma:admin tredevs@gmail.com --nombre="Tredevs"
 *
 * La contraseña se escribe sin que se vea (dos veces). Con --generar se inventa
 * una y se muestra una sola vez: sirve donde no se puede escribir (un script).
 * Ninguna clave queda en el código ni en el .env.
 */
class CrearAdministrador extends Command
{
    protected $signature = 'plataforma:admin {email} {--nombre= : Cómo se llama (por defecto, lo de antes de la @)} {--generar : Inventa la contraseña y la muestra una vez}';

    protected $description = 'Crea un administrador del panel de la plataforma, o le cambia la contraseña';

    const LARGO_MINIMO = 10;

    public function handle()
    {
        $email = mb_strtolower(trim((string) $this->argument('email')), 'UTF-8');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("«{$email}» no es un correo.");
            return 1;
        }

        $admin = Administrador::where('email', $email)->first();
        if ($admin && !$this->option('generar') && !$this->confirm("{$email} ya es administrador. ¿Le cambiás la contraseña?", true)) {
            return 0;
        }

        $clave = $this->option('generar') ? Str::random(20) : $this->pedirClave();
        if ($clave === null) {
            return 1;
        }

        $admin = $admin ?: new Administrador(['email' => $email]);
        $admin->nombre = $this->option('nombre') ?: ($admin->nombre ?: Str::before($email, '@'));
        $admin->password = Hash::make($clave);
        $creado = !$admin->exists;
        $admin->save();

        $this->info($creado ? "Listo: {$email} ya puede entrar al panel." : "Listo: {$email} tiene contraseña nueva.");
        // Solo el dominio de APP_URL: en local trae un camino (/login) que acá no va.
        $url = (string) config('app.url');
        $this->line('Panel: ' . (parse_url($url, PHP_URL_SCHEME) ?: 'https') . '://' . parse_url($url, PHP_URL_HOST) . '/' . config('plataforma.ruta'));
        if ($this->option('generar')) {
            $this->warn("Contraseña (se muestra una sola vez): {$clave}");
        }

        return 0;
    }

    private function pedirClave(): ?string
    {
        $clave = (string) $this->secret('Contraseña (al menos ' . self::LARGO_MINIMO . ' letras)');
        if (mb_strlen($clave) < self::LARGO_MINIMO) {
            $this->error('Es muy corta: tiene que tener al menos ' . self::LARGO_MINIMO . '.');
            return null;
        }
        if ($clave !== (string) $this->secret('Repetila')) {
            $this->error('No coinciden. No se cambió nada.');
            return null;
        }

        return $clave;
    }
}
