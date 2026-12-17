<?php

namespace Tests\Feature;

use App\Services\Almacen\RegistrarMovimiento;
use Tests\TestCase;

/**
 * Validación del formulario de almacén. El servicio se simula para garantizar
 * que ninguna de estas peticiones llegue a grabar.
 */
class AlmacenValidacionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(RegistrarMovimiento::class)->shouldNotReceive('ejecutar');
    }

    private function enviar(array $datos)
    {
        return $this->post('/almacen', $datos + [
            'tipo' => 'salida',
            'usuario' => 'ALMACEN',
            'items' => [['producto' => 1324, 'cantidad' => 1]],
        ]);
    }

    public function test_el_formulario_se_muestra(): void
    {
        $this->get('/almacen/nuevo')
            ->assertOk()
            ->assertSee('Nuevo movimiento de almacén')
            ->assertSee('Salida (baja de stock)')
            ->assertSee('Sobrante (ingreso de stock)')
            ->assertSee('Entrada (ingreso de stock)');
    }

    public function test_requiere_productos(): void
    {
        $this->enviar(['items' => []])->assertSessionHasErrors('items');
    }

    public function test_rechaza_tipo_desconocido(): void
    {
        $this->enviar(['tipo' => 'compra'])->assertSessionHasErrors('tipo');
    }

    public function test_rechaza_usuario_invalido(): void
    {
        // Sin usuario se usa el de la sesión (LegacyUser PRUEBAS): ya no es obligatorio.
        $this->enviar(['usuario' => str_repeat('A', 33)])->assertSessionHasErrors('usuario');
        $this->enviar(['usuario' => "x'; DROP"])->assertSessionHasErrors('usuario');
    }

    public function test_rechaza_campos_legacy_invalidos(): void
    {
        $this->enviar(['motivo' => 'compra'])->assertSessionHasErrors('motivo');
        $this->enviar(['turno' => 9])->assertSessionHasErrors('turno');
        $this->enviar(['fecha' => '16/12/2026'])->assertSessionHasErrors('fecha');
        $this->enviar(['nro_doc' => str_repeat('1', 17)])->assertSessionHasErrors('nro_doc');
    }

    public function test_rechaza_cantidades_invalidas(): void
    {
        $this->enviar(['items' => [['producto' => 1324, 'cantidad' => 0]]])->assertSessionHasErrors('items.0.cantidad');
        $this->enviar(['items' => [['producto' => 1324, 'cantidad' => -3]]])->assertSessionHasErrors('items.0.cantidad');
        $this->enviar(['items' => [['producto' => 1324, 'cantidad' => '1.23456']]])->assertSessionHasErrors('items.0.cantidad');
        $this->enviar(['items' => [['producto' => 1324, 'cantidad' => 'abc']]])->assertSessionHasErrors('items.0.cantidad');
    }

    public function test_rechaza_producto_invalido(): void
    {
        $this->enviar(['items' => [['producto' => 'x', 'cantidad' => 1]]])->assertSessionHasErrors('items.0.producto');
    }

    public function test_limita_la_cantidad_de_productos(): void
    {
        $items = array_fill(0, config('inventario.max_productos') + 1, ['producto' => 1324, 'cantidad' => 1]);

        $this->enviar(['items' => $items])->assertSessionHasErrors('items');
    }

    public function test_la_busqueda_requiere_texto(): void
    {
        $this->getJson('/almacen/productos')->assertUnprocessable();
    }
}
