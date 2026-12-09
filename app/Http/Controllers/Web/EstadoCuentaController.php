<?php

namespace App\Http\Controllers\Web;

use App\Exports\EstadoCuentaExport;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Services\EstadoCuentaService;
use App\Services\PDFService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class EstadoCuentaController extends Controller
{
    public function __construct(
        protected EstadoCuentaService $estadoCuentaService,
        protected PDFService $pdfService
    ) {}

    /**
     * Formulario: selección de cliente y filtros.
     */
    public function index(Request $request)
    {
        $clientes = Cliente::activos()->orderBy('nombre')->get();
        $clienteId = $request->get('cliente_id');
        $fechaDesde = $request->get('fecha_desde');
        $fechaHasta = $request->get('fecha_hasta');
        $tipoReporte = $request->get('tipo_reporte', 'estado_cuenta'); // estado_cuenta | reporte_cobranza

        return view('estado-cuenta.index', compact('clientes', 'clienteId', 'fechaDesde', 'fechaHasta', 'tipoReporte'));
    }

    /**
     * Ver estado de cuenta (reporte en pantalla).
     */
    public function ver(Request $request)
    {
        $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date|after_or_equal:fecha_desde',
            'tipo_reporte' => 'nullable|in:estado_cuenta,reporte_cobranza',
        ]);

        $cliente = Cliente::findOrFail($request->cliente_id);
        $soloCobranza = ($request->get('tipo_reporte') === 'reporte_cobranza');

        $datos = $this->estadoCuentaService->movimientosCliente(
            $cliente,
            $request->get('fecha_desde'),
            $request->get('fecha_hasta'),
            $soloCobranza
        );

        $empresa = Empresa::principal();

        return view('estado-cuenta.ver', [
            'movimientos' => $datos['movimientos'],
            'total_cargos' => $datos['total_cargos'],
            'total_abonos' => $datos['total_abonos'],
            'saldo_final' => $datos['saldo_final'],
            'cliente' => $datos['cliente'],
            'empresa' => $empresa,
            'fecha_desde' => $request->get('fecha_desde'),
            'fecha_hasta' => $request->get('fecha_hasta'),
            'tipo_reporte' => $request->get('tipo_reporte', 'estado_cuenta'),
            'es_reporte_cobranza' => $soloCobranza,
        ]);
    }

    /**
     * Ver estado de cuenta en PDF (inline en el navegador).
     */
    public function pdf(Request $request)
    {
        $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date|after_or_equal:fecha_desde',
            'tipo_reporte' => 'nullable|in:estado_cuenta,reporte_cobranza',
        ]);

        $cliente = Cliente::findOrFail($request->cliente_id);
        $soloCobranza = ($request->get('tipo_reporte') === 'reporte_cobranza');
        $datos = $this->cargarDatosReporte($cliente, $request, $soloCobranza);
        $nombreArchivo = $this->nombreArchivoBase($cliente, $soloCobranza).'.pdf';

        return response($this->generarPdfBinario($datos, $soloCobranza, $request), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombreArchivo.'"',
        ]);
    }

    /**
     * Exportar estado de cuenta / cobranza (PDF descarga o Excel).
     */
    public function export(Request $request)
    {
        $validated = $request->validate([
            'formato' => 'required|in:pdf,xlsx',
            'cliente_id' => 'required|exists:clientes,id',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date|after_or_equal:fecha_desde',
            'tipo_reporte' => 'nullable|in:estado_cuenta,reporte_cobranza',
        ]);

        $cliente = Cliente::findOrFail($validated['cliente_id']);
        $soloCobranza = (($validated['tipo_reporte'] ?? 'estado_cuenta') === 'reporte_cobranza');
        $datos = $this->cargarDatosReporte($cliente, $request, $soloCobranza);
        $slug = $this->nombreArchivoBase($cliente, $soloCobranza);

        if ($validated['formato'] === 'xlsx') {
            $fechaDesde = $request->get('fecha_desde');
            $fechaHasta = $request->get('fecha_hasta');
            $saldoInicial = $this->saldoInicialPeriodo($cliente, $fechaDesde, $soloCobranza);
            $ajusteSaldo = $saldoInicial ?? 0.0;

            $lineas = collect($datos['movimientos'])->map(function (array $m) use ($ajusteSaldo) {
                $descripcion = (string) ($m['descripcion'] ?? $m['referencia'] ?? '');
                $referencia = (string) ($m['referencia'] ?? '');
                if ($descripcion === $referencia) {
                    $descripcion = '';
                }

                $vencimiento = $m['fecha_vencimiento'] ?? null;

                return [
                    'fecha' => $m['fecha']->format('d/m/Y'),
                    'tipo' => (string) ($m['tipo'] ?? ''),
                    'referencia' => $referencia,
                    'descripcion' => $descripcion,
                    'fecha_vencimiento' => $vencimiento ? $vencimiento->format('d/m/Y') : '',
                    'cargo' => (float) ($m['cargo'] ?? 0),
                    'abono' => (float) ($m['abono'] ?? 0),
                    'saldo' => round((float) ($m['saldo'] ?? 0) + $ajusteSaldo, 2),
                ];
            })->all();

            $empresa = Empresa::principal();
            $limite = (float) ($cliente->limite_credito ?? 0);
            $saldoCoherente = (float) ($cliente->saldo_actual_coherente ?? 0);

            return Excel::download(
                new EstadoCuentaExport(
                    $lineas,
                    (float) $datos['total_cargos'],
                    (float) $datos['total_abonos'],
                    round($ajusteSaldo + (float) $datos['saldo_final'], 2),
                    [
                        'nombre' => (string) $cliente->nombre,
                        'rfc' => (string) ($cliente->rfc ?? ''),
                        'dias_credito' => (int) ($cliente->dias_credito ?? 0),
                        'limite_credito' => $limite,
                        'credito_disponible' => max(0, $limite - $saldoCoherente),
                    ],
                    [
                        'nombre' => (string) ($empresa?->nombre_comercial ?: $empresa?->razon_social ?: 'Sistema'),
                        'rfc' => (string) ($empresa?->rfc ?? ''),
                    ],
                    $soloCobranza,
                    $this->textoPeriodo($fechaDesde, $fechaHasta),
                    $saldoInicial,
                    now()->format('d/m/Y H:i'),
                ),
                $slug.'.xlsx'
            );
        }

        $nombreArchivo = $slug.'.pdf';

        return response($this->generarPdfBinario($datos, $soloCobranza, $request), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombreArchivo.'"',
        ]);
    }

    /**
     * @return array{movimientos: array, total_cargos: float, total_abonos: float, saldo_final: float, cliente: Cliente}
     */
    private function cargarDatosReporte(Cliente $cliente, Request $request, bool $soloCobranza): array
    {
        return $this->estadoCuentaService->movimientosCliente(
            $cliente,
            $request->get('fecha_desde'),
            $request->get('fecha_hasta'),
            $soloCobranza
        );
    }

    private function nombreArchivoBase(Cliente $cliente, bool $soloCobranza): string
    {
        $prefijo = $soloCobranza ? 'ReporteCobranza' : 'EstadoCuenta';
        $nombre = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $cliente->nombre);

        return $prefijo.'_'.$nombre.'_'.now()->format('Y-m-d');
    }

    /**
     * Saldo acumulado hasta el día anterior al inicio del período (si hay fecha_desde).
     */
    private function saldoInicialPeriodo(Cliente $cliente, ?string $fechaDesde, bool $soloCobranza): ?float
    {
        if (! $fechaDesde) {
            return null;
        }

        $diaAntes = Carbon::parse($fechaDesde)->subDay()->format('Y-m-d');
        $previos = $this->estadoCuentaService->movimientosCliente(
            $cliente,
            null,
            $diaAntes,
            $soloCobranza
        );

        return round((float) $previos['saldo_final'], 2);
    }

    private function textoPeriodo(?string $fechaDesde, ?string $fechaHasta): string
    {
        if ($fechaDesde && $fechaHasta) {
            return Carbon::parse($fechaDesde)->format('d/m/Y').' – '.Carbon::parse($fechaHasta)->format('d/m/Y');
        }
        if ($fechaDesde) {
            return 'Desde '.Carbon::parse($fechaDesde)->format('d/m/Y');
        }
        if ($fechaHasta) {
            return 'Hasta '.Carbon::parse($fechaHasta)->format('d/m/Y');
        }

        return 'Todas las fechas';
    }

    /**
     * @param  array{movimientos: array, total_cargos: float, total_abonos: float, saldo_final: float, cliente: Cliente}  $datos
     */
    private function generarPdfBinario(array $datos, bool $soloCobranza, Request $request): string
    {
        $empresa = Empresa::principal();

        $html = view('pdf.estado-cuenta', [
            'movimientos' => $datos['movimientos'],
            'total_cargos' => $datos['total_cargos'],
            'total_abonos' => $datos['total_abonos'],
            'saldo_final' => $datos['saldo_final'],
            'cliente' => $datos['cliente'],
            'empresa' => $empresa,
            'fecha_desde' => $request->get('fecha_desde'),
            'fecha_hasta' => $request->get('fecha_hasta'),
            'es_reporte_cobranza' => $soloCobranza,
        ])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
