<?php

// UBICACIÓN: routes/web.php
// REEMPLAZA el contenido actual con este

use App\Http\Controllers\Web\AuditoriaController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CancelacionAdministrativaController;
use App\Http\Controllers\Web\CatalogoOnlineController;
use App\Http\Controllers\Web\CatalogosSatController;
use App\Http\Controllers\Web\CategoriaProductoController;
use App\Http\Controllers\Web\ClaveProdServicioController;
use App\Http\Controllers\Web\ClienteContactoController;
use App\Http\Controllers\Web\ClienteController;
use App\Http\Controllers\Web\ClienteDireccionEntregaController;
use App\Http\Controllers\Web\ClienteMetaComercialController;
use App\Http\Controllers\Web\ComplementoPagoController;
use App\Http\Controllers\Web\CompraController;
use App\Http\Controllers\Web\CotizacionCompraController;
use App\Http\Controllers\Web\CotizacionController;
use App\Http\Controllers\Web\CuentaPorCobrarController;
use App\Http\Controllers\Web\CuentaPorPagarController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DevolucionController;
use App\Http\Controllers\Web\EmpresaController;
use App\Http\Controllers\Web\EntradaAnticipadaController;
use App\Http\Controllers\Web\EstadoCuentaController;
use App\Http\Controllers\Web\FacturaController;
use App\Http\Controllers\Web\FormaPagoController;
use App\Http\Controllers\Web\GlobalSearchController;
use App\Http\Controllers\Web\ImportadorCfdiController;
use App\Http\Controllers\Web\InventarioController;
use App\Http\Controllers\Web\IsrResicoController;
use App\Http\Controllers\Web\ListaPrecioController;
use App\Http\Controllers\Web\LogisticaController;
use App\Http\Controllers\Web\MetodoPagoController;
use App\Http\Controllers\Web\MonedaController;
use App\Http\Controllers\Web\NotaCreditoController;
use App\Http\Controllers\Web\OrdenCompraController;
use App\Http\Controllers\Web\PerfilController;
use App\Http\Controllers\Web\ProductoController;
use App\Http\Controllers\Web\ProductoProveedorController;
use App\Http\Controllers\Web\ProductoRevisionPrecioController;
use App\Http\Controllers\Web\ProveedorController;
use App\Http\Controllers\Web\RegimenFiscalController;
use App\Http\Controllers\Web\RemisionController;
use App\Http\Controllers\Web\ReporteController;
use App\Http\Controllers\Web\RoleController;
use App\Http\Controllers\Web\SugerenciaController;
use App\Http\Controllers\Web\TableroAnualController;
use App\Http\Controllers\Web\TableroController;
use App\Http\Controllers\Web\VentasDashboardController;
use App\Http\Controllers\Web\UnidadMedidaSatController;
use App\Http\Controllers\Web\UsoCfdiController;
use App\Http\Controllers\Web\UsuarioController;
use App\Http\Controllers\Web\UsuarioMetaComercialController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - ERP Promafi COMPLETO
|--------------------------------------------------------------------------
*/

// ============================================================================
// RUTAS PÚBLICAS
// ============================================================================

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit');

// ============================================================================
// RUTAS PROTEGIDAS (requieren autenticación)
// ============================================================================

Route::middleware(['auth', 'route.permission'])->group(function () {

    // ───── LOGOUT (no requiere permiso) ─────
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // ───── DASHBOARD ─────
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/ventas/dashboard', [VentasDashboardController::class, 'index'])->name('ventas.dashboard');
    Route::get('/tablero', [TableroController::class, 'index'])->name('tablero.index');
    Route::get('/tablero-anual', [TableroAnualController::class, 'index'])->name('tablero-anual.index');

    // ───── REPORTES ─────
    Route::redirect('/reportes', '/reportes/fiscal', 301)->name('reportes.index');
    Route::get('/reportes/fiscal', [ReporteController::class, 'fiscal'])->name('reportes.fiscal');
    Route::get('/reportes/ventas', [ReporteController::class, 'ventas'])->name('reportes.ventas');
    Route::get('/reportes/ventas/export', [ReporteController::class, 'ventasExport'])->name('reportes.ventas.export');
    Route::get('/reportes/compras', [ReporteController::class, 'compras'])->name('reportes.compras');
    Route::get('/reportes/compras/export', [ReporteController::class, 'comprasExport'])->name('reportes.compras.export');
    Route::get('/reportes/utilidad', [ReporteController::class, 'utilidad'])->name('reportes.utilidad');
    Route::get('/reportes/utilidad/export', [ReporteController::class, 'utilidadExport'])->name('reportes.utilidad.export');

    // ───── PERFIL ─────
    Route::get('/perfil', [PerfilController::class, 'edit'])->name('perfil.edit');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::put('/perfil/password', [PerfilController::class, 'updatePassword'])->name('perfil.password');

    // ───── EMPRESA / CONFIGURACIÓN ───── ✅
    Route::get('/configuracion', [EmpresaController::class, 'edit'])->name('empresa.edit');
    Route::put('/configuracion', [EmpresaController::class, 'update'])->name('empresa.update');
    Route::post('/configuracion/probar-pac', [EmpresaController::class, 'probarPAC'])->name('empresa.probar-pac');
    Route::post('/configuracion/verificar-certificados', [EmpresaController::class, 'verificarCertificados'])->name('empresa.verificar-certificados');

    // ========================================
    // COTIZACIONES
    // ========================================

    // Rutas específicas PRIMERO (antes de las rutas con parámetros)
    Route::get('/cotizaciones/crear', [CotizacionController::class, 'create'])->name('cotizaciones.create');
    Route::get('/cotizaciones/estadisticas', [CotizacionController::class, 'estadisticas'])->name('cotizaciones.estadisticas');
    Route::get('/cotizaciones/buscar-clientes', [CotizacionController::class, 'buscarClientes'])->name('cotizaciones.buscar-clientes');
    Route::get('/cotizaciones/buscar-productos', [CotizacionController::class, 'buscarProductos'])->name('cotizaciones.buscar-productos');
    Route::get('/cotizaciones/listas-precios-cliente', [CotizacionController::class, 'listasPreciosCliente'])->name('cotizaciones.listas-precios-cliente');
    Route::get('/cotizaciones/productos-lista-precio', [CotizacionController::class, 'productosListaPrecio'])->name('cotizaciones.productos-lista-precio');

    // Listado y guardar
    Route::get('/cotizaciones', [CotizacionController::class, 'index'])->name('cotizaciones.index');
    Route::post('/cotizaciones/autosave', [CotizacionController::class, 'autosave'])->name('cotizaciones.autosave');
    Route::post('/cotizaciones', [CotizacionController::class, 'store'])->name('cotizaciones.store');

    // Rutas con parámetro {cotizacion}
    Route::get('/cotizaciones/{cotizacion}', [CotizacionController::class, 'show'])->name('cotizaciones.show');
    Route::delete('/cotizaciones/{cotizacion}', [CotizacionController::class, 'destroy'])->name('cotizaciones.destroy');

    // Acciones específicas
    Route::post('/cotizaciones/{cotizacion}/aceptar', [CotizacionController::class, 'aceptar'])->name('cotizaciones.aceptar');
    Route::post('/cotizaciones/{cotizacion}/enviar', [CotizacionController::class, 'enviar'])->name('cotizaciones.enviar');
    Route::post('/cotizaciones/{cotizacion}/convertir-factura', [CotizacionController::class, 'convertirFactura'])->name('cotizaciones.convertir-factura');
    Route::get('/cotizaciones/{cotizacion}/crear-entrada-anticipada', [CotizacionController::class, 'crearEntradaAnticipada'])
        ->name('cotizaciones.crear-entrada-anticipada');
    Route::post('/cotizaciones/{cotizacion}/crear-entrada-anticipada', [CotizacionController::class, 'storeEntradaAnticipada'])
        ->name('cotizaciones.store-entrada-anticipada');
    Route::post('/cotizaciones/{cotizacion}/crear-productos-manuales', [CotizacionController::class, 'crearProductosDesdeManuales'])->name('cotizaciones.crear-productos-manuales');
    Route::post('/cotizaciones/{cotizacion}/detalles/{detalle}/asignar-producto', [CotizacionController::class, 'asignarProductoDetalle'])
        ->name('cotizaciones.detalles.asignar-producto');
    Route::post('/cotizaciones/{cotizacion}/detalles/{detalle}/crear-producto-rapido', [CotizacionController::class, 'crearProductoRapidoDetalle'])
        ->name('cotizaciones.detalles.crear-producto-rapido');
    Route::get('/cotizaciones/{cotizacion}/detalles/{detalle}/imagen/{indice}', [CotizacionController::class, 'verImagenPartida'])
        ->whereNumber('indice')
        ->name('cotizaciones.detalles.imagen');

    // PDFs
    Route::get('/cotizaciones/{cotizacion}/generar-pdf', [CotizacionController::class, 'generarPDF'])->name('cotizaciones.generar-pdf');
    Route::get('/cotizaciones/{cotizacion}/descargar-pdf', [CotizacionController::class, 'descargarPDF'])->name('cotizaciones.descargar-pdf');
    Route::get('/cotizaciones/{cotizacion}/ver-pdf', [CotizacionController::class, 'verPDF'])->name('cotizaciones.ver-pdf');

    // Documentos de respaldo internos (cotizaciones de proveedor, etc.)
    Route::post('/cotizaciones/{cotizacion}/adjuntos', [CotizacionController::class, 'subirAdjunto'])
        ->name('cotizaciones.adjuntos.store');
    Route::get('/cotizaciones/{cotizacion}/adjuntos/{adjunto}', [CotizacionController::class, 'verAdjunto'])
        ->name('cotizaciones.adjuntos.ver');
    Route::get('/cotizaciones/{cotizacion}/adjuntos/{adjunto}/descargar', [CotizacionController::class, 'descargarAdjunto'])
        ->name('cotizaciones.adjuntos.descargar');
    Route::delete('/cotizaciones/{cotizacion}/adjuntos/{adjunto}', [CotizacionController::class, 'eliminarAdjunto'])
        ->name('cotizaciones.adjuntos.destroy');

    // ========================================
    // COTIZACIONES DE COMPRA
    // ========================================
    Route::get('/cotizaciones-compra/crear', [CotizacionCompraController::class, 'create'])->name('cotizaciones-compra.create');
    Route::get('/cotizaciones-compra/buscar-proveedores', [CotizacionCompraController::class, 'buscarProveedores'])->name('cotizaciones-compra.buscar-proveedores');
    Route::get('/cotizaciones-compra/buscar-productos', [CotizacionCompraController::class, 'buscarProductos'])->name('cotizaciones-compra.buscar-productos');
    Route::get('/cotizaciones-compra/codigos-proveedor-por-productos', [CotizacionCompraController::class, 'codigosProveedorPorProductos'])->name('cotizaciones-compra.codigos-proveedor-por-productos');
    Route::get('/cotizaciones-compra', [CotizacionCompraController::class, 'index'])->name('cotizaciones-compra.index');
    Route::post('/cotizaciones-compra', [CotizacionCompraController::class, 'store'])->name('cotizaciones-compra.store');
    Route::get('/cotizaciones-compra/{cotizacionCompra}', [CotizacionCompraController::class, 'show'])->name('cotizaciones-compra.show');
    Route::post('/cotizaciones-compra/{cotizacionCompra}/aprobar', [CotizacionCompraController::class, 'aprobar'])->name('cotizaciones-compra.aprobar');
    Route::post('/cotizaciones-compra/{cotizacionCompra}/generar-orden', [CotizacionCompraController::class, 'generarOrdenCompra'])->name('cotizaciones-compra.generar-orden');
    Route::get('/cotizaciones-compra/{cotizacionCompra}/ver-pdf', [CotizacionCompraController::class, 'verPDF'])->name('cotizaciones-compra.ver-pdf');
    Route::get('/cotizaciones-compra/{cotizacionCompra}/descargar-pdf', [CotizacionCompraController::class, 'descargarPDF'])->name('cotizaciones-compra.descargar-pdf');

    // ========================================
    // ÓRDENES DE COMPRA
    // ========================================
    Route::get('/ordenes-compra/crear', [OrdenCompraController::class, 'create'])->name('ordenes-compra.create');
    Route::get('/ordenes-compra', [OrdenCompraController::class, 'index'])->name('ordenes-compra.index');
    Route::post('/ordenes-compra', [OrdenCompraController::class, 'store'])->name('ordenes-compra.store');
    Route::get('/ordenes-compra/{ordenCompra}', [OrdenCompraController::class, 'show'])->name('ordenes-compra.show');
    Route::get('/ordenes-compra/{ordenCompra}/edit', [OrdenCompraController::class, 'edit'])->name('ordenes-compra.edit');
    Route::put('/ordenes-compra/{ordenCompra}', [OrdenCompraController::class, 'update'])->name('ordenes-compra.update');
    Route::delete('/ordenes-compra/{ordenCompra}', [OrdenCompraController::class, 'destroy'])->name('ordenes-compra.destroy');
    Route::get('/ordenes-compra/{ordenCompra}/ver-pdf', [OrdenCompraController::class, 'verPDF'])->name('ordenes-compra.ver-pdf');
    Route::get('/ordenes-compra/{ordenCompra}/descargar-pdf', [OrdenCompraController::class, 'descargarPDF'])->name('ordenes-compra.descargar-pdf');
    Route::post('/ordenes-compra/{ordenCompra}/aceptar', [OrdenCompraController::class, 'aceptar'])->name('ordenes-compra.aceptar');
    Route::post('/ordenes-compra/{ordenCompra}/convertir-compra-normal', [OrdenCompraController::class, 'convertirACompraNormal'])->name('ordenes-compra.convertir-compra-normal');

    // ========================================
    // ENTRADAS ANTICIPADAS
    // ========================================
    Route::get('/entradas-anticipadas/crear', [EntradaAnticipadaController::class, 'create'])->name('entradas-anticipadas.create');
    Route::get('/entradas-anticipadas/buscar-proveedores', [EntradaAnticipadaController::class, 'buscarProveedores'])->name('entradas-anticipadas.buscar-proveedores');
    Route::get('/entradas-anticipadas/buscar-productos', [EntradaAnticipadaController::class, 'buscarProductos'])->name('entradas-anticipadas.buscar-productos');
    Route::get('/entradas-anticipadas', [EntradaAnticipadaController::class, 'index'])->name('entradas-anticipadas.index');
    Route::post('/entradas-anticipadas', [EntradaAnticipadaController::class, 'store'])->name('entradas-anticipadas.store');
    Route::get('/entradas-anticipadas/{entradaAnticipada}', [EntradaAnticipadaController::class, 'show'])->name('entradas-anticipadas.show');
    Route::get('/entradas-anticipadas/{entradaAnticipada}/edit', [EntradaAnticipadaController::class, 'edit'])->name('entradas-anticipadas.edit');
    Route::put('/entradas-anticipadas/{entradaAnticipada}', [EntradaAnticipadaController::class, 'update'])->name('entradas-anticipadas.update');
    Route::post('/entradas-anticipadas/{entradaAnticipada}/confirmar', [EntradaAnticipadaController::class, 'confirmar'])->name('entradas-anticipadas.confirmar');
    Route::post('/entradas-anticipadas/{entradaAnticipada}/cancelar', [EntradaAnticipadaController::class, 'cancelar'])->name('entradas-anticipadas.cancelar');
    Route::get('/entradas-anticipadas/{entradaAnticipada}/facturar', [EntradaAnticipadaController::class, 'facturar'])->name('entradas-anticipadas.facturar');
    Route::get('/entradas-anticipadas/{entradaAnticipada}/ver-pdf', [EntradaAnticipadaController::class, 'verPDF'])->name('entradas-anticipadas.ver-pdf');
    Route::get('/entradas-anticipadas/{entradaAnticipada}/descargar-pdf', [EntradaAnticipadaController::class, 'descargarPDF'])->name('entradas-anticipadas.descargar-pdf');

    // ========================================
    // COMPRAS (facturas de compra directas / CFDI)
    // ========================================
    Route::get('/compras/crear', [CompraController::class, 'create'])->name('compras.create');
    Route::get('/compras/descartar-vinculo-entrada-anticipada', [CompraController::class, 'descartarVinculoEntradaAnticipada'])->name('compras.descartar-vinculo-entrada-anticipada');
    Route::get('/compras/descartar-vinculo-orden-oc', [CompraController::class, 'descartarVinculoOrdenOcCfdi'])->name('compras.descartar-vinculo-orden-oc');
    Route::match(['get', 'post'], '/compras/subir-cfdi', [CompraController::class, 'uploadCfdi'])->name('compras.upload-cfdi');
    Route::get('/compras/crear-desde-cfdi', [CompraController::class, 'crearDesdeCfdi'])->name('compras.crear-desde-cfdi');
    Route::post('/compras/guardar-desde-cfdi', [CompraController::class, 'storeDesdeCfdi'])->name('compras.store-desde-cfdi');
    Route::post('/compras/crear-desde-cfdi/agregar-proveedor', [CompraController::class, 'agregarProveedorDesdeCfdi'])->name('compras.crear-desde-cfdi.agregar-proveedor');
    Route::post('/compras/crear-desde-cfdi/crear-productos', [CompraController::class, 'crearProductosDesdeCfdi'])->name('compras.crear-desde-cfdi.crear-productos');
    Route::post('/compras/crear-desde-cfdi/crear-producto-linea', [CompraController::class, 'crearProductoLineaDesdeCfdi'])->name('compras.crear-desde-cfdi.crear-producto-linea');
    Route::post('/compras/crear-desde-cfdi/verificar-similitud-descripcion', [CompraController::class, 'verificarSimilitudDescripcionCfdi'])->name('compras.crear-desde-cfdi.verificar-similitud-descripcion');
    Route::post('/compras/crear-desde-cfdi/evaluar-vinculo-ea', [CompraController::class, 'evaluarVinculoProductoCfdiEa'])->name('compras.crear-desde-cfdi.evaluar-vinculo-ea');
    Route::post('/compras/crear-desde-cfdi/vincular-producto-ea', [CompraController::class, 'vincularProductoLineaCfdiEa'])->name('compras.crear-desde-cfdi.vincular-producto-ea');
    Route::get('/compras/buscar-proveedores', [CompraController::class, 'buscarProveedores'])->name('compras.buscar-proveedores');
    Route::get('/compras/buscar-productos', [CompraController::class, 'buscarProductos'])->name('compras.buscar-productos');
    Route::get('/compras', [CompraController::class, 'index'])->name('compras.index');
    Route::post('/compras', [CompraController::class, 'store'])->name('compras.store');
    Route::get('/compras/{compra}', [CompraController::class, 'show'])->name('compras.show');
    Route::get('/compras/{compra}/ver-pdf', [CompraController::class, 'verPDF'])->name('compras.ver-pdf');
    Route::get('/compras/{compra}/descargar-pdf', [CompraController::class, 'descargarPDF'])->name('compras.descargar-pdf');
    Route::get('/compras/{compra}/ver-pdf-subido', [CompraController::class, 'verPdfSubido'])->name('compras.ver-pdf-subido');
    Route::get('/compras/{compra}/descargar-pdf-subido', [CompraController::class, 'descargarPdfSubido'])->name('compras.descargar-pdf-subido');
    Route::get('/compras/{compra}/ver-xml', [CompraController::class, 'verXml'])->name('compras.ver-xml');
    Route::get('/compras/{compra}/descargar-xml', [CompraController::class, 'descargarXml'])->name('compras.descargar-xml');
    Route::post('/compras/{compra}/recibir', [CompraController::class, 'recibir'])->name('compras.recibir');
    Route::post('/compras/{compra}/cancelar', [CompraController::class, 'cancelar'])->name('compras.cancelar');
    Route::post('/compras/{compra}/dismiss-revision-precios', [CompraController::class, 'dismissRevisionPrecios'])->name('compras.dismiss-revision-precios');

    // ========================================
    // PROVEEDORES
    // ========================================
    Route::resource('proveedores', ProveedorController::class)->parameters(['proveedores' => 'proveedor']);

    // ========================================
    // CUENTAS POR PAGAR
    // ========================================
    Route::get('/cuentas-por-pagar', [CuentaPorPagarController::class, 'index'])->name('cuentas-por-pagar.index');
    Route::get('/cuentas-por-pagar/{cuentaPorPagar}', [CuentaPorPagarController::class, 'show'])->name('cuentas-por-pagar.show');
    Route::post('/cuentas-por-pagar/{cuentaPorPagar}/pagar', [CuentaPorPagarController::class, 'registrarPago'])->name('cuentas-por-pagar.registrar-pago');
    Route::get('/cuentas-por-pagar/{cuentaPorPagar}/comprobante', [CuentaPorPagarController::class, 'verComprobante'])->name('cuentas-por-pagar.ver-comprobante');
    Route::get('/cuentas-por-pagar/{cuentaPorPagar}/comprobante/descargar', [CuentaPorPagarController::class, 'descargarComprobante'])->name('cuentas-por-pagar.descargar-comprobante');

    // ========================================
    // REMISIONES
    // ========================================
    Route::get('/remisiones/crear', [RemisionController::class, 'create'])->name('remisiones.create');
    Route::get('/remisiones/buscar-clientes', [RemisionController::class, 'buscarClientes'])->name('remisiones.buscar-clientes');
    Route::get('/remisiones/buscar-productos', [RemisionController::class, 'buscarProductos'])->name('remisiones.buscar-productos');
    Route::get('/remisiones', [RemisionController::class, 'index'])->name('remisiones.index');
    Route::post('/remisiones', [RemisionController::class, 'store'])->name('remisiones.store');
    Route::get('/remisiones/{remision}', [RemisionController::class, 'show'])->name('remisiones.show');
    Route::get('/remisiones/{remision}/editar', [RemisionController::class, 'edit'])->name('remisiones.edit');
    Route::put('/remisiones/{remision}', [RemisionController::class, 'update'])->name('remisiones.update');
    Route::delete('/remisiones/{remision}', [RemisionController::class, 'destroy'])->name('remisiones.destroy');
    Route::post('/remisiones/{remision}/enviar', [RemisionController::class, 'enviar'])->name('remisiones.enviar');
    Route::post('/remisiones/{remision}/entregar', [RemisionController::class, 'entregar'])->name('remisiones.entregar');
    Route::post('/remisiones/{remision}/cancelar', [RemisionController::class, 'cancelar'])->name('remisiones.cancelar');
    Route::get('/remisiones/{remision}/ver-pdf', [RemisionController::class, 'verPDF'])->name('remisiones.ver-pdf');
    Route::get('/remisiones/{remision}/descargar-pdf', [RemisionController::class, 'descargarPDF'])->name('remisiones.descargar-pdf');

    // ========================================
    // LOGÍSTICA (envíos, seguimiento factura / remisión)
    // ========================================
    Route::get('/logistica/buscar-facturas', [LogisticaController::class, 'buscarFacturas'])->name('logistica.buscar-facturas');
    Route::get('/logistica/buscar-remisiones', [LogisticaController::class, 'buscarRemisiones'])->name('logistica.buscar-remisiones');
    Route::get('/logistica/cliente/{cliente}/direcciones-entrega', [LogisticaController::class, 'direccionesCliente'])->name('logistica.cliente-direcciones');
    Route::get('/logistica/factura/{factura}/lineas', [LogisticaController::class, 'lineasFactura'])->name('logistica.factura-lineas');
    Route::get('/logistica/remision/{remision}/lineas', [LogisticaController::class, 'lineasRemision'])->name('logistica.remision-lineas');
    Route::get('/logistica/elegir-origen', [LogisticaController::class, 'elegirOrigen'])->name('logistica.elegir-origen');
    Route::match(['get', 'post'], '/logistica/elegir-origen-masivo', [LogisticaController::class, 'elegirOrigenMasivo'])->name('logistica.elegir-origen-masivo');
    Route::post('/logistica/abandonar-cola-masiva', [LogisticaController::class, 'abandonarColaMasiva'])->name('logistica.abandonar-cola-masiva');
    Route::get('/logistica/crear', [LogisticaController::class, 'create'])->name('logistica.create');
    Route::post('/logistica', [LogisticaController::class, 'store'])->name('logistica.store');
    Route::get('/logistica', [LogisticaController::class, 'index'])->name('logistica.index');
    Route::get('/logistica/{envio}/ver-pdf', [LogisticaController::class, 'verPdf'])->name('logistica.ver-pdf');
    Route::get('/logistica/{envio}/descargar-pdf', [LogisticaController::class, 'descargarPdf'])->name('logistica.descargar-pdf');
    Route::get('/logistica/{envio}', [LogisticaController::class, 'show'])->name('logistica.show');
    Route::put('/logistica/{envio}', [LogisticaController::class, 'update'])->name('logistica.update');

    // ───── CLIENTES ───── ✅
    Route::get('/clientes/buscar', [ClienteController::class, 'buscar'])->name('clientes.buscar');
    Route::resource('clientes', ClienteController::class);
    Route::resource('clientes.contactos', ClienteContactoController::class)->parameters(['contactos' => 'contacto']);
    Route::post('/clientes/{cliente}/direcciones-entrega', [ClienteDireccionEntregaController::class, 'store'])
        ->name('clientes.direcciones-entrega.store');
    Route::put('/clientes/{cliente}/direcciones-entrega/{direccionEntrega}', [ClienteDireccionEntregaController::class, 'update'])
        ->name('clientes.direcciones-entrega.update');
    Route::delete('/clientes/{cliente}/direcciones-entrega/{direccionEntrega}', [ClienteDireccionEntregaController::class, 'destroy'])
        ->name('clientes.direcciones-entrega.destroy');
    Route::get('/clientes/{cliente}/direcciones-entrega', [ClienteDireccionEntregaController::class, 'index'])
        ->name('clientes.direcciones-entrega.index');
    Route::post('/clientes/{cliente}/metas-comerciales', [ClienteMetaComercialController::class, 'store'])
        ->name('clientes.metas-comerciales.store');
    Route::put('/clientes/{cliente}/metas-comerciales/{metaComercial}', [ClienteMetaComercialController::class, 'update'])
        ->name('clientes.metas-comerciales.update');
    Route::delete('/clientes/{cliente}/metas-comerciales/{metaComercial}', [ClienteMetaComercialController::class, 'destroy'])
        ->name('clientes.metas-comerciales.destroy');

    // ───── PRODUCTOS ───── ✅
    Route::get('/productos/revision-precios', [ProductoRevisionPrecioController::class, 'index'])->name('productos.revision-precios');
    Route::post('/productos/revision-precios/aplicar', [ProductoRevisionPrecioController::class, 'aplicar'])->name('productos.revision-precios.aplicar');
    Route::get('/productos/buscar-clave-sat', [ProductoController::class, 'buscarClaveSat'])->name('productos.buscar-clave-sat');
    Route::get('/productos/buscar-proveedores', [ProductoController::class, 'buscarProveedores'])->name('productos.buscar-proveedores');
    Route::get('/productos/plantilla', [ProductoController::class, 'descargarPlantilla'])->name('productos.plantilla');
    Route::post('/productos/importar-lote', [ProductoController::class, 'importarLote'])->name('productos.importar-lote');
    Route::get('/catalogo-online', [CatalogoOnlineController::class, 'index'])->name('catalogo-online.index');
    Route::put('/catalogo-online/productos/{producto}', [CatalogoOnlineController::class, 'updateProducto'])->name('catalogo-online.productos.update');
    Route::resource('productos', ProductoController::class);
    Route::patch('/productos/{producto}/estado', [ProductoController::class, 'actualizarEstado'])->name('productos.estado');
    Route::put('/productos/{producto}/precios', [ProductoController::class, 'updatePrecios'])->name('productos.precios.update');
    Route::post('/productos/{producto}/proveedores-codigo', [ProductoProveedorController::class, 'save'])->name('productos.proveedores-codigo.save');
    Route::delete('/productos/{producto}/proveedores-codigo/{productoProveedor}', [ProductoProveedorController::class, 'destroy'])
        ->name('productos.proveedores-codigo.destroy');

    // ───── CATEGORIAS ───── ✅
    Route::resource('categorias', CategoriaProductoController::class)->except(['create', 'edit', 'show']);

    // ───── INVENTARIO ─────
    Route::get('/inventario/buscar-productos', [InventarioController::class, 'buscarProductos'])->name('inventario.buscar-productos');
    Route::get('/inventario', [InventarioController::class, 'index'])->name('inventario.index');
    Route::get('/inventario/movimientos', [InventarioController::class, 'movimientos'])->name('inventario.movimientos');
    Route::get('/inventario/movimientos/crear', [InventarioController::class, 'createMovimiento'])->name('inventario.create-movimiento');
    Route::post('/inventario/movimientos', [InventarioController::class, 'storeMovimiento'])->name('inventario.store-movimiento');
    Route::get('/inventario/movimientos/{movimiento}', [InventarioController::class, 'showMovimiento'])->name('inventario.movimiento.show');
    Route::post('/inventario/movimientos/{movimiento}/reversar', [InventarioController::class, 'reversarMovimiento'])->name('inventario.movimiento.reversar');
    Route::get('/inventario/producto/{producto}', [InventarioController::class, 'showProducto'])->name('inventario.show-producto');
    Route::get('/inventario/kardex', [InventarioController::class, 'kardex'])->name('inventario.kardex');
    Route::get('/inventario/kardex/pdf', [InventarioController::class, 'descargarKardexPdf'])->name('inventario.kardex.pdf');

    // ───── SUGERENCIAS (partidas para cotizar manual) ─────
    Route::get('/sugerencias/buscar', [SugerenciaController::class, 'buscar'])->name('sugerencias.buscar');
    Route::resource('sugerencias', SugerenciaController::class)->parameters(['sugerencias' => 'sugerencia']);

    // ───── FACTURAS ───── ✅
    Route::get('/facturas-para-relacion/listar', [FacturaController::class, 'listarParaRelacion'])->name('facturas.listar-para-relacion');
    Route::get('/facturas/buscar-productos', [FacturaController::class, 'buscarProductos'])->name('facturas.buscar-productos');
    Route::resource('facturas', FacturaController::class);
    Route::post('/facturas/{factura}/timbrar', [FacturaController::class, 'timbrar'])->name('facturas.timbrar');
    Route::post('/facturas/{factura}/sincronizar-clave-sat', [FacturaController::class, 'sincronizarClaveSat'])->name('facturas.sincronizar-clave-sat');
    Route::post('/facturas/{factura}/generar-pdf', [FacturaController::class, 'generarPDF'])->name('facturas.generar-pdf');
    Route::delete('/facturas/{factura}/cancelar', [FacturaController::class, 'cancelar'])->name('facturas.cancelar');
    Route::get('/facturas/{factura}/descargar-xml', [FacturaController::class, 'descargarXML'])->name('facturas.descargar-xml');
    Route::get('/facturas/{factura}/descargar-xml-cancelacion', [FacturaController::class, 'descargarXmlCancelacion'])->name('facturas.descargar-xml-cancelacion');
    Route::get('/facturas/{factura}/descargar-pdf-acuse-cancelacion', [FacturaController::class, 'descargarPdfAcuseCancelacion'])->name('facturas.descargar-pdf-acuse-cancelacion');
    Route::get('/facturas/{factura}/obtener-acuse-cancelacion', [FacturaController::class, 'obtenerAcuseCancelacion'])->name('facturas.obtener-acuse-cancelacion');
    Route::post('/facturas/{factura}/actualizar-estatus-cancelacion', [FacturaController::class, 'actualizarEstatusCancelacion'])->name('facturas.actualizar-estatus-cancelacion');
    Route::get('/facturas/{factura}/ver-pdf', [FacturaController::class, 'verPDF'])->name('facturas.ver-pdf');
    Route::get('/facturas/{factura}/descargar-pdf', [FacturaController::class, 'descargarPDF'])->name('facturas.descargar-pdf');
    Route::post('/facturas/{factura}/soporte', [FacturaController::class, 'subirSoporte'])->name('facturas.soporte.store');
    Route::get('/facturas/{factura}/soporte', [FacturaController::class, 'verSoporte'])->name('facturas.soporte.ver');
    Route::delete('/facturas/{factura}/soporte', [FacturaController::class, 'eliminarSoporte'])->name('facturas.soporte.destroy');

    // ───── LISTAS DE PRECIOS ─────
    Route::get('/listas-precios/crear', [ListaPrecioController::class, 'create'])->name('listas-precios.create');
    Route::get('/listas-precios', [ListaPrecioController::class, 'index'])->name('listas-precios.index');
    Route::post('/listas-precios', [ListaPrecioController::class, 'store'])->name('listas-precios.store');
    Route::get('/listas-precios/{listaPrecio}', [ListaPrecioController::class, 'show'])->name('listas-precios.show');
    Route::get('/listas-precios/{listaPrecio}/ver-pdf', [ListaPrecioController::class, 'verPDF'])->name('listas-precios.ver-pdf');
    Route::get('/listas-precios/{listaPrecio}/ver-pdf-cliente', [ListaPrecioController::class, 'verPDFCliente'])->name('listas-precios.ver-pdf-cliente');
    Route::get('/listas-precios/{listaPrecio}/descargar-pdf', [ListaPrecioController::class, 'descargarPDF'])->name('listas-precios.descargar-pdf');
    Route::get('/listas-precios/{listaPrecio}/editar', [ListaPrecioController::class, 'edit'])->name('listas-precios.edit');
    Route::get('/listas-precios/{listaPrecio}/editar-masivamente', [ListaPrecioController::class, 'editarMasivamente'])->name('listas-precios.editar-masivamente');
    Route::get('/listas-precios/{listaPrecio}/descargar-plantilla', [ListaPrecioController::class, 'descargarPlantilla'])->name('listas-precios.descargar-plantilla');
    Route::post('/listas-precios/{listaPrecio}/importar-masivo', [ListaPrecioController::class, 'importarMasivo'])->name('listas-precios.importar-masivo');
    Route::put('/listas-precios/{listaPrecio}', [ListaPrecioController::class, 'update'])->name('listas-precios.update');
    Route::patch('/listas-precios/{listaPrecio}/toggle-activo', [ListaPrecioController::class, 'toggleActivo'])->name('listas-precios.toggle-activo');
    Route::delete('/listas-precios/{listaPrecio}', [ListaPrecioController::class, 'destroy'])->name('listas-precios.destroy');

    // ───── CATÁLOGOS SAT (Facturación) ─────
    Route::get('/catalogos-sat', [CatalogosSatController::class, 'index'])->name('catalogos-sat.index');
    Route::resource('catalogos-sat/regimenes-fiscales', RegimenFiscalController::class)->parameters(['regimenes_fiscales' => 'regimenes_fiscale'])->names('catalogos-sat.regimenes-fiscales');
    Route::resource('catalogos-sat/usos-cfdi', UsoCfdiController::class)->parameters(['usos_cfdi' => 'usos_cfdi'])->names('catalogos-sat.usos-cfdi');
    Route::resource('catalogos-sat/formas-pago', FormaPagoController::class)->parameters(['formas_pago' => 'formas_pago'])->names('catalogos-sat.formas-pago');
    Route::resource('catalogos-sat/metodos-pago', MetodoPagoController::class)->parameters(['metodos_pago' => 'metodos_pago'])->names('catalogos-sat.metodos-pago');
    Route::resource('catalogos-sat/monedas', MonedaController::class)->parameters(['monedas' => 'moneda'])->names('catalogos-sat.monedas');
    Route::resource('catalogos-sat/unidades-medida', UnidadMedidaSatController::class)->parameters(['unidades_medida' => 'unidades_medida'])->names('catalogos-sat.unidades-medida');
    Route::get('/catalogos-sat/claves-producto-servicio/plantilla', [ClaveProdServicioController::class, 'descargarPlantilla'])->name('catalogos-sat.claves-producto-servicio.plantilla');
    Route::post('/catalogos-sat/claves-producto-servicio/importar', [ClaveProdServicioController::class, 'importar'])->name('catalogos-sat.claves-producto-servicio.importar');
    Route::resource('catalogos-sat/claves-producto-servicio', ClaveProdServicioController::class)->parameters(['claves_producto_servicio' => 'claves_producto_servicio'])->names('catalogos-sat.claves-producto-servicio')->except(['show']);
    Route::get('/catalogos-sat/isr-resico', [IsrResicoController::class, 'index'])->name('catalogos-sat.isr-resico.index');
    Route::put('/catalogos-sat/isr-resico', [IsrResicoController::class, 'update'])->name('catalogos-sat.isr-resico.update');

    // ───── CUENTAS POR COBRAR ───── ✅
    Route::get('/cuentas-cobrar', [CuentaPorCobrarController::class, 'index'])->name('cuentas-cobrar.index');
    Route::get('/cuentas-cobrar/{cuentaPorCobrar}', [CuentaPorCobrarController::class, 'show'])->name('cuentas-cobrar.show');

    // ───── ESTADO DE CUENTA ─────
    Route::get('/estado-cuenta', [EstadoCuentaController::class, 'index'])->name('estado-cuenta.index');
    Route::get('/estado-cuenta/ver', [EstadoCuentaController::class, 'ver'])->name('estado-cuenta.ver');
    Route::get('/estado-cuenta/pdf', [EstadoCuentaController::class, 'pdf'])->name('estado-cuenta.pdf');
    Route::get('/estado-cuenta/export', [EstadoCuentaController::class, 'export'])->name('estado-cuenta.export');

    // ───── COMPLEMENTOS DE PAGO ───── ✅
    // IMPORTANTE: Rutas específicas ANTES de rutas con parámetros
    Route::get('/complementos/crear', [ComplementoPagoController::class, 'create'])->name('complementos.create');
    Route::get('/complementos/facturas-pendientes', [ComplementoPagoController::class, 'facturasPendientes'])->name('complementos.facturas-pendientes');
    Route::get('/complementos-para-relacion/listar', [ComplementoPagoController::class, 'listarParaRelacion'])->name('complementos.listar-para-relacion');
    Route::get('/complementos', [ComplementoPagoController::class, 'index'])->name('complementos.index');
    Route::post('/complementos', [ComplementoPagoController::class, 'store'])->name('complementos.store');
    Route::get('/complementos/{complemento}', [ComplementoPagoController::class, 'show'])->name('complementos.show');
    Route::get('/complementos/{complemento}/editar', [ComplementoPagoController::class, 'edit'])->name('complementos.edit');
    Route::put('/complementos/{complemento}', [ComplementoPagoController::class, 'update'])->name('complementos.update');
    Route::delete('/complementos/{complemento}', [ComplementoPagoController::class, 'destroy'])->name('complementos.destroy');
    Route::post('/complementos/{complemento}/timbrar', [ComplementoPagoController::class, 'timbrar'])->name('complementos.timbrar');
    Route::get('/complementos/{complemento}/ver-pdf', [ComplementoPagoController::class, 'verPDF'])->name('complementos.ver-pdf');
    Route::get('/complementos/{complemento}/descargar-pdf', [ComplementoPagoController::class, 'descargarPDF'])->name('complementos.descargar-pdf');
    Route::get('/complementos/{complemento}/descargar-xml', [ComplementoPagoController::class, 'descargarXML'])->name('complementos.descargar-xml');
    Route::post('/complementos/{complemento}/cancelar', [ComplementoPagoController::class, 'cancelar'])->name('complementos.cancelar');
    Route::get('/complementos/{complemento}/descargar-xml-cancelacion', [ComplementoPagoController::class, 'descargarXmlCancelacion'])->name('complementos.descargar-xml-cancelacion');
    Route::get('/complementos/{complemento}/descargar-pdf-acuse-cancelacion', [ComplementoPagoController::class, 'descargarPdfAcuseCancelacion'])->name('complementos.descargar-pdf-acuse-cancelacion');
    Route::get('/complementos/{complemento}/obtener-acuse-cancelacion', [ComplementoPagoController::class, 'obtenerAcuseCancelacion'])->name('complementos.obtener-acuse-cancelacion');
    Route::post('/complementos/{complemento}/actualizar-estatus-cancelacion', [ComplementoPagoController::class, 'actualizarEstatusCancelacion'])->name('complementos.actualizar-estatus-cancelacion');

    // ───── DEVOLUCIONES ─────
    Route::get('/devoluciones', [DevolucionController::class, 'index'])->name('devoluciones.index');
    Route::get('/devoluciones/crear', [DevolucionController::class, 'create'])->name('devoluciones.create');
    Route::post('/devoluciones', [DevolucionController::class, 'store'])->name('devoluciones.store');
    Route::get('/devoluciones/{devolucion}', [DevolucionController::class, 'show'])->name('devoluciones.show');
    Route::post('/devoluciones/{devolucion}/autorizar', [DevolucionController::class, 'autorizar'])->name('devoluciones.autorizar');
    Route::post('/devoluciones/{devolucion}/cancelar', [DevolucionController::class, 'cancelar'])->name('devoluciones.cancelar');

    // ───── NOTAS DE CRÉDITO ─────
    Route::get('/notas-credito', [NotaCreditoController::class, 'index'])->name('notas-credito.index');
    Route::get('/notas-credito/crear', [NotaCreditoController::class, 'create'])->name('notas-credito.create');
    Route::post('/notas-credito', [NotaCreditoController::class, 'store'])->name('notas-credito.store');
    Route::get('/notas-credito/{notaCredito}', [NotaCreditoController::class, 'show'])->name('notas-credito.show');
    Route::get('/notas-credito/{notaCredito}/editar', [NotaCreditoController::class, 'edit'])->name('notas-credito.edit');
    Route::put('/notas-credito/{notaCredito}', [NotaCreditoController::class, 'update'])->name('notas-credito.update');
    Route::delete('/notas-credito/{notaCredito}', [NotaCreditoController::class, 'destroy'])->name('notas-credito.destroy');
    Route::post('/notas-credito/{notaCredito}/timbrar', [NotaCreditoController::class, 'timbrar'])->name('notas-credito.timbrar');
    Route::get('/notas-credito/{notaCredito}/ver-pdf', [NotaCreditoController::class, 'verPDF'])->name('notas-credito.ver-pdf');
    Route::get('/notas-credito/{notaCredito}/descargar-pdf', [NotaCreditoController::class, 'descargarPDF'])->name('notas-credito.descargar-pdf');
    Route::get('/notas-credito/{notaCredito}/descargar-xml', [NotaCreditoController::class, 'descargarXML'])->name('notas-credito.descargar-xml');

    // ───── BUSCADOR GLOBAL ─────
    Route::get('/buscar', [GlobalSearchController::class, 'search'])->name('global.search');

    // ───── NOTIFICACIONES (Admin) ─────
    Route::get('/notificaciones/admin/resumen', [\App\Http\Controllers\Web\NotificacionesController::class, 'resumen'])
        ->name('notificaciones.admin.resumen')
        ->middleware('can:notificaciones.ver');

    Route::get('/notificaciones/admin', [\App\Http\Controllers\Web\NotificacionesController::class, 'admin'])
        ->name('notificaciones.admin')
        ->middleware('can:notificaciones.ver');

    Route::post('/notificaciones/admin/leer', [\App\Http\Controllers\Web\NotificacionesController::class, 'leer'])
        ->name('notificaciones.admin.leer')
        ->middleware('can:notificaciones.ver');

    // ───── SISTEMA: Usuarios, Roles, Importador CFDI, Cancelaciones administrativas ─────
    Route::middleware('can:cancelaciones_administrativas.administrar')->group(function () {
        Route::get('/cancelaciones-administrativas', [CancelacionAdministrativaController::class, 'index'])->name('cancelaciones-administrativas.index');
        Route::get('/cancelaciones-administrativas/crear', [CancelacionAdministrativaController::class, 'create'])->name('cancelaciones-administrativas.create');
        Route::post('/cancelaciones-administrativas', [CancelacionAdministrativaController::class, 'store'])->name('cancelaciones-administrativas.store');
        Route::get('/cancelaciones-administrativas/{cancelacion}', [CancelacionAdministrativaController::class, 'show'])->name('cancelaciones-administrativas.show');
        // Compatibilidad: POST antiguo por factura
        Route::post('/cancelaciones-administrativas/{factura}/ejecutar', [CancelacionAdministrativaController::class, 'ejecutar'])->name('cancelaciones-administrativas.ejecutar');
    });
    Route::post('/facturas/{factura}/reactivar-cancelacion-administrativa', [CancelacionAdministrativaController::class, 'revertir'])
        ->name('facturas.reactivar-cancelacion-administrativa')
        ->middleware('can:cancelaciones_administrativas.revertir');
    Route::get('/importador-cfdi', [ImportadorCfdiController::class, 'index'])->name('importador-cfdi.index');
    Route::post('/importador-cfdi', [ImportadorCfdiController::class, 'store'])->name('importador-cfdi.store');
    Route::resource('usuarios', UsuarioController::class)->parameters(['usuarios' => 'usuario']);
    Route::put('/usuarios/{usuario}/meta-comercial', [UsuarioMetaComercialController::class, 'update'])
        ->name('usuarios.meta-comercial.update');
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::get('/roles/{role}', [RoleController::class, 'show'])->name('roles.show');
    Route::get('/roles/{role}/editar', [RoleController::class, 'edit'])->name('roles.edit');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');

    Route::redirect('/auditoria', '/auditoria/rendimiento');
    Route::get('/auditoria/rendimiento', [AuditoriaController::class, 'rendimiento'])->name('auditoria.rendimiento');
    Route::get('/auditoria/errores', [AuditoriaController::class, 'errores'])->name('auditoria.errores');

    // Beacon de carga de página (cualquier usuario autenticado; no exige auditoria.ver).
    Route::post('/rendimiento/pagina', [AuditoriaController::class, 'registrarPagina'])->name('rendimiento.pagina');

});
