<?php

namespace Tests\Unit;

use App\Support\CifradoLegacy;
use PHPUnit\Framework\TestCase;

class CifradoLegacyTest extends TestCase
{
    public function test_encripta_la_clave_de_sysdba_como_la_base_legacy(): void
    {
        $this->assertSame('fd4R?U\\UlxdR4', CifradoLegacy::encriptar('JOELANDNICOLE'));
        $this->assertSame('JOELANDNICOLE', CifradoLegacy::desencriptar('fd4R?U\\UlxdR4'));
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
