<?php

namespace Tests\Unit;

use App\Models\Cuenta;
use Tests\TestCase;

/**
 * Búsqueda de productos del modal: varios términos separados por ";" o ","
 * (como el buscador legacy). Solo se compila el SQL, sin tocar la base.
 */
class BuscadorProductosTest extends TestCase
{
    public function test_separa_terminos_por_punto_y_coma(): void
    {
        $query = Cuenta::query()->buscar('ajinomen;Gallina');

        $this->assertSame(
            ['ajinomen', 'ajinomen', 'ajinomen', 'ajinomen', 'Gallina', 'Gallina', 'Gallina', 'Gallina'],
            $query->getBindings()
        );
        $this->assertSame(4, substr_count($query->toSql(), 'CONTAINING'));
        $this->assertStringContainsString(' and ', $query->toSql());
    }

    public function test_separa_terminos_por_coma_como_la_captura(): void
    {
        // Buscador.jpg muestra "ajinomen,Gallina" con coma.
        $query = Cuenta::query()->buscar('ajinomen,Gallina');

        $this->assertSame(
            ['ajinomen', 'ajinomen', 'ajinomen', 'ajinomen', 'Gallina', 'Gallina', 'Gallina', 'Gallina'],
            $query->getBindings()
        );
    }

    public function test_los_espacios_no_separan(): void
    {
        $query = Cuenta::query()->buscar('ALASKA MANGO');

        $this->assertSame(['ALASKA MANGO', 'ALASKA MANGO', 'ALASKA MANGO', 'ALASKA MANGO'], $query->getBindings());
        $this->assertSame(2, substr_count($query->toSql(), 'CONTAINING'));
    }

    public function test_terminos_vacios_se_ignoran(): void
    {
        $query = Cuenta::query()->buscar('ajinomen;; ,;');

        $this->assertSame(['ajinomen', 'ajinomen', 'ajinomen', 'ajinomen'], $query->getBindings());
    }

    public function test_termino_largo_no_compara_columnas_cortas(): void
    {
        $query = Cuenta::query()->buscar('ajinomen;'.str_repeat('x', 40));

        // Segundo término: solo DETALLE y CODIGOS (PRODUCTO=18 y LINK=32 no caben).
        $this->assertCount(6, $query->getBindings());
        $this->assertSame(4, substr_count($query->toSql(), 'CONTAINING'));
    }
}
