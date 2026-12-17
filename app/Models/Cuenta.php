<?php

namespace App\Models;

use App\Models\Concerns\SoloLectura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabla CUENTAS: plan de cuentas jerárquico que también contiene los productos.
 *
 * - LINK es el código único de la cuenta; ULINK es el LINK de la cuenta padre.
 * - ESPRODUCTO = 1 marca un producto (CANTIDAD = stock, PV/PC = precios).
 * - MONTO y CANTIDAD los mantienen los triggers RECALCULO_* a partir de REGISTRO.
 *
 * @property int $NOREG
 * @property string $LINK
 * @property ?string $ULINK
 * @property ?string $DETALLE
 */
class Cuenta extends FirebirdModel
{
    use SoloLectura;

    public const TIPO_PRODUCTO = 1;

    /** Largo de las columnas VARCHAR usadas en búsquedas exactas. */
    public const LARGO_PRODUCTO = 18;

    public const LARGO_LINK = 32;

    protected $table = 'CUENTAS';

    protected $primaryKey = 'NOREG';

    protected $keyType = 'int';

    protected $casts = [
        'NOREG' => 'integer',
        'FECHA' => 'date',
        'FECHAVENCIMIENTO' => 'date',
        'ESPRODUCTO' => 'integer',
    ];

    /** Movimientos de REGISTRO imputados a esta cuenta o producto. */
    public function registros(): HasMany
    {
        return $this->hasMany(Registro::class, 'ULINK', 'LINK');
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'ULINK', 'LINK');
    }

    public function hijas(): HasMany
    {
        return $this->hasMany(Cuenta::class, 'ULINK', 'LINK');
    }

    public function esProducto(): bool
    {
        return (int) $this->ESPRODUCTO === self::TIPO_PRODUCTO;
    }

    public function stockBajo(): bool
    {
        return $this->esProducto()
            && (float) $this->STOCKMINIMO > 0
            && (float) $this->CANTIDAD <= (float) $this->STOCKMINIMO;
    }

    /** Busca por descripción, código de producto, códigos alternos o LINK. */
    public function scopeBuscar(Builder $query, ?string $texto): Builder
    {
        $texto = trim((string) $texto);

        if ($texto === '') {
            return $query;
        }

        // El buscador legacy separa varios términos con ";" (la captura muestra ","):
        // cada término debe cumplirse (AND) y cada uno busca en las mismas columnas.
        $terminos = array_values(array_filter(
            array_map('trim', preg_split('/[;,]/u', $texto) ?: []),
            fn (string $termino) => $termino !== ''
        ));

        if ($terminos === []) {
            return $query;
        }

        if (count($terminos) > 1) {
            return $query->where(function (Builder $q) use ($terminos) {
                foreach ($terminos as $termino) {
                    $q->where(function (Builder $t) use ($termino) {
                        $this->aplicarTerminoBusqueda($t, $termino);
                    });
                }
            });
        }

        return $query->where(function (Builder $q) use ($terminos) {
            $this->aplicarTerminoBusqueda($q, $terminos[0]);
        });
    }

    /**
     * Un término de búsqueda: descripción/códigos alternos parciales o código exacto.
     *
     * Firebird 2.5 lanza "string right truncation" si el parámetro de un "=" es más
     * largo que la columna, así que solo se compara PRODUCTO/LINK cuando el texto cabe.
     */
    private function aplicarTerminoBusqueda(Builder $query, string $termino): void
    {
        $largo = mb_strlen($termino);

        $query->whereRaw('"DETALLE" CONTAINING ?', [$termino])
            ->when($largo <= self::LARGO_PRODUCTO, fn (Builder $q) => $q->orWhere('PRODUCTO', $termino))
            ->when($largo <= self::LARGO_LINK, fn (Builder $q) => $q->orWhere('LINK', $termino))
            ->orWhereRaw('"CODIGOS" CONTAINING ?', [$termino]);
    }

    /** Filtra por tipo: productos, cuentas o todos. */
    public function scopeTipo(Builder $query, ?string $tipo): Builder
    {
        return match ($tipo) {
            'productos' => $query->where('ESPRODUCTO', self::TIPO_PRODUCTO),
            'cuentas' => $query->where(fn (Builder $q) => $q->whereNull('ESPRODUCTO')->orWhere('ESPRODUCTO', 0)),
            default => $query,
        };
    }
}
