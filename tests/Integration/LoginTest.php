<?php

namespace Tests\Integration;

use App\Http\Controllers\Auth\LoginController;
use App\Models\LegacyUser;
use App\Support\CifradoLegacy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;
use Throwable;

/**
 * Login real contra FBUSERSV4 de la copia de pruebas, con el cifrado legacy.
 */
class LoginTest extends TestCase
{
    protected bool $autenticar = false;

    // Usuario ADMIN temporal creado solo en la copia de pruebas: ninguna clave real en el repo.
    private const ADMIN = 'ADMIN.PRUEBA';

    private const CLAVE_ADMIN = 'ClavePrueba1';

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $existe = DB::connection('firebird')->getSchemaBuilder()->hasTable('FBUSERSV4');
        } catch (Throwable $e) {
            $this->markTestSkipped('Copia de pruebas no disponible: '.$e->getMessage());
        }

        if (! $existe) {
            $this->markTestSkipped('La copia de pruebas no tiene FBUSERSV4.');
        }

        RateLimiter::clear(self::ADMIN.'|127.0.0.1');

        DB::connection('firebird')->table('FBUSERSV4')->updateOrInsert(
            ['NICK' => self::ADMIN],
            [
                'CATEGORIA' => 'ADMIN',
                'CLAVE' => CifradoLegacy::encriptar(self::CLAVE_ADMIN),
                'NOMBRE' => 'Prueba',
            ],
        );
    }

    protected function tearDown(): void
    {
        try {
            DB::connection('firebird')->table('FBUSERSV4')->where('NICK', self::ADMIN)->delete();
        } catch (Throwable) {
            // Sin copia de pruebas no hay nada que limpiar.
        }

        parent::tearDown();
    }

    public function test_admin_ingresa_con_su_clave_legacy(): void
    {
        $this->post('/login', ['username' => self::ADMIN, 'password' => self::CLAVE_ADMIN])
            ->assertRedirect(route('cuentas.index'));

        $this->assertAuthenticated();
        $this->assertSame(self::ADMIN, auth()->user()->username);
        $this->assertSame('ADMIN', auth()->user()->categoria());

        $this->get('/cuentas')->assertOk()->assertSee(self::ADMIN)->assertSee('Salir');
    }

    public function test_el_usuario_no_distingue_mayusculas(): void
    {
        $this->post('/login', ['username' => ' admin.prueba ', 'password' => self::CLAVE_ADMIN]);

        $this->assertAuthenticated();
        $this->assertSame(self::ADMIN, auth()->user()->username);
    }

    public function test_la_clave_si_distingue_mayusculas(): void
    {
        $this->post('/login', ['username' => self::ADMIN, 'password' => strtolower(self::CLAVE_ADMIN)])
            ->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.']);

        $this->assertGuest();
    }

    public function test_usuario_inexistente(): void
    {
        $this->post('/login', ['username' => 'NO_EXISTE', 'password' => self::CLAVE_ADMIN])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_vuelve_a_la_pagina_que_pidio(): void
    {
        $this->get('/registros')->assertRedirect('/login');

        $this->post('/login', ['username' => self::ADMIN, 'password' => self::CLAVE_ADMIN])
            ->assertRedirect('/registros');
    }

    public function test_bloquea_tras_varios_intentos_fallidos(): void
    {
        for ($i = 0; $i < LoginController::MAX_INTENTOS; $i++) {
            $this->post('/login', ['username' => self::ADMIN, 'password' => 'incorrecta']);
        }

        // Ni la clave correcta pasa mientras dura el bloqueo.
        $this->post('/login', ['username' => self::ADMIN, 'password' => self::CLAVE_ADMIN])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('username'));
    }

    public function test_mantener_sesion_guarda_el_token_en_cache(): void
    {
        $this->post('/login', ['username' => self::ADMIN, 'password' => self::CLAVE_ADMIN, 'recordar' => '1'])
            ->assertCookie(auth()->guard()->getRecallerName());

        $this->assertNotEmpty(cache('remember_legacy:'.sha1(self::ADMIN)));
    }

    public function test_salir_cierra_la_sesion(): void
    {
        $this->post('/login', ['username' => self::ADMIN, 'password' => self::CLAVE_ADMIN]);
        $this->assertAuthenticated();

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/cuentas')->assertRedirect('/login');
    }

    public function test_almacen_solo_accede_a_sus_modulos(): void
    {
        if (! $this->usaBaseDePruebas()) {
            $this->markTestSkipped('Solo escribe en la copia de pruebas.');
        }

        $nick = 'ALMACEN.PRUEBA';
        RateLimiter::clear($nick.'|127.0.0.1');

        DB::connection('firebird')->table('FBUSERSV4')->insert([
            'NICK' => $nick,
            'CATEGORIA' => 'ALMACEN',
            'CLAVE' => CifradoLegacy::encriptar('ClavePrueba1'),
            'NOMBRE' => 'Prueba',
        ]);

        try {
            $this->post('/login', ['username' => $nick, 'password' => 'ClavePrueba1'])
                ->assertRedirect(route('ajuste.index'));

            $this->assertAuthenticated();
            $this->get('/ajuste-stock')->assertOk();
            $this->get('/almacen/nuevo')->assertOk();
            $this->get('/traslados/nuevo')->assertOk();

            $this->get('/cuentas')->assertForbidden();
            $this->get('/registros')->assertForbidden();
            $this->get('/estado')->assertForbidden();
            $this->get('/')->assertForbidden();

            $this->post('/logout');
            $this->assertGuest();
        } finally {
            DB::connection('firebird')->table('FBUSERSV4')->where('NICK', $nick)->delete();
        }
    }

    public function test_usuario_sin_rol_autorizado_no_ingresa(): void
    {
        $fila = DB::connection('firebird')->table('FBUSERSV4')
            ->where('CATEGORIA', 'VENDEDOR')
            ->first(['NICK', 'CLAVE']);

        if (! $fila) {
            $this->markTestSkipped('La copia no tiene usuarios VENDEDOR.');
        }

        // No conocemos la clave en claro de los usuarios de la copia; se crea uno temporal.
        $nick = 'VENDEDOR.PRUEBA';
        RateLimiter::clear($nick.'|127.0.0.1');
        DB::connection('firebird')->table('FBUSERSV4')->insert([
            'NICK' => $nick,
            'CATEGORIA' => 'VENDEDOR',
            'CLAVE' => CifradoLegacy::encriptar('ClavePrueba1'),
            'NOMBRE' => 'Prueba',
        ]);

        try {
            $this->post('/login', ['username' => $nick, 'password' => 'ClavePrueba1'])
                ->assertSessionHasErrors('username');

            $this->assertGuest();
        } finally {
            DB::connection('firebird')->table('FBUSERSV4')->where('NICK', $nick)->delete();
        }
    }

    public function test_el_proveedor_devuelve_un_legacy_user(): void
    {
        $usuario = auth()->guard()->getProvider()->retrieveById('admin.prueba');

        $this->assertInstanceOf(LegacyUser::class, $usuario);
        $this->assertSame(self::ADMIN, $usuario->getAuthIdentifier());
        $this->assertTrue($usuario->esAdmin());
    }
}
