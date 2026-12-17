# AGENTS.md

Laravel 12 (PHP 8.3) inventory app over an existing Firebird `store.fdb` via `xgrz/firebird-support`. `README.md` documents the data model (`CUENTAS`, `REGISTRO`), movement formats and Firebird setup — read it before touching inventory/DB code.

## Setup

- `composer install`, copy `.env.example` to `.env`, `php artisan key:generate`.
- Requires `pdo_firebird` in `php.ini` and matching x64 `fbclient.dll` next to `php.exe`/in `PATH`.
- Keep `DB_CHARSET=UTF8` (columns are WIN1252; `WIN1252` breaks accents/ñ).
- `npm install` then `npm run build` (or `npm run dev` / `composer dev`) for Vite assets.
- `store.fdb` already holds schema/data. No migrations are needed for the app: login reads `FBUSERSV4` with the legacy cipher ported in `App\Support\CifradoLegacy` (from `documentos/cifrado.pas`). Do not add migrations for `CUENTAS`, `REGISTRO` or `FBUSERSV4`.
- Roles come from `FBUSERSV4.CATEGORIA`: `ADMIN` sees everything; `ALMACEN` only almacén, ajuste de stock and traslados. Middleware alias `rol` (e.g. `rol:ADMIN,ALMACEN`) in `bootstrap/app.php`.

## Commands

- All tests: `php artisan test` (also `composer test`, which clears config first).
- DB-free unit tests: `php artisan test --testsuite=Unit`.
- Integration tests: `php artisan test --testsuite=Integration` — skipped if the test DB copy is unavailable.
- Single test: `php artisan test --filter=NombreTest` or `php artisan test tests/Unit/FormatoTest.php`.
- Format PHP: `vendor/bin/pint` (no CI/typecheck setup exists).

## Testing quirks

- `Tests\TestCase::setUp()` repoints the `firebird` connection to `storage/firebird/STORE_PRUEBAS.FDB` (or `DB_DATABASE_PRUEBAS`) for **every** test. Never point tests at production.
- Write integration tests require the DB path to contain `PRUEBAS`, wrap tests in a transaction and roll it back in `tearDown`.
- The test copy is gitignored and absent by default; recreate it with the installed Firebird 3 `gbak.exe` (not the README's 2.5 path): `& "C:\Program Files\Firebird\Firebird_3_0\gbak.exe" -b -g localhost:D:/STORE/STORE.FDB ...` then `-rep ...` to `storage/firebird/STORE_PRUEBAS.FDB`.
- `TestCase` authenticates as an in-memory `PRUEBAS` `LegacyUser` with `ADMIN` role; set `protected bool $autenticar = false` in guest/login tests.

## Architecture gotchas

- `App\Database\FirebirdConnection` (resolved in `AppServiceProvider`) disables PDO autocommit during transactions because `pdo_firebird` otherwise commits each statement immediately and `rollBack()` does nothing. All multi-statement writes must use `DB::transaction` / `connection('firebird')->transaction()` on this connection.
- `App\Database\Schema\FirebirdSchemaGrammar` is custom for Firebird 2.5 (generator + trigger for autoincrement, `INSERT ... RETURNING`, 31-char identifier limit). Don't replace it with the package grammar.
- `Cuenta` and `Registro` are read-only via `SoloLectura`. The only write paths are `App\Services\Almacen\RegistrarMovimiento`, `AjustarStock` and `RegistrarTraslado`, which insert via query builder inside a transaction using `SELECT ... WITH LOCK` and `GEN_ID(GENNROREG, 1)`. Don't write `REGISTRO` through Eloquent.
- Traslados (`/traslados/*`) write 3 lines per product pair with `TIPO_SESION=30`, `DUAL = first NOREG`, and the third "Dif. por traslado" line has `CANTIDAD=null` (only `MONTO` recalculates). Format source: `documentos/traslados.xlsx`.
- `REGISTRO.FECHADETALLE` and `REGISTRO.UNIDADPRODUCTO` are `COMPUTED BY` columns — never insert into them. Triggers `RECALCULO_*` update `CUENTAS.CANTIDAD`/`MONTO`; each movement is two lines summing to zero sharing `DUAL`.
- Movement rules live in `config/inventario.php`: fixed `TIPO_SESION=3`, `TIPOOPERACION=0`, account LINKs `5932`/`20801`/`3707`, max 100 products, negative stock blocked unless `INVENTARIO_PERMITIR_STOCK_NEGATIVO=true`.
- Firebird 2.5 raises "string right truncation" when an `=` parameter exceeds a VARCHAR column length; guard comparisons (see `Cuenta::scopeBuscar`, `PRODUCTO` 18 chars, `LINK` 32).
- All routes except `/login` require session auth. Login validates `FBUSERSV4` (`username` case-insensitive, password case-sensitive) and only `ADMIN`/`ALMACEN` roles may enter. `ALMACEN` is blocked from cuentas/registros/estado.
