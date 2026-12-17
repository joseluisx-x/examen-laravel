<?php

namespace App\Http\Controllers;

use App\Models\Cuenta;
use App\Models\LegacyUser;
use App\Services\Almacen\LineasMovimiento;
use App\Services\Almacen\RegistrarTraslado;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class TrasladoController extends Controller
{
    public function create(): View
    {
        $almacenes = Cuenta::query()
            ->select(['NOREG', 'LINK', 'DETALLE'])
            ->where('ULINK', config('inventario.traslado.cuenta_almacenes'))
            ->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
            ->orderBy('DETALLE')
            ->get();

        return view('traslados.create', [
            'almacenes' => $almacenes,
            'hoy' => now()->toDateString(),
        ]);
    }

    /** Búsqueda de productos dentro de un almacén (JSON). */
    public function productos(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['required', 'string', 'max:100'],
            'almacen' => ['required', 'string', 'max:32'],
        ]);

        $productos = Cuenta::query()
            ->select(['NOREG', 'LINK', 'ULINK', 'DETALLE', 'PRODUCTO', 'UNIDAD', 'CANTIDAD', 'PC', 'PV', 'PU'])
            ->where('ULINK', $datos['almacen'])
            ->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
            ->buscar($datos['q'])
            ->orderBy('DETALLE')
            ->limit(30)
            ->get()
            ->map(fn (Cuenta $c) => [
                'noreg' => $c->NOREG,
                'link' => $c->LINK,
                'producto' => $c->PRODUCTO ?: $c->LINK,
                'codigo' => $c->PRODUCTO ?: $c->LINK,
                'detalle' => $c->DETALLE,
                'descripcion' => $c->DETALLE,
                'unidad' => $c->UNIDAD,
                'cantidad' => LineasMovimiento::texto((string) $c->CANTIDAD),
                'stock' => (float) $c->CANTIDAD,
                'costo' => (float) $c->PC,
                'pc' => (float) $c->PC,
                'pv' => (float) $c->PV,
                'pu' => (float) $c->PU,
                'precio' => (float) $c->PU,
                'almacen' => trim((string) $c->ULINK),
            ]);

        return response()->json($productos);
    }

    public function store(Request $request, RegistrarTraslado $trasladar): RedirectResponse
    {
        $datos = $request->validate([
            'origen' => ['required', 'integer', 'min:1'],
            'destino' => ['required', 'integer', 'min:1', 'different:origen'],
            'cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'origen.required' => 'Selecciona el producto de origen.',
            'destino.required' => 'Selecciona el producto de destino.',
            'destino.different' => 'El producto de destino debe ser diferente al de origen.',
            'cantidad.required' => 'Ingresa la cantidad a trasladar.',
            'cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'cantidad.decimal' => 'La cantidad admite hasta 4 decimales.',
        ]);

        try {
            $resultado = $trasladar->ejecutar(
                (int) $datos['origen'],
                (int) $datos['destino'],
                (string) $datos['cantidad'],
                $request->user()->username,
                ! empty($datos['fecha']) ? Carbon::parse($datos['fecha']) : null,
            );
        } catch (QueryException $e) {
            if (preg_match('/lock conflict|deadlock|update conflicts/i', $e->getMessage())) {
                return back()->withInput()->withErrors([
                    'cantidad' => 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.',
                ]);
            }

            throw $e;
        }

        // Registros es solo ADMIN: ALMACEN se queda en el formulario con el aviso de éxito.
        $autenticado = $request->user();

        if ($autenticado instanceof LegacyUser && $autenticado->esAdmin()) {
            return redirect()
                ->route('registros.show', $resultado['dual'])
                ->with('exito', 'Traslado registrado.');
        }

        return redirect()
            ->route('traslados.create')
            ->with('exito', 'Traslado registrado.');
    }
}
