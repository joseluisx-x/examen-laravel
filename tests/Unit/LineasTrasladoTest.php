<?php

namespace Tests\Unit;

use App\Services\Almacen\LineasTraslado;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class LineasTrasladoTest extends TestCase
{
    private function config(): array
    {
        return [
            'traslado' => [
                'cuenta_almacenes' => '208',
                'tipo_sesion' => 30,
                'turno' => 0,
                'igv' => '0.18',
            ],
        ];
    }

    private function producto(string $link, string $detalle, string $pc, string $pu, string $unidad = 'NIU'): array
    {
        return [
            'LINK' => $link,
            'DETALLE' => $detalle,
            'UNIDAD' => $unidad,
            'PC' => $pc,
            'PV' => $pc,
            'PU' => $pu,
        ];
    }

    public function test_arma_las_tres_lineas_con_el_formato_de_traslados_xlsx(): void
    {
        $lineas = LineasTraslado::construir(
            $this->producto('2080100000053', 'Ajinomen Gallina 50g', '3.4', '4.5'),
            $this->producto('2080100000054', 'Ajinomen Gallina Picante 50g', '3.4', '4.5'),
            '2',
            dual: 642955,
            noregLinea1: 642955,
            noregLinea2: 642956,
            noregLinea3: 642957,
            usuario: 'SYSDBA',
            fecha: Carbon::create(2026, 12, 16),
            config: $this->config(),
        );

        $this->assertCount(3, $lineas);
        [$origen, $destino, $diferencia] = $lineas;

        $this->assertSame('TRASLADO A Ajinomen Gallina Picante 50g', $origen['DETALLE']);
        $this->assertSame('2080100000053', $origen['ULINK']);
        $this->assertSame('-2.000000', $origen['CANTIDAD']);
        $this->assertSame('-6.800000', $origen['MONTO']);
        $this->assertSame('TRASLADO DE Ajinomen Gallina 50g', $destino['DETALLE']);
        $this->assertSame('2080100000054', $destino['ULINK']);
        $this->assertSame('2.000000', $destino['CANTIDAD']);
        $this->assertSame('6.800000', $destino['MONTO']);
        $this->assertSame('Dif. por traslado de productos 2080100000053 a 2080100000054', $diferencia['DETALLE']);
        $this->assertNull($diferencia['CANTIDAD']);
        $this->assertSame('0.000000', $diferencia['MONTO']);

        foreach ($lineas as $linea) {
            $this->assertSame('2026-12-16', $linea['FECHA']);
            $this->assertSame(30, $linea['TIPO_SESION']);
            $this->assertSame(0, $linea['TURNO']);
            $this->assertSame('SYSDBA', $linea['NICK']);
            $this->assertSame(642955, $linea['DUAL']);
            $this->assertSame(0, $linea['CANCELADO']);
            // RESTO es nulo en traslados.xlsx: no se inserta.
            $this->assertArrayNotHasKey('RESTO', $linea);
            $this->assertSame(1, $linea['ESPRODUCTO']);
        }

        $this->assertSame('0.180000', $origen['IGV']);
        $this->assertSame('4.500000', $origen['PU']);
        $this->assertSame('6.800000', $destino['SUBTOTAL']);
        $this->assertSame('0.000000', $diferencia['SUBTOTAL']);
        $this->assertNull($diferencia['IGV']);
    }

    public function test_la_linea_de_diferencia_compensa_si_los_costos_no_coinciden(): void
    {
        $lineas = LineasTraslado::construir(
            $this->producto('2080100000053', 'Origen', '3.4', '4.5'),
            $this->producto('2080100000054', 'Destino', '4', '5'),
            '2',
            dual: 1,
            noregLinea1: 1,
            noregLinea2: 2,
            noregLinea3: 3,
            usuario: 'SYSDBA',
            fecha: Carbon::create(2026, 12, 16),
            config: $this->config(),
        );

        $this->assertSame('-6.800000', $lineas[0]['MONTO']);
        $this->assertSame('8.000000', $lineas[1]['MONTO']);
        $this->assertSame('-1.200000', $lineas[2]['MONTO']);
        $this->assertSame('0.000000', bcadd(bcadd($lineas[0]['MONTO'], $lineas[1]['MONTO'], 6), $lineas[2]['MONTO'], 6));
        $this->assertNull($lineas[2]['CANTIDAD']);
    }
}
