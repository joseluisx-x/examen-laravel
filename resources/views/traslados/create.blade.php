@extends('layouts.app')

@section('titulo', 'Traslado de productos')

@section('contenido')
    <h1>Traslado de productos</h1>
    <p class="suave">
        Registra la transferencia de cantidad de un producto a otro dentro de los almacenes.
        Se graba en REGISTRO con el mismo formato que el sistema actual.
        <a href="{{ route('registros.index', ['sesion' => 30]) }}">Ver traslados</a>
    </p>

    <form method="post" action="{{ route('traslados.store') }}" id="form-traslado"
          data-productos="{{ route('traslados.productos') }}">
        @csrf

        <div class="traslado-grid">
            <section class="panel">
                <h2>Almacén / producto origen</h2>
                <label class="campo">Almacén origen
                    <select id="almacen-origen" required>
                        @foreach ($almacenes as $almacen)
                            <option value="{{ $almacen->LINK }}">{{ $almacen->LINK }} {{ $almacen->DETALLE }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="buscador">
                    <input type="search" id="buscar-origen" placeholder="Buscar producto de origen"
                           autocomplete="off" aria-label="Buscar producto de origen">
                    <ul class="resultados" id="resultados-origen" aria-live="polite"></ul>
                </div>
                <p class="seleccionado" id="seleccionado-origen">Ningún producto seleccionado.</p>
                <input type="hidden" name="origen" id="origen" value="{{ old('origen') }}">
            </section>

            <section class="panel">
                <h2>Almacén / producto destino</h2>
                <label class="campo">Almacén destino
                    <select id="almacen-destino" required>
                        @foreach ($almacenes as $almacen)
                            <option value="{{ $almacen->LINK }}">{{ $almacen->LINK }} {{ $almacen->DETALLE }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="buscador">
                    <input type="search" id="buscar-destino" placeholder="Buscar producto de destino"
                           autocomplete="off" aria-label="Buscar producto de destino">
                    <ul class="resultados" id="resultados-destino" aria-live="polite"></ul>
                </div>
                <p class="seleccionado" id="seleccionado-destino">Ningún producto seleccionado.</p>
                <input type="hidden" name="destino" id="destino" value="{{ old('destino') }}">
            </section>
        </div>

        <div class="fila-ajuste">
            <label class="campo">Cantidad
                <input type="number" name="cantidad" value="{{ old('cantidad', 1) }}" min="0.0001" step="any"
                       inputmode="decimal" required>
            </label>
            <label class="campo">Fecha
                <input type="date" name="fecha" value="{{ old('fecha', $hoy) }}" required>
            </label>
        </div>

        <div class="acciones">
            <button class="boton" type="submit">Trasladar</button>
            <a class="boton secundario" href="{{ route('traslados.create') }}">Limpiar</a>
        </div>
    </form>

    <script>
    (() => {
        const form = document.getElementById('form-traslado');
        const formato = n => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 4 });
        const estado = {
            origen: null,
            destino: null,
        };

        function configurar(lado) {
            const almacen = document.getElementById(`almacen-${lado}`);
            const buscador = document.getElementById(`buscar-${lado}`);
            const resultados = document.getElementById(`resultados-${lado}`);
            const seleccionado = document.getElementById(`seleccionado-${lado}`);
            const oculto = document.getElementById(lado);
            let temporizador = null;
            let ultimaLista = [];

            function limpiar() {
                estado[lado] = null;
                oculto.value = '';
                seleccionado.textContent = 'Ningún producto seleccionado.';
            }

            function elegir(p) {
                estado[lado] = p;
                oculto.value = p.noreg;
                seleccionado.textContent = `${p.producto} — ${p.detalle} · stock ${formato(p.cantidad)} ${p.unidad ?? ''}`;
                resultados.replaceChildren();
                buscador.value = '';
                buscador.blur();
            }

            async function buscar() {
                const q = buscador.value.trim();
                if (q.length < 2) { resultados.replaceChildren(); ultimaLista = []; return; }

                const url = `${form.dataset.productos}?q=${encodeURIComponent(q)}&almacen=${encodeURIComponent(almacen.value)}`;
                const respuesta = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!respuesta.ok) return;
                ultimaLista = await respuesta.json();

                resultados.replaceChildren(...ultimaLista.map(p => {
                    const li = document.createElement('li');
                    const boton = document.createElement('button');
                    boton.type = 'button';
                    boton.textContent = `${p.detalle} — ${p.producto} · stock ${formato(p.cantidad)} ${p.unidad ?? ''}`;
                    boton.addEventListener('click', () => elegir(p));
                    li.append(boton);
                    return li;
                }));

                if (!ultimaLista.length) {
                    const li = document.createElement('li');
                    li.className = 'vacio';
                    li.textContent = 'Sin resultados';
                    resultados.append(li);
                }
            }

            buscador.addEventListener('input', () => {
                limpiar();
                clearTimeout(temporizador);
                temporizador = setTimeout(buscar, 250);
            });

            buscador.addEventListener('keydown', async e => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                clearTimeout(temporizador);
                await buscar();
                const q = buscador.value.trim();
                const exacto = ultimaLista.filter(p => p.producto === q);
                if (exacto.length === 1) elegir(exacto[0]);
                else if (ultimaLista.length === 1) elegir(ultimaLista[0]);
            });

            almacen.addEventListener('change', () => {
                limpiar();
                resultados.replaceChildren();
                ultimaLista = [];
            });

            if (oculto.value) {
                seleccionado.textContent = `Producto seleccionado (${oculto.value}) — vuelve a buscarlo si necesitas cambiarlo.`;
            }
        }

        configurar('origen');
        configurar('destino');

        form.addEventListener('submit', e => {
            if (!estado.origen || !estado.destino) {
                e.preventDefault();
                alert('Busca y selecciona el producto de origen y el de destino.');
                return;
            }
            if (estado.origen.noreg === estado.destino.noreg) {
                e.preventDefault();
                alert('El producto de destino debe ser diferente al de origen.');
            }
        });
    })();
    </script>
@endsection
