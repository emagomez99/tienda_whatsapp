<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * La imagen al compartir el link de la tienda (og:image): la que se carga en Ajustes ›
 * SEO, de 1200 × 630, y si no hay, el logo (que WhatsApp y Facebook suelen recortar).
 */
class ImagenCompartirTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testimagencompartir';
    const TENANT_DOMAIN = 'testimagencompartir.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        Storage::fake('public');
        $this->enTenant(function () {
            Configuracion::establecer('logo', self::TENANT_ID . '/config/logo.png');
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function guardar(array $extra)
    {
        $admin = $this->enTenant(function () {
            return User::firstOrCreate(
                ['email' => 'admin@' . self::TENANT_DOMAIN],
                ['name' => 'Admin', 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true]
            );
        });

        return $this->actingAs($admin)->put($this->urlTenant('admin/configuraciones'), $extra + [
            'nombre_tienda'               => 'Tienda de prueba',
            'mostrar_precios'             => 'true',
            'mostrar_productos_sin_stock' => 'true',
            'mostrar_nombre_tienda'       => 'true',
            'mostrar_proveedor'           => 'false',
            'color_primario'              => '#0d6efd',
            'posicion_menu'               => 'superior',
            'pedir_direccion_envio'       => 'true',
            'robots_index'                => 'true',
            'ubicacion_activa'            => 'false',
        ]);
    }

    private function imagenAlCompartir(): string
    {
        preg_match('/<meta property="og:image" content="([^"]+)"/', $this->get($this->urlTenant('/'))->assertOk()->getContent(), $m);

        return $m[1] ?? '';
    }

    /** @test */
    public function sin_cargarla_se_comparte_el_logo_y_se_puede_subir_una_y_quitarla()
    {
        $this->assertStringEndsWith('/storage/' . self::TENANT_ID . '/config/logo.png', $this->imagenAlCompartir());

        // Subida: la tienda la usa al compartir (y en los datos para Google).
        $this->guardar(['imagen_compartir' => UploadedFile::fake()->image('compartir.png', 1200, 630)])->assertSessionHasNoErrors();
        $ruta = $this->enTenant(function () { return Configuracion::imagenCompartir(); });
        $this->assertStringStartsWith(self::TENANT_ID . '/config/', $ruta);
        Storage::disk('public')->assertExists($ruta);
        $this->assertStringEndsWith('/storage/' . $ruta, $this->imagenAlCompartir());

        // En Ajustes se ve, con la opción de quitarla.
        $this->get($this->urlTenant('admin/configuraciones'))->assertOk()
            ->assertSee('Imagen al compartir')->assertSee('Quitar (vuelve al logo)');

        // Quitada: se borra el archivo y vuelve el logo.
        $this->guardar(['eliminar_imagen_compartir' => '1'])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($ruta);
        $this->assertStringEndsWith('/storage/' . self::TENANT_ID . '/config/logo.png', $this->imagenAlCompartir());
    }

    /** @test */
    public function solo_acepta_imagenes()
    {
        $this->guardar(['imagen_compartir' => UploadedFile::fake()->create('folleto.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors('imagen_compartir');
        $this->assertEmpty($this->enTenant(function () { return Configuracion::imagenCompartir(); }));
    }
}
