<?php

namespace Tests\Integration;

use App\Models\Cuenta;
use App\Services\Almacen\RegistrarTraslado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Throwable;

/**
 * Escritura real de traslados, SOLO contra la copia STORE_PRUEBAS.FDB; cada prueba se revierte.
 */
class TrasladoEscrituraTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->usaBaseDePruebas()) {
            $this->markTestSkipped('Las pruebas de escritura solo corren contra una base *PRUEBAS*.');
        }

        try {
            DB::connection('firebird')->getPdo();
        } catch (Throwable $e) {
            $this->markTestSkipped('Copia de pruebas no disponible: '.$e->getMessage());
        }

        DB::connection('firebird')->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->usaBaseDePruebas() && DB::connection('firebird')->transactionLevel() > 0) {
            DB::connection('firebird')->rollBack(0);
        }

        parent::tearDown();
    }

    private function productos(int $minimo = 2): array
    {
        $productos = Cuenta::query()
            ->where('ULINK', config('inventario.traslado.cuenta_almacenes').'01')
            ->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
            ->where('CANTIDAD', '>=', $minimo)
            ->where('PC', '>', 0)
            ->orderBy('NOREG')
            ->limit(2)
            ->get();

        // Búsqueda genérica por si la cuenta de almacén cambia de LINK.
        if ($productos->count() < 2) {
            $productos = Cuenta::query()
                ->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
                ->where('CANTIDAD', '>=', $minimo)
                ->where('PC', '>', 0)
                ->whereRaw('"ULINK" CONTAINING ?', [config('inventario.traslado.cuenta_almacenes')])
                ->orderBy('NOREG')
                ->limit(2)
                ->get();
        }

        $this->assertCount(2, $productos, 'No hay dos productos con stock en la copia de pruebas.');

        return [$productos[0], $productos[1]];
    }

    private function stock(int $noreg): string
    {
        return (string) Cuenta::whereKey($noreg)->value('CANTIDAD');
    }

    public function test_traslado_mueve_stock_y_graba_tres_lineas(): void
    {
        [$origen, $destino] = $this->productos();
        $stockOrigen = $this->stock($origen->NOREG);
        $stockDestino = $this->stock($destino->NOREG);
        $montoPadreAntes = (string) Cuenta::where('LINK', $origen->ULINK)->value('MONTO');

        $r = app(RegistrarTraslado::class)->ejecutar($origen->NOREG, $destino->NOREG, '2', 'pruebas');

        $this->assertSame($r['dual'], $r['noregs'][0]);
        $this->assertSame(bcsub($stockOrigen, '2', 6), bcadd($this->stock($origen->NOREG), '0', 6));
        $this->assertSame(bcadd($stockDestino, '2', 6), bcadd($this->stock($destino->NOREG), '0', 6));

        $lineas = DB::connection('firebird')->table('REGISTRO')
            ->where('DUAL', $r['dual'])->orderBy('NOREG')->get();
        $this->assertCount(3, $lineas);

        [$l1, $l2, $l3] = $lineas->all();
        $this->assertSame(trim($origen->LINK), trim($l1->ULINK));
        $this->assertStringStartsWith('TRASLADO A ', $l1->DETALLE);
        $this->assertSame('-2.000000', (string) $l1->CANTIDAD);
        $this->assertSame(trim($destino->LINK), trim($l2->ULINK));
        $this->assertStringStartsWith('TRASLADO DE ', $l2->DETALLE);
        $this->assertSame('2.000000', (string) $l2->CANTIDAD);
        $this->assertSame(trim($destino->LINK), trim($l3->ULINK));
        $this->assertStringStartsWith('Dif. por traslado de productos ', $l3->DETALLE);
        $this->assertNull($l3->CANTIDAD);
        $diferenciaEsperada = bcsub(bcmul('2', (string) $origen->PC, 6), bcmul('2', (string) $destino->PC, 6), 6);
        $this->assertSame($diferenciaEsperada, (string) $l3->MONTO);

        $this->assertEqualsWithDelta(0, (float) $lineas->sum(fn ($l) => (float) $l->MONTO), 0.000001);
        $this->assertEqualsWithDelta((float) $montoPadreAntes, (float) Cuenta::where('LINK', $origen->ULINK)->value('MONTO'), 0.000001);

        foreach ($lineas as $linea) {
            $this->assertSame(30, (int) $linea->TIPO_SESION);
            $this->assertSame(0, (int) $linea->TURNO);
            $this->assertSame('PRUEBAS', trim($linea->NICK));
            $this->assertSame(1, (int) $linea->ESPRODUCTO);
            $this->assertSame(now()->toDateString(), substr((string) $linea->FECHA, 0, 10));
        }
    }

    public function test_rechaza_stock_insuficiente_sin_grabar(): void
    {
        [$origen, $destino] = $this->productos();
        $max = DB::connection('firebird')->table('REGISTRO')->max('NOREG');

        try {
            app(RegistrarTraslado::class)->ejecutar($origen->NOREG, $destino->NOREG, bcadd($this->stock($origen->NOREG), '1', 6), 'PRUEBAS');
            $this->fail('Debió rechazar stock insuficiente.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cantidad', $e->errors());
        }

        $this->assertSame($max, DB::connection('firebird')->table('REGISTRO')->max('NOREG'));
    }

    public function test_rechaza_mismo_producto_y_no_productos(): void
    {
        [$origen, $destino] = $this->productos();

        try {
            app(RegistrarTraslado::class)->ejecutar($origen->NOREG, $origen->NOREG, '1', 'PRUEBAS');
            $this->fail('Debió rechazar el mismo producto.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('destino', $e->errors());
        }

        try {
            app(RegistrarTraslado::class)->ejecutar($origen->NOREG, (int) Cuenta::where('LINK', '5932')->value('NOREG'), '1', 'PRUEBAS');
            $this->fail('Debió rechazar un destino que no es producto.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('destino', $e->errors());
        }
    }

    public function test_formulario_completo_por_http(): void
    {
        [$origen, $destino] = $this->productos();

        $respuesta = $this->post('/traslados', [
            'origen' => $origen->NOREG,
            'destino' => $destino->NOREG,
            'cantidad' => '1',
        ]);

        $respuesta->assertRedirect()->assertSessionHas('exito', 'Traslado registrado.');
        $this->followRedirects($respuesta)->assertOk()->assertSee('Traslado registrado');
    }

    public function test_busqueda_de_productos_json_por_almacen(): void
    {
        [$origen] = $this->productos();

        $this->getJson('/traslados/productos?q='.urlencode($origen->DETALLE).'&almacen='.urlencode(trim($origen->ULINK)))
            ->assertOk()
            ->assertJsonFragment(['noreg' => $origen->NOREG]);
    }
}
