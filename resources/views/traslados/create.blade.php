@extends('layouts.app')

@section('titulo', 'Traslado de productos')

@section('contenido')
    @php
        $almacenes = $almacenes ?? collect([(object) ['LINK' => (string) config('inventario.ajuste.cuenta_stock'), 'DETALLE' => 'Market Campo Verde']]);
        $hoy = $hoy ?? now()->toDateString();
    @endphp

    <h1>Traslado de productos</h1>
    <p class="suave">
        Registra la transferencia de cantidad de un producto a otro dentro de los almacenes.
        Se graba en REGISTRO con el mismo formato que el sistema actual.
        @if (auth()->user()->esAdmin())
            <a href="{{ route('registros.index', ['sesion' => 30]) }}">Ver traslados</a>
        @endif
    </p>

    <form method="post" action="{{ route('traslados.store') }}" id="form-traslado">
        @csrf

        <input type="hidden" name="origen" id="origen" value="{{ old('origen') }}">
        <input type="hidden" name="destino" id="destino" value="{{ old('destino') }}">

        <div class="traslado-grid">
            <section class="panel">
                <h2>Almacén / producto origen</h2>

                <label class="campo">Almacén Origen
                    <select id="almacen-origen" name="almacen_origen">
                        @foreach ($almacenes as $almacen)
                            <option value="{{ $almacen->LINK }}">{{ $almacen->LINK }} {{ $almacen->DETALLE }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="campo">Cuenta Origen
                    <input type="text" id="cuenta-origen" name="cuenta_origen" readonly placeholder="Código de cuenta"
                           value="{{ old('origen') ? 'Producto '.old('origen') : '' }}">
                </label>

                <label class="campo">Producto Origen
                    <input type="text" id="producto-origen" readonly placeholder="Nombre del producto">
                </label>

                <div class="acciones">
                    <button type="button" class="boton secundario" id="abrir-origen">Buscar Producto</button>
                </div>

                <p class="seleccionado" id="seleccionado-origen">Ningún producto seleccionado.</p>

                <label class="campo">Cantidad Origen
                    <input type="number" name="cantidad" id="cantidad-origen" value="{{ old('cantidad', 1) }}"
                           min="0.0001" step="any" inputmode="decimal" required>
                </label>
            </section>

            <section class="panel">
                <h2>Almacén / producto destino</h2>

                <label class="campo">Almacén Destino
                    <select id="almacen-destino" name="almacen_destino">
                        @foreach ($almacenes as $almacen)
                            <option value="{{ $almacen->LINK }}">{{ $almacen->LINK }} {{ $almacen->DETALLE }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="campo">Cuenta Destino
                    <input type="text" id="cuenta-destino" name="cuenta_destino" readonly placeholder="Código de cuenta"
                           value="{{ old('destino') ? 'Producto '.old('destino') : '' }}">
                </label>

                <label class="campo">Producto Destino
                    <input type="text" id="producto-destino" readonly placeholder="Nombre del producto">
                </label>

                <div class="acciones">
                    <button type="button" class="boton secundario" id="abrir-destino">Buscar Producto</button>
                </div>

                <p class="seleccionado" id="seleccionado-destino">Ningún producto seleccionado.</p>

                <label class="campo">Cantidad Destino
                    <input type="number" name="cantidad_destino" id="cantidad-destino" value="{{ old('cantidad', 1) }}"
                           min="0.0001" step="any" inputmode="decimal" required>
                </label>
            </section>
        </div>

        <label class="campo">Fecha
            <input type="date" name="fecha" value="{{ old('fecha', $hoy) }}" required>
        </label>

        <div class="acciones">
            <button class="boton" type="submit">Trasladar</button>
            <a class="boton secundario" href="{{ route('traslados.create') }}">Limpiar</a>
        </div>
    </form>

    @include('partials.buscador-productos', [
        'id' => 'buscador-traslado-origen',
        'url' => route('traslados.productos'),
        'titulo' => 'Buscar producto de origen',
        'almacenes' => $almacenes,
    ])

    @include('partials.buscador-productos', [
        'id' => 'buscador-traslado-destino',
        'url' => route('traslados.productos'),
        'titulo' => 'Buscar producto de destino',
        'almacenes' => $almacenes,
    ])

    <script>
    (() => {
        const form = document.getElementById('form-traslado');
        const formato = n => Number(n || 0).toLocaleString('es-PE', { maximumFractionDigits: 4 });
        const lados = {
            origen: {
                modal: document.getElementById('buscador-traslado-origen'),
                abrir: document.getElementById('abrir-origen'),
                almacen: document.getElementById('almacen-origen'),
                oculto: document.getElementById('origen'),
                cuenta: document.getElementById('cuenta-origen'),
                producto: document.getElementById('producto-origen'),
                seleccionadoTxt: document.getElementById('seleccionado-origen'),
                productoElegido: null,
            },
            destino: {
                modal: document.getElementById('buscador-traslado-destino'),
                abrir: document.getElementById('abrir-destino'),
                almacen: document.getElementById('almacen-destino'),
                oculto: document.getElementById('destino'),
                cuenta: document.getElementById('cuenta-destino'),
                producto: document.getElementById('producto-destino'),
                seleccionadoTxt: document.getElementById('seleccionado-destino'),
                productoElegido: null,
            },
        };

        function aplicar(lado, p) {
            lado.productoElegido = p;
            lado.oculto.value = p.noreg;
            lado.cuenta.value = p.link ?? p.cuenta ?? p.noreg ?? '';
            lado.producto.value = p.detalle ?? p.descripcion ?? '';
            if (p.almacen && [...lado.almacen.options].some(o => o.value === String(p.almacen))) {
                lado.almacen.value = p.almacen;
            }
            lado.seleccionadoTxt.textContent = `${p.detalle ?? p.descripcion} — ${p.codigo ?? p.producto ?? ''} · stock ${formato(p.stock ?? p.cantidad)} ${p.unidad ?? ''}`;
        }

        Object.values(lados).forEach(lado => {
            lado.modal.addEventListener('seleccionar', e => aplicar(lado, e.detail));

            lado.abrir.addEventListener('click', () => {
                lado.modal.abrir({ almacen: lado.almacen.value });
            });

            lado.almacen.addEventListener('change', () => {
                lado.productoElegido = null;
                lado.oculto.value = '';
                lado.cuenta.value = '';
                lado.producto.value = '';
                lado.seleccionadoTxt.textContent = 'Ningún producto seleccionado.';
            });
        });

        const cantidadOrigen = document.getElementById('cantidad-origen');
        const cantidadDestino = document.getElementById('cantidad-destino');

        function sincronizar(origen, destino) {
            origen.addEventListener('input', () => { destino.value = origen.value; });
            destino.addEventListener('input', () => { origen.value = destino.value; });
        }

        sincronizar(cantidadOrigen, cantidadDestino);

        form.addEventListener('submit', e => {
            if (!lados.origen.oculto.value || !lados.destino.oculto.value) {
                e.preventDefault();
                alert('Busca y selecciona el producto de origen y el de destino.');
                return;
            }
            if (lados.origen.oculto.value === lados.destino.oculto.value) {
                e.preventDefault();
                alert('El producto de destino debe ser diferente al de origen.');
                return;
            }
            if (!(Number(cantidadOrigen.value) > 0)) {
                e.preventDefault();
                cantidadOrigen.focus();
            }
        });

        [lados.origen, lados.destino].forEach(lado => {
            if (lado.oculto.value) {
                lado.seleccionadoTxt.textContent = `Producto seleccionado (#${lado.oculto.value}) — vuelve a buscarlo si necesitas cambiarlo.`;
            }
        });
    })();
    </script>
@endsection
