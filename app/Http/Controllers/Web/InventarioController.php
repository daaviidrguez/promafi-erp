<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\InventarioMovimiento;
use App\Models\Producto;
use App\Services\PDFService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventarioController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->get('search');
        $bajoStock = $request->boolean('bajo_stock');
        $query = Producto::where('controla_inventario', true)
            ->when($search, fn ($q) => $q->buscar($search))
            ->orderBy('nombre');
        if ($bajoStock) {
            $query->bajoStock();
        }
        $productos = $query->paginate(20);
        return view('inventario.index', compact('productos', 'search', 'bajoStock'));
    }

    public function showMovimiento(InventarioMovimiento $movimiento)
    {
        $movimiento->load([
            'producto',
            'usuario',
            'factura',
            'remision',
            'ordenCompra',
            'facturaCompra',
            'reversoDe',
            'reverso',
        ]);

        return view('inventario.show-movimiento', compact('movimiento'));
    }

    /**
     * Reversa una entrada/salida manual: crea movimiento opuesto y ajusta stock (y promedio si aplica).
     */
    public function reversarMovimiento(Request $request, InventarioMovimiento $movimiento)
    {
        $validated = $request->validate([
            'motivo' => 'nullable|string|max:400',
        ]);

        try {
            $reverso = $movimiento->reversarManual(
                auth()->id(),
                $validated['motivo'] ?? null
            );

            return redirect()
                ->route('inventario.movimiento.show', $reverso->id)
                ->with('success', 'Movimiento revertido. Se registró ' . ($reverso->folio ?? 'la reversa') . '.');
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function buscarProductos(Request $request)
    {
        $search = trim((string) $request->get('q', ''));
        if (strlen($search) < 2) {
            return response()->json([]);
        }

        $productos = Producto::activos()
            ->where('controla_inventario', true)
            ->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('codigo', 'like', "%{$search}%");
            })
            ->orderBy('nombre')
            ->limit(10)
            ->get(['id', 'codigo', 'nombre', 'stock', 'costo', 'costo_promedio']);

        return response()->json($productos->map(fn ($p) => [
            'id' => $p->id,
            'codigo' => $p->codigo,
            'nombre' => $p->nombre,
            'stock' => (float) $p->stock,
            'costo' => (float) ($p->costo ?? 0),
            'costo_promedio' => InventarioMovimiento::costoValuacionProducto($p),
        ]));
    }

    public function movimientos(Request $request)
    {
        $productoId = $request->get('producto_id');
        $tipo = $request->get('tipo');
        $query = InventarioMovimiento::with([
                'producto',
                'usuario',
                'factura',
                'remision',
                'ordenCompra',
                'facturaCompra',
                'reverso',
                'reversoDe',
            ])
            ->when($productoId, fn ($q) => $q->where('producto_id', $productoId))
            ->when($tipo, fn ($q) => $q->where('tipo', $tipo))
            ->orderByDesc('created_at');
        $movimientos = $query->paginate(25);
        $productoSeleccionado = $productoId
            ? Producto::where('controla_inventario', true)->find($productoId)
            : null;

        return view('inventario.movimientos', compact('movimientos', 'productoId', 'tipo', 'productoSeleccionado'));
    }

    public function createMovimiento(Request $request)
    {
        $productoId = old('producto_id', $request->get('producto_id'));
        $productoSeleccionado = $productoId
            ? Producto::where('controla_inventario', true)->find($productoId)
            : null;

        return view('inventario.create-movimiento', compact('productoId', 'productoSeleccionado'));
    }

    public function storeMovimiento(Request $request)
    {
        $validated = $request->validate([
            'producto_id' => 'required|exists:productos,id',
            'tipo' => 'required|in:entrada_manual,salida_manual',
            'cantidad' => 'required|numeric|min:0.01',
            'costo_unitario' => [
                Rule::requiredIf(fn () => $request->input('tipo') === 'entrada_manual'),
                'nullable',
                'numeric',
                'min:0',
            ],
            'observaciones' => 'nullable|string|max:500',
        ], [
            'costo_unitario.required' => 'El costo unitario es obligatorio en entradas manuales.',
        ]);

        $producto = Producto::findOrFail($validated['producto_id']);
        if (! $producto->puedeUsarseEnOperaciones()) {
            return back()->withInput()->with('error', $producto->mensajeNoOperable());
        }
        if (!$producto->controla_inventario) {
            return back()->with('error', 'El producto no controla inventario');
        }

        $costoUnitario = null;
        if ($validated['tipo'] === 'entrada_manual') {
            $costoUnitario = (float) $validated['costo_unitario'];
        }

        try {
            InventarioMovimiento::registrar(
                $producto,
                $validated['tipo'],
                (float) $validated['cantidad'],
                auth()->id(),
                null,
                null,
                null,
                null,
                $validated['observaciones'] ?? null,
                null,
                $costoUnitario
            );
            $mensaje = $validated['tipo'] === 'entrada_manual'
                ? 'Entrada de inventario registrada. Se actualizó el costo promedio.'
                : 'Salida de inventario registrada';
            return redirect()->route('inventario.movimientos')->with('success', $mensaje);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function showProducto(Producto $producto)
    {
        if (!$producto->controla_inventario) {
            return redirect()->route('inventario.index')->with('error', 'El producto no controla inventario');
        }
        $producto->load('categoria');
        $movimientos = $producto->movimientos()
            ->with(['usuario', 'factura', 'remision', 'ordenCompra', 'facturaCompra', 'reverso', 'reversoDe'])
            ->paginate(20);
        return view('inventario.show-producto', compact('producto', 'movimientos'));
    }

    /**
     * Kardex: formulario de búsqueda por producto y rango de fechas; opcionalmente muestra resultados.
     */
    public function kardex(Request $request)
    {
        $productoId = $request->get('producto_id');
        $fechaDesde = $request->get('fecha_desde');
        $fechaHasta = $request->get('fecha_hasta');

        $producto = null;
        $movimientos = collect();
        $saldoInicial = 0.0;

        if ($productoId && $fechaDesde && $fechaHasta) {
            $producto = Producto::where('controla_inventario', true)->find($productoId);
            if (!$producto) {
                return redirect()->route('inventario.kardex')->with('error', 'Producto no encontrado o no controla inventario');
            }
            $desde = Carbon::parse($fechaDesde)->startOfDay();
            $hasta = Carbon::parse($fechaHasta)->endOfDay();
            $movimientos = InventarioMovimiento::where('producto_id', $producto->id)
                ->whereBetween('created_at', [$desde, $hasta])
                ->with(['usuario', 'factura', 'remision', 'ordenCompra', 'facturaCompra'])
                ->orderBy('created_at')
                ->get();
            if ($movimientos->isNotEmpty()) {
                $saldoInicial = (float) $movimientos->first()->stock_anterior;
            } else {
                $ultimoAntes = InventarioMovimiento::where('producto_id', $producto->id)
                    ->where('created_at', '<', $desde)
                    ->orderByDesc('created_at')
                    ->first();
                $saldoInicial = $ultimoAntes ? (float) $ultimoAntes->stock_resultante : (float) 0;
            }
        }

        $productoSeleccionado = $producto ?? ($productoId
            ? Producto::where('controla_inventario', true)->find($productoId)
            : null);

        return view('inventario.kardex', compact('producto', 'movimientos', 'saldoInicial', 'fechaDesde', 'fechaHasta', 'productoId', 'productoSeleccionado'));
    }

    /**
     * Descargar Kardex en PDF.
     */
    public function descargarKardexPdf(Request $request)
    {
        $request->validate([
            'producto_id' => 'required|exists:productos,id',
            'fecha_desde' => 'required|date',
            'fecha_hasta' => 'required|date|after_or_equal:fecha_desde',
        ]);
        $producto = Producto::where('controla_inventario', true)->findOrFail($request->producto_id);
        $fechaDesde = Carbon::parse($request->fecha_desde)->startOfDay();
        $fechaHasta = Carbon::parse($request->fecha_hasta)->endOfDay();
        $movimientos = InventarioMovimiento::where('producto_id', $producto->id)
            ->whereBetween('created_at', [$fechaDesde, $fechaHasta])
            ->with(['usuario', 'factura', 'remision', 'ordenCompra', 'facturaCompra'])
            ->orderBy('created_at')
            ->get();
        $saldoInicial = 0.0;
        if ($movimientos->isNotEmpty()) {
            $saldoInicial = (float) $movimientos->first()->stock_anterior;
        } else {
            $ultimoAntes = InventarioMovimiento::where('producto_id', $producto->id)
                ->where('created_at', '<', $fechaDesde)
                ->orderByDesc('created_at')
                ->first();
            $saldoInicial = $ultimoAntes ? (float) $ultimoAntes->stock_resultante : 0;
        }

        $pdfPath = app(PDFService::class)->generarKardexPDF($producto, $movimientos, $fechaDesde, $fechaHasta, $saldoInicial);
        $filename = 'Kardex_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $producto->codigo) . '_' . $fechaDesde->format('Y-m-d') . '_' . $fechaHasta->format('Y-m-d') . '.pdf';
        return response()->download(storage_path('app/' . $pdfPath), $filename);
    }
}
