# Plan de Trabajo Colaborativo — Examen Final (Market Campo Verde)

Documento de coordinación para 2 personas trabajando en paralelo con agentes OpenCode sobre este repositorio.

---

## 0. Objetivo y estado base

### Requisitos del `AS Examen Final.docx`
- **a) Login legacy + roles:** usar usuario/clave de `FBUSERSV4` con el algoritmo de `documentos/cifrado.pas` (no bcrypt). `ADMIN` accede a todo; `ALMACEN` solo a almacén (salidas/entradas), ajuste de stock y traslados. Los demás roles no ingresan.
- **b) Salidas y entradas** desde la web, usables desde celular/tablet.
- **c) Traslados** de productos entre almacenes.
- **d) Compatibilidad de `REGISTRO`** con el sistema anterior, según `documentos/salidas.xlsx` y `documentos/traslados.xlsx`.
- **Arquitectura:** justificar brevemente en el Word/README la decisión de mantener Laravel MVC + capa de servicios, aislando cifrado legacy y escrituras Firebird.

### Decisión de arquitectura
Se mantiene Laravel 12 por capas (`Controllers → Services → Models/Firebird`) para cumplir el tiempo límite (2h 45min). El cifrado legacy y todas las escrituras en Firebird se aíslan en `app/Services/` y clases puras testeables. No se reescribe a microservicios ni se cambia el stack.

### Estado actual del repositorio (revisar antes de repartir)
En la rama actual `feature-ivan` ya está implementada una base importante:
- `App\Support\CifradoLegacy` y `App\Auth\LegacyUserProvider` (login `FBUSERSV4` + “recordarme” en caché).
- Middleware `rol` y rutas protegidas por `ADMIN` / `ADMIN,ALMACEN`.
- Traslados: `/traslados/nuevo`, `/traslados/productos`, `POST /traslados`, `RegistrarTraslado` y `LineasTraslado` con 3 líneas (`TIPO_SESION=30`, `DUAL=NOREG` inicial).
- Pruebas unitarias, feature e integración (144 pruebas pasando localmente contra copia `STORE_PRUEBAS.FDB`).

**Regla de partida y ramas:**
- **Persona 1 (backend): rama `feature-jose`.**
- **Persona 2 (frontend): rama `feature-ivan`.**
- `main` es solo la rama de integración/entrega.

Estado actual: `feature-ivan` existe en `origin` y en el working tree local hay cambios de backend y frontend sin commitear (avance de la sesión previa). Para arrancar sin perder trabajo:
1. En `feature-ivan`, revisar y commitear la base actual (sin `.env`, `vendor`, `node_modules`, `storage/firebird/`, `documentos/` ni `*.docx`) y hacer push a `origin/feature-ivan`.
2. Persona 1 crea `feature-jose` desde `main` y trae como base `origin/feature-ivan` (merge o cherry-pick del commit base) para heredar lo ya implementado; luego hace push a `origin/feature-jose`.
3. A partir de ese punto, cada persona modifica **solo** su rama y su ámbito de archivos: Persona 1 backend en `feature-jose`, Persona 2 frontend en `feature-ivan`.
4. Las integraciones a `main` se hacen en la Fase 3 (primero `feature-jose`, luego `feature-ivan` actualizada con `main`).

### Insumos reales (ruta correcta)
Están en `documentos/`, no en `docs-examen/`:

- `documentos/cifrado.pas`
- `documentos/salidas.xlsx`
- `documentos/traslados.xlsx`
- `documentos/formSalidas.jpg`
- `documentos/formTraslados.jpg`
- `documentos/Buscador.jpg`
- `AS Examen Final.docx`

`documentos/` y `AS Examen Final.docx` están sin trackear en Git: si no se suben, compartirlos por otro medio. No hacer `git add` accidental.

---

## 1. Reglas de Git y fronteras de archivos

### Ramas
- `main`: rama de integración estable y entrega.
- **Persona 1 (backend): `feature-jose`.**
- **Persona 2 (frontend): `feature-ivan`.**
- Antes de integrar: `git fetch origin` y `git rebase origin/main` (o `git merge origin/main`) en la rama propia. No usar `push --force` sobre `main`.
- Persona 1 integra `feature-jose` a `main` en la Fase 3; luego Persona 2 actualiza `feature-ivan` con `main`, prueba y recién integra `feature-ivan` a `main`.
- Commits pequeños y frecuentes; antes de cada commit: `php artisan test --testsuite=Unit` y, cuando aplique, `--testsuite=Feature`.

### Propiedad de archivos (anti-conflictos)

| Persona 1 — `feature-jose` (backend) | Persona 2 — `feature-ivan` (frontend) |
|---|---|
| `app/Services/` | `resources/views/` (excepto layouts/partials compartidos acordados) |
| `app/Models/` | `public/css/` |
| `app/Http/Controllers/` | `resources/css/` |
| `app/Http/Middleware/` | `resources/js/` |
| `app/Enums/`, `app/Support/`, `app/Auth/` | |
| `config/` | |
| `routes/web.php` | |
| `bootstrap/app.php`, `app/Providers/` | |
| `tests/` | |

- **`routes/web.php` solo lo modifica Persona 1.**
- **Persona 2 no toca `app/`, `config/`, `routes/` ni `tests/`.**
- Persona 1 debe permitir que Persona 2 cree como máximo tests propios acordados (por ejemplo `tests/Feature/FrontendTest.php`) o, preferiblemente, Persona 1 agrega los Feature tests de las vistas según el contrato.
- Nadie commitea `.env`, `vendor/`, `node_modules/`, `public/build/`, `storage/firebird/`, `documentos/` ni `*.docx`. Si corresponde, Persona 1 agrega esos patrones a `.gitignore` (no afecta la app).

### Puerta de integración de Fase 1
Persona 1 crea primero el contrato estable en `routes/web.php` + stubs/controladores en `feature-jose` y lo integra a `main` (o lo avisa por commit). **Persona 2, en `feature-ivan`, hace `git fetch origin` y `git merge origin/main` antes de consumir esas rutas.**

---

## 2. Contrato único de rutas, payloads y vistas

Este contrato reemplaza cualquier ambigüedad del plan anterior y conserva compatibilidad con lo que ya existe.

### Middleware y roles
- Login: `POST /login` (público). Valida `FBUSERSV4` con `CifradoLegacy`; mantiene rate limiting de 1 minuto tras 5 intentos.
- `auth`: exige sesión Laravel.
- `rol:ADMIN`: solo `ADMIN`.
- `rol:ADMIN,ALMACEN`: `ADMIN` y `ALMACEN`.
- El rol se lee del usuario autenticado (`LegacyUser::categoria()`); **no guardar un `rol` separado en sesión**.
- `VENDEDOR` u otro rol: no puede iniciar sesión (error de validación en `/login`).
- Redirect inicial tras login:
  - `ADMIN` → `route('cuentas.index')` (o URL `intended` si era accesible).
  - `ALMACEN` → `route('ajuste.index')`.

### Rutas

| Método y URL | Nombre | Middleware | Uso |
|---|---|---|---|
| `GET /login`, `POST /login` | `login`, `login.store` | `guest` | Login legacy |
| `POST /logout` | `logout` | `auth` | Salir |
| `GET /` | `estado` | `auth`, `rol:ADMIN` | Estado Firebird |
| `GET /estado` | `estado.json` | `auth`, `rol:ADMIN` | Estado JSON |
| `GET /cuentas`, `GET /cuentas/{cuenta}` | `cuentas.index`, `cuentas.show` | `auth`, `rol:ADMIN` | Cuentas/productos |
| `GET /registros`, `GET /registros/{registro}` | `registros.index`, `registros.show` | `auth`, `rol:ADMIN` | Movimientos |
| `GET /almacen/nuevo` | `almacen.create` | `auth`, `rol:ADMIN,ALMACEN` | Formulario salidas/entradas |
| `GET /almacen/productos` | `almacen.buscar` | `auth`, `rol:ADMIN,ALMACEN` | Búsqueda JSON de productos |
| `POST /almacen` | `almacen.store` | `auth`, `rol:ADMIN,ALMACEN` | Registrar salida/entrada |
| `GET /ajuste-stock` | `ajuste.index` | `auth`, `rol:ADMIN,ALMACEN` | Pantalla ajuste |
| `GET /ajuste-stock/productos` | `ajuste.productos` | `auth`, `rol:ADMIN,ALMACEN` | Búsqueda JSON ajuste |
| `POST /ajuste-stock` | `ajuste.store` | `auth`, `rol:ADMIN,ALMACEN` | Guardar ajuste (JSON) |
| `GET /traslados/nuevo` | `traslados.create` | `auth`, `rol:ADMIN,ALMACEN` | Formulario traslados |
| `GET /traslados/productos` | `traslados.productos` | `auth`, `rol:ADMIN,ALMACEN` | Búsqueda JSON por almacén |
| `POST /traslados` | `traslados.store` | `auth`, `rol:ADMIN,ALMACEN` | Registrar traslado |

**No crear rutas `/almacen/create` ni `/traslados/create` sin actualizar todas las vistas, nombres y pruebas.** Mantener las rutas actuales (`/almacen/nuevo`, `/traslados/nuevo`).

### Búsqueda JSON de productos

Endpoint unificado opcional: se puede mantener `GET /almacen/productos` y `GET /traslados/productos`, y que ambas llamen a la misma lógica de servicio/scope.

Parámetros:
- `q` requerido, string, máx. 100. Soporta términos separados por `;` (ej. `ajinomen;Gallina`): hacer `trim`, ignorar vacíos, aplicar `AND` entre términos.
- `almacen` opcional o requerido según pantalla: es el `LINK` del almacén (ej. `20801`), no el `NOREG`. Para traslados es obligatorio; para búsqueda global puede omitirse si se desea “entre almacenes”.

Respuesta JSON (mínimo):
```json
[{
  "noreg": 1363,
  "link": "2080100000053",
  "codigo": "7754487002875",
  "detalle": "Ajinomen Gallina 50g",
  "unidad": "NIU",
  "stock": 7,
  "pc": 3.4,
  "pv": 3.4,
  "pu": 4.5,
  "almacen": "20801"
}]
```
- `noreg` es obligatorio para el POST (es `CUENTAS.NOREG`).
- Buscar en `DETALLE`, `PRODUCTO`, `LINK` y `CODIGOS`.
- Evitar “string right truncation” de Firebird 2.5/3: no usar `=` con textos más largos que las columnas (`PRODUCTO` 18, `LINK` 32); usar `CONTAINING` o validar longitud.

### `POST /almacen` (salidas/entradas)

Campos aceptados (mantener compatibilidad con pruebas actuales donde sea posible):
- `tipo`: `salida` | `sobrante` (enum actual `TipoMovimiento`).
- `usuario`: opcional; si no se envía, usar `auth()->user()->username`; máximo 32; se guarda en mayúsculas en `NICK`/`CODIGO_VENDEDOR`.
- `items`: array requerido, 1..`config('inventario.max_productos')`; cada item:
  - `producto`: requerido, entero, `NOREG` de `CUENTAS`.
  - `cantidad`: requerido, numérico, `gt:0`, hasta 4 decimales.
- Campos legacy opcionales para compatibilidad con `salidas.xlsx`:
  - `nro_doc`: nullable string max 16 (va en `DETALLE` como `Doc N°{nro_doc}`).
  - `fecha`: nullable `Y-m-d`; por defecto hoy.
  - `turno`: nullable integer (0 = mañana según Excel; no fijar `-1`).
  - `glosa`: nullable string max 100 (ej. `POR CONTEO EN PRODUCTOS`).
  - `motivo`/`detalle_mov`: `salida` (default, contrapartida `5932`, prefijo `Salidas`) | `merma` (contrapartida `593109`, prefijo `Merma`). Si se agrega `entrada`/`sobrante`, definir cuenta/formato antes de programar.
- El backend **calcula** `PC`, `PV`, `MONTO` y `SUBTOTAL` desde `CUENTAS`; el frontend solo envía `producto` (noreg) y `cantidad`. Si el formulario muestra `PU`/`Sub_Total`, son referenciales.

Formato esperado según `documentos/salidas.xlsx` (ejemplo Merma, 2 líneas por producto):
- Línea 1 (contrapartida): `ULINK = 593109` (Merma) o `5932` (Salida), `CANTIDAD = +q`, `MONTO = +q*PC`, `DETALLE = "{Prefijo} {glosa} Doc N°{nro_doc}; {q} {UNIDAD} {PRODUCTO};"`.
- Línea 2 (producto): `ULINK = producto.LINK`, `CANTIDAD = -q`, `MONTO = -q*PC`, `DETALLE = "Stock {línea 1}"`.
- `DUAL` se genera con `GEN_ID(GENNROREG, 1)` antes de `NOREG` de las líneas.
- `TIPO_SESION = 3`, `TURNO` del formulario, `CALCULO = 0`, `CANCELADO = 0`, `RESTO = 0`, `NICK = CODIGO_VENDEDOR = usuario`, `UNIDAD`, `PRODUCTO`.
- `FECHADETALLE` y `UNIDADPRODUCTO` son `COMPUTED BY`: **nunca insertarlas**.
- Toda la operación en una transacción con `SELECT ... WITH LOCK` por producto.

Formato esperado para salidas tipo `Salida` (si se conserva): mismo esquema con `ULINK=5932`, prefijo `Salidas`, compatible con filas legacy existentes.
Para `Sobrante`/entrada: verificar filas legacy `Sobrantes`/`Stock Sobrantes` en `REGISTRO` y dejar documentado cuenta, signos y prefijo antes de implementar.

### `POST /traslados`

Campos canónicos (mantener los actuales y mapear alias del formulario legacy):
- `origen`: requerido, integer, `NOREG` del producto origen.
- `destino`: requerido, integer, `NOREG` del producto destino, distinto de `origen`.
- `cantidad`: requerido, numérico, `gt:0`, hasta 4 decimales.
- `fecha`: nullable `Y-m-d`.
- Alias opcionales que puede enviar la vista si muestra campos del legacy: `cuenta_origen`/`cuenta_destino` (LINK o NOREG) y `cantidad_origen`/`cantidad_destino`; el backend debe normalizar a `origen`, `destino`, `cantidad` y validar que si se envían ambas cantidades sean iguales.

Reglas:
- Ambos productos deben existir, ser `ESPRODUCTO = 1` y pertenecer a un almacén hijo de `config('inventario.traslado.cuenta_almacenes')` (`208` en la base real).
- Stock suficiente del origen salvo `INVENTARIO_PERMITIR_STOCK_NEGATIVO=true`.
- 3 líneas por traslado según `documentos/traslados.xlsx`, `TIPO_SESION=30`, `TURNO=0`, `DUAL = NOREG` de la primera línea:
  1. `ULINK=origen.LINK`, `CANTIDAD=-q`, `MONTO=-q*PC(origen)`, `DETALLE="TRASLADO A {destino.DETALLE}"`.
  2. `ULINK=destino.LINK`, `CANTIDAD=+q`, `MONTO=+q*PC(destino)`, `DETALLE="TRASLADO DE {origen.DETALLE}"`.
  3. `ULINK=destino.LINK`, `CANTIDAD=NULL`, `MONTO=q*(PC(origen)-PC(destino))`, `DETALLE="Dif. por traslado de productos {origen.LINK} a {destino.LINK}"`, `SUBTOTAL=0`.
- `IGV` en líneas 1/2 = `0.18` (config `INVENTARIO_IGV`/`IGV_SUNAT`), `PU`/`PU_OR` desde `CUENTAS.PU`, `ITEM=0`, `ESPRODUCTO=1`.
- Ambos productos bloqueados con `WITH LOCK` en orden de `NOREG` dentro de una transacción.

### Redirecciones / respuestas según rol (crítico)
`/registros*` es solo `ADMIN`. Para evitar 403 al terminar una operación como `ALMACEN`:
- `POST /almacen`: redirigir a `route('almacen.create')` con `exito` para todos (o solo a `registros.show` si el usuario es `ADMIN`). No devolver enlaces a `registros.show` a un `ALMACEN`.
- `POST /traslados`: redirigir a `route('traslados.create')` con `exito` para todos (o a `registros.show` solo para `ADMIN`).
- `POST /ajuste-stock` (JSON): devolver `dual`, `noregs`, `stock_actual`, `stock_anterior`, `message` siempre; incluir `url` de `registros.show` solo si el usuario es `ADMIN` (o devolver siempre la URL del módulo).
- Agregar pruebas Feature verificando que `ALMACEN` puede registrar y que la redirección/enlace no le da 403.

### Contrato de variables para vistas Blade

Persona 1 debe entregar estas variables a las vistas (Persona 2 las consume):

- `almacen.create`:
  - `$tipos` (`TipoMovimiento::cases()`)
  - `$usuario` (string prellenado con usuario autenticado o último usado)
  - `$almacenes` (colección de cuentas alumno de `208`, con `LINK` y `DETALLE`)
  - `$hoy` (`Y-m-d`)
- `traslados.create`:
  - `$almacenes` (colección con `LINK`, `DETALLE`)
  - `$hoy` (`Y-m-d`)
- `ajuste-stock.index`:
  - `$cuentaStock`, `$contrapartida`
- Endpoints/rutas usados por JS:
  - `route('almacen.buscar')` → `GET /almacen/productos`
  - `route('traslados.productos')` → `GET /traslados/productos`
  - `route('ajuste.productos')`, `route('ajuste.store')`

---

## 3. Restricciones técnicas Firebird (leer antes de codificar)

- `App\Database\FirebirdConnection` (registrado en `AppServiceProvider`) desactiva el autocommit de PDO durante transacciones porque `pdo_firebird` en PHP 8.2/8.3 confirma cada sentencia al instante. **Todas las escrituras multi-línea deben ir en `connection('firebird')->transaction()` o `DB::transaction` usando esa conexión.**
- `Cuenta` y `Registro` son de solo lectura (`SoloLectura`). No escribir con Eloquent; usar query builder dentro de los servicios.
- Triggers `RECALCULO_R_INSERTAR` actualizan `CUENTAS.CANTIDAD` y `MONTO` a partir de `REGISTRO`; no actualizar manualmente esos campos.
- `REGISTRO.FECHADETALLE` y `REGISTRO.UNIDADPRODUCTO` son columnas `COMPUTED BY`: excluirlas de todo `INSERT`.
- Generadores: `GEN_ID(GENNROREG, 1)` para `NOREG`/`DUAL`.
- `DB_CHARSET=UTF8` obligatorio (las columnas están en `WIN1252`; con `WIN1252` se rompen tildes/ñ).
- Firebird 2.5/3 lanza “string right truncation” si un `=` recibe texto más largo que el `VARCHAR`; revisar `Cuenta::scopeBuscar`.
- Para nuevas tablas legadas no crear migraciones sobre `CUENTAS`, `REGISTRO` ni `FBUSERSV4`.
- La base real actual es `D:/STORE/STORE.FDB` con Firebird 3.0; **no hardcodear rutas/claves en el repo**, cada persona configura su `.env` local. Las pruebas nunca usan producción.

---

## 4. Setup local (cada persona, antes de la Fase 0)

1. `composer install`
2. Copiar `.env.example` a `.env` y configurar la conexión Firebird local (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_CHARSET=UTF8`), `APP_KEY` con `php artisan key:generate`.
3. Verificar `pdo_firebird` en `php -m` y `fbclient.dll` x64 en `C:\Windows\System32` o junto a `php.exe`.
4. Crear/actualizar la copia de pruebas (no la real):
   ```powershell
   $env:ISC_USER="SYSDBA"
   $env:ISC_PASSWORD="<clave>"
   & "C:\Program Files\Firebird\Firebird_3_0\gbak.exe" -b -g localhost:D:/STORE/STORE.FDB storage/firebird/STORE_PRUEBAS.FBK
   & "C:\Program Files\Firebird\Firebird_3_0\gbak.exe" -rep storage/firebird/STORE_PRUEBAS.FBK localhost:D:/examen-laravel/storage/firebird/STORE_PRUEBAS.FDB
   ```
   Ajustar la ruta de salida al directorio real del proyecto. Verificar que `storage/firebird/STORE_PRUEBAS.FDB` exista antes de correr Integration.
5. `npm install` no es obligatorio si se mantiene `public/css/app.css` estático; solo necesario si se usa Vite. No agregar build si no se requiere.
6. Verificar estado: `php artisan test --testsuite=Unit`, `php artisan test --testsuite=Feature`, `php artisan test --testsuite=Integration`.

---

## 5. Cronograma y tareas por persona (2h 45min)

### Fase 0 (0:00–0:15) — Setup, auditoría y contrato congelado

**Ambos:**
- Setup local y correr Unit/Feature.
- Leer `documentos/` y este plan.
- Acordar la tabla de contrato de la sección 2 (no cambiarla sin avisar a la otra persona).

**Persona 1 (`feature-jose`):**
- Crear/actualizar `feature-jose` desde `main` trayendo como base el commit de `origin/feature-ivan` ya empujado (sin `.env`, `vendor`, `node_modules`, `documentos/` ni `.docx`).
- Ajustar/crear rutas del contrato y stubs de controladores con variables de vistas. Integrar/pushear a `main` y avisar el commit a Persona 2.
- Confirmar que `origin/feature-jose` está disponible para revisión.

**Persona 2 (`feature-ivan`):**
- Commitear y pushear la base actual de `feature-ivan` antes de que Persona 1 la use como base.
- Hacer `git fetch origin && git merge origin/main` (o el commit del contrato de `feature-jose` que Persona 1 indique) antes de continuar.
- Revisar estilos actuales `public/css/app.css` y empezar el layout responsive.

### Fase 1 (0:15–1:15) — Backend

**Persona 1 — Autenticación y roles**
- Verificar/cerrar `CifradoLegacy`, `LegacyUser`, `LegacyUserProvider`, `LoginController`, middleware `rol` y providers.
- Mantener tests de login legacy, roles, rate limiting y “recordarme”.
- Asegurar que `ALMACEN` no puede acceder a `/`, `/estado`, `/cuentas*`, `/registros*` (403) y que `VENDEDOR` no inicia sesión.
- Probar rol `ALMACEN` insertando usuario temporal en `FBUSERSV4` de `STORE_PRUEBAS.FDB` dentro de una transacción/prueba (nunca en la base real).

**Persona 1 — Salidas / entradas y compatibilidad Excel**
- Agregar/ajustar campos legados en `POST /almacen`: `nro_doc`, `fecha`, `turno`, `glosa`, `motivo`/`detalle_mov` (Merma `593109` vs Salida `5932`), sin romper el payload actual `tipo` + `items[].producto/cantidad`.
- Ajustar `RegistrarMovimiento` / `LineasMovimiento` para el formato exacto de `salidas.xlsx`; documentar formato de entradas/sobrantes contra filas legacy.
- Calcular `MONTO`/`SUBTOTAL` desde `CUENTAS`; no confiar en `pu/sub_total` del cliente.
- Corregir redirección/respuesta para `ALMACEN` después de registrar.

**Persona 1 — Buscador `;` y traslados**
- Implementar búsqueda por términos separados por `;` (AND, `trim`, sin términos vacíos) en `Cuenta::scopeBuscar` o servicio compartido; respetar longitudes `PRODUCTO=18`, `LINK=32`.
- Asegurar filtro por `almacen` (LINK) y respuesta JSON con `noreg`, `link`, `codigo`, `detalle`, `unidad`, `stock`, `pc`, `pv`, `pu`, `almacen`.
- Verificar/cerrar `RegistrarTraslado` y `LineasTraslado` contra `traslados.xlsx`; validar origen/destino, almacén `208`, stock, bloques `WITH LOCK`, transacción y `CANTIDAD=NULL` en línea de diferencia.
- Ajustar payload de `POST /traslados` para aceptar alias legacy sin romper `origen/destino/cantidad`.

### Fase 1 en paralelo (0:15–1:15) — Frontend

**Persona 2 — Layout responsive y navegación por rol**
- Actualizar `resources/views/layouts/app.blade.php` y `public/css/app.css`:
  - Menú visible según `auth()->user()->esAdmin()` / `esAlmacen()`.
  - `ADMIN`: Cuentas, Registro, Almacén, Traslados, Ajuste, Estado.
  - `ALMACEN`: Almacén, Traslados, Ajuste (sin Cuentas/Registro/Estado).
  - Enlaces móviles/táctiles, tablas con scroll horizontal/tarjetas, sin depender de JS externo.
- No romper `public/css/app.css` ni las vistas existentes de cuentas/registros/ajuste.

**Persona 2 — Modal buscador reutilizable**
- Crear `resources/views/partials/buscador-productos.blade.php`:
  - Selector de Almacén/Sucursal (`$almacenes`, `LINK` + `DETALLE`).
  - Input de búsqueda con soporte para `;` (se envía tal cual al endpoint; backend lo divide).
  - Tabla: Descripción, PU, Stock, Unidad; botones Limpiar/Aceptar/Cancelar.
  - Consume `route('traslados.productos')` o la ruta acordada; recibe callback/evento para devolver el objeto producto (incluyendo `noreg`).
  - Debe funcionar en móvil (fullscreen o panel desplazable).

**Persona 2 — Formulario Almacén**
- Actualizar `resources/views/almacen/create.blade.php`:
  - Campos: Tipo (Salida / Entrada-Sobrante / Merma si backend lo expone), N° Doc, Fecha, Turno, Detalle Mov./glosa, usuario (prellenado).
  - Buscador con botón lupa que abre modal; agrega producto con `noreg` oculto.
  - Grilla: Código, Movimiento, Cantidad, Producto, PU, Sub_Total; total en documento; agregar/eliminar filas.
  - Enviar al `POST /almacen` los nombres exactos del contrato (`tipo`, `nro_doc`, `fecha`, `turno`, `glosa`, `motivo`, `items[i][producto]`, `items[i][cantidad]`).
  - Conservar `@csrf` y validaciones/errores del layout.

**Persona 2 — Formulario Traslados**
- Crear `resources/views/traslados/create.blade.php`:
  - Almacén Origen, Cuenta/Producto Origen con lupa (modal), Cantidad Origen.
  - Almacén Destino, Cuenta/Producto Destino con lupa (modal), Cantidad Destino.
  - Fecha, botón Trasladar.
  - Enviar los campos canónicos `origen`, `destino`, `cantidad`, `fecha` (o alias acordados); validar en JS que origen ≠ destino y mostrar stock.
  - Mostrar mensajes de éxito/error y ser usable desde tablet/celular.

### Fase 2 (1:15–2:00) — Pruebas e integración backend/frontend

**Persona 1 — Pruebas**
- Unit:
  - `CifradoLegacyTest` (ida y vuelta, clave SYSDBA legacy, caracteres no mapeados).
  - `LineasMovimientoTest` ampliado para `Merma`/`Salida`/`Sobrante` con `Doc N°`, `TURNO`, `DETALLE`, cuentas `593109`/`5932`, signos y suma cero.
  - `LineasTrasladoTest` (3 líneas, `DUAL` = primera, diferencia de costos).
  - `BuscadorProductosTest` (división por `;`, `trim`, términos vacíos, filtro por almacén).
- Feature:
  - `RolesAccesoTest`: `ADMIN` vs `ALMACEN` en todas las rutas, 403 en módulos exclusivos, login de `ALMACEN` y redirecciones post-registro sin 403.
  - `TrasladoValidacionTest`, `AlmacenValidacionTest`, `AjusteStockValidacionTest` actualizados al contrato.
  - Tests HTML básicos: las vistas renderizan campos/etiquetas requeridas y CSRF.
- Integration (solo `STORE_PRUEBAS.FDB`):
  - `AlmacenEscrituraTest`: salida/Merma/entrada, 2 líneas por producto, cuentas y campos de `salidas.xlsx`, rollback al fallar, stock vía triggers.
  - `TrasladoEscrituraTest`: 3 líneas, stock origen/destino, `MONTO` suma cero, `CANTIDAD` nula en diferencia, `TIPO_SESION=30`.
  - `AjusteStockEscrituraTest` y `LoginTest` existentes actualizados.
  - Verificar que las pruebas que no pueden conectar/copia se omitan de forma visible (no confundir “skip” con “pass”).
- Correr:
  ```bash
  php artisan test --testsuite=Unit
  php artisan test --testsuite=Feature
  php artisan test --testsuite=Integration
  php artisan test
  ```

**Persona 2 — Verificación UI**
- Revisar en navegador móvil/tablet las pantallas de login, almacén, traslados, ajuste y menú por rol (puede usar `curl`/capturas o navegador).
- Verificar que el modal buscador devuelve y agrega productos (`noreg` correcto) y que el `;` funciona en la búsqueda.
- Revisar que `ALMACEN` vea solo sus módulos y que tras registrar no aparezca enlace roto a `/registros`.

### Fase 3 (2:00–2:30) — Integración final

1. Persona 1 hace push de `feature-jose` y lo fusiona en `main` (o PR revisada).
2. Persona 2 en `feature-ivan` hace `git fetch origin && git rebase origin/main`, resuelve conflictos (solo vistas/CSS), ejecuta pruebas y fusiona `feature-ivan` en `main`.
3. Ejecutar `php artisan test` completo en `main`; confirmar 0 fallos y 0 skipped inesperados.
4. Verificación funcional manual (con copia de pruebas o base real con cuidado):
   - Login `ADMIN` y `ALMACEN` (usuario `ALMACEN` temporal en copia si no existe en real).
   - Registrar salida/Merma y consultar `SELECT * FROM REGISTRO WHERE DUAL = ?` comparando columnas/signos/`DETALLE` con `documentos/salidas.xlsx`.
   - Registrar traslado y comparar las 3 filas con `documentos/traslados.xlsx`.
   - Confirmar que `CUENTAS.CANTIDAD` y `MONTO` se actualizaron por triggers.
   - Confirmar que `ALMACEN` no puede entrar a `/cuentas`, `/registros`, `/estado` (403) y puede usar sus módulos.

### Fase 4 (2:30–2:45) — Entrega
- Revisar `git status` y que no se commiteen `.env`, `vendor`, `node_modules`, `storage/firebird`, `documentos/` (si no corresponde).
- Actualizar `README.md`/`AGENTS.md` con comandos y credenciales de prueba sin secretos reales si aplica.
- Subir enlace del repositorio Git al docente / preparar entrega USB.
- Anotar en el Word la justificación de arquitectura (Laravel MVC + capa de servicios, cifrado legacy aislado, transacciones Firebird corregidas) y notas de compatibilidad.

---

## 6. Checklist de aceptación (contra el Word)

- [ ] Login con usuarios reales de `FBUSERSV4` usando `cifrado.pas`; sin bcrypt ni tabla `users`.
- [ ] `ADMIN` accede a todo; `ALMACEN` solo almacén, traslados y ajuste de stock; otros roles rechazados.
- [ ] Existe formulario web responsive de salidas y entradas usable en móvil/tablet, con N° Doc/Fecha/Turno/Detalle Mov./glosa y múltiples líneas.
- [ ] Existe formulario de traslados con almacén/producto origen y destino, cantidades y fecha.
- [ ] Búsqueda de productos por `;` y por almacén; no falla por truncamiento de columnas Firebird.
- [ ] `INSERT` de salida/Merma y traslado replican columnas, signos, cuentas, `DUAL`, `TIPO_SESION`, `NICK`, `DETALLE`, `CANTIDAD`, `MONTO` de los Excel legacy.
- [ ] `REGISTRO.FECHADETALLE`/`UNIDADPRODUCTO` no se insertan manualmente; stock/saldo actualizado por triggers.
- [ ] Escrituras transaccionales con rollback probado y `WITH LOCK` en productos.
- [ ] No hay redirecciones/enlaces a `/registros` que rompan al rol `ALMACEN`.
- [ ] Suite completa (`Unit`, `Feature`, `Integration`) en verde contra `STORE_PRUEBAS.FDB`.
- [ ] Justificación de arquitectura y enlace Git/USB listos para entrega.

---

## 7. Riesgos y mitigaciones rápidas

| Riesgo | Mitigación |
|---|---|
| Ambigüedad de campos/formatos entre personas | Congelar sección 2 antes de codificar; cambios de contrato se avisan y actualizan ambos lados. |
| Persona 2 bloqueada esperando rutas | Persona 1 entrega rutas+variables stub en Fase 0; Persona 2 empieza por CSS/layout/modal. |
| Pruebas de integración omitidas por falta de copia | Crear `STORE_PRUEBAS.FDB` en setup y revisar que Integration muestre pruebas ejecutadas, no skipped. |
| `pdo_firebird` rollback no funciona | Mantener `FirebirdConnection` y usar siempre `connection('firebird')->transaction()`; test `FirebirdTransaccionesTest`. |
| Error 403 del rol `ALMACEN` tras registrar | Redirigir a la pantalla del módulo con flash `exito`; no devolver `registros.show` a `ALMACEN`. |
| Romper compatibilidad con pruebas existentes | Mantener alias/valores por defecto en payloads (`usuario`, `items`) y ejecutar suite antes de cada merge. |
| Conflictos de merge en `main` | Ramas cortas, pull --rebase diario, `routes/web.php` solo Persona 1, integración en Fase 3. |
| Firebird string truncation / charset | `DB_CHARSET=UTF8`; validar largos `PRODUCTO=18`, `LINK=32`; usar `CONTAINING`. |

---

## 8. Prompts sugeridos para cada agente

**Persona 1 — Jose (`feature-jose`, backend):**
> Estás en la rama `feature-jose`. Lee `PLAN_TRABAJO.md`, `README.md` y `documentos/`. Ejecuta solo las tareas de Persona 1 (backend/BD/pruebas) desde la Fase 0. Respeta estrictamente el contrato de la sección 2. No modifiques `resources/views/`, `public/css/`, `resources/css/` ni `resources/js/`. No toques `.env` ni subas `documentos/`, `vendor/`, `node_modules/` o `storage/firebird/`. Al terminar cada fase corre Unit/Feature, haz push de `feature-jose` y avisa qué commit quedó en `main` para que Persona 2 lo integre en `feature-ivan`.

**Persona 2 — Iván (`feature-ivan`, frontend):**
> Estás en la rama `feature-ivan`. Lee `PLAN_TRABAJO.md` y `public/css/app.css`. Ejecuta solo las tareas de Persona 2 (vistas Blade, responsive, modal buscador, formularios) desde la Fase 1, después de hacer `git fetch origin && git rebase origin/main` (o merge del commit de contrato que Persona 1 haya publicado desde `feature-jose`). No modifiques `app/`, `config/`, `routes/web.php`, `tests/` ni `.env`. Usa exactamente las rutas, nombres de campo y variables de la sección 2. Al terminar, prueba y haz push de `feature-ivan` para la integración final a `main`.
