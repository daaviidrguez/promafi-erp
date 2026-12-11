<?php

namespace App\Http\Controllers\Web;

// UBICACIÓN: app/Http/Controllers/Web/FacturaController.php
// REEMPLAZA el contenido actual con este

use App\Helpers\IsrResicoHelper;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\CuentaPorCobrar;
use App\Models\Empresa;
use App\Models\Factura;
use App\Models\FacturaDetalle;
use App\Models\FacturaSoporte;
use App\Models\FacturaImpuesto;
use App\Models\FormaPago;
use App\Models\InventarioMovimiento;
use App\Models\LogisticaEnvio;
use App\Models\LogisticaEnvioHistorial;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Remision;
use App\Models\UsoCfdi;
use App\Services\CancelacionAdministrativaFacturaService;
use App\Services\CancelacionFiscalService;
use App\Services\EstatusCancelacionCfdi;
use App\Services\FacturamaService;
use App\Services\PACServiceInterface;
use App\Services\PDFService;
use App\Services\TimbradoConcurrencyGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FacturaController extends Controller
{
    public function __construct(
        protected PACServiceInterface $pacService,
        protected PDFService $pdfService,
        protected CancelacionFiscalService $cancelacionFiscal
    ) {}

    /**
     * Listado de facturas
     */
    public function index(Request $request)
    {
        $search = $request->get('search');
        $estado = $request->get('estado');

        $query = Factura::query()
            ->paraListado()
            ->with(['cliente:id,nombre,rfc'])
            ->when($search, function ($q) use ($search) {
                \App\Support\ListadoIndex::buscarFactura($q, (string) $search);
            })
            ->when($estado, function ($q) use ($estado) {
                $q->where('estado', $estado);
            });

        [$fechaInicio, $fechaFin, $rangoDefault] = \App\Support\ListadoIndex::aplicarRangoFecha(
            $query,
            $request,
            'fecha_emision'
        );

        $facturas = $query
            ->orderBy('fecha_emision', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('facturas.index', compact(
            'facturas',
            'search',
            'estado',
            'fechaInicio',
            'fechaFin',
            'rangoDefault'
        ));
    }

    /**
     * Listado de facturas para selección en modal (UUID sustituto en cancelación motivo 01,
     * o CFDI a sustituir al crear factura con relación): timbradas y canceladas solo en ERP (pendiente PAC).
     */
    public function listarParaRelacion(Request $request)
    {
        $query = Factura::with('cliente:id,nombre')
            ->whereNotNull('uuid')
            ->where(function ($q) {
                $q->where('estado', 'timbrada')
                    ->orWhere(function ($q2) {
                        $q2->where('estado', 'cancelada')
                            ->where('cancelacion_administrativa', true)
                            ->whereNull('fecha_solicitud_cancelacion')
                            ->where(function ($q3) {
                                $q3->where('codigo_estatus_cancelacion', 'ADM')
                                    ->orWhereNull('codigo_estatus_cancelacion');
                            });
                    });
            })
            ->orderBy('fecha_emision', 'desc')
            ->limit(200);

        if ($request->filled('excluir_id')) {
            $query->where('id', '!=', (int) $request->excluir_id);
        }
        if ($request->filled('cliente_id')) {
            $query->where('cliente_id', (int) $request->cliente_id);
        }
        if ($request->filled('keyword')) {
            $keyword = trim($request->keyword);
            $query->where(function ($q) use ($keyword) {
                $q->where('uuid', 'like', '%'.$keyword.'%')
                    ->orWhere('folio', 'like', '%'.$keyword.'%')
                    ->orWhereHas('cliente', fn ($c) => $c->where('nombre', 'like', '%'.$keyword.'%'));
            });
        }

        $facturas = $query->get(['id', 'uuid', 'serie', 'folio', 'cliente_id', 'fecha_emision', 'total']);

        return response()->json([
            'facturas' => $facturas->map(fn ($f) => [
                'id' => $f->id,
                'uuid' => $f->uuid,
                'serie' => $f->serie,
                'folio' => $f->folio,
                'cliente_nombre' => $f->cliente?->nombre,
                'fecha_emision' => $f->fecha_emision?->format('d/m/Y'),
                'total' => (float) $f->total,
            ]),
        ]);
    }

    /**
     * Formulario crear factura
     */
    public function create(Request $request)
    {
        abort_unless(auth()->user()?->can('facturas.crear'), 403);

        $empresa = Empresa::principal();

        if (! $empresa) {
            return redirect()->route('dashboard')
                ->with('error', 'Debes configurar los datos de la empresa primero');
        }

        $formasPago = $this->catalogoFormasPago();
        $metodosPago = $this->catalogoMetodosPago();
        $usosCfdi = $this->catalogoUsosCfdi();

        $clientePreseleccionado = null;
        if ($request->has('cliente_id')) {
            $clientePreseleccionado = Cliente::query()
                ->find($request->cliente_id, [
                    'id', 'nombre', 'rfc', 'regimen_fiscal', 'tipo_persona',
                    'uso_cfdi_default', 'forma_pago', 'dias_credito',
                ]);
        }

        $remisionId = null;
        $remisionLineasJson = null;
        $observacionesPre = null;
        $ordenCompraPreseleccionado = null;
        if ($request->filled('remision_id')) {
            $prodCols = ['id', 'codigo', 'nombre', 'unidad', 'precio_venta', 'tasa_iva', 'tipo_factor'];
            $rem = Remision::with([
                'detalles.producto' => fn ($q) => $q->select($prodCols),
                'cliente:id,nombre,rfc,regimen_fiscal,tipo_persona,uso_cfdi_default,forma_pago,dias_credito',
                'factura' => fn ($q) => $q->select(\App\Support\CfdiListadoColumnas::facturaRelacion()),
            ])
                ->where('estado', 'entregada')
                ->find($request->remision_id);
            if (! $rem) {
                return redirect()->route('remisiones.index')
                    ->with('error', 'La remisión no está disponible para facturar (debe estar entregada y sin factura activa).');
            }

            if ($rem->factura_id !== null) {
                $facturaActiva = $rem->factura;
                if ($facturaActiva && $facturaActiva->estado === 'borrador') {
                    return redirect()->route('facturas.edit', $facturaActiva->id)
                        ->with('info', 'Esta remisión ya tiene una factura en borrador. Continúe editando ese borrador.');
                }
                if (! $facturaActiva || $facturaActiva->estado !== 'cancelada') {
                    return redirect()->route('remisiones.index', ['estado' => 'entregada'])
                        ->with('error', 'La remisión no está disponible para facturar (la factura vinculada debe estar cancelada o inexistente).');
                }
            }

            foreach ($rem->detalles as $det) {
                if (! $det->producto_id || ! $det->producto) {
                    return redirect()->route('remisiones.show', $rem)
                        ->with('error', 'Para facturar desde remisión, todas las partidas deben tener un producto del catálogo asignado.');
                }
            }
            $remisionId = $rem->id;
            $clientePreseleccionado = $rem->cliente;
            $ordenCompraPreseleccionado = $rem->orden_compra;
            $observacionesPre = 'Documento de origen: Remisión #'.($rem->folio ?? $rem->id);
            $remisionLineasJson = $rem->detalles->map(function ($d) {
                $p = $d->producto;
                $tasa = $d->tasa_iva !== null
                    ? (float) $d->tasa_iva
                    : ((($p?->tipo_factor ?? 'Tasa') === 'Exento') ? 0.0 : (float) ($p?->tasa_iva ?? 0));

                return [
                    'producto_id' => (int) $d->producto_id,
                    'codigo' => (string) ($p?->codigo ?? ''),
                    'descripcion' => (string) $d->descripcion,
                    'cantidad' => (float) $d->cantidad,
                    'valor_unitario' => (float) ($d->precio_unitario ?? $p?->precio_venta ?? 0),
                    'tasa_iva' => $tasa,
                ];
            })->values()->all();
        }

        $folioFactura = $empresa ? $empresa->obtenerSiguienteFolioFacturaCredito() : 'FB-0001';

        return view('facturas.create', compact(
            'empresa',
            'clientePreseleccionado',
            'formasPago',
            'metodosPago',
            'usosCfdi',
            'folioFactura',
            'remisionId',
            'remisionLineasJson',
            'observacionesPre',
            'ordenCompraPreseleccionado',
        ));
    }

    /**
     * Autocomplete de productos para crear/editar factura (sin cargar el catálogo completo).
     * Prefijo en código primero (índice); nombre con LIKE solo para completar el cupo.
     */
    public function buscarProductos(Request $request)
    {
        abort_unless(auth()->user()?->can('facturas.crear'), 403);

        $search = trim((string) $request->get('q', ''));
        if (strlen($search) < 2) {
            return response()->json([]);
        }

        $escaped = addcslashes($search, '%_\\');
        $cols = ['id', 'codigo', 'nombre', 'unidad', 'precio_venta', 'tasa_iva', 'tipo_factor'];
        $porCodigo = Producto::activos()
            ->where('codigo', 'like', $escaped.'%')
            ->limit(10)
            ->get($cols);

        $productos = $porCodigo;
        if ($porCodigo->count() < 10) {
            $resto = Producto::activos()
                ->where(function ($query) use ($escaped) {
                    $query->where('nombre', 'like', '%'.$escaped.'%')
                        ->orWhere('codigo', 'like', '%'.$escaped.'%');
                })
                ->whereNotIn('id', $porCodigo->pluck('id'))
                ->orderBy('nombre')
                ->limit(10 - $porCodigo->count())
                ->get($cols);
            $productos = $porCodigo->concat($resto)->values();
        }

        return response()->json($productos->map(fn (Producto $p) => [
            'id' => $p->id,
            'codigo' => $p->codigo,
            'nombre' => $p->nombre,
            'unidad' => $p->unidad ?? 'PZA',
            'precio_venta' => (float) $p->precio_venta,
            'tasa_iva' => ($p->tipo_factor ?? 'Tasa') === 'Exento' ? 0.0 : (float) $p->tasa_iva,
            'tipo_factor' => $p->tipo_factor ?? 'Tasa',
        ]));
    }

    /**
     * Guardar factura
     */
    public function store(Request $request)
    {
        abort_unless(auth()->user()?->can('facturas.crear'), 403);

        $validated = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'fecha_emision' => 'required|date',
            'forma_pago' => 'required|string|exists:formas_pago,clave',
            'metodo_pago' => 'required|string|exists:metodos_pago,clave',
            'uso_cfdi' => 'required|string|exists:usos_cfdi,clave',
            'observaciones' => 'nullable|string',
            // Puede contener uno o más UUID separados por coma (Relación CFDI tipo 04)
            'uuid_referencia' => 'nullable|string|max:500',
            'tipo_relacion' => 'nullable|string|in:01,02,03,04',
            'productos' => 'required|array|min:1',
            'productos.*.producto_id' => 'nullable|exists:productos,id',
            'productos.*.descripcion' => 'required|string',
            'productos.*.cantidad' => 'required|numeric|min:0.01',
            'productos.*.valor_unitario' => 'required|numeric|min:0',
            'productos.*.descuento' => 'nullable|numeric|min:0',
            'remision_id' => 'nullable|exists:remisiones,id',
            'orden_compra' => 'nullable|string|max:200',
        ]);

        $relacionCfdi = $this->normalizarRelacionCfdi($request, $validated);

        $empresa = Empresa::principal();
        $cliente = Cliente::findOrFail($validated['cliente_id']);

        if (empty($empresa->codigo_postal) || strlen(preg_replace('/\D/', '', $empresa->codigo_postal)) < 5) {
            return back()->withInput()->with('error', 'La empresa debe tener un código postal de 5 dígitos (Configuración → Domicilio Fiscal) para emitir facturas.');
        }
        if (empty($cliente->codigo_postal) || strlen(preg_replace('/\D/', '', $cliente->codigo_postal)) < 5) {
            return back()->withInput()->with('error', 'El cliente debe tener un código postal de 5 dígitos para facturar. Edita el cliente y completa su domicilio fiscal.');
        }
        if (empty($cliente->regimen_fiscal) || ! preg_match('/^\d{3}$/', $cliente->regimen_fiscal)) {
            return back()->withInput()->with('error', 'El cliente debe tener un régimen fiscal (clave de 3 dígitos del SAT). Edita el cliente.');
        }

        DB::beginTransaction();
        try {
            $remisionVincular = null;
            if (! empty($validated['remision_id'])) {
                $remisionVincular = Remision::lockForUpdate()->find($validated['remision_id']);
                if (! $remisionVincular
                    || $remisionVincular->estado !== 'entregada'
                    || (int) $remisionVincular->cliente_id !== (int) $validated['cliente_id']) {
                    throw new \Exception('La remisión no es válida para vincular a esta factura.');
                }

                if ($remisionVincular->factura_id !== null) {
                    $facturaVinculada = Factura::find($remisionVincular->factura_id);
                    if (! $facturaVinculada || $facturaVinculada->estado !== 'cancelada') {
                        throw new \Exception('La remisión no es válida para facturar: la factura vinculada debe estar cancelada.');
                    }
                }
            }

            // Calcular totales
            $subtotal = 0;
            $descuentoTotal = 0;
            $ivaTotal = 0;

            foreach ($validated['productos'] as $prod) {
                $cantidad = $prod['cantidad'];
                $valorUnitario = $prod['valor_unitario'];
                $descuento = $prod['descuento'] ?? 0;

                $importe = $cantidad * $valorUnitario;
                $subtotal += $importe;
                $descuentoTotal += $descuento;

                $producto = isset($prod['producto_id']) ? Producto::find($prod['producto_id']) : null;
                $baseImpuesto = $importe - $descuento;
                if ($producto && $producto->aplicaImpuestoTraslado()) {
                    $ivaTotal += round($baseImpuesto * (float) $producto->tasa_iva, 2);
                }
            }

            // Retención ISR: cuando emisor es PF RESICO y receptor es persona moral (SAT 2026)
            $retencionISR = 0.0;
            if (IsrResicoHelper::aplicaRetencionIsrPm($empresa, $cliente)) {
                $retencionISR = IsrResicoHelper::calcularRetencionIsrPm($subtotal, $descuentoTotal);
            }
            $total = $subtotal - $descuentoTotal + $ivaTotal - $retencionISR;

            $folioReservado = Empresa::reservarFolioFacturaCredito($empresa->id);
            $serie = $folioReservado['serie'];
            $folio = $folioReservado['folio'];

            // Crear factura
            $factura = Factura::create([
                'serie' => $serie,
                'folio' => $folio,
                'tipo_comprobante' => 'I',
                'estado' => 'borrador',
                'cliente_id' => $cliente->id,
                'empresa_id' => $empresa->id,
                'rfc_emisor' => $empresa->rfc,
                'nombre_emisor' => $empresa->razon_social,
                'regimen_fiscal_emisor' => $empresa->regimen_fiscal,
                'rfc_receptor' => $cliente->rfc,
                'nombre_receptor' => $cliente->nombre,
                'uso_cfdi' => $validated['uso_cfdi'],
                'regimen_fiscal_receptor' => $cliente->regimen_fiscal,
                'domicilio_fiscal_receptor' => $cliente->codigo_postal,
                'lugar_expedicion' => $empresa->codigo_postal,
                'fecha_emision' => $validated['fecha_emision'],
                'forma_pago' => $validated['forma_pago'],
                'metodo_pago' => $validated['metodo_pago'],
                'moneda' => 'MXN',
                'tipo_cambio' => 1,
                'subtotal' => $subtotal,
                'descuento' => $descuentoTotal,
                'total' => $total,
                'observaciones' => $validated['observaciones'],
                'uuid_referencia' => $relacionCfdi['uuid_referencia'],
                'tipo_relacion' => $relacionCfdi['tipo_relacion'],
                'usuario_id' => auth()->id(),
                'orden_compra' => $validated['orden_compra'] ?? $remisionVincular?->orden_compra ?? null,
            ]);

            // Base gravable total para prorratear retención ISR
            $baseGravableTotal = max(0.01, $subtotal - $descuentoTotal);

            // Crear detalles e impuestos por línea (datos fiscales del producto)
            foreach ($validated['productos'] as $index => $prod) {
                $producto = isset($prod['producto_id']) ? Producto::find($prod['producto_id']) : null;
                if ($producto && ! $producto->puedeUsarseEnOperaciones()) {
                    throw new \InvalidArgumentException($producto->mensajeNoOperable());
                }
                $objetoImpuesto = $producto ? ($producto->objeto_impuesto ?? '02') : '02';
                $baseImpuesto = $prod['cantidad'] * $prod['valor_unitario'] - ($prod['descuento'] ?? 0);

                $detalle = FacturaDetalle::create([
                    'factura_id' => $factura->id,
                    'producto_id' => $prod['producto_id'] ?? null,
                    'clave_prod_serv' => $producto?->clave_sat ?? '01010101',
                    'clave_unidad' => $producto?->clave_unidad_sat ?? 'H87',
                    'unidad' => $producto?->unidad ?? 'Pieza',
                    'no_identificacion' => $producto?->codigo ?? null,
                    'descripcion' => $prod['descripcion'],
                    'cantidad' => $prod['cantidad'],
                    'valor_unitario' => $prod['valor_unitario'],
                    'importe' => $prod['cantidad'] * $prod['valor_unitario'],
                    'descuento' => $prod['descuento'] ?? 0,
                    'base_impuesto' => $baseImpuesto,
                    'objeto_impuesto' => $objetoImpuesto,
                    'orden' => $index,
                ]);

                // Impuestos traslado (IVA) según datos fiscales del producto
                if ($producto && in_array($objetoImpuesto, ['02', '03'], true)) {
                    $tipoFactor = $producto->tipo_factor ?? 'Tasa';
                    $tasa = (float) ($producto->tasa_iva ?? 0);
                    FacturaImpuesto::create([
                        'factura_detalle_id' => $detalle->id,
                        'tipo' => 'traslado',
                        'impuesto' => $producto->tipo_impuesto ?? '002',
                        'tipo_factor' => $tipoFactor,
                        'tasa_o_cuota' => $tipoFactor === 'Tasa' ? $tasa : null,
                        'base' => $baseImpuesto,
                        'importe' => $tipoFactor === 'Tasa' && $tasa > 0 ? round($baseImpuesto * $tasa, 2) : null,
                    ]);
                }

                // Retención ISR: emisor PF RESICO + receptor PM (SAT 2026, LISR Art. 152)
                if ($retencionISR > 0 && $baseImpuesto > 0) {
                    $retencionLinea = round($retencionISR * ($baseImpuesto / $baseGravableTotal), 2);
                    if ($retencionLinea > 0) {
                        FacturaImpuesto::create([
                            'factura_detalle_id' => $detalle->id,
                            'tipo' => 'retencion',
                            'impuesto' => '001',
                            'tipo_factor' => 'Tasa',
                            'tasa_o_cuota' => config('isr_resico.tasa_retencion_pm_a_resico', 0.0125),
                            'base' => $baseImpuesto,
                            'importe' => $retencionLinea,
                        ]);
                    }
                }
            }

            // Si es a crédito (PPD), crear cuenta por cobrar
            if ($factura->metodo_pago === 'PPD') {
                $fechaVencimiento = now()->addDays($cliente->dias_credito);

                CuentaPorCobrar::create([
                    'factura_id' => $factura->id,
                    'cliente_id' => $cliente->id,
                    'monto_total' => $total,
                    'monto_pagado' => 0,
                    'monto_pendiente' => $total,
                    'fecha_emision' => $validated['fecha_emision'],
                    'fecha_vencimiento' => $fechaVencimiento,
                    'estado' => 'pendiente',
                ]);

                // Actualizar saldo del cliente
                $cliente->actualizarSaldo();
            }

            if ($remisionVincular) {
                // Si existe una factura anterior cancelada, se conserva para trazabilidad.
                if ($remisionVincular->factura_id !== null) {
                    $facturaAnterior = Factura::find($remisionVincular->factura_id);
                    if ($facturaAnterior && $facturaAnterior->estado === 'cancelada') {
                        $update = ['factura_id' => $factura->id];

                        // Solo se preserva una factura cancelada en el campo adicional.
                        if ($remisionVincular->factura_id_cancelada === null) {
                            $update['factura_id_cancelada'] = $remisionVincular->factura_id;
                        }

                        $remisionVincular->update($update);
                    } else {
                        // Por seguridad: el flujo debería impedir llegar aquí.
                        $remisionVincular->update(['factura_id' => $factura->id]);
                    }
                } else {
                    $remisionVincular->update(['factura_id' => $factura->id]);
                }
            }

            DB::commit();

            return redirect()->route('facturas.show', $factura->id)
                ->with('success', 'Factura creada exitosamente');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()
                ->with('error', 'Error al crear factura: '.$e->getMessage());
        }
    }

    /**
     * Ver detalle de factura
     */
    public function show(string $factura)
    {
        // Sin type-hint Eloquent: evita SELECT * del route binding (xml_content/sellos).
        $with = [
            'detalles.impuestos',
            'cuentaPorCobrar',
            'cotizacion:id,folio',
            'usuario:id,name',
            'soporte.usuario:id,name',
        ];

        $facturaModel = Factura::query()
            ->paraShow()
            ->with($with)
            ->findOrFail($factura);

        if ($facturaModel->esBorrador()) {
            $facturaModel->load([
                'detalles.producto:id,clave_sat,clave_unidad_sat,nombre,unidad',
            ]);
        }

        $cargaExpedienteCancelacion = $facturaModel->estado === 'cancelada'
            || (bool) $facturaModel->cancelacion_administrativa
            || $facturaModel->cancelacionesAdministrativas()->exists();

        if ($cargaExpedienteCancelacion) {
            $facturaModel->load([
                'cancelacionAdministrativaUsuario:id,name',
                'cancelacionEventos.user:id,name',
                'cancelacionesAdministrativas.user:id,name',
            ]);
        } else {
            $facturaModel->setRelation('cancelacionEventos', collect());
            $facturaModel->setRelation('cancelacionesAdministrativas', collect());
        }

        $factura = $facturaModel;

        $facturaSustituta = null;
        if (filled($factura->uuid_sustitucion_cancelacion)
            || $factura->estado === 'cancelada'
            || $factura->cancelacion_administrativa) {
            $facturaSustituta = $factura->resolverFacturaSustituta();
        }

        $cancelacionAdminService = app(CancelacionAdministrativaFacturaService::class);
        $puedeCancelarAdmin = false;
        $motivoNoCancelarAdmin = null;
        $mostrarCancelacionAdmin = $factura->estaTimbrada();
        if ($mostrarCancelacionAdmin) {
            $checkCancelarAdmin = $cancelacionAdminService->puedeEjecutar($factura);
            $puedeCancelarAdmin = (bool) $checkCancelarAdmin['ok'];
            $motivoNoCancelarAdmin = $checkCancelarAdmin['mensaje'];
        }

        $puedeReactivarCancelacionAdmin = false;
        $motivoNoReactivarCancelacionAdmin = null;
        if ($factura->cancelacion_administrativa) {
            $checkReactivar = $cancelacionAdminService->puedeReactivar($factura);
            $puedeReactivarCancelacionAdmin = (bool) $checkReactivar['ok'];
            $motivoNoReactivarCancelacionAdmin = $checkReactivar['mensaje'];
        }

        // Sync SAT: solo vía POST sincronizar-clave-sat (no escritura en el GET del show).
        $mensajeSyncSat = null;
        $datosFiscalesBorrador = [
            'puede_sincronizar_desde_catalogo' => false,
            'pendiente_en_catalogo' => false,
            'partidas' => [],
        ];
        if ($factura->esBorrador()) {
            $datosFiscalesBorrador = $factura->diagnosticoDatosFiscalesBorrador();
        }

        $ncBorrador = \App\Models\NotaCredito::query()
            ->where('factura_id', $factura->id)
            ->where('estado', 'borrador')
            ->first(['id', 'serie', 'folio', 'estado', 'factura_id']);

        $complementoBorrador = $factura->cliente_id
            ? \App\Models\ComplementoPago::query()
                ->where('cliente_id', $factura->cliente_id)
                ->where('estado', 'borrador')
                ->first(['id', 'serie', 'folio', 'estado', 'cliente_id'])
            : null;

        $remisionIds = Remision::query()->where('factura_id', $factura->id)->pluck('id');
        $envioIds = LogisticaEnvio::query()
            ->where(function ($q) use ($factura, $remisionIds) {
                $q->where('factura_id', $factura->id);
                if ($remisionIds->isNotEmpty()) {
                    $q->orWhereIn('remision_id', $remisionIds);
                }
            })
            ->pluck('id');
        $historialEnviosFactura = $envioIds->isEmpty()
            ? collect()
            : LogisticaEnvioHistorial::query()
                ->whereIn('logistica_envio_id', $envioIds)
                ->with(['envio:id,folio', 'user:id,name'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

        $complementoCols = \App\Support\CfdiListadoColumnas::complementoRelacionPago();
        $pagosAplicados = \App\Models\DocumentoRelacionadoPago::query()
            ->where('factura_id', $factura->id)
            ->with([
                'pagoRecibido:id,complemento_pago_id,fecha_pago',
                'pagoRecibido.complementoPago' => fn ($q) => $q->select($complementoCols),
            ])
            ->orderBy('parcialidad')
            ->orderBy('id')
            ->get();

        $noCertificadoEmisor = $factura->uuid ? Empresa::principal()?->no_certificado : null;

        return view('facturas.show', compact(
            'factura',
            'facturaSustituta',
            'ncBorrador',
            'complementoBorrador',
            'historialEnviosFactura',
            'pagosAplicados',
            'noCertificadoEmisor',
            'mensajeSyncSat',
            'datosFiscalesBorrador',
            'mostrarCancelacionAdmin',
            'puedeCancelarAdmin',
            'motivoNoCancelarAdmin',
            'puedeReactivarCancelacionAdmin',
            'motivoNoReactivarCancelacionAdmin'
        ));
    }

    /**
     * Sincroniza claves SAT / unidad desde el catálogo hacia partidas provisionales (solo borrador).
     */
    public function sincronizarClaveSat(Factura $factura)
    {
        abort_unless(auth()->user()?->can('facturas.crear') || auth()->user()?->can('facturas.timbrar'), 403);

        if (! $factura->esBorrador()) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'Solo se pueden actualizar claves SAT en facturas en borrador.');
        }

        $actualizados = $factura->sincronizarDatosFiscalesDesdeProductos();

        if ($actualizados > 0) {
            $msg = $actualizados === 1
                ? 'Se actualizó la clave SAT desde el catálogo en 1 partida.'
                : "Se actualizó la clave SAT desde el catálogo en {$actualizados} partidas.";

            return redirect()->route('facturas.show', $factura)->with('success', $msg);
        }

        return redirect()->route('facturas.show', $factura)
            ->with('info', 'No había partidas con clave provisional para actualizar, o el producto en catálogo aún tiene 01010101.');
    }

    /**
     * Formulario editar factura (solo borrador)
     */
    public function edit(string $factura)
    {
        abort_unless(auth()->user()?->can('facturas.crear'), 403);

        // Sin type-hint Eloquent: evita SELECT * (xml_content/sellos). Sync SAT solo vía POST.
        $factura = Factura::query()
            ->paraShow()
            ->with([
                'cliente:id,nombre,rfc,regimen_fiscal,tipo_persona,uso_cfdi_default,forma_pago,dias_credito',
                'detalles.producto:id,codigo,nombre,unidad,tasa_iva,tipo_factor,clave_sat,clave_unidad_sat',
            ])
            ->findOrFail($factura);

        if (! $factura->esBorrador()) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'Solo se pueden editar facturas en borrador.');
        }

        $empresa = Empresa::principal();
        $formasPago = $this->catalogoFormasPago();
        $metodosPago = $this->catalogoMetodosPago();
        $usosCfdi = $this->catalogoUsosCfdi();

        return view('facturas.edit', compact('factura', 'empresa', 'formasPago', 'metodosPago', 'usosCfdi'));
    }

    /**
     * Borrar factura (solo borrador).
     */
    public function destroy(Factura $factura)
    {
        abort_unless(auth()->user()?->can('facturas.crear'), 403);

        if (! $factura->esBorrador()) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'Solo se pueden borrar facturas en borrador.');
        }

        DB::beginTransaction();
        try {
            Remision::where(function ($q) use ($factura) {
                $q->where('factura_id', $factura->id)
                    ->orWhere('factura_id_cancelada', $factura->id);
            })->update([
                'factura_id' => null,
                'factura_id_cancelada' => null,
            ]);
            if ($factura->cuentaPorCobrar) {
                $factura->cuentaPorCobrar->delete();
            }
            foreach ($factura->detalles as $detalle) {
                $detalle->impuestos()->delete();
            }
            $factura->detalles()->delete();
            $factura->forceDelete();

            $empresaId = $factura->empresa_id ?? Empresa::principal()?->id;
            if ($empresaId && $factura->serie !== null && $factura->folio !== null) {
                Empresa::liberarFolioFacturaCredito((int) $empresaId, (string) $factura->serie, (int) $factura->folio);
            }

            DB::commit();

            return redirect()->route('facturas.index')
                ->with('success', 'Factura en borrador eliminada correctamente. El folio '.$factura->folio_completo.' quedó disponible.');
        } catch (\Throwable $e) {
            DB::rollBack();

            return redirect()->route('facturas.show', $factura)
                ->with('error', 'No se pudo eliminar la factura: '.$e->getMessage());
        }
    }

    /**
     * Actualizar factura (solo borrador)
     */
    public function update(Request $request, Factura $factura)
    {
        abort_unless(auth()->user()?->can('facturas.crear'), 403);

        if (! $factura->esBorrador()) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'Solo se pueden editar facturas en borrador.');
        }

        $validated = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'fecha_emision' => 'required|date',
            'forma_pago' => 'required|string|exists:formas_pago,clave',
            'metodo_pago' => 'required|string|exists:metodos_pago,clave',
            'uso_cfdi' => 'required|string|exists:usos_cfdi,clave',
            'observaciones' => 'nullable|string',
            'orden_compra' => 'nullable|string|max:200',
            // Puede contener uno o más UUID separados por coma (Relación CFDI tipo 04)
            'uuid_referencia' => 'nullable|string|max:500',
            'tipo_relacion' => 'nullable|string|in:01,02,03,04',
            'productos' => 'required|array|min:1',
            'productos.*.producto_id' => 'nullable|exists:productos,id',
            'productos.*.descripcion' => 'required|string',
            'productos.*.cantidad' => 'required|numeric|min:0.01',
            'productos.*.valor_unitario' => 'required|numeric|min:0',
            'productos.*.descuento' => 'nullable|numeric|min:0',
        ]);

        $relacionCfdi = $this->normalizarRelacionCfdi($request, $validated);

        $empresa = Empresa::principal();
        $cliente = Cliente::findOrFail($validated['cliente_id']);

        if (empty($empresa->codigo_postal) || strlen(preg_replace('/\D/', '', $empresa->codigo_postal)) < 5) {
            return back()->withInput()->with('error', 'La empresa debe tener un código postal de 5 dígitos.');
        }
        if (empty($cliente->codigo_postal) || strlen(preg_replace('/\D/', '', $cliente->codigo_postal)) < 5) {
            return back()->withInput()->with('error', 'El cliente debe tener un código postal de 5 dígitos.');
        }
        if (empty($cliente->regimen_fiscal) || ! preg_match('/^\d{3}$/', $cliente->regimen_fiscal)) {
            return back()->withInput()->with('error', 'El cliente debe tener un régimen fiscal.');
        }

        DB::beginTransaction();
        try {
            $subtotal = 0;
            $descuentoTotal = 0;
            $ivaTotal = 0;

            foreach ($validated['productos'] as $prod) {
                $cantidad = $prod['cantidad'];
                $valorUnitario = $prod['valor_unitario'];
                $descuento = $prod['descuento'] ?? 0;
                $importe = $cantidad * $valorUnitario;
                $subtotal += $importe;
                $descuentoTotal += $descuento;
                $producto = isset($prod['producto_id']) ? Producto::find($prod['producto_id']) : null;
                $baseImpuesto = $importe - $descuento;
                if ($producto && $producto->aplicaImpuestoTraslado()) {
                    $ivaTotal += round($baseImpuesto * (float) $producto->tasa_iva, 2);
                }
            }

            // Retención ISR: cuando emisor es PF RESICO y receptor es persona moral (SAT 2026)
            $retencionISR = 0.0;
            if (IsrResicoHelper::aplicaRetencionIsrPm($empresa, $cliente)) {
                $retencionISR = IsrResicoHelper::calcularRetencionIsrPm($subtotal, $descuentoTotal);
            }
            $total = $subtotal - $descuentoTotal + $ivaTotal - $retencionISR;

            // Base gravable total para prorratear retención ISR
            $baseGravableTotal = max(0.01, $subtotal - $descuentoTotal);

            // Actualizar factura
            $factura->update([
                'cliente_id' => $cliente->id,
                'rfc_receptor' => $cliente->rfc,
                'nombre_receptor' => $cliente->nombre,
                'regimen_fiscal_receptor' => $cliente->regimen_fiscal,
                'domicilio_fiscal_receptor' => $cliente->codigo_postal,
                'uso_cfdi' => $validated['uso_cfdi'],
                'forma_pago' => $validated['forma_pago'],
                'metodo_pago' => $validated['metodo_pago'],
                'fecha_emision' => $validated['fecha_emision'],
                'subtotal' => $subtotal,
                'descuento' => $descuentoTotal,
                'total' => $total,
                'observaciones' => $validated['observaciones'],
                'orden_compra' => $validated['orden_compra'] ?? $factura->orden_compra,
                'uuid_referencia' => $relacionCfdi['uuid_referencia'],
                'tipo_relacion' => $relacionCfdi['tipo_relacion'],
            ]);

            // Permite conservar partidas ya ligadas aunque el producto se haya inhabilitado después.
            $productoIdsPrevios = $factura->detalles
                ->pluck('producto_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            // Eliminar detalles e impuestos anteriores
            foreach ($factura->detalles as $d) {
                $d->impuestos()->delete();
            }
            $factura->detalles()->delete();

            // Crear nuevos detalles e impuestos
            foreach ($validated['productos'] as $index => $prod) {
                $producto = isset($prod['producto_id']) ? Producto::find($prod['producto_id']) : null;
                if ($producto
                    && ! $producto->puedeUsarseEnOperaciones()
                    && ! in_array((int) $producto->id, $productoIdsPrevios, true)
                ) {
                    throw new \InvalidArgumentException($producto->mensajeNoOperable());
                }
                $objetoImpuesto = $producto ? ($producto->objeto_impuesto ?? '02') : '02';
                $baseImpuesto = $prod['cantidad'] * $prod['valor_unitario'] - ($prod['descuento'] ?? 0);

                $detalle = FacturaDetalle::create([
                    'factura_id' => $factura->id,
                    'producto_id' => $prod['producto_id'] ?? null,
                    'clave_prod_serv' => $producto?->clave_sat ?? '01010101',
                    'clave_unidad' => $producto?->clave_unidad_sat ?? 'H87',
                    'unidad' => $producto?->unidad ?? 'Pieza',
                    'no_identificacion' => $producto?->codigo ?? null,
                    'descripcion' => $prod['descripcion'],
                    'cantidad' => $prod['cantidad'],
                    'valor_unitario' => $prod['valor_unitario'],
                    'importe' => $prod['cantidad'] * $prod['valor_unitario'],
                    'descuento' => $prod['descuento'] ?? 0,
                    'base_impuesto' => $baseImpuesto,
                    'objeto_impuesto' => $objetoImpuesto,
                    'orden' => $index,
                ]);

                if ($producto && in_array($objetoImpuesto, ['02', '03'], true)) {
                    $tipoFactor = $producto->tipo_factor ?? 'Tasa';
                    $tasa = (float) ($producto->tasa_iva ?? 0);
                    FacturaImpuesto::create([
                        'factura_detalle_id' => $detalle->id,
                        'tipo' => 'traslado',
                        'impuesto' => $producto->tipo_impuesto ?? '002',
                        'tipo_factor' => $tipoFactor,
                        'tasa_o_cuota' => $tipoFactor === 'Tasa' ? $tasa : null,
                        'base' => $baseImpuesto,
                        'importe' => $tipoFactor === 'Tasa' && $tasa > 0 ? round($baseImpuesto * $tasa, 2) : null,
                    ]);
                }

                // Retención ISR: emisor PF RESICO + receptor PM (SAT 2026)
                if ($retencionISR > 0 && $baseImpuesto > 0) {
                    $retencionLinea = round($retencionISR * ($baseImpuesto / $baseGravableTotal), 2);
                    if ($retencionLinea > 0) {
                        FacturaImpuesto::create([
                            'factura_detalle_id' => $detalle->id,
                            'tipo' => 'retencion',
                            'impuesto' => '001',
                            'tipo_factor' => 'Tasa',
                            'tasa_o_cuota' => config('isr_resico.tasa_retencion_pm_a_resico', 0.0125),
                            'base' => $baseImpuesto,
                            'importe' => $retencionLinea,
                        ]);
                    }
                }
            }

            // Cuenta por cobrar: actualizar o crear/eliminar según método de pago
            $cuentaExistente = $factura->cuentaPorCobrar;
            $nuevoEsCredito = ($validated['metodo_pago'] ?? '') === 'PPD';

            if ($cuentaExistente && ! $nuevoEsCredito) {
                $cuentaExistente->delete();
                $cliente->actualizarSaldo();
            } elseif (! $cuentaExistente && $nuevoEsCredito) {
                $fechaVencimiento = now()->addDays($cliente->dias_credito);
                CuentaPorCobrar::create([
                    'factura_id' => $factura->id,
                    'cliente_id' => $cliente->id,
                    'monto_total' => $total,
                    'monto_pagado' => 0,
                    'monto_pendiente' => $total,
                    'fecha_emision' => $validated['fecha_emision'],
                    'fecha_vencimiento' => $fechaVencimiento,
                    'estado' => 'pendiente',
                ]);
                $cliente->actualizarSaldo();
            } elseif ($cuentaExistente && $nuevoEsCredito) {
                $cuentaExistente->update([
                    'monto_total' => $total,
                    'monto_pendiente' => $total,
                    'fecha_emision' => $validated['fecha_emision'],
                    'fecha_vencimiento' => now()->addDays($cliente->dias_credito),
                ]);
                $cliente->actualizarSaldo();
            }

            DB::commit();

            return redirect()->route('facturas.show', $factura)
                ->with('success', 'Factura actualizada correctamente.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Error al actualizar: '.$e->getMessage());
        }
    }

    /**
     * Timbrar factura
     */
    public function timbrar(Factura $factura)
    {
        abort_unless(auth()->user()?->can('facturas.timbrar'), 403);

        $motivoTimbrar = $factura->motivoNoTimbrar();
        if ($motivoTimbrar !== null) {
            return back()->with('error', $motivoTimbrar);
        }

        $lock = TimbradoConcurrencyGuard::acquire('factura', $factura->id);
        if ($lock === null) {
            return back()->with('error', TimbradoConcurrencyGuard::mensajeEnProceso());
        }

        try {
            DB::beginTransaction();
            try {
                $factura = Factura::with(['detalles.producto'])->lockForUpdate()->findOrFail($factura->id);
                $factura->sincronizarDatosFiscalesDesdeProductos();
                $motivoTimbrar = $factura->motivoNoTimbrar();
                if ($motivoTimbrar !== null) {
                    throw new \Exception($motivoTimbrar);
                }

                // Llamar al servicio de timbrado
                $resultado = $this->pacService->timbrarFactura($factura);

                if (! $resultado['success']) {
                    throw new \Exception($resultado['message']);
                }

                // Actualizar factura con datos del timbrado
                $factura->update([
                    'estado' => 'timbrada',
                    'uuid' => $resultado['uuid'],
                    'pac_cfdi_id' => $resultado['pac_cfdi_id'] ?? null,
                    'fecha_timbrado' => $resultado['fecha_timbrado'] ?? now(),
                    'no_certificado_sat' => $resultado['no_certificado_sat'] ?? null,
                    'sello_cfdi' => $resultado['sello_cfdi'] ?? null,
                    'sello_sat' => $resultado['sello_sat'] ?? null,
                    'cadena_original' => $resultado['cadena_original'] ?? null,
                    'xml_content' => $resultado['xml'] ?? null,
                ]);

                $factura->load(['detalles.producto', 'remisionVinculada']);
                foreach ($factura->detalles as $detalle) {
                    $detalle->aplicarSnapshotCostoAlTimbrado();
                }

                // Descontar inventario al timbrar (no en borrador), salvo si la mercancía ya salió por remisión
                if (! $factura->inventarioDescontadoEnRemision()) {
                    foreach ($factura->detalles as $detalle) {
                        $producto = $detalle->producto;
                        if ($producto && $producto->controla_inventario) {
                            InventarioMovimiento::registrar(
                                $producto,
                                InventarioMovimiento::TIPO_SALIDA_FACTURA,
                                (float) $detalle->cantidad,
                                auth()->id(),
                                $factura->id,
                                null,
                                null,
                                null
                            );
                        }
                    }
                }

                // Guardar XML
                if (isset($resultado['xml'])) {
                    $xmlPath = $this->guardarXML($factura, $resultado['xml']);
                    $factura->update(['xml_path' => $xmlPath]);
                }

                // PDF: no generar aquí (DomPDF satura workers en Hostinger).
                // Se genera lazy en verPDF / descargarPDF la primera vez.
                $factura->update(['pdf_path' => null]);

                DB::commit();

                return redirect()->route('facturas.show', $factura->id)
                    ->with('success', $resultado['message'].' — El PDF se generará al abrirlo o descargarlo.')
                    ->with('toast_duration', 'long');

            } catch (\Exception $e) {
                DB::rollBack();

                return back()->with('error', 'Error al timbrar: '.$e->getMessage())->with('toast_duration', 'long');
            }
        } finally {
            TimbradoConcurrencyGuard::release($lock);
        }
    }

    /**
     * Cancelar factura
     */
    public function cancelar(Request $request, Factura $factura)
    {
        if (! $factura->puedeCancelar()) {
            $msg = $factura->tieneDocumentosRelacionados()
                ? 'No se puede cancelar: esta factura tiene documentos relacionados (complementos de pago, notas de crédito o devoluciones). Use el flujo castada.'
                : 'Esta factura no puede ser cancelada';

            return back()->with('error', $msg);
        }

        $rules = [
            'motivo_cancelacion' => 'required|string|in:01,02,03,04',
        ];
        if ($request->input('motivo_cancelacion') === '01') {
            $rules['uuid_sustituto'] = 'required|string|size:36';
        }
        $validated = $request->validate($rules);

        $uuidSustituto = ($validated['motivo_cancelacion'] ?? '') === '01'
            ? trim($validated['uuid_sustituto'] ?? '')
            : null;

        if ($uuidSustituto !== null && $uuidSustituto !== '') {
            $sustituta = Factura::query()->where('uuid', $uuidSustituto)->first();
            if (! $sustituta) {
                return back()
                    ->withInput()
                    ->with('error', 'No se encontró en el ERP la factura con el UUID sustituto indicado.');
            }
            if (! $factura->sustitutoTieneRelacionFiscal04($uuidSustituto)) {
                return back()
                    ->withInput()
                    ->with('error', 'El motivo 01 exige que la factura sustituta tenga tipo de relación 04 (sustitución) apuntando al UUID de esta factura. Corrija la relación fiscal del sustituto o use motivo 03 si la operación no se llevó a cabo.');
            }
        }

        DB::beginTransaction();
        try {
            $resultado = $this->pacService->cancelarFactura(
                $factura->uuid,
                $validated['motivo_cancelacion'],
                $uuidSustituto
            );

            $fueCancelacionAdministrativaPrev = (bool) $factura->cancelacion_administrativa;

            if (! $resultado['success']) {
                throw new \Exception($resultado['message'] ?? 'No se pudo cancelar ante el PAC.');
            }

            $extra = [
                'motivo_cancelacion' => $validated['motivo_cancelacion'],
                // Motivo ≠ 01: limpiar UUID de un intento previo para no mezclarlo con el vigente
                'uuid_sustitucion_cancelacion' => $uuidSustituto,
            ];
            if (! $fueCancelacionAdministrativaPrev) {
                $extra['estado'] = 'cancelada';
                if (empty($factura->fecha_cancelacion)) {
                    $extra['fecha_cancelacion'] = now();
                }
            }

            $resultado['motivo_sat'] = $validated['motivo_cancelacion'];
            $resultado['uuid_sustitucion'] = $uuidSustituto;
            $resultado = $this->cancelacionFiscal->persistirResultado($factura, $resultado, 'solicitud', $extra);

            $pdfPath = $this->pdfService->generarFacturaPDF($factura->fresh());
            $factura->update(['pdf_path' => $pdfPath]);

            if ($this->cancelacionFiscal->debeRevertirOperacionFactura($factura, $resultado)) {
                $this->cancelacionFiscal->revertirOperacionFactura($factura);
            }

            DB::commit();

            $mensajeExito = $this->cancelacionFiscal->mensajePara($factura->fresh(), $resultado);

            return redirect()->route('facturas.show', $factura->id)
                ->with('success', $mensajeExito)
                ->with('toast_duration', 'long');

        } catch (\Exception $e) {
            DB::rollBack();
            $msg = $e->getMessage();
            $factura->refresh();
            $this->cancelacionFiscal->registrarEvento($factura, 'error', [
                'message' => $msg,
                'codigo_estatus' => $this->extraerCodigoErrorCancelacion($msg),
            ]);
            if (! $factura->pendienteCancelacionAntePac() && ! $factura->cancelacion_administrativa) {
                $factura->update(['codigo_estatus_cancelacion' => $this->extraerCodigoErrorCancelacion($msg)]);
            }

            return back()->with('error', 'Error al cancelar: '.$msg)->with('toast_duration', 'long');
        }
    }

    /**
     * Extrae código SAT o etiqueta de error de cancelación.
     */
    protected function extraerCodigoErrorCancelacion(string $mensaje): string
    {
        if (preg_match('/\b(201|202|203|204|205|206|301|302|401|601)\b/', $mensaje, $m)) {
            return 'R-'.$m[1];
        }
        if (stripos($mensaje, 'ya fue cancelad') !== false || stripos($mensaje, 'already cancelled') !== false) {
            return 'R-202';
        }
        if (stripos($mensaje, 'no se encontró') !== false || stripos($mensaje, 'not found') !== false) {
            return 'R-205';
        }
        if (stripos($mensaje, 'documentos relacionados') !== false || stripos($mensaje, 'no cancelable') !== false) {
            return 'R-601';
        }

        return 'R';
    }

    /**
     * Generar PDF manualmente
     */
    public function generarPDF(Factura $factura)
    {
        try {
            $pdfPath = $this->pdfService->generarFacturaPDF($factura);
            $factura->update(['pdf_path' => $pdfPath]);

            return redirect()->route('facturas.show', $factura->id)
                ->with('success', 'PDF generado exitosamente');
        } catch (\Exception $e) {
            return back()->with('error', 'Error al generar PDF: '.$e->getMessage());
        }
    }

    /**
     * Descargar XML
     */
    public function descargarXML(Factura $factura)
    {
        if (! $factura->xml_path && empty($factura->xml_content)) {
            return back()->with('error', 'XML no disponible');
        }

        $nombre = $factura->nombreArchivoXmlDescarga();
        $nombreAscii = $factura->nombreArchivoXmlDescargaAscii();

        $filepath = storage_path('app/'.$factura->xml_path);
        if ($factura->xml_path && file_exists($filepath)) {
            return response()->download($filepath)->setContentDisposition(
                'attachment',
                $nombre,
                $nombreAscii
            );
        }
        $filepathPrivate = storage_path('app/private/'.$factura->xml_path);
        if ($factura->xml_path && file_exists($filepathPrivate)) {
            return response()->download($filepathPrivate)->setContentDisposition(
                'attachment',
                $nombre,
                $nombreAscii
            );
        }
        if (! empty($factura->xml_content)) {
            return response($factura->xml_content, 200, [
                'Content-Type' => 'application/xml',
            ])->setContentDisposition(
                'attachment',
                $nombre,
                $nombreAscii
            );
        }

        return back()->with('error', 'Archivo XML no encontrado');
    }

    /**
     * Obtener y guardar el acuse de cancelación desde Facturama (para facturas ya canceladas sin acuse).
     * Útil cuando la cancelación en producción no devolvió el XML en la respuesta.
     */
    public function obtenerAcuseCancelacion(Factura $factura)
    {
        if ($factura->estado !== 'cancelada') {
            return back()->with('error', 'Solo aplica a facturas canceladas.');
        }
        if ($factura->tieneAcuseCancelacionXmlValido()) {
            return back()->with('info', 'La factura ya tiene el acuse de cancelación guardado.');
        }
        $empresa = $factura->empresa ?? Empresa::principal();
        if (! $empresa) {
            return back()->with('error', 'No hay empresa configurada.');
        }
        try {
            $facturama = new FacturamaService($empresa);
            $acuse = $facturama->obtenerAcuseCancelacionPorFactura($factura);
            if (empty($acuse)) {
                return back()->with('error', 'No se pudo obtener el acuse de cancelación desde Facturama. Verifica que el CFDI esté cancelado en el PAC.');
            }
            $factura->update(['acuse_cancelacion' => $acuse]);

            return back()->with('success', 'Acuse de cancelación guardado. Ya puedes descargar el XML cancelado.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Error al obtener acuse: '.$e->getMessage());
        }
    }

    /**
     * Actualizar estatus de cancelación desde el SAT/PAC (solo facturas canceladas).
     * Obtiene el acuse actualizado y el código de estatus para reflejar la respuesta final del SAT.
     */
    public function actualizarEstatusCancelacion(Factura $factura)
    {
        if (! $factura->puedeConsultarEstatusCancelacion()) {
            return back()->with('error', 'Solo se puede consultar el estatus de facturas con UUID canceladas o en cancelación administrativa.');
        }
        $empresa = $factura->empresa ?? Empresa::principal();
        if (! $empresa) {
            return back()->with('error', 'No hay empresa configurada.');
        }
        if ($this->cancelacionFiscal->consultaEstatusReciente($factura)) {
            return back()->with('info', $this->cancelacionFiscal->mensajeConsultaDuplicada());
        }
        $lock = $this->cancelacionFiscal->adquirirLockConsultaEstatus($factura);
        if (! $lock) {
            return back()->with('info', $this->cancelacionFiscal->mensajeConsultaDuplicada());
        }
        try {
            $facturama = new FacturamaService($empresa);
            $resultado = $facturama->consultarEstatusCancelacionPorFactura($factura);
            if (! $resultado['success']) {
                $this->cancelacionFiscal->registrarEvento($factura, 'error', $resultado);

                return back()->with('error', $resultado['message'] ?: 'No se pudo consultar el estatus.')->with('toast_duration', 'long');
            }

            DB::transaction(function () use ($factura, &$resultado) {
                $resultado = $this->cancelacionFiscal->persistirResultado($factura, $resultado, 'consulta');
                if ($this->cancelacionFiscal->debeRestaurarOperacionFactura($factura, $resultado)) {
                    $this->cancelacionFiscal->restaurarOperacionFactura($factura);
                }
            });

            $mensaje = $this->cancelacionFiscal->mensajePara($factura->fresh(), $resultado);
            if (! ($resultado['cancelada_sat'] ?? false) && ! empty($resultado['codigo_estatus'])) {
                $mensaje .= ' Código SAT '.$resultado['codigo_estatus'].': '.EstatusCancelacionCfdi::descripcionCodigo($resultado['codigo_estatus']).'.';
            }
            if ($factura->fresh()->canceladaAnteSat()) {
                $mensaje .= ' Ya puede descargar el comprobante en el detalle.';
            }

            return back()->with('success', $mensaje)->with('toast_duration', 'long');
        } catch (\Throwable $e) {
            return back()->with('error', 'Error al actualizar estatus: '.$e->getMessage())->with('toast_duration', 'long');
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Descargar XML del acuse de cancelación (SAT / Facturama).
     * Solo disponible cuando la factura está cancelada y se guardó el acuse.
     *
     * @see https://apisandbox.facturama.mx/Docs - Obtener acuse de cancelación
     */
    public function descargarXmlCancelacion(Factura $factura)
    {
        if ($factura->estado !== 'cancelada') {
            return back()->with('error', 'Solo se puede descargar el XML de cancelación de facturas canceladas.');
        }

        $acuseBase64 = $factura->acuse_cancelacion;
        if (empty($acuseBase64)) {
            return back()->with('error', 'No se tiene guardado el acuse de cancelación para esta factura.');
        }

        $xml = FacturamaService::decodificarAcuseCancelacionXml($acuseBase64);
        if ($xml === null) {
            return back()->with('error', 'No hay un acuse XML válido disponible. Use «Obtener XML de cancelación» para solicitarlo nuevamente.');
        }

        $filename = 'AcuseCancelacion_'.($factura->uuid ?? $factura->folio_completo).'.xml';
        $filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Descargar PDF del acuse de cancelación (comprobante SAT / Facturama, on-demand).
     */
    public function descargarPdfAcuseCancelacion(Factura $factura)
    {
        if ($factura->estado !== 'cancelada') {
            return back()->with('error', 'Solo se puede descargar el comprobante de facturas canceladas.');
        }
        if (! $factura->canceladaAnteSat()) {
            return back()->with('error', 'El comprobante estará disponible cuando el SAT confirme la cancelación.');
        }
        if (empty($factura->uuid)) {
            return back()->with('error', 'La factura no tiene UUID timbrado.');
        }

        $empresa = $factura->empresa ?? Empresa::principal();
        if (! $empresa) {
            return back()->with('error', 'No hay empresa configurada.');
        }

        $filename = 'AcuseCancelacion_'.($factura->uuid ?? $factura->folio_completo).'.pdf';
        $filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
        $cacheRel = 'documentos/acuses_cancelacion/'.$factura->id.'.pdf';
        $cacheAbs = storage_path('app/'.$cacheRel);

        if (is_file($cacheAbs) && filesize($cacheAbs) > 0) {
            return response()->download($cacheAbs, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        }

        try {
            $facturama = new FacturamaService($empresa);
            $resultado = $facturama->obtenerAcuseCancelacionPdfPorFactura($factura);
            if (! $resultado['success'] || empty($resultado['content'])) {
                $resultado = $this->pdfService->generarAcuseCancelacionPdf($factura);
            }
            if (! $resultado['success'] || empty($resultado['content'])) {
                return back()->with('error', $resultado['message'] ?: 'No se pudo generar el comprobante PDF de cancelación.');
            }

            $dir = dirname($cacheAbs);
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($cacheAbs, $resultado['content']);

            return response($resultado['content'], 200, [
                'Content-Type' => $resultado['content_type'] ?? 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Error al obtener comprobante: '.$e->getMessage());
        }
    }

    /**
     * Ver PDF en el navegador (como en cotizaciones).
     * En borrador siempre se regenera el PDF para reflejar las últimas ediciones.
     */
    public function verPDF(Factura $factura)
    {
        $regenerar = $factura->esBorrador()
            || ! $factura->pdf_path
            || ! file_exists(storage_path('app/'.$factura->pdf_path));

        if ($regenerar) {
            try {
                $pdfPath = $this->pdfService->generarFacturaPDF($factura);
                $factura->update(['pdf_path' => $pdfPath]);
            } catch (\Exception $e) {
                return back()->with('error', 'Error al generar PDF: '.$e->getMessage());
            }
        }

        return response()->file(storage_path('app/'.$factura->pdf_path), [
            'Content-Type' => 'application/pdf',
        ])->setContentDisposition(
            'inline',
            $factura->nombreArchivoPdfDescarga(),
            $factura->nombreArchivoPdfDescargaAscii()
        );
    }

    /**
     * Descargar PDF
     */
    public function descargarPDF(Factura $factura)
    {
        $regenerar = $factura->esBorrador()
            || ! $factura->pdf_path
            || ! file_exists(storage_path('app/'.$factura->pdf_path));

        if ($regenerar) {
            try {
                $pdfPath = $this->pdfService->generarFacturaPDF($factura);
                $factura->update(['pdf_path' => $pdfPath]);
            } catch (\Exception $e) {
                return back()->with('error', 'Error al generar PDF: '.$e->getMessage());
            }
        }

        $fullPath = storage_path('app/'.$factura->pdf_path);
        if (! file_exists($fullPath)) {
            return back()->with('error', 'PDF no disponible');
        }

        return response()->download($fullPath)->setContentDisposition(
            'attachment',
            $factura->nombreArchivoPdfDescarga(),
            $factura->nombreArchivoPdfDescargaAscii()
        );
    }

    /**
     * Subir o reemplazar el acuse de recepción (factura firmada). Un archivo por factura.
     */
    public function subirSoporte(Request $request, Factura $factura)
    {
        abort_unless(auth()->user()?->can('facturas.soporte'), 403);

        if (! $factura->puedeGestionarSoporte()) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'El soporte de recepción está disponible cuando la factura ya no está en borrador.');
        }

        $request->validate([
            'archivo' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
        ], [
            'archivo.required' => 'Selecciona un archivo PDF o imagen.',
            'archivo.mimes' => 'Solo se permiten PDF, JPG, PNG o WEBP.',
            'archivo.max' => 'El archivo no debe superar 10 MB.',
        ]);

        $file = $request->file('archivo');
        $nombreOriginal = $file->getClientOriginalName();
        $mimeType = $file->getMimeType() ?: $file->getClientMimeType();
        $dir = storage_path('app/documentos/factura_soportes/'.$factura->id);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = $file->hashName();
        $file->move($dir, $filename);
        $relativePath = 'documentos/factura_soportes/'.$factura->id.'/'.$filename;
        $size = filesize(storage_path('app/'.$relativePath)) ?: null;

        $soporte = $factura->soporte;
        if ($soporte) {
            $soporte->eliminarDelDisco();
            $soporte->update([
                'nombre_original' => $nombreOriginal,
                'path' => $relativePath,
                'mime_type' => $mimeType,
                'size' => $size,
                'usuario_id' => auth()->id(),
            ]);
        } else {
            FacturaSoporte::create([
                'factura_id' => $factura->id,
                'nombre_original' => $nombreOriginal,
                'path' => $relativePath,
                'mime_type' => $mimeType,
                'size' => $size,
                'usuario_id' => auth()->id(),
            ]);
        }

        return redirect()->to(route('facturas.show', $factura).'#documentos')
            ->with('success', $soporte ? 'Soporte de recepción reemplazado.' : 'Soporte de recepción cargado.');
    }

    /**
     * Ver el acuse de recepción en el navegador.
     */
    public function verSoporte(Factura $factura)
    {
        $soporte = $factura->soporte;
        if (! $soporte || ! $soporte->existeEnDisco()) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'No hay soporte de recepción para esta factura.');
        }

        $nombre = str_replace(['"', "\r", "\n"], '', $soporte->nombre_original);

        return response()->file($soporte->rutaAbsoluta(), [
            'Content-Type' => $soporte->contentType(),
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
        ]);
    }

    /**
     * Eliminar el acuse de recepción.
     */
    public function eliminarSoporte(Factura $factura)
    {
        abort_unless(auth()->user()?->can('facturas.soporte'), 403);

        if (! $factura->puedeGestionarSoporte()) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'El soporte de recepción está disponible cuando la factura ya no está en borrador.');
        }

        $soporte = $factura->soporte;
        if (! $soporte) {
            return redirect()->route('facturas.show', $factura)
                ->with('error', 'No hay soporte de recepción para eliminar.');
        }

        $soporte->eliminarDelDisco();
        $soporte->delete();

        return redirect()->to(route('facturas.show', $factura).'#documentos')
            ->with('success', 'Soporte de recepción eliminado.');
    }

    /**
     * Guardar XML
     */
    protected function guardarXML(Factura $factura, string $xml): string
    {
        $directory = storage_path('app/facturas/'.now()->format('Y/m'));

        if (! file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        // Mismo criterio que el PDF (folio + cliente [+ OC]); ASCII para path seguro en disco.
        $filename = $factura->nombreArchivoXmlDescargaAscii();
        $filepath = $directory.'/'.$filename;

        file_put_contents($filepath, $xml);

        return 'facturas/'.now()->format('Y/m').'/'.$filename;
    }

    /**
     * Normaliza la relación CFDI (uno o más UUID separados por coma) y su tipo.
     * Sin la casilla "sustituir_cfdi" o sin UUID, ambos campos quedan en null para que la relación se elimine.
     *
     * @return array{uuid_referencia: ?string, tipo_relacion: ?string}
     */
    protected function normalizarRelacionCfdi(Request $request, array $validated): array
    {
        $uuidReferencia = $request->boolean('sustituir_cfdi') ? ($validated['uuid_referencia'] ?? '') : '';
        $tipoRelacion = $validated['tipo_relacion'] ?? null;

        $uuids = preg_split('/[,;\s]+/', (string) $uuidReferencia) ?: [];
        $uuids = array_values(array_unique(array_filter(array_map('trim', $uuids))));

        if ($uuids === []) {
            return ['uuid_referencia' => null, 'tipo_relacion' => null];
        }

        return [
            'uuid_referencia' => Str::limit(implode(', ', $uuids), 500, ''),
            'tipo_relacion' => $tipoRelacion ?: '04',
        ];
    }

    /** Catálogos SAT chicos: cache 10 min (create/edit). */
    private function catalogoFormasPago()
    {
        return Cache::remember('catalogo:formas_pago_activos', 600, fn () => FormaPago::activos()->get());
    }

    private function catalogoMetodosPago()
    {
        return Cache::remember('catalogo:metodos_pago_activos', 600, fn () => MetodoPago::activos()->get());
    }

    private function catalogoUsosCfdi()
    {
        return Cache::remember('catalogo:usos_cfdi_activos', 600, fn () => UsoCfdi::activos()->get());
    }
}
