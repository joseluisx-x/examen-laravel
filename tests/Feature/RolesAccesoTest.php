<?php

namespace Tests\Feature;

use App\Enums\TipoMovimiento;
use App\Models\LegacyUser;
use App\Services\Almacen\RegistrarMovimiento;
use App\Services\Almacen\RegistrarTraslado;
use Tests\TestCase;

/**
 * Acceso por rol: ADMIN ve todo; ALMACEN, solo almacén, ajuste de stock y traslados.
 * Al registrar, ALMACEN nunca debe terminar en una pantalla solo ADMIN (403).
 */
class RolesAccesoTest extends TestCase
{
    private function comoAlmacen(): void
    {
        $this->actingAs(new LegacyUser([
            'NICK' => 'ALMACEN.PRUEBA', 'CATEGORIA' => 'ALMACEN', 'CLAVE' => '', 'NOMBRE' => 'Prueba',
        ]));
    }

    public function test_almacen_no_accede_a_modulos_solo_admin(): void
    {
        $this->comoAlmacen();

        $this->get('/')->assertForbidden();
        $this->get('/estado')->assertForbidden();
        $this->get('/cuentas')->assertForbidden();
        $this->get('/registros')->assertForbidden();
    }

    public function test_almacen_accede_a_sus_modulos(): void
    {
        $this->comoAlmacen();

        $this->get('/ajuste-stock')->assertOk();
        $this->get('/almacen/nuevo')->assertOk()->assertSee('Nuevo movimiento de almacén');
        $this->get('/traslados/nuevo')->assertOk()->assertSee('Traslado de productos');
    }

    public function test_almacen_tras_trasladar_vuelve_al_formulario(): void
    {
        $this->comoAlmacen();

        $this->mock(RegistrarTraslado::class)
            ->shouldReceive('ejecutar')
            ->once()
            ->withArgs(fn ($origen, $destino, $cantidad, $usuario) => $o = $origen === 1363
                && $destino === 1364 && $cantidad === '2' && $usuario === 'ALMACEN.PRUEBA')
            ->andReturn(['dual' => 900, 'noregs' => [900, 901, 902]]);

        $this->post('/traslados', ['origen' => 1363, 'destino' => 1364, 'cantidad' => '2'])
            ->assertRedirect(route('traslados.create'))
            ->assertSessionHas('exito', 'Traslado registrado.');
    }

    public function test_almacen_tras_registrar_almacen_vuelve_al_formulario(): void
    {
        $this->comoAlmacen();

        $this->mock(RegistrarMovimiento::class)
            ->shouldReceive('ejecutar')
            ->once()
            ->withArgs(function ($tipo, $items, $usuario) {
                return $tipo === TipoMovimiento::Salida
                    && $items === [['producto' => 1324, 'cantidad' => 1]]
                    && $usuario === 'ALMACEN.PRUEBA';
            })
            ->andReturn(900);

        $this->post('/almacen', [
            'tipo' => 'salida',
            'usuario' => 'ALMACEN.PRUEBA',
            'items' => [['producto' => 1324, 'cantidad' => 1]],
        ])
            ->assertRedirect(route('almacen.create'))
            ->assertSessionHas('exito', 'Movimiento de almacén registrado.');
    }
}
