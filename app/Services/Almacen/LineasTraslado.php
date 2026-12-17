<?php

namespace App\Services\Almacen;

use Carbon\CarbonInterface;

/**
 * Arma las tres líneas de REGISTRO de un traslado entre productos de almacén,
 * con el formato observado en documentos/traslados.xlsx:
 *
 *   1) origen:      ULINK origen,   CANTIDAD -q, MONTO -q*PC(origen), DETALLE "TRASLADO A <destino>"
 *   2) destino:     ULINK destino,  CANTIDAD +q, MONTO +q*PC(destino), DETALLE "TRASLADO DE <origen>"
 *   3) diferencia:  ULINK destino,  CANTIDAD NULL, MONTO q*(PC(origen)-PC(destino)),
 *                   DETALLE "Dif. por traslado de productos <LINK origen> a <LINK destino>"
 *
 * Las tres líneas comparten DUAL = NOREG de la primera y suman MONTO cero.
 * Clase pura (sin base de datos) para poder probarla unitariamente.
 */
class LineasTraslado
{
    /**
     * @param  array{LINK: string, DETALLE: ?string, UNIDAD: ?string, PC: mixed, PV: mixed, PU: mixed}  $origen
     * @param  array{LINK: string, DETALLE: ?string, UNIDAD: ?string, PC: mixed, PV: mixed, PU: mixed}  $destino
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}
     */
    public static function construir(
        array $origen,
        array $destino,
        string $cantidad,
        int $dual,
        int $noregLinea1,
        int $noregLinea2,
        int $noregLinea3,
        string $usuario,
        CarbonInterface $fecha,
        array $config,
    ): array {
        $traslado = $config['traslado'];
        $cantidad = LineasMovimiento::decimal($cantidad);

        $pcOrigen = self::decimal($origen['PC'] ?? '0');
        $pcDestino = self::decimal($destino['PC'] ?? '0');
        $pvOrigen = self::decimal($origen['PV'] ?? $pcOrigen);
        $pvDestino = self::decimal($destino['PV'] ?? $pcDestino);
        $puOrigen = self::decimal($origen['PU'] ?? '0');
        $puDestino = self::decimal($destino['PU'] ?? '0');
        $igv = self::decimal($traslado['igv'] ?? '0');

        $montoOrigen = bcmul($cantidad, $pcOrigen, 6);
        $montoDestino = bcmul($cantidad, $pcDestino, 6);
        $montoSalida = bcmul($montoOrigen, '-1', 6);
        $montoDiferencia = bcsub($montoOrigen, $montoDestino, 6);

        $unidadOrigen = self::unidad($origen['UNIDAD'] ?? null);
        $unidadDestino = self::unidad($destino['UNIDAD'] ?? null);

        $comunes = [
            'FECHA' => $fecha->toDateString(),
            'CALCULO' => null,
            'CANCELADO' => 0,
            // RESTO va nulo en traslados.xlsx: no se inserta (queda en NULL por defecto).
            'TURNO' => $traslado['turno'] ?? 0,
            'TIPO_SESION' => $traslado['tipo_sesion'] ?? 30,
            'NICK' => self::corto($usuario, 32),
            'CODIGO_VENDEDOR' => null,
            'RESPONSABLE' => null,
            'UNIDAD' => null,
            'PRODUCTO' => null,
            'NUMOP' => null,
            'PUNTOVENTA' => null,
            'VVUNIT' => null,
            'VVITEM' => null,
            'TIPOAFECTACION' => null,
            'ITEM' => 0,
            'TIPOOPERACION' => null,
            'ESPRODUCTO' => 1,
            'DUAL' => $dual,
        ];

        $lineaOrigen = array_merge($comunes, [
            'NOREG' => $noregLinea1,
            'DETALLE' => self::corto('TRASLADO A '.trim((string) ($destino['DETALLE'] ?? '')), 250),
            'UNIDAD' => $unidadOrigen,
            'ULINK' => $origen['LINK'],
            'CANTIDAD' => bcmul($cantidad, '-1', 6),
            'PC' => $pcOrigen,
            'PV' => $pvOrigen,
            'MONTO' => $montoSalida,
            'IGV' => $igv,
            'PU' => $puOrigen,
            'SUBTOTAL' => $montoSalida,
            'PU_OR' => $puOrigen,
        ]);

        $lineaDestino = array_merge($comunes, [
            'NOREG' => $noregLinea2,
            'DETALLE' => self::corto('TRASLADO DE '.trim((string) ($origen['DETALLE'] ?? '')), 250),
            'UNIDAD' => $unidadDestino,
            'ULINK' => $destino['LINK'],
            'CANTIDAD' => $cantidad,
            'PC' => $pcDestino,
            'PV' => $pvDestino,
            'MONTO' => $montoDestino,
            'IGV' => $igv,
            'PU' => $puDestino,
            'SUBTOTAL' => $montoDestino,
            'PU_OR' => $puDestino,
        ]);

        $lineaDiferencia = array_merge($comunes, [
            'NOREG' => $noregLinea3,
            'DETALLE' => self::corto(sprintf(
                'Dif. por traslado de productos %s a %s',
                trim((string) $origen['LINK']),
                trim((string) $destino['LINK']),
            ), 250),
            'UNIDAD' => null,
            'ULINK' => $destino['LINK'],
            // CANTIDAD NULL: el trigger RECALCULO_R_INSERTAR solo recalcula MONTO, no stock.
            'CANTIDAD' => null,
            'PC' => $pcDestino,
            'PV' => $pvDestino,
            'MONTO' => $montoDiferencia,
            'IGV' => null,
            'PU' => $puDestino,
            'SUBTOTAL' => '0.000000',
            'PU_OR' => $puDestino,
        ]);

        return [$lineaOrigen, $lineaDestino, $lineaDiferencia];
    }

    private static function decimal(mixed $valor): string
    {
        return LineasMovimiento::decimal((string) ($valor ?? '0'));
    }

    private static function unidad(mixed $unidad): ?string
    {
        $texto = trim((string) ($unidad ?? ''));

        return $texto === '' ? null : self::corto($texto, 18);
    }

    private static function corto(?string $texto, int $largo): ?string
    {
        return $texto === null ? null : mb_substr($texto, 0, $largo);
    }
}
