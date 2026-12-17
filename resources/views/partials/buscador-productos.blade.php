@php
    $modalId = $id ?? 'buscador-productos';
    $modalAlmacenes = $almacenes ?? collect();
    $mostrarAlmacen = $mostrarAlmacen ?? true;
@endphp

<div class="modal-fondo" id="{{ $modalId }}" data-url="{{ $url }}" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="{{ $modalId }}-titulo">
        <div class="modal-cabecera">
            <h2 id="{{ $modalId }}-titulo">{{ $titulo ?? 'Buscar producto' }}</h2>
            <button type="button" class="quitar" data-cerrar aria-label="Cerrar">✕</button>
        </div>

        <div class="modal-cuerpo">
            @if ($mostrarAlmacen)
                <label class="campo">Almacén / Sucursal
                    <select data-almacen>
                        @foreach ($modalAlmacenes as $almacen)
                            <option value="{{ $almacen->LINK }}" @selected(($almacenInicial ?? null) == $almacen->LINK)>
                                {{ $almacen->LINK }} {{ $almacen->DETALLE }}
                            </option>
                        @endforeach
                    </select>
                </label>
            @endif

            <div class="fila-ajuste">
                <button type="button" class="boton" data-buscar>Buscar</button>
                <input type="search" data-q maxlength="100"
                       placeholder="Descripción o código; separa varios con ;"
                       autocomplete="off" aria-label="Buscar producto">
            </div>

            <div class="tabla-scroll lista-ajuste">
                <table class="tabla-tarjetas">
                    <thead>
                    <tr>
                        <th>Descripción</th>
                        <th class="num">PU</th>
                        <th class="num">Stock</th>
                        <th>Unidad</th>
                    </tr>
                    </thead>
                    <tbody data-lista></tbody>
                </table>
                <div class="vacio" data-vacio>Busca un producto por código o descripción.</div>
            </div>
        </div>

        <div class="modal-pie">
            <button type="button" class="boton secundario" data-limpiar>Limpiar</button>
            <button type="button" class="boton" data-aceptar disabled>Aceptar</button>
            <button type="button" class="boton secundario" data-cancelar>Cancelar</button>
        </div>
    </div>
</div>

<script>
(() => {
    const raiz = document.getElementById(@json($modalId));
    if (!raiz) return;

    const url = raiz.dataset.url;
    const almacenSelect = raiz.querySelector('[data-almacen]');
    const q = raiz.querySelector('[data-q]');
    const lista = raiz.querySelector('[data-lista]');
    const vacio = raiz.querySelector('[data-vacio]');
    const aceptar = raiz.querySelector('[data-aceptar]');

    let seleccionado = null;
    let ultimaLista = [];
    let temporizador = null;

    const formato = n => Number(n || 0).toLocaleString('es-PE', { maximumFractionDigits: 4 });

    function actualizarAceptar() {
        aceptar.disabled = !seleccionado;
    }

    function limpiarSeleccion() {
        seleccionado = null;
        actualizarAceptar();
        lista.querySelectorAll('tr').forEach(tr => tr.classList.remove('seleccionada'));
    }

    function pintar(productos) {
        lista.replaceChildren();
        vacio.hidden = productos.length > 0;
        vacio.textContent = productos.length ? '' : 'Sin resultados.';
        limpiarSeleccion();

        productos.forEach(p => {
            const fila = lista.insertRow();
            fila.tabIndex = 0;
            fila.dataset.noreg = p.noreg ?? '';

            const descripcion = document.createElement('td');
            descripcion.className = 'principal';
            descripcion.textContent = p.detalle ?? p.descripcion ?? '';
            fila.append(descripcion);

            const precio = document.createElement('td');
            precio.className = 'num';
            precio.dataset.titulo = 'PU';
            precio.textContent = formato(p.pc ?? p.costo ?? p.pu ?? p.precio ?? 0);
            fila.append(precio);

            const stock = document.createElement('td');
            stock.className = 'num';
            stock.dataset.titulo = 'Stock';
            stock.textContent = formato(p.stock ?? p.cantidad ?? 0);
            fila.append(stock);

            const unidad = document.createElement('td');
            unidad.dataset.titulo = 'Unidad';
            unidad.textContent = p.unidad ?? '';
            fila.append(unidad);

            const elegir = () => {
                seleccionado = p;
                lista.querySelectorAll('tr').forEach(tr => tr.classList.toggle('seleccionada', tr === fila));
                actualizarAceptar();
            };

            fila.addEventListener('click', elegir);
            fila.addEventListener('keydown', e => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    elegir();
                }
            });
            fila.addEventListener('dblclick', () => {
                elegir();
                confirmar();
            });
        });
    }

    async function buscar() {
        const texto = q.value.trim();
        if (!texto) {
            q.focus();
            return;
        }

        vacio.hidden = false;
        vacio.textContent = 'Buscando...';
        lista.replaceChildren();
        limpiarSeleccion();

        const parametros = new URLSearchParams({ q: texto });
        if (almacenSelect && almacenSelect.value) {
            parametros.set('almacen', almacenSelect.value);
        }

        try {
            const respuesta = await fetch(`${url}?${parametros.toString()}`, { headers: { Accept: 'application/json' } });
            if (!respuesta.ok) {
                vacio.hidden = false;
                vacio.textContent = 'No se pudo buscar productos.';
                return;
            }
            ultimaLista = await respuesta.json();
            pintar(ultimaLista);
        } catch {
            vacio.hidden = false;
            vacio.textContent = 'Error de conexión. Inténtalo de nuevo.';
        }
    }

    function abrir(opciones = {}) {
        seleccionado = null;
        actualizarAceptar();
        if (almacenSelect && opciones.almacen) {
            almacenSelect.value = opciones.almacen;
        }
        if (opciones.q !== undefined) {
            q.value = opciones.q;
        } else {
            q.value = '';
        }
        lista.replaceChildren();
        vacio.hidden = false;
        vacio.textContent = 'Busca un producto por código o descripción.';
        raiz.hidden = false;
        document.body.classList.add('modal-abierto');
        setTimeout(() => q.focus(), 0);

        if (opciones.buscar && q.value.trim()) {
            buscar();
        }
    }

    function cerrar() {
        raiz.hidden = true;
        document.body.classList.remove('modal-abierto');
    }

    function confirmar() {
        if (!seleccionado) return;
        raiz.dispatchEvent(new CustomEvent('seleccionar', { detail: seleccionado, bubbles: true }));
        cerrar();
    }

    raiz.abrir = abrir;
    raiz.cerrar = cerrar;

    q.addEventListener('input', () => {
        clearTimeout(temporizador);
        temporizador = setTimeout(buscar, 350);
    });

    q.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(temporizador);
            buscar();
        }
    });

    raiz.querySelector('[data-buscar]').addEventListener('click', () => {
        clearTimeout(temporizador);
        buscar();
    });

    raiz.querySelector('[data-limpiar]').addEventListener('click', () => {
        q.value = '';
        lista.replaceChildren();
        vacio.hidden = false;
        vacio.textContent = 'Busca un producto por código o descripción.';
        limpiarSeleccion();
        q.focus();
    });

    raiz.querySelector('[data-aceptar]').addEventListener('click', confirmar);
    raiz.querySelector('[data-cancelar]').addEventListener('click', cerrar);
    raiz.querySelector('[data-cerrar]').addEventListener('click', cerrar);

    raiz.addEventListener('click', e => {
        if (e.target === raiz) cerrar();
    });

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !raiz.hidden) cerrar();
    });
})();
</script>
