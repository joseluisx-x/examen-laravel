@extends('layouts.app')

@section('titulo', 'Movimiento de almacén')

@section('contenido')
    @php
        $almacenes = $almacenes ?? collect([(object) ['LINK' => (string) config('inventario.ajuste.cuenta_stock'), 'DETALLE' => 'Market Campo Verde']]);
        $hoy = $hoy ?? now()->toDateString();
        $itemsOld = array_values(old('items', []));
        $tipoOld = old('tipo', 'salida');
        $motivoOld = old('motivo', 'salida');
        $glosaOld = old('glosa', 'POR CONTEO EN PRODUCTOS');
        $turnoOld = (string) old('turno', '0');
        $prefijoOld = match ($tipoOld) {
            'entrada' => 'Entrada',
            'sobrante' => 'Sobrante',
            default => $motivoOld === 'merma' ? 'Merma' : 'Salida',
        };
    @endphp

    <h1>Nuevo movimiento de almacén</h1>
    <p class="suave">
        Se graba en REGISTRO con la fecha del documento, igual que el sistema actual.
        @if (auth()->user()->esAdmin())
            <a href="{{ route('registros.index', ['sesion' => 3]) }}">Ver movimientos de almacén</a>
        @endif
    </p>

    <form method="post" action="{{ route('almacen.store') }}" id="form-almacen">
        @csrf

        <fieldset class="opciones">
            <legend>Tipo de movimiento</legend>
            @foreach ($tipos as $tipo)
                <label>
                    <input type="radio" name="tipo" value="{{ $tipo->value }}" required
                           @checked(old('tipo', 'salida') === $tipo->value)>
                    {{ $tipo->etiqueta() }}
                </label>
            @endforeach
        </fieldset>

        <div class="form-grid">
            <label class="campo">Usuario responsable
                <input type="text" name="usuario" value="{{ old('usuario', $usuario) }}" maxlength="32" required
                       autocomplete="username" autocapitalize="characters">
            </label>

            <label class="campo">N° Doc
                <input type="text" name="nro_doc" value="{{ old('nro_doc') }}" maxlength="16"
                       inputmode="numeric" autocomplete="off" placeholder="123456">
            </label>

            <label class="campo">Fecha
                <input type="date" name="fecha" value="{{ old('fecha', $hoy) }}" required>
            </label>

            <label class="campo">Turno
                <select name="turno">
                    @foreach (['0' => 'Mañana', '1' => 'Tarde', '2' => 'Noche'] as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected($turnoOld === (string) $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </label>

            <label class="campo">Detalle Mov.
                <select name="motivo">
                    <option value="salida" @selected($motivoOld === 'salida')>Salida</option>
                    <option value="merma" @selected($motivoOld === 'merma')>Merma</option>
                </select>
            </label>

            <label class="campo">Glosa / detalle
                <input type="text" name="glosa" value="{{ old('glosa', $glosaOld) }}" maxlength="100"
                       placeholder="POR CONTEO EN PRODUCTOS">
            </label>
        </div>

        <div class="panel agregar-producto">
            <div class="fila-ajuste">
                <button type="button" class="boton secundario" id="abrir-buscador-almacen">Buscar producto</button>
                <div class="producto-elegido" id="producto-elegido">Ningún producto seleccionado.</div>
            </div>
            <div class="fila-ajuste">
                <label class="campo">Cantidad
                    <input type="number" id="cantidad-agregar" min="0.0001" step="any"
                           inputmode="decimal" value="1">
                </label>
                <button type="button" class="boton" id="agregar-item">Agregar</button>
            </div>
        </div>

        <div class="tabla-scroll">
            <table class="tabla-tarjetas items">
                <thead>
                <tr>
                    <th>Código</th>
                    <th>Movimiento</th>
                    <th class="num">Cantidad</th>
                    <th>Producto</th>
                    <th class="num">PU</th>
                    <th class="num">Sub_Total</th>
                    <th></th>
                </tr>
                </thead>
                <tbody id="items">
                @foreach ($itemsOld as $i => $item)
                    @php
                        $noreg = $item['producto'] ?? '';
                        $detalleProducto = $item['detalle'] ?? ('Producto '.$noreg);
                        $codigoProducto = $item['codigo'] ?? (string) $noreg;
                        $puProducto = $item['pu'] ?? '';
                        $cantidadProducto = $item['cantidad'] ?? '';
                    @endphp
                    <tr data-noreg="{{ $noreg }}" data-pu="{{ $puProducto }}">
                        <td data-titulo="Código">{{ $codigoProducto }}</td>
                        <td data-titulo="Movimiento">
                            <span data-movimiento>{{ $prefijoOld }} {{ $glosaOld }}</span>
                        </td>
                        <td data-titulo="Cantidad" class="num">
                            <input type="hidden" name="items[{{ $i }}][producto]" value="{{ $noreg }}">
                            <input type="hidden" name="items[{{ $i }}][detalle]" value="{{ $detalleProducto }}">
                            <input type="hidden" name="items[{{ $i }}][codigo]" value="{{ $codigoProducto }}">
                            <input type="hidden" name="items[{{ $i }}][pu]" value="{{ $puProducto }}">
                            <input type="number" name="items[{{ $i }}][cantidad]" value="{{ $cantidadProducto }}"
                                   min="0.0001" step="any" inputmode="decimal" required>
                        </td>
                        <td class="principal" data-titulo="Producto">{{ $detalleProducto }}</td>
                        <td class="num" data-titulo="PU">{{ $puProducto }}</td>
                        <td class="num" data-titulo="Sub_Total" data-subtotal></td>
                        <td><button type="button" class="quitar" aria-label="Quitar">✕</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="vacio" id="sin-items" @if ($itemsOld) hidden @endif>Busca y agrega productos.</div>
        </div>

        <div class="totales">
            <span class="suave">Total en Documento</span>
            <strong id="total-documento">0</strong>
        </div>

        <div class="acciones">
            <button class="boton" type="submit">Registrar movimiento</button>
            <a class="boton secundario" href="{{ route('almacen.create') }}">Limpiar</a>
        </div>
    </form>

    @include('partials.buscador-productos', [
        'id' => 'buscador-almacen',
        'url' => route('almacen.buscar'),
        'titulo' => 'Buscar producto',
        'almacenes' => $almacenes,
    ])

    <script>
    (() => {
        const form = document.getElementById('form-almacen');
        const modal = document.getElementById('buscador-almacen');
        const cuerpo = document.getElementById('items');
        const vacio = document.getElementById('sin-items');
        const totalTxt = document.getElementById('total-documento');
        const elegidoTxt = document.getElementById('producto-elegido');
        const cantidadAgregar = document.getElementById('cantidad-agregar');
        const motivoSelect = form.querySelector('select[name="motivo"]');
        const glosaInput = form.querySelector('input[name="glosa"]');
        const almacenSelect = modal.querySelector('[data-almacen]');

        let contador = cuerpo.rows.length;
        let seleccionado = null;

        const formato = n => Number(n || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 4 });
        const formatoCantidad = n => Number(n || 0).toLocaleString('es-PE', { maximumFractionDigits: 4 });
        const precioUnitario = p => p.pu ?? p.precio ?? p.pc ?? p.costo ?? 0;

        function movimientoTexto() {
            const tipo = form.querySelector('input[name="tipo"]:checked')?.value || 'salida';
            let prefijo = 'Salida';
            if (tipo === 'entrada') prefijo = 'Entrada';
            else if (tipo === 'sobrante') prefijo = 'Sobrante';
            else if (motivoSelect.value === 'merma') prefijo = 'Merma';
            const glosa = glosaInput.value.trim();
            return `${prefijo}${glosa ? ' ' + glosa : ''}`;
        }

        function actualizarMovimiento() {
            cuerpo.querySelectorAll('[data-movimiento]').forEach(el => {
                el.textContent = movimientoTexto();
            });
        }

        function actualizarTotales() {
            let total = 0;
            cuerpo.querySelectorAll('tr').forEach(tr => {
                const cantidad = parseFloat(tr.querySelector('input[type="number"]')?.value || '0') || 0;
                const pu = parseFloat(tr.dataset.pu || '0') || 0;
                const subtotal = cantidad * pu;
                const celda = tr.querySelector('[data-subtotal]');
                if (celda) celda.textContent = formato(subtotal);
                total += subtotal;
            });
            totalTxt.textContent = formato(total);
        }

        function actualizarVacio() {
            vacio.hidden = cuerpo.rows.length > 0;
            actualizarTotales();
        }

        function filaDe(noreg) {
            return [...cuerpo.rows].find(tr => tr.dataset.noreg === String(noreg));
        }

        function crearFila(p, cantidad) {
            const i = contador++;
            const tr = cuerpo.insertRow();
            tr.dataset.noreg = p.noreg;
            tr.dataset.pu = precioUnitario(p);

            const codigo = document.createElement('td');
            codigo.dataset.titulo = 'Código';
            codigo.textContent = p.codigo ?? p.producto ?? p.noreg ?? '';
            tr.append(codigo);

            const mov = document.createElement('td');
            mov.dataset.titulo = 'Movimiento';
            const movSpan = document.createElement('span');
            movSpan.dataset.movimiento = '';
            movSpan.textContent = movimientoTexto();
            mov.append(movSpan);
            tr.append(mov);

            const celdaCantidad = document.createElement('td');
            celdaCantidad.className = 'num';
            celdaCantidad.dataset.titulo = 'Cantidad';

            const oculto = (nombre, valor) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `items[${i}][${nombre}]`;
                input.value = valor ?? '';
                return input;
            };

            const inputCantidad = document.createElement('input');
            Object.assign(inputCantidad, {
                type: 'number',
                name: `items[${i}][cantidad]`,
                value: cantidad,
                min: '0.0001',
                step: 'any',
                inputMode: 'decimal',
                required: true,
            });

            celdaCantidad.append(
                oculto('producto', p.noreg),
                oculto('detalle', p.detalle ?? p.descripcion ?? ''),
                oculto('codigo', p.codigo ?? p.producto ?? p.noreg),
                oculto('pu', precioUnitario(p)),
                inputCantidad,
            );
            tr.append(celdaCantidad);

            const producto = document.createElement('td');
            producto.className = 'principal';
            producto.dataset.titulo = 'Producto';
            producto.textContent = p.detalle ?? p.descripcion ?? '';
            tr.append(producto);

            const precio = document.createElement('td');
            precio.className = 'num';
            precio.dataset.titulo = 'PU';
            precio.textContent = formato(precioUnitario(p));
            tr.append(precio);

            const subtotal = document.createElement('td');
            subtotal.className = 'num';
            subtotal.dataset.titulo = 'Sub_Total';
            subtotal.dataset.subtotal = '';
            subtotal.textContent = formato(cantidad * Number(tr.dataset.pu));
            tr.append(subtotal);

            const quitarCelda = document.createElement('td');
            const quitar = document.createElement('button');
            Object.assign(quitar, { type: 'button', className: 'quitar', textContent: '✕' });
            quitar.setAttribute('aria-label', 'Quitar');
            quitarCelda.append(quitar);
            tr.append(quitarCelda);

            actualizarVacio();
        }

        function agregarSeleccionado() {
            if (!seleccionado) {
                modal.abrir({ almacen: almacenSelect?.value });
                return;
            }

            const cantidad = Number(cantidadAgregar.value);
            if (!Number.isFinite(cantidad) || cantidad <= 0) {
                cantidadAgregar.focus();
                return;
            }

            const existente = filaDe(seleccionado.noreg);
            if (existente) {
                const input = existente.querySelector('input[type="number"]');
                input.focus();
                input.select();
                return;
            }

            crearFila(seleccionado, cantidad);
            seleccionado = null;
            elegidoTxt.textContent = 'Ningún producto seleccionado.';
            cantidadAgregar.value = 1;
        }

        modal.addEventListener('seleccionar', e => {
            seleccionado = e.detail;
            elegidoTxt.textContent = `${seleccionado.detalle ?? seleccionado.descripcion} — ${seleccionado.codigo ?? seleccionado.producto ?? ''} · stock ${formatoCantidad(seleccionado.stock ?? seleccionado.cantidad)} ${seleccionado.unidad ?? ''}`;
            cantidadAgregar.focus();
            cantidadAgregar.select();
        });

        document.getElementById('abrir-buscador-almacen').addEventListener('click', () => {
            modal.abrir({ almacen: almacenSelect?.value });
        });

        document.getElementById('agregar-item').addEventListener('click', agregarSeleccionado);

        cuerpo.addEventListener('input', e => {
            if (e.target.matches('input[type="number"]')) actualizarTotales();
        });

        cuerpo.addEventListener('click', e => {
            if (e.target.closest('.quitar')) {
                e.target.closest('tr').remove();
                actualizarVacio();
            }
        });

        motivoSelect.addEventListener('change', actualizarMovimiento);
        glosaInput.addEventListener('input', actualizarMovimiento);

        const opcionMerma = motivoSelect.querySelector('option[value="merma"]');
        const tipos = form.querySelectorAll('input[name="tipo"]');

        function actualizarMotivoPorTipo() {
            const tipo = form.querySelector('input[name="tipo"]:checked')?.value;
            const esSalida = tipo === 'salida';
            if (opcionMerma) opcionMerma.disabled = !esSalida;
            if (!esSalida && motivoSelect.value === 'merma') motivoSelect.value = 'salida';
            actualizarMovimiento();
        }

        tipos.forEach(el => el.addEventListener('change', actualizarMotivoPorTipo));

        form.addEventListener('submit', e => {
            if (!cuerpo.rows.length) {
                e.preventDefault();
                alert('Agrega al menos un producto.');
                modal.abrir({ almacen: almacenSelect?.value });
            }
        });

        actualizarVacio();
        actualizarMotivoPorTipo();
    })();
    </script>
@endsection
