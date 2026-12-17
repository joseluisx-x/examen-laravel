# SisInventarios

Sistema de inventario web (Laravel 12, MVC) sobre la base Firebird `store.fdb`.
Interfaz responsiva para navegadores de Android, iOS, Windows y Linux.

## Arquitectura

Se mantiene un **monolito Laravel por capas** (`Controllers → Services → Models`), sin microservicios:

- Los controladores solo validan y responden; las escrituras en Firebird viven aisladas en
  `App\Services\Almacen\…` (transacción única, `WITH LOCK`, generadores `GENNROREG`), con
  constructores puros de líneas (`LineasMovimiento`, `LineasTraslado`) probados sin base de datos.
- La autenticación legacy queda encapsulada en `App\Support\CifradoLegacy` +
  `App\Auth\LegacyUserProvider`: el examen exige validar contra `FBUSERSV4` con el algoritmo de
  `cifrado.pas`, no bcrypt, y aislarlo evita tocar el resto del sistema.
- No microservicios: el dominio es una sola base Firebird monolítica del sistema anterior, el
  despliegue es un único `php artisan serve` en hosting barato (sesión/caché en archivo, colas
  síncronas) y el plazo no da para red de servicios. El costo aceptado es el habitual de Laravel
  en hosting compartido (CPU/memoria justas), mitigado manteniendo la app simple y sin procesos
  extra permanentes.

## Requisitos

- PHP 8.3 con `extension=pdo_firebird` habilitada en `php.ini`
- `fbclient.dll` junto a `php.exe` (o en el `PATH`), de la misma arquitectura (x64)
- Servidor Firebird (2.5, 3.0 o 4.0) con acceso a `store.fdb`
- Composer 2

## Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configura la conexión en `.env` (la ruta de la base es local a cada máquina):

```dotenv
DB_CONNECTION=firebird
DB_HOST=localhost
DB_PORT=3050
DB_DATABASE="C:/ruta/local/a/STORE.FDB"
DB_USERNAME=SYSDBA
DB_PASSWORD=tu_clave
DB_CHARSET=UTF8
```

`store.fdb` ya contiene metadata y datos: no hace falta ejecutar migraciones para usar el sistema.
Se conserva la migración de `users`/`migrations` como andamiaje de Laravel, pero el login usa `FBUSERSV4`.

### Login

Todo el sistema exige sesión (middleware `auth` de Laravel). El ingreso en `/login` se valida contra la tabla
legacy `FBUSERSV4` con el algoritmo de `documentos/cifrado.pas` (`App\Support\CifradoLegacy`), no con bcrypt.
El usuario (`NICK`) no distingue mayúsculas; la contraseña sí. Hay bloqueo de un minuto tras 5 intentos fallidos
y opción «Mantener la sesión iniciada» (el token se guarda en la caché configurada).

Roles (`FBUSERSV4.CATEGORIA`):

| Rol | Acceso |
|---|---|
| `ADMIN` | Todo: estado, cuentas, registros, almacén, traslados y ajuste de stock. |
| `ALMACEN` | Solo almacén, traslados y ajuste de stock. |

Los usuarios con otro rol (p. ej. `VENDEDOR`, que sí ingresa al sistema legacy de escritorio)
**no pueden ingresar al sistema web**. Es una decisión del proyecto: el requerimiento solo define
los roles ADMIN y ALMACEN; si algún día se habilita un rol de solo consulta, habrá que definir y
programar sus permisos antes de abrirle el login.

En Firebird 2.5, la gramática de esquema del paquete no funciona con Laravel 12. `App\Database\Schema\FirebirdSchemaGrammar`
la reemplaza: los `id` autoincrementales se crean con generador + trigger (`GEN_USERS_ID`, `TRG_USERS_ID_BI`) e
`insertGetId` usa `INSERT ... RETURNING`.
Sesión y caché usan archivos (`SESSION_DRIVER=file`, `CACHE_STORE=file`) y las colas son síncronas, para no crear tablas en la base.

## Uso

```bash
php artisan serve
```

- `/` muestra el estado de la conexión con Firebird.
- `/estado` devuelve el mismo estado en JSON (200 si conecta, 503 si no).
- `/cuentas` lista productos y cuentas contables (tabla CUENTAS) con búsqueda por descripción, código o LINK.
- `/cuentas/{NOREG}` muestra la ficha, sus subcuentas y sus movimientos.
- `/registros` lista los movimientos (tabla REGISTRO), por defecto de los últimos 30 días, con filtros de fecha, documento (NUMOP) y detalle.
- `/registros/{NOREG}` muestra un movimiento y las demás líneas de su operación (mismo DUAL).
- `/almacen/nuevo` registra salidas (incluida **merma**), **entradas** y sobrantes de productos.
- `/ajuste-stock` ajusta el stock contado contra la cuenta 3707.
- `/traslados/nuevo` registra traslados de cantidad entre productos de almacén.

### Modelo de datos

- `CUENTAS.LINK` es el código único; `CUENTAS.ULINK` es el LINK del padre (plan de cuentas jerárquico). Los productos tienen `ESPRODUCTO = 1`.
- `REGISTRO.ULINK` apunta a `CUENTAS.LINK`. `REGISTRO.DUAL` agrupa las líneas de una operación.
- `CUENTAS.MONTO` y `CUENTAS.CANTIDAD` (saldo y stock) los recalculan los triggers `RECALCULO_*`.
- Los modelos `Cuenta` y `Registro` son **de solo lectura** (trait `SoloLectura`). Las únicas escrituras son las de almacén (`RegistrarMovimiento`), ajuste (`AjustarStock`) y traslados (`RegistrarTraslado`).
- `REGISTRO.FECHADETALLE` y `REGISTRO.UNIDADPRODUCTO` son columnas calculadas (`COMPUTED BY`): no se insertan.
- `TIPO_SESION`: 0 sistema, 1 caja, 2 venta, 3 almacén, 4 servicios inicial, 5 liquidación, 7 carga inicial. Con dos dígitos, la unidad es el punto de venta (21 = venta en PV 1).

### Movimientos de almacén (`/almacen/nuevo`)

Graban en REGISTRO con el mismo formato que el sistema actual (`TIPO_SESION = 3`, `TIPOOPERACION = 0`).
Cada producto genera dos líneas que suman cero, unidas por `DUAL` (tomado de `GENNROREG`):

| Tipo | Línea contrapartida (cuenta 5932; merma 593109) | Línea del producto |
|---|---|---|
| Salida | `Salidas  5 NIU <código>;` CANTIDAD +5 | `Stock Salidas  5 NIU <código>;` CANTIDAD −5 |
| Sobrante | `Sobrantes  5 NIU <código>;` CANTIDAD −5 | `Stock Sobrantes  -5.00 NIU <código>;` CANTIDAD +5 |
| Entrada | `Entradas  5 NIU <código>;` CANTIDAD −5 | `Stock Entradas  -5.00 NIU <código>;` CANTIDAD +5 |
| Merma | `Merma {glosa} Doc Nº<doc>; 5 NIU <código>;` CANTIDAD +5 | `Stock Merma {glosa} Doc Nº<doc>; 5 NIU <código>;` CANTIDAD −5 |

El costo es el `PC` actual del producto. Los triggers actualizan stock y saldos.
Toda la operación va en una transacción y bloquea cada producto (`WITH LOCK`): si un producto falla, no se graba nada.
Por defecto no se permite dejar stock negativo (`INVENTARIO_PERMITIR_STOCK_NEGATIVO=true` para permitirlo). Ver `config/inventario.php`.

### Traslados (`/traslados/nuevo`)

Siguen el formato de `documentos/traslados.xlsx`: `TIPO_SESION = 30`, tres líneas con
`DUAL = NOREG` de la primera línea (`GENNROREG`). La primera descuenta stock del producto origen
(`ULINK` origen, cantidad negativa), la segunda lo suma al destino y la tercera es la línea
«Dif. por traslado de productos» con `CANTIDAD` nula y el ajuste de `MONTO` si los costos difieren.
Todo va en una transacción con bloqueo `WITH LOCK` de ambos productos.

Nota: la base real de trabajo solo tiene un almacén (`20801`, Market Campo Verde), así que hoy el
traslado se demuestra entre productos del mismo almacén. El código ya admite almacenes distintos
(lista los hijos de `208` y valida que origen y destino cuelguen de uno de ellos); con un segundo
almacén creado, funciona sin cambios.

> Los archivos de `documentos/` (el `.docx` del examen, `cifrado.pas`, los Excel dorados y las
> capturas) son insumos externos de trabajo: están ignorados en Git y no viajan al clonar el repo.
> El formato que describen ya quedó incorporado en el código y en las pruebas.

### Transacciones con pdo_firebird

Con PHP 8.2/8.3, `PDO::beginTransaction()` en modo autocommit **no aísla nada**: cada sentencia se confirma al instante y `rollBack()` no deshace.
`App\Database\FirebirdConnection` (registrada en `AppServiceProvider`) apaga el autocommit durante cada transacción y lo restaura al terminar.
`tests/Integration/FirebirdTransaccionesTest` verifica que el rollback funcione.

### Charset

Las columnas están en WIN1252. Mantén `DB_CHARSET=UTF8`: Firebird convierte el texto y el navegador recibe UTF-8.
Con `DB_CHARSET=WIN1252`, las tildes y la ñ se ven como `�`.

Para nuevas tablas, hereda de `App\Models\FirebirdModel` y declara `$table` y `$primaryKey` con los nombres reales (en MAYÚSCULAS).

## Pruebas

```bash
php artisan test                          # todas (160 pruebas al entregar)
php artisan test --testsuite=Unit         # sin base de datos
php artisan test --testsuite=Integration  # contra la copia STORE_PRUEBAS.FDB
```

Las pruebas **nunca usan la base de producción**: apuntan a una copia en `storage/firebird/STORE_PRUEBAS.FDB`
(o a la ruta de `DB_DATABASE_PRUEBAS`). Las pruebas de escritura además verifican que el nombre contenga `PRUEBAS`
y revierten todo al terminar. Si la copia no existe, las pruebas de integración se omiten.

Para crear o renovar la copia (con la contraseña de SYSDBA en `ISC_PASSWORD`), usando el
`gbak.exe` del servidor Firebird 3 instalado y rutas locales de cada máquina:

```powershell
$env:ISC_USER = "SYSDBA"
$env:ISC_PASSWORD = "<clave>"
& "C:\Program Files\Firebird\Firebird_3_0\gbak.exe" -b -g localhost:<ruta-local-a-STORE.FDB> storage/firebird/STORE_PRUEBAS.FBK
& "C:\Program Files\Firebird\Firebird_3_0\gbak.exe" -rep storage/firebird/STORE_PRUEBAS.FBK localhost:<ruta-local-del-proyecto>/storage/firebird/STORE_PRUEBAS.FDB
```

Si la copia existente es de ODS antiguo (11.2) y el servidor la rechaza con
“unsupported on-disk structure”, renómbrala (p. ej. `STORE_PRUEBAS_ODS11.FDB`) y restaura el
`.FBK` creando la base nueva (`gbak -c …`), para que quede en el ODS del servidor. Tras
restaurar, la copia necesita la tabla `users` del andamiaje: `migrate --seed` apuntando
`DB_DATABASE` a la copia (las pruebas de login, en cambio, usan `FBUSERSV4` como producción).
