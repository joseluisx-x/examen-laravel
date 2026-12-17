<?php

namespace App\Http\Controllers;

use App\Enums\TipoMovimiento;
use App\Models\Cuenta;
use App\Models\LegacyUser;
use App\Models\Registro;
use App\Services\Almacen\RegistrarMovimiento;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AlmacenController extends Controller
{
    public function create(Request $request): View
    {
        $almacenes = Cuenta::query()
            ->select(['NOREG', 'LINK', 'DETALLE'])
            ->where('ULINK', config('inventario.traslado.cuenta_almacenes'))
            ->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
            ->orderBy('DETALLE')
            ->get();

        return view('almacen.create', [
            'tipos' => TipoMovimiento::cases(),
            'usuario' => $request->session()->get('almacen.usuario', $request->user()->username),
            'almacenes' => $almacenes,
            'hoy' => now()->toDateString(),
        ]);
    }

    /** Búsqueda de productos para el formulario (JSON): por almacén y varios términos (; o ,). */
    public function buscar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['required', 'string', 'max:100'],
            'almacen' => ['nullable', 'string', 'max:32'],
        ]);

        $productos = Cuenta::query()
            ->select(['NOREG', 'DETALLE', 'PRODUCTO', 'LINK', 'ULINK', 'UNIDAD', 'CANTIDAD', 'PC', 'PV', 'PU'])
            ->tipo('productos')
            ->when($datos['almacen'] ?? null, fn ($q) => $q->where('ULINK', $datos['almacen']))
            ->buscar($datos['q'])
            ->orderBy('DETALLE')
            ->limit(30)
            ->get()
            ->map(fn (Cuenta $c) => [
                'noreg' => $c->NOREG,
                'link' => $c->LINK,
                'detalle' => $c->DETALLE,
                'codigo' => $c->PRODUCTO ?: $c->LINK,
                'unidad' => $c->UNIDAD,
                'stock' => (float) $c->CANTIDAD,
                'costo' => (float) $c->PC,
                'pc' => (float) $c->PC,
                'pv' => (float) $c->PV,
                'pu' => (float) $c->PU,
                'almacen' => trim((string) $c->ULINK),
            ]);

        return response()->json($productos);
    }

    public function store(Request $request, RegistrarMovimiento $registrar): RedirectResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::enum(TipoMovimiento::class)],
            'usuario' => ['nullable', 'string', 'max:32', 'regex:/^[\pL\pN._\- ]+$/u'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('inventario.max_productos')],
            'items.*.producto' => ['required', 'integer', 'min:1'],
            'items.*.cantidad' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999'],
            // Campos legacy del formulario de salidas (merma): van dentro del DETALLE, no en NUMOP.
            'nro_doc' => ['nullable', 'string', 'max:16'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'turno' => ['nullable', 'integer', 'in:0,1,2'],
            'glosa' => ['nullable', 'string', 'max:100'],
            'motivo' => ['nullable', 'in:salida,merma'],
        ], [
            'items.required' => 'Agrega al menos un producto.',
            'items.*.cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'items.*.cantidad.decimal' => 'La cantidad admite hasta 4 decimales.',
            'motivo.in' => 'El detalle del movimiento no es válido.',
            'turno.in' => 'El turno no es válido.',
        ]);

        $usuario = trim((string) ($datos['usuario'] ?? '')) !== ''
            ? $datos['usuario']
            : (string) $request->user()->username;

        try {
            $dual = $registrar->ejecutar(
                TipoMovimiento::from($datos['tipo']),
                $datos['items'],
                $usuario,
                ! empty($datos['fecha']) ? Carbon::parse($datos['fecha']) : null,
                [
                    'motivo' => $datos['motivo'] ?? null,
                    'glosa' => $datos['glosa'] ?? null,
                    'nro_doc' => $datos['nro_doc'] ?? null,
                    'turno' => isset($datos['turno']) ? (int) $datos['turno'] : null,
                ],
            );
        } catch (QueryException $e) {
            if (preg_match('/lock conflict|deadlock|update conflicts/i', $e->getMessage())) {
                return back()->withInput()->withErrors([
                    'items' => 'Otro usuario está modificando uno de los productos. Vuelve a intentarlo.',
                ]);
            }

            throw $e;
        }

        $request->session()->put('almacen.usuario', mb_strtoupper(trim($usuario)));

        // Registros es solo ADMIN: ALMACEN se queda en el formulario con el aviso de éxito.
        $autenticado = $request->user();

        if ($autenticado instanceof LegacyUser && $autenticado->esAdmin()) {
            $primera = Registro::where('DUAL', $dual)->min('NOREG');

            return redirect()
                ->route('registros.show', $primera)
                ->with('exito', 'Movimiento de almacén registrado.');
        }

        return redirect()
            ->route('almacen.create')
            ->with('exito', 'Movimiento de almacén registrado.');
    }
}
