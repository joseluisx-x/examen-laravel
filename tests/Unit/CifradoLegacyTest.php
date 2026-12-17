<?php

namespace Tests\Unit;

use App\Support\CifradoLegacy;
use PHPUnit\Framework\TestCase;

class CifradoLegacyTest extends TestCase
{
    public function test_encripta_una_clave_sintetica_como_el_sistema_legacy(): void
    {
        // Vector sintético calculado con el algoritmo de cifrado.pas (sin claves reales en el repo).
        $this->assertSame('xh6tL4P67L;yMy=', CifradoLegacy::encriptar('ClaveExamen2026'));
        $this->assertSame('ClaveExamen2026', CifradoLegacy::desencriptar('xh6tL4P67L;yMy='));
    }

    public function test_todos_los_caracteres_del_mapa_son_reversibles(): void
    {
        $juego = '0123456789:;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\\]^_`abcdefghijklmnopqrstuvwxyz{|}~';

        $this->assertSame($juego, CifradoLegacy::desencriptar(CifradoLegacy::encriptar($juego)));
    }

    public function test_deja_intactos_los_caracteres_fuera_del_mapa(): void
    {
        $this->assertSame('ñ á !', CifradoLegacy::encriptar('ñ á !'));
    }
}
