<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Services\Almacen\RegistrarTraslado;
use Tests\TestCase;

/**
 * Validación de la pantalla de traslados. El servicio se simula: nada se graba.
 */
class TrasladoValidacionTest extends TestCase
{
    private function enviar(array $datos)
    {
        return $this->post('/traslados', $datos + [
            'origen' => 1363,
            'destino' => 1364,
            'cantidad' => '2',
        ]);
    }

    public function test_la_pantalla_se_muestra(): void
    {
        $this->get('/traslados/nuevo')
            ->assertOk()
            ->assertSee('Traslado de productos')
            ->assertSee('Almacén / producto origen')
            ->assertSee('Almacén / producto destino');
    }

    public function test_la_busqueda_requiere_texto_y_almacen(): void
    {
        $this->getJson('/traslados/productos')->assertUnprocessable()->assertJsonValidationErrors(['q', 'almacen']);
    }

    public function test_valida_productos_y_cantidad(): void
    {
        $this->mock(RegistrarTraslado::class)->shouldNotReceive('ejecutar');

        $this->enviar(['origen' => ''])->assertSessionHasErrors('origen');
        $this->enviar(['destino' => ''])->assertSessionHasErrors('destino');
        $this->enviar(['destino' => 1363])->assertSessionHasErrors('destino');
        $this->enviar(['cantidad' => 0])->assertSessionHasErrors('cantidad');
        $this->enviar(['cantidad' => -1])->assertSessionHasErrors('cantidad');
        $this->enviar(['cantidad' => '1.23456'])->assertSessionHasErrors('cantidad');
        $this->enviar(['fecha' => '16/12/2026'])->assertSessionHasErrors('fecha');
    }

    public function test_registra_con_el_usuario_de_la_sesion(): void
    {
        $this->mock(RegistrarTraslado::class)
            ->shouldReceive('ejecutar')->once()
            ->with(1363, 1364, '2', 'PRUEBAS', null)
            ->andReturn(['dual' => 900, 'noregs' => [900, 901, 902], 'origen' => '2080100000053', 'destino' => '2080100000054', 'cantidad' => '2.000000']);

        $this->post('/traslados', ['origen' => 1363, 'destino' => 1364, 'cantidad' => '2'])
            ->assertRedirect(route('registros.show', 900))
            ->assertSessionHas('exito', 'Traslado registrado.');
    }

    public function test_almacen_puede_entrar_a_traslados(): void
    {
        $this->actingAs(new LegacyUser([
            'NICK' => 'ALMACEN', 'CATEGORIA' => 'ALMACEN', 'CLAVE' => '',
        ]));

        $this->get('/traslados/nuevo')->assertOk();
    }

    public function test_usuario_sin_rol_no_puede_entrar(): void
    {
        $this->actingAs(new LegacyUser([
            'NICK' => 'VENDEDOR', 'CATEGORIA' => 'VENDEDOR', 'CLAVE' => '',
        ]));

        $this->get('/traslados/nuevo')->assertForbidden();
    }
}
