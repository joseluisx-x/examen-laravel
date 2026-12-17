<?php

namespace App\Services\Almacen;

use App\Models\Cuenta;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Graba un traslado de cantidad entre dos productos de almacén en REGISTRO.
 *
 * Igual que el resto de escrituras: transacción única, bloqueo WITH LOCK y
 * formato compatible con el sistema legacy (ver LineasTraslado).
 */
class RegistrarTraslado
{
    public function __construct(private readonly ConnectionResolverInterface $db) {}

    /**
     * @return array{dual: int, noregs: list<int>, origen: string, destino: string, cantidad: string}
     *
     * @throws ValidationException
     */
    public function ejecutar(
        int $origenNoreg,
        int $destinoNoreg,
        string $cantidad,
        string $usuario,
        ?CarbonInterface $fecha = null,
    ): array {
        $config = config('inventario');
        $fecha ??= Carbon::today();
        $usuario = mb_strtoupper(trim($usuario));
        $cantidad = LineasMovimiento::decimal($cantidad);

        if (bccomp($cantidad, '0', 6) <= 0) {
            throw ValidationException::withMessages([
                'cantidad' => 'La cantidad debe ser mayor que cero.',
            ]);
        }

        if ($origenNoreg === $destinoNoreg) {
            throw ValidationException::withMessages([
                'destino' => 'El producto de destino debe ser diferente al de origen.',
            ]);
        }

        $conexion = $this->db->connection('firebird');

        return $conexion->transaction(function () use ($conexion, $config, $fecha, $usuario, $cantidad, $origenNoreg, $destinoNoreg) {
            [$origen, $destino] = $this->bloquearProductos($conexion, $origenNoreg, $destinoNoreg, $config);

            if (! $config['permitir_stock_negativo']
                && bccomp($cantidad, LineasMovimiento::decimal((string) $origen['CANTIDAD']), 6) > 0) {
                throw ValidationException::withMessages([
                    'cantidad' => sprintf(
                        'Stock insuficiente de %s: hay %s y se quiere trasladar %s.',
                        trim((string) $origen['DETALLE']),
                        LineasMovimiento::texto((string) $origen['CANTIDAD']),
                        LineasMovimiento::texto($cantidad),
                    ),
                ]);
            }

            $primero = $this->siguienteNumero($conexion, $config['generador']);
            $segundo = $this->siguienteNumero($conexion, $config['generador']);
            $tercero = $this->siguienteNumero($conexion, $config['generador']);

            $lineas = LineasTraslado::construir(
                $origen, $destino, $cantidad,
                dual: $primero,
                noregLinea1: $primero,
                noregLinea2: $segundo,
                noregLinea3: $tercero,
                usuario: $usuario,
                fecha: $fecha,
                config: $config,
            );

            foreach ($lineas as $linea) {
                $conexion->table('REGISTRO')->insert($linea);
            }

            return [
                'dual' => $primero,
                'noregs' => [$primero, $segundo, $tercero],
                'origen' => trim((string) $origen['LINK']),
                'destino' => trim((string) $destino['LINK']),
                'cantidad' => $cantidad,
            ];
        });
    }

    /**
     * Bloquea ambos productos en orden de NOREG para evitar interbloqueos.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function bloquearProductos(ConnectionInterface $conexion, int $origenNoreg, int $destinoNoreg, array $config): array
    {
        $noregs = [$origenNoreg, $destinoNoreg];
        sort($noregs);
        $filas = [];

        foreach ($noregs as $noreg) {
            $fila = $conexion->selectOne(
                'SELECT NOREG, LINK, ULINK, DETALLE, PRODUCTO, UNIDAD, PC, PV, PU, CANTIDAD, ESPRODUCTO FROM CUENTAS WHERE NOREG = ? WITH LOCK',
                [$noreg]
            );

            if (! $fila) {
                return $this->errorProducto($origenNoreg, $destinoNoreg, $noreg, 'no existe');
            }

            $fila = (array) $fila;

            if ((int) $fila['ESPRODUCTO'] !== Cuenta::TIPO_PRODUCTO) {
                return $this->errorProducto($origenNoreg, $destinoNoreg, $noreg, 'no es un producto');
            }

            if (! $this->perteneceAUnAlmacen($conexion, $fila, $config)) {
                return $this->errorProducto($origenNoreg, $destinoNoreg, $noreg, 'no pertenece a un almacén');
            }

            $filas[$noreg] = $fila;
        }

        return [$filas[$origenNoreg], $filas[$destinoNoreg]];
    }

    private function perteneceAUnAlmacen(ConnectionInterface $conexion, array $producto, array $config): bool
    {
        $padreLink = trim((string) ($producto['ULINK'] ?? ''));
        $cuentaAlmacenes = trim((string) ($config['traslado']['cuenta_almacenes'] ?? '208'));

        if ($padreLink === '') {
            return false;
        }

        $padre = $conexion->table('CUENTAS')->where('LINK', $padreLink)->first(['LINK', 'ULINK']);

        if (! $padre) {
            return false;
        }

        return trim((string) $padre->ULINK) === $cuentaAlmacenes
            || trim((string) $padre->LINK) === $cuentaAlmacenes;
    }

    /** @return never */
    private function errorProducto(int $origenNoreg, int $destinoNoreg, int $noreg, string $motivo): never
    {
        $campo = $noreg === $origenNoreg ? 'origen' : 'destino';
        $mensaje = $noreg === $destinoNoreg && $origenNoreg === $destinoNoreg
            ? 'El producto seleccionado no existe o no pertenece a un almacén.'
            : "El producto $campo $motivo.";

        throw ValidationException::withMessages([$campo => $mensaje]);
    }

    private function siguienteNumero(ConnectionInterface $conexion, string $generador): int
    {
        if (! preg_match('/^[A-Z0-9_$]+$/', $generador)) {
            throw new \InvalidArgumentException('Nombre de generador inválido.');
        }

        return (int) $conexion->selectOne("SELECT GEN_ID($generador, 1) AS ID FROM RDB\$DATABASE")->ID;
    }
}
