@extends('layouts.app')
{{-- resources/views/cotizaciones/create.blade.php --}}

@php
$isEdit = isset($cotizacion);
$folioMostrar = $isEdit ? $cotizacion->folio : $folio;

$breadcrumbs = [
    ['title' => 'Cotizaciones', 'url' => route('cotizaciones.index')],
    [
        'title' => $isEdit
            ? $folioMostrar
            : 'Nueva Cotización'
    ]
];
@endphp

@section('title', $isEdit ? 'Editar Cotización ' . $folioMostrar : 'Nueva Cotización')
@section('page-title')
    @if($isEdit)
        ✏️ Editar Cotización {{ $folioMostrar }}
    @else
        📝 Nueva Cotización
        <span class="page-title-folio-badge" title="Próximo folio">{{ $folioMostrar }}</span>
    @endif
@endsection
@section('page-subtitle', $isEdit
    ? 'Modifica los datos del presupuesto'
    : 'Crear presupuesto para tu cliente')

@section('content')

<form action="{{ route('cotizaciones.store') }}" method="POST" id="cotizacionForm" enctype="multipart/form-data">
@csrf
<input type="hidden" name="cotizacion_id" id="cotizacion_id_field" value="{{ $isEdit ? $cotizacion->id : '' }}">
<div id="imagenesHiddenContainer" style="display:none;" aria-hidden="true"></div>

<div style="display:flex; flex-direction:column; gap:20px;">

    {{-- Fila 1: Cliente | Condiciones | Información General --}}
    <div class="responsive-grid cotizacion-create-top-grid">
        <div class="card card-search">
            <div class="card-header">
                <div class="card-title">👤 Cliente</div>
            </div>
            <div class="card-body">
                <div class="form-group search-box">
                    <label class="form-label">Buscar Cliente <span class="req">*</span></label>
                    <input type="text"
                           id="buscarCliente"
                           value="{{ $isEdit ? $cotizacion->cliente->nombre : '' }}"
                           placeholder="Escribe nombre o RFC..."
                           autocomplete="off"
                           class="form-control">

                    <input type="hidden" name="cliente_id" id="cliente_id"
                           value="{{ $isEdit ? $cotizacion->cliente_id : '' }}" required>

                    <div id="clienteResults" class="autocomplete-results"></div>
                </div>

                <div id="clienteInfo" style="display:none; margin-top:14px;">
                    <div style="background: var(--color-gray-50);
                                border:1.5px solid var(--color-gray-200);
                                border-radius: var(--radius-md);
                                padding:12px 16px;
                                display:flex;
                                justify-content:space-between;
                                align-items:center;">
                        <div>
                            <div class="fw-bold" id="clienteNombre" style="font-size:14px;"></div>
                            <div class="text-muted mt-4" id="clienteRfc" style="font-size:13px;"></div>
                        </div>
                        <button type="button" onclick="limpiarCliente()" class="btn btn-light btn-sm">
                            Cambiar
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title">💳 Condiciones comerciales</div>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Tipo de Venta <span class="req">*</span></label>
                    <select name="tipo_venta" id="tipoVenta"
                            onchange="onTipoVentaChange()" class="form-control">
                        <option value="contado" {{ ($isEdit && $cotizacion->tipo_venta === 'contado') ? 'selected' : '' }}>
                            Contado
                        </option>
                        <option value="credito" {{ ($isEdit && $cotizacion->tipo_venta === 'credito') ? 'selected' : '' }}>
                            Crédito
                        </option>
                    </select>
                </div>
                <div class="form-row responsive-grid" id="condicionesPagoRow"
                     style="display:grid; grid-template-columns:minmax(100px, 0.9fr) minmax(0, 2.1fr); gap:16px; margin-bottom:0;">
                    <div class="form-group" id="diasCreditoGroup" style="display:none; margin-bottom:0;">
                        <label class="form-label">Días de Crédito</label>
                        <input type="number"
                            name="dias_credito"
                            id="diasCredito"
                            value="{{ $isEdit ? (int) $cotizacion->dias_credito_aplicados : 0 }}"
                            min="0"
                            class="form-control">
                    </div>
                    <div class="form-group" id="formaPagoGroup" style="margin-bottom:0; grid-column: 1 / -1;">
                        <label class="form-label">Forma de pago</label>
                        <select name="forma_pago" id="formaPagoCotizacion" class="form-control">
                            @foreach($formasPago ?? [] as $fp)
                                <option value="{{ $fp->clave }}" {{ ($isEdit && ($cotizacion->forma_pago ?? '03') == $fp->clave) || (!$isEdit && old('forma_pago', '03') == $fp->clave) ? 'selected' : '' }}>{{ $fp->etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title">📋 Información General</div>
            </div>
            <div class="card-body">
                <div class="form-row responsive-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
                    <div class="form-group">
                        <label class="form-label">Fecha de Emisión <span class="req">*</span></label>
                        <input type="date"
                               name="fecha"
                               value="{{ $isEdit ? $cotizacion->fecha->format('Y-m-d') : date('Y-m-d') }}"
                               required class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Válida Hasta <span class="req">*</span></label>
                        <input type="date"
                               name="fecha_vencimiento"
                               value="{{ $isEdit ? $cotizacion->fecha_vencimiento->format('Y-m-d') : date('Y-m-d', strtotime('+15 days')) }}"
                               required class="form-control">
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="tiempoEntrega">Tiempo de entrega</label>
                    <input type="text"
                           name="tiempo_entrega"
                           id="tiempoEntrega"
                           class="form-control"
                           maxlength="120"
                           value="{{ old('tiempo_entrega', $isEdit ? ($cotizacion->tiempo_entrega ?? '') : '') }}"
                           placeholder="Ej. 3 días hábiles, 7-10 días, Según existencia"
                           autocomplete="off">
                    <span class="form-hint" style="margin-top:6px;display:block;">General de la cotización (a partir de confirmación o anticipo). Puedes precisar por partida con el botón +.</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Cargar desde Lista de Precios (visible cuando hay cliente) --}}
        <div class="card card-search" id="cardListaPrecios" style="display:none;">
            <div class="card-header">
                <div class="card-title">💰 Cargar desde Lista de Precios</div>
            </div>
            <div class="card-body" id="cardListaPreciosBody" style="display:grid;grid-template-columns:1fr;gap:24px;align-items:start;">
                <div class="form-group">
                    <label class="form-label">Lista asignada al cliente</label>
                    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
                        <select id="selectListaPrecio" class="form-control" style="flex:1;min-width:200px;">
                            <option value="">— Selecciona una lista —</option>
                        </select>
                        <button type="button" id="btnCargarLista" class="btn btn-primary" disabled>
                            Cargar todos
                        </button>
                    </div>
                </div>
                <div class="form-group search-box" id="searchListaPrecioBox" style="display:none; position:relative; z-index:1600;">
                    <label class="form-label">Buscar producto en la lista</label>
                    <input type="text" id="buscarProductoLista" placeholder="Buscar por código o nombre..." autocomplete="off" class="form-control">
                    <div id="productoListaResults" class="autocomplete-results" style="min-width:100%; z-index:1600;"></div>
                    <span class="form-hint" style="margin-top:8px;display:block;">Selecciona una lista y busca productos para cargarlos con el precio de la lista.</span>
                </div>
            </div>
        </div>

    {{-- Fila 2: Productos y Servicios (ancho completo) --}}
    <div class="card card-search">
            <div class="card-header">
                <div class="card-title">📦 Productos y Servicios</div>
                <div class="cotizacion-excel-actions">
                    <button type="button" onclick="importarExcel()">Importar</button>
                    <button type="button" onclick="exportarExcel()">Exportar</button>
                    <button type="button" onclick="descargarPlantilla()">Plantilla</button>
                    <button type="button" onclick="agregarManual()" class="btn btn-primary btn-sm">
                        ➕ Agregar
                    </button>
                    <input type="file" id="importExcelInput" accept=".xlsx,.xls,.csv" style="display:none" onchange="procesarImportExcel(event)">
                </div>
            </div>

            <div class="card-body" style="padding:0;">

                <div class="search-box" style="padding:16px;">
                    <input type="text"
                           id="buscarProducto"
                           placeholder="Buscar por código o nombre..."
                           autocomplete="off"
                           class="form-control">
                    <div id="productoResults" class="autocomplete-results"></div>
                </div>

                <div class="table-container" style="border:none; box-shadow:none; border-radius:0; margin-bottom:0;">
                    <table class="table-productos-cotizacion" style="table-layout:fixed; width:100%;">
                        <colgroup>
                            <col style="width:92px;">
                            <col>
                            <col style="width:76px;">
                            <col style="width:64px;">
                            <col style="width:92px;">
                            <col style="width:72px;">
                            <col style="width:60px;">
                            <col style="width:70px;">
                            <col style="width:92px;">
                            <col style="width:96px;">
                            <col style="width:96px;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="td-center">Origen</th>
                                <th>Descripción</th>
                                <th class="td-center">Cantidad</th>
                                <th class="td-center">Unidad</th>
                                <th class="td-right" title="Costo unitario (sin IVA)">C. unit.</th>
                                <th class="td-center" title="Margen % (ej. 30 = 30 %, no 0.30)">% Util.</th>
                                <th class="td-center">Desc%</th>
                                <th class="td-center">IVA</th>
                                <th class="td-right">Subtotal</th>
                                <th class="td-right">Total</th>
                                <th class="td-right"></th>
                            </tr>
                        </thead>
                        <tbody id="productosBody">
                            <tr id="emptyRow">
                                <td colspan="11">
                                    <div style="padding:40px 20px; text-align:center; color:var(--color-gray-500);">
                                        <div style="font-size:36px; margin-bottom:10px; opacity:0.3;">📦</div>
                                        <div class="fw-600">Sin productos agregados</div>
                                        <div style="font-size:13px; margin-top:4px;">
                                            Usa el buscador para añadir productos
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                {{-- Dropdown de sugerencias posicionado fuera de la tabla para que se vea encima (igual que cliente/producto) --}}
                <div id="sugerenciaResultsFlotante" class="autocomplete-results autocomplete-results-flotante" style="display:none; position:fixed; z-index:2000;"></div>

                {{-- Mismo Agregar abajo a la izquierda: evita subir al header con muchas partidas --}}
                <div class="cotizacion-productos-footer">
                    <button type="button" onclick="agregarManual()" class="btn btn-primary btn-sm">
                        ➕ Agregar
                    </button>
                </div>

            </div>
        </div>

    {{-- Fila 3: Condiciones y Observaciones | Totales --}}
    <div class="responsive-grid cotizacion-create-bottom-grid">
        <div class="card">
            <div class="card-header">
                <div class="card-title">📄 Condiciones y Observaciones</div>
            </div>
            <div class="card-body">

                <div class="form-group">
                    <label class="form-label">Condiciones Comerciales</label>
                    <textarea name="condiciones_pago" class="form-control" rows="3">{{ 
                $isEdit 
                    ? $cotizacion->condiciones_pago 
                    : "Precios más IVA. Vigencia 15 días.\ntoda cancelación / devolución genera un 20% de penalización y se tiene un plazo máximo de 5 días a partir de la recepción del material para solicitarla y queda sujeta a previa autorización." 
                }}</textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Observaciones</label>
                    <textarea name="observaciones" class="form-control" rows="3">
    {{ $isEdit ? $cotizacion->observaciones : '' }}
                    </textarea>
                </div>

            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title">🔗 Referencia</div>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Referencia comercial</label>
                    <input type="text" name="referencia_comercial" class="form-control"
                           value="{{ old('referencia_comercial', $isEdit ? ($cotizacion->referencia_comercial ?? '') : '') }}"
                           placeholder="Ej. publicación, SKU externo…"
                           autocomplete="off">
                </div>
                <div class="form-group">
                    <label class="form-label">URL</label>
                    <input type="text" name="referencia_url" class="form-control"
                           value="{{ old('referencia_url', $isEdit ? ($cotizacion->referencia_url ?? '') : '') }}"
                           placeholder="https://…"
                           autocomplete="off">
                </div>
                <div class="form-group">
                    <label class="form-label">URL adicional</label>
                    <input type="text" name="referencia_url_2" class="form-control"
                           value="{{ old('referencia_url_2', $isEdit ? ($cotizacion->referencia_url_2 ?? '') : '') }}"
                           placeholder="https://…"
                           autocomplete="off">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Otra URL</label>
                    <input type="text" name="referencia_url_3" class="form-control"
                           value="{{ old('referencia_url_3', $isEdit ? ($cotizacion->referencia_url_3 ?? '') : '') }}"
                           placeholder="https://…"
                           autocomplete="off">
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="card-title">💰 Totales</div>
            </div>
            <div class="card-body">
                <div class="totales-panel">
                    <div class="totales-row">
                        <span>Subtotal</span>
                        <span class="monto text-mono" id="tSubtotal">$0.00</span>
                    </div>

                    <div class="totales-row" title="Utilidad en pesos (uso interno; no se incluye en el PDF del cliente)">
                        <span>Utilidad</span>
                        <span class="monto text-mono" id="tUtilidad">$0.00</span>
                    </div>

                    <div class="totales-row descuento" id="rowDescuento" style="display:none;">
                        <span>Descuento</span>
                        <span class="monto text-mono" id="tDescuento">−$0.00</span>
                    </div>

                    <div class="totales-row">
                        <span>IVA</span>
                        <span class="monto text-mono" id="tIva">$0.00</span>
                    </div>

                    <div class="totales-row descuento" id="rowIsrRetenido" style="display:none;">
                        <span>ISR retenido</span>
                        <span class="monto text-mono" id="tIsrRetenido">−$0.00</span>
                    </div>

                    <div class="totales-row grand">
                        <span>TOTAL</span>
                        <span class="monto" id="tTotal">$0.00</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Documentos de respaldo: solo leyenda (upload en el show) --}}
    <div class="card">
        <div class="card-header">
            <div class="card-title">📎 Documentos de respaldo</div>
        </div>
        <div class="card-body">
            <p style="margin: 0; font-size: 13px; color: var(--color-gray-600); line-height: 1.55;">
                @if($isEdit)
                    Después de guardar, puedes adjuntar PDFs de proveedor u otros soportes desde la ficha de la cotización.
                    Son de uso interno y no se envían al cliente ni se incluyen en el PDF.
                    <a href="{{ route('cotizaciones.show', $cotizacion->id) }}" style="margin-left: 4px;">Ir a la ficha →</a>
                @else
                    Después de guardar podrás adjuntar PDFs de proveedor u otros soportes desde la ficha de la cotización.
                    Son de uso interno y no se envían al cliente ni se incluyen en el PDF.
                @endif
            </p>
        </div>
    </div>

</div>

{{-- Botones --}}
<div class="card">
    <div class="card-body" style="display:flex; flex-direction:column; align-items:flex-end; gap:8px;">
        <div class="promafi-save-badges">
            <div id="promafiServerSaveBadge" class="promafi-server-save-badge" data-state="idle" style="display:none;" role="status" aria-live="polite"></div>
            <div id="promafiAutosaveStatus" class="promafi-autosave-status" style="display:none;"></div>
        </div>
        <div style="display:flex; gap:12px; justify-content:flex-end; width:100%;">
            <a href="{{ route('cotizaciones.index') }}" class="btn btn-light" id="btnCancelarCotizacion">Cancelar</a>
            <button type="submit" class="btn btn-primary" id="btnGuardarCotizacion">
                ✓ Guardar Cotización
            </button>
        </div>
    </div>
</div>

</form>

@include('partials.form_local_autosave')

<div id="promafiGuardandoOverlay" class="promafi-guardando-overlay" hidden>
    <div class="promafi-guardando-overlay__panel">
        <p class="promafi-guardando-overlay__title" id="promafiGuardandoTitle">Guardando cotización…</p>
        <p class="promafi-guardando-overlay__text" id="promafiGuardandoText">No cierres esta ventana hasta confirmar el guardado.</p>
    </div>
</div>

{{-- Modal: fallo al guardar --}}
<div id="modalGuardarFallido" class="modal">
    <div class="modal-box" style="max-width: 480px;">
        <div class="modal-header">
            <div class="modal-title">No se pudo guardar</div>
            <button type="button" class="modal-close" onclick="cerrarModalGuardarFallido()">✕</button>
        </div>
        <div class="modal-body">
            <p id="modalGuardarFallidoMsg" style="margin:0; line-height:1.6; color:var(--color-gray-700);">
                El guardado no se completó. Tus datos siguen en esta pantalla.
            </p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" onclick="cerrarModalGuardarFallido()">Seguir editando</button>
        </div>
    </div>
</div>

{{-- Modal: cambios sin guardar --}}
<div id="modalCambiosSinGuardar" class="modal">
    <div class="modal-box" style="max-width: 480px;">
        <div class="modal-header">
            <div class="modal-title">Cambios sin guardar</div>
            <button type="button" class="modal-close" onclick="continuarEditando()">✕</button>
        </div>
        <div class="modal-body">
            <p style="margin:0; line-height:1.6; color:var(--color-gray-700);">
                Tienes cambios que aún no se han confirmado en el servidor.
                ¿Deseas continuar en la cotización o salir sin guardar?
            </p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-light" onclick="salirSinGuardar()">Salir sin guardar</button>
            <button type="button" class="btn btn-primary" onclick="continuarEditando()">
                Continuar editando
            </button>
        </div>
    </div>
</div>

{{-- Modal: importar partidas con partidas existentes --}}
<div id="modalImportacionPartidas" class="modal">
    <div class="modal-box" style="max-width: 520px;">
        <div class="modal-header">
            <div class="modal-title">Importar partidas</div>
            <button type="button" class="modal-close" onclick="cerrarModalImportacion()">✕</button>
        </div>
        <div class="modal-body">
            <p style="margin:0; line-height:1.6; color:var(--color-gray-700);">
                Ya tienes partidas en la cotización. ¿Cómo deseas aplicar el archivo importado?
            </p>
            <ul style="margin:14px 0 0; padding-left:20px; color:var(--color-gray-700); line-height:1.6; font-size:14px;">
                <li style="margin-bottom:8px;"><strong>Reemplazar todo:</strong> elimina las partidas actuales y usa solo las del archivo.</li>
                <li><strong>Actualizar y agregar:</strong> actualiza cada fila existente y agrega las nuevas al final.</li>
            </ul>
        </div>
        <div class="modal-footer" style="flex-wrap:wrap;">
            <button type="button" class="btn btn-light" onclick="cerrarModalImportacion()">Cancelar importación</button>
            <button type="button" class="btn btn-light" onclick="importarActualizarFilas()">Actualizar y agregar</button>
            <button type="button" class="btn btn-primary" onclick="importarReemplazarTodo()">Reemplazar todo</button>
        </div>
    </div>
</div>

{{-- Modal: opciones de partida (+ imagen / tiempo de entrega) --}}
<div id="modalOpcionesPartida" class="modal">
    <div class="modal-box" style="max-width: 420px;">
        <div class="modal-header">
            <div class="modal-title">Opciones de partida <span id="modalOpcionesPartidaNum" class="text-muted" style="font-weight:500;"></span></div>
            <button type="button" class="modal-close" onclick="cerrarModalOpcionesPartida()" aria-label="Cerrar">✕</button>
        </div>
        <div class="modal-body" style="display:flex; flex-direction:column; gap:14px;">
            <div>
                <button type="button" id="btnModalAdjImagen" class="btn btn-outline w-full" style="justify-content:flex-start; text-align:left; padding:12px 14px; font-weight:600;" onclick="desdeModalAdjuntarImagen()">
                    Adjuntar imagen de partida
                </button>
                <div class="text-muted" style="display:flex; align-items:flex-start; gap:6px; margin-top:6px; font-size:12px; line-height:1.4;">
                    <span aria-hidden="true" style="flex:0 0 auto; display:inline-flex; align-items:center; justify-content:center; width:16px; height:16px; border-radius:50%; background:var(--color-gray-100); border:1px solid var(--color-gray-300); color:var(--color-gray-600); font-size:11px; font-weight:700; line-height:1;">¡</span>
                    <span>Hasta 3 fotos; se muestran en el anexo del PDF.</span>
                </div>
            </div>
            <div>
                <button type="button" class="btn btn-outline w-full" style="justify-content:flex-start; text-align:left; padding:12px 14px; font-weight:600;" onclick="desdeModalAbrirTiempoEntrega()">
                    Tiempo de entrega de esta partida
                </button>
                <div class="text-muted" style="display:flex; align-items:flex-start; gap:6px; margin-top:6px; font-size:12px; line-height:1.4;">
                    <span aria-hidden="true" style="flex:0 0 auto; display:inline-flex; align-items:center; justify-content:center; width:16px; height:16px; border-radius:50%; background:var(--color-gray-100); border:1px solid var(--color-gray-300); color:var(--color-gray-600); font-size:11px; font-weight:700; line-height:1;">¡</span>
                    <span>Aparece en el PDF junto a la descripción.</span>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-light" onclick="cerrarModalOpcionesPartida()">Cerrar</button>
        </div>
    </div>
</div>

{{-- Modal: editar tiempo de entrega por partida --}}
<div id="modalTiempoEntregaPartida" class="modal">
    <div class="modal-box" style="max-width: 460px;">
        <div class="modal-header">
            <div class="modal-title">Tiempo de entrega — partida <span id="modalTiempoEntregaPartidaNum"></span></div>
            <button type="button" class="modal-close" onclick="cerrarModalTiempoEntregaPartida()" aria-label="Cerrar">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="inputTiempoEntregaPartida">Texto en el PDF</label>
                <input type="text"
                       id="inputTiempoEntregaPartida"
                       class="form-control"
                       maxlength="120"
                       placeholder="Ej. 3 días, 3 días de entrega, 7-10 días hábiles"
                       autocomplete="off"
                       onkeydown="if(event.key==='Enter'){event.preventDefault();guardarTiempoEntregaPartidaModal();}">
                <span class="form-hint" style="margin-top:6px;display:block;">Déjalo vacío para quitar el badge de esta partida. El tiempo general de la cotización se mantiene aparte.</span>
            </div>
        </div>
        <div class="modal-footer" style="flex-wrap:wrap;">
            <button type="button" class="btn btn-light" onclick="quitarTiempoEntregaPartidaModal()">Quitar</button>
            <button type="button" class="btn btn-light" onclick="cerrarModalTiempoEntregaPartida()">Cancelar</button>
            <button type="button" class="btn btn-primary" onclick="guardarTiempoEntregaPartidaModal()">Guardar</button>
        </div>
    </div>
</div>

@endsection

@php
    $detallesIniciales = [];
    if (isset($cotizacion) && $cotizacion->detalles->count() > 0) {
        $detallesIniciales = $cotizacion->detalles->sortBy('orden')->values()->map(function ($d) {
            return [
                'id'        => $d->producto_id,
                'codigo'    => ($d->codigo === 'MANUAL' ? '-' : $d->codigo) ?? '-',
                'origen'    => $d->origen ?? '',
                'nombre'    => $d->descripcion ?? '',
                'cantidad'  => (float) $d->cantidad,
                'unidad'    => $d->unidad ?? $d->producto->unidad ?? 'PZA',
                'precio'    => (float) $d->precio_unitario,
                'utilidad'  => $d->utilidad !== null ? (float) $d->utilidad : '',
                'descuento' => (float) ($d->descuento_porcentaje ?? 0),
                'tasa_iva'  => $d->tasa_iva !== null ? (float) $d->tasa_iva : null,
                'manual'    => (bool) $d->es_producto_manual,
                'sugerencia_id' => $d->sugerencia_id,
                'tiempo_entrega' => $d->tiempo_entrega ?? '',
                'imagenes_existentes' => $d->rutasImagenes(),
                'imagenes_urls' => $d->imagenes_urls,
            ];
        })->all();
    }
@endphp

@push('styles')
<style>
/* Tabla productos: scroll horizontal; min-width = columnas fijas (~810px) + descripción (200px) */
.table-container .table-productos-cotizacion { min-width: 1010px; }
/* Descripción ancha, Origen = ancho C. unit.; columnas numéricas compactas */
.table-productos-cotizacion thead th:nth-child(2) { padding: 11px 16px; }
.table-productos-cotizacion thead th:not(:nth-child(2)) { padding: 11px 4px; white-space: nowrap; }
.table-productos-cotizacion tbody td { vertical-align: middle; }
.table-productos-cotizacion th:nth-child(2),
.table-productos-cotizacion td:nth-child(2) { min-width: 200px; }
.table-productos-cotizacion tbody td:nth-child(2) { padding: 12px 16px; vertical-align: middle; }
.table-productos-cotizacion tbody td:nth-child(2) .fw-600 {
    overflow-wrap: break-word;
    word-break: normal;
}
.table-productos-cotizacion tbody td:not(:nth-child(2)) { padding: 8px 4px; }
.table-productos-cotizacion tbody td:nth-child(10) { padding-right: 6px; }
.table-productos-cotizacion tbody td:last-child { padding: 8px 4px 8px 2px; }
/* Descripción: apariencia de 1 línea; crece solo al envolver (estilo Excel "Ajustar texto") */
.table-productos-cotizacion textarea.manual-desc-auto.form-control {
    resize: none;
    min-height: 0;
    height: auto;
    overflow-x: hidden;
    overflow-y: hidden;
    line-height: 1.45;
    font-size: 13px;
    white-space: pre-wrap;
    overflow-wrap: break-word;
    word-break: normal;
    box-sizing: border-box;
    transition: none;
}
.partida-acciones { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.partida-acciones-btns { display: flex; gap: 3px; flex-wrap: wrap; justify-content: flex-end; }
.partida-orden {
    display: flex;
    align-items: center;
    gap: 2px;
    margin-bottom: 2px;
}
.partida-orden-num {
    font-size: 11px;
    font-weight: 700;
    color: var(--color-gray-500);
    min-width: 18px;
    text-align: center;
    font-variant-numeric: tabular-nums;
}
.partida-orden .btn-icon {
    width: 24px;
    height: 24px;
    padding: 0;
    font-size: 11px;
    line-height: 1;
}
.partida-imagenes-preview { display: flex; flex-wrap: wrap; gap: 3px; justify-content: flex-end; max-width: 68px; }
.partida-meta-preview { display: flex; flex-direction: column; align-items: flex-end; gap: 3px; max-width: 92px; }
.partida-entrega-chip {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    max-width: 100%;
    padding: 2px 6px;
    border-radius: 999px;
    background: #EFF6FF;
    border: 1px solid #BFDBFE;
    color: #0B3C5D;
    font-size: 10px;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
}
.partida-entrega-chip span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 72px;
}
.partida-imagen-thumb {
    position: relative;
    width: 30px;
    height: 30px;
    border-radius: 4px;
    overflow: hidden;
    border: 1px solid var(--color-gray-200);
    background: var(--color-gray-50);
}
.partida-imagen-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.partida-imagen-thumb button {
    position: absolute;
    top: 0;
    right: 0;
    width: 14px;
    height: 14px;
    padding: 0;
    border: none;
    background: rgba(220, 38, 38, 0.9);
    color: #fff;
    font-size: 9px;
    line-height: 1;
    cursor: pointer;
    border-radius: 0 0 0 3px;
}
/* Inputs numéricos: padding horizontal reducido */
.table-productos-cotizacion .form-control-numeric { padding: 9px 6px; font-size: 13px; }
.table-productos-cotizacion .form-control-numeric:focus { padding: 9px 6px; }

.cotizacion-excel-actions {
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
}
.cotizacion-excel-actions button:not(.btn) {
    background: none;
    border: none;
    padding: 0;
    color: var(--color-primary);
    font-size: 13px;
    font-weight: 600;
    text-decoration: underline;
    cursor: pointer;
}
.cotizacion-excel-actions button:not(.btn):hover {
    color: var(--color-secondary);
}
.cotizacion-productos-footer {
    display: flex;
    justify-content: flex-start;
    align-items: center;
    padding: 12px 16px 16px;
    border-top: 1px solid var(--color-gray-200, #e5e7eb);
}

@media (max-width: 768px) {
    /* Móvil: scroll horizontal estable; descripción con ancho mínimo usable */
    .table-container .table-productos-cotizacion {
        min-width: 1010px;
    }
    .table-productos-cotizacion th:nth-child(2),
    .table-productos-cotizacion td:nth-child(2) {
        min-width: 200px;
    }
}

</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
let productos = [];
let timerCliente, timerProducto, timerSugerencia = {};
let abortCliente = null, abortProducto = null;
let lastSugerenciaRowIndex = 0;
let clienteTipoPersona = @json($isEdit ? ($cotizacion->cliente->tipo_persona ?? 'fisica') : 'fisica');
const empresaIsrConfig = {
    tipo_persona: @json($empresa->tipo_persona ?? 'moral'),
    regimen_fiscal: @json($empresa->regimen_fiscal ?? ''),
    regimen_resico: @json(config('isr_resico.regimen_clave', '626')),
    tasa_retencion: @json((float) config('isr_resico.tasa_retencion_pm_a_resico', 0.0125)),
};
const cotizacionDetallesIniciales = @json($detallesIniciales);
const isEditMode = @json($isEdit);
const MAX_IMAGENES_PARTIDA = 3;

let initialSnapshot = '';
let serverConfirmedSnapshot = null; // se fija tras captura inicial (editar) o autosave/guardar OK
let allowNavigation = false;
let persistInFlight = false;
let serverAutosaveReady = false;
let pendingNavUrl = null;
let pendingImportRows = null;
let partidaOpcionesIndex = null;
let partidaTiempoEntregaIndex = null;
let cotizacionServerId = @json($isEdit ? $cotizacion->id : null);
let cotizacionServerFolio = @json($folioMostrar);
let lastServerSavedAt = null;
let serverAutosaveTimer = null;
let serverAutosaveInFlight = false;
let serverAutosavePending = false;
const SERVER_AUTOSAVE_DEBOUNCE_MS = 90000;
const AUTOSAVE_URL = @json(route('cotizaciones.autosave'));
const STORE_URL = @json(route('cotizaciones.store'));
const CREATE_URL_BASE = @json(route('cotizaciones.create'));
const USER_ID_AUTOSAVE = @json(auth()->id());

const EXCEL_COLS = ['Origen', 'Descripción', 'Cantidad', 'Unidad', 'Costo', '% Util.', 'Desc%', 'IVA'];

function precioUnitarioVenta(costo, utilidad) {
    const c = parseFloat(costo) || 0;
    const util = parseFloat(utilidad);
    if (!util || util <= 0) return Math.round(c * 100) / 100;
    const margen = util / 100;
    if (margen >= 1) return Math.round(c * 100) / 100;
    return Math.round((c / (1 - margen)) * 100) / 100;
}

function utilidadMontoLinea(cantidad, costo, utilidad, descuentoPct) {
    const util = parseFloat(utilidad);
    if (!util || util <= 0) return 0;
    const cant = parseFloat(cantidad) || 0;
    const c = parseFloat(costo) || 0;
    const d = Math.min(100, Math.max(0, parseFloat(descuentoPct) || 0));
    const factor = 1 - (d / 100);
    const precioVenta = precioUnitarioVenta(c, util);
    const netoVenta = cant * precioVenta * factor;
    const costoNeto = cant * c * factor;
    return Math.round((netoVenta - costoNeto) * 100) / 100;
}

function getFormSnapshot() {
    const form = document.getElementById('cotizacionForm');
    const data = {
        cliente_id: document.getElementById('cliente_id').value,
        tipo_venta: document.getElementById('tipoVenta').value,
        dias_credito: document.getElementById('diasCredito').value,
        forma_pago: form.querySelector('[name="forma_pago"]')?.value || '',
        tiempo_entrega: (form.querySelector('[name="tiempo_entrega"]')?.value || '').trim(),
        fecha: form.querySelector('[name="fecha"]')?.value || '',
        fecha_vencimiento: form.querySelector('[name="fecha_vencimiento"]')?.value || '',
        condiciones_pago: form.querySelector('[name="condiciones_pago"]')?.value || '',
        observaciones: (form.querySelector('[name="observaciones"]')?.value || '').trim(),
        referencia_comercial: form.querySelector('[name="referencia_comercial"]')?.value || '',
        referencia_url: form.querySelector('[name="referencia_url"]')?.value || '',
        referencia_url_2: form.querySelector('[name="referencia_url_2"]')?.value || '',
        referencia_url_3: form.querySelector('[name="referencia_url_3"]')?.value || '',
        productos: productos.map(p => ({
            id: p.id,
            codigo: p.codigo,
            origen: p.origen || '',
            nombre: p.nombre,
            cantidad: p.cantidad,
            unidad: p.unidad,
            precio: p.precio,
            utilidad: p.utilidad === '' || p.utilidad == null ? '' : p.utilidad,
            descuento: p.descuento,
            tasa_iva: p.tasa_iva,
            manual: p.manual,
            sugerencia_id: p.sugerencia_id || null,
            tiempo_entrega: (p.tiempo_entrega || '').trim(),
        })),
    };
    return JSON.stringify(data);
}

function isFormDirty() {
    const snap = getFormSnapshot();
    if (serverConfirmedSnapshot != null) {
        return snap !== serverConfirmedSnapshot;
    }
    return snap !== initialSnapshot;
}

function captureInitialSnapshot() {
    initialSnapshot = getFormSnapshot();
    if (cotizacionServerId) {
        serverConfirmedSnapshot = initialSnapshot;
    }
}

function markServerConfirmed() {
    serverConfirmedSnapshot = getFormSnapshot();
    initialSnapshot = serverConfirmedSnapshot;
}

function showUnsavedModal() {
    document.getElementById('modalCambiosSinGuardar').classList.add('show');
}

function continuarEditando() {
    pendingNavUrl = null;
    document.getElementById('modalCambiosSinGuardar').classList.remove('show');
}

function salirSinGuardar() {
    if (persistInFlight) return;
    allowNavigation = true;
    document.getElementById('modalCambiosSinGuardar').classList.remove('show');
    if (window.cotizacionAutosave) {
        window.cotizacionAutosave.close();
    }
    if (pendingNavUrl) {
        window.location.href = pendingNavUrl;
    }
}

function cerrarModalGuardarFallido() {
    document.getElementById('modalGuardarFallido').classList.remove('show');
}

function mostrarModalGuardarFallido(msg) {
    const el = document.getElementById('modalGuardarFallidoMsg');
    if (el) {
        el.textContent = msg || 'El guardado no se completó. Tus datos siguen en esta pantalla y el borrador local se conservó.';
    }
    document.getElementById('modalGuardarFallido').classList.add('show');
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function formatHoraBadge(isoOrDate) {
    try {
        const d = isoOrDate instanceof Date ? isoOrDate : new Date(isoOrDate);
        if (Number.isNaN(d.getTime())) return '';
        return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    } catch (_) {
        return '';
    }
}

function setServerSaveBadge(state, text) {
    const el = document.getElementById('promafiServerSaveBadge');
    if (!el) return;
    el.dataset.state = state || 'idle';
    el.textContent = text || '';
    el.style.display = text ? '' : 'none';
}

function setGuardandoOverlay(show, title, text) {
    const overlay = document.getElementById('promafiGuardandoOverlay');
    if (!overlay) return;
    if (title) {
        const t = document.getElementById('promafiGuardandoTitle');
        if (t) t.textContent = title;
    }
    if (text) {
        const p = document.getElementById('promafiGuardandoText');
        if (p) p.textContent = text;
    }
    overlay.hidden = !show;
}

function adoptServerCotizacion(payload) {
    if (!payload || !payload.id) return;
    const wasNew = !cotizacionServerId;
    cotizacionServerId = payload.id;
    cotizacionServerFolio = payload.folio || cotizacionServerFolio;
    lastServerSavedAt = payload.saved_at || new Date().toISOString();

    const idField = document.getElementById('cotizacion_id_field');
    if (idField) idField.value = String(payload.id);

    const editUrl = payload.edit_url || (CREATE_URL_BASE + '?id=' + payload.id);
    try {
        const url = new URL(editUrl, window.location.origin);
        window.history.replaceState({}, '', url.pathname + url.search);
    } catch (_) {}

    const titleEl = document.querySelector('h1.page-title');
    if (titleEl) {
        titleEl.innerHTML = '✏️ Editar Cotización ' + String(cotizacionServerFolio).replace(/</g, '&lt;');
    }
    document.title = 'Editar Cotización ' + cotizacionServerFolio;

    if (window.cotizacionAutosave && typeof window.cotizacionAutosave.adoptIdentity === 'function') {
        window.cotizacionAutosave.adoptIdentity({
            key: 'promafi:cotizacion-draft:edit:' + USER_ID_AUTOSAVE + ':' + payload.id,
            modo: 'edit',
            editUrl: editUrl,
            folio: cotizacionServerFolio,
            entityId: payload.id,
        });
    }

    if (wasNew && Array.isArray(productos)) {
        // Mantener imagenesNuevas en memoria; las existentes del servidor aún no aplican.
    }
}

function buildAutosavePayload() {
    const form = document.getElementById('cotizacionForm');
    const productosPayload = productos.map((p) => {
        initImagenesPartida(p);
        const row = {
            producto_id: p.id || null,
            descripcion: p.nombre || '',
            origen: p.origen || '',
            cantidad: p.cantidad,
            unidad: p.unidad || 'PZA',
            precio_unitario: p.precio ?? 0,
            utilidad: p.utilidad === '' || p.utilidad == null ? null : p.utilidad,
            descuento_porcentaje: p.descuento ?? 0,
            tasa_iva: p.tasa_iva,
            es_producto_manual: !!p.manual,
            sugerencia_id: p.sugerencia_id || null,
            codigo: p.codigo || '',
            tiempo_entrega: (p.tiempo_entrega || '').trim() || null,
            imagenes_mantener: (p.imagenesExistentes || []).slice(0, 3),
        };
        return row;
    });

    return {
        _token: csrfToken(),
        cotizacion_id: cotizacionServerId || null,
        cliente_id: document.getElementById('cliente_id').value || null,
        tipo_venta: document.getElementById('tipoVenta').value,
        dias_credito: document.getElementById('diasCredito').value || 0,
        forma_pago: form.querySelector('[name="forma_pago"]')?.value || '',
        tiempo_entrega: (form.querySelector('[name="tiempo_entrega"]')?.value || '').trim(),
        fecha: form.querySelector('[name="fecha"]')?.value || '',
        fecha_vencimiento: form.querySelector('[name="fecha_vencimiento"]')?.value || '',
        condiciones_pago: form.querySelector('[name="condiciones_pago"]')?.value || '',
        observaciones: (form.querySelector('[name="observaciones"]')?.value || '').trim(),
        referencia_comercial: form.querySelector('[name="referencia_comercial"]')?.value || '',
        referencia_url: form.querySelector('[name="referencia_url"]')?.value || '',
        referencia_url_2: form.querySelector('[name="referencia_url_2"]')?.value || '',
        referencia_url_3: form.querySelector('[name="referencia_url_3"]')?.value || '',
        productos: productosPayload,
    };
}

function canServerAutosave() {
    if (!serverAutosaveReady || persistInFlight || serverAutosaveInFlight) return false;
    if (typeof navigator !== 'undefined' && navigator.onLine === false) return false;
    if (!document.getElementById('cliente_id')?.value) return false;
    if (!productos.length) return false;
    if (productos.some(p => !String(p.nombre || '').trim())) return false;
    if (!isFormDirty() && cotizacionServerId) return false;
    return true;
}

async function runServerAutosave() {
    if (!canServerAutosave()) return;
    serverAutosaveInFlight = true;
    serverAutosavePending = false;
    setServerSaveBadge('saving', 'Guardando borrador en servidor…');

    try {
        const payload = buildAutosavePayload();
        const res = await fetch(AUTOSAVE_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (res.status === 401 || res.status === 419) {
            setServerSaveBadge('error', 'Sesión expirada — no cierres; recarga tras iniciar sesión');
            if (window.cotizacionAutosave) window.cotizacionAutosave.flush();
            return;
        }

        let data = null;
        try { data = await res.json(); } catch (_) {}

        if (!res.ok || !data?.ok) {
            const msg = data?.message
                || (data?.errors ? Object.values(data.errors).flat().join(' ') : null)
                || 'No se pudo guardar el borrador en servidor';
            setServerSaveBadge('error', msg.length > 90 ? 'Error al guardar borrador — reintentará' : msg);
            if (window.cotizacionAutosave) window.cotizacionAutosave.flush();
            return;
        }

        adoptServerCotizacion(data);
        markServerConfirmed();
        if (window.cotizacionAutosave) window.cotizacionAutosave.flush();
        const hora = formatHoraBadge(data.saved_at || new Date());
        setServerSaveBadge('ok', 'Guardado en servidor · ' + (hora || 'ahora'));
    } catch (err) {
        setServerSaveBadge(
            (typeof navigator !== 'undefined' && !navigator.onLine) ? 'offline' : 'error',
            (typeof navigator !== 'undefined' && !navigator.onLine)
                ? 'Sin conexión — borrador solo en este equipo'
                : 'Error de red al guardar borrador'
        );
        if (window.cotizacionAutosave) window.cotizacionAutosave.flush();
    } finally {
        serverAutosaveInFlight = false;
        if (serverAutosavePending) {
            scheduleServerAutosave();
        }
    }
}

function scheduleServerAutosave() {
    if (!serverAutosaveReady || persistInFlight) return;
    if (typeof navigator !== 'undefined' && navigator.onLine === false) {
        setServerSaveBadge('offline', 'Sin conexión — borrador solo en este equipo');
        return;
    }
    serverAutosavePending = true;
    clearTimeout(serverAutosaveTimer);
    serverAutosaveTimer = setTimeout(function () {
        runServerAutosave();
    }, SERVER_AUTOSAVE_DEBOUNCE_MS);
}

function initServerAutosave() {
    const form = document.getElementById('cotizacionForm');
    if (!form) return;

    const kick = () => scheduleServerAutosave();
    form.addEventListener('input', kick);
    form.addEventListener('change', kick);

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden' && isFormDirty()) {
            clearTimeout(serverAutosaveTimer);
            runServerAutosave();
        }
    });

    window.addEventListener('online', () => {
        setServerSaveBadge('saving', 'Conexión restablecida — sincronizando…');
        scheduleServerAutosave();
    });
    window.addEventListener('offline', () => {
        setServerSaveBadge('offline', 'Sin conexión — borrador solo en este equipo');
    });

    if (cotizacionServerId) {
        setServerSaveBadge('ok', 'Cotización en servidor · ' + String(cotizacionServerFolio || ''));
    }
}

function initUnsavedGuard() {
    window.addEventListener('beforeunload', (e) => {
        // Éxito ya confirmado: nunca bloquear el redirect al show.
        if (allowNavigation) return;
        if (persistInFlight) {
            e.preventDefault();
            e.returnValue = '';
            return;
        }
        if (isFormDirty()) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    document.addEventListener('click', (e) => {
        if (allowNavigation) return;
        if (persistInFlight) {
            const link = e.target.closest('a[href]');
            if (link) {
                e.preventDefault();
                e.stopPropagation();
            }
            return;
        }
        if (!isFormDirty()) return;
        if (e.target.closest('#modalCambiosSinGuardar')) return;
        if (e.target.closest('#modalGuardarFallido')) return;
        if (e.target.closest('#modalImportacionPartidas')) return;
        if (e.target.closest('#importExcelInput')) return;

        const link = e.target.closest('a[href]');
        if (!link) return;

        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
        if (link.target === '_blank' || link.hasAttribute('download')) return;

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.origin);
        } catch (_) {
            return;
        }
        if (targetUrl.origin !== window.location.origin) return;
        if (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search) return;

        e.preventDefault();
        e.stopPropagation();
        pendingNavUrl = link.href;
        showUnsavedModal();
    }, true);
}

function normalizeExcelKey(key) {
    return String(key || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim();
}

function getExcelCell(row, aliases) {
    for (const [key, value] of Object.entries(row)) {
        const normalized = normalizeExcelKey(key);
        if (aliases.includes(normalized)) {
            return value;
        }
    }
    return '';
}

function tasaIvaToLabel(tasa) {
    if (tasa === null || tasa === undefined) return 'Exento';
    if (Number(tasa) === 0) return '0%';
    return '16%';
}

function parseTasaIva(val) {
    const v = String(val ?? '').trim().toLowerCase();
    if (!v || v === 'exento' || v === 'exe') return null;
    if (v === '0%' || v === '0' || v === '0.0') return 0;
    if (v === '16%' || v === '16' || v === '0.16') return 0.16;
    const num = parseFloat(v.replace('%', ''));
    if (!Number.isNaN(num)) {
        return num > 1 ? num / 100 : num;
    }
    return 0.16;
}

function descargarPlantilla() {
    if (typeof XLSX === 'undefined') {
        alert('No se pudo cargar la librería de Excel. Recarga la página e intenta de nuevo.');
        return;
    }
    const ws = XLSX.utils.aoa_to_sheet([
        EXCEL_COLS,
        ['', 'Ejemplo de producto o servicio', 1, 'PZA', 100, '', 0, '16%'],
    ]);
    ws['!cols'] = [{ wch: 12 }, { wch: 42 }, { wch: 10 }, { wch: 8 }, { wch: 12 }, { wch: 10 }, { wch: 8 }, { wch: 10 }];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Partidas');
    XLSX.writeFile(wb, 'plantilla_cotizacion.xlsx');
}

function exportarExcel() {
    if (typeof XLSX === 'undefined') {
        alert('No se pudo cargar la librería de Excel. Recarga la página e intenta de nuevo.');
        return;
    }
    if (!productos.length) {
        alert('No hay partidas para exportar.');
        return;
    }
    const rows = productos.map(p => [
        p.origen || '',
        p.nombre || '',
        p.cantidad,
        p.unidad || 'PZA',
        p.precio,
        p.utilidad === '' || p.utilidad == null ? '' : p.utilidad,
        p.descuento || 0,
        tasaIvaToLabel(p.tasa_iva),
    ]);
    const ws = XLSX.utils.aoa_to_sheet([EXCEL_COLS, ...rows]);
    ws['!cols'] = [{ wch: 12 }, { wch: 42 }, { wch: 10 }, { wch: 8 }, { wch: 12 }, { wch: 10 }, { wch: 8 }, { wch: 10 }];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Partidas');
    XLSX.writeFile(wb, 'cotizacion_partidas.xlsx');
}

function importarExcel() {
    document.getElementById('importExcelInput').click();
}

function parseImportRows(rows) {
    const aliases = {
        origen: ['origen', 'source', 'fuente'],
        descripcion: ['descripcion', 'description', 'producto', 'nombre'],
        cantidad: ['cantidad', 'qty', 'quantity'],
        unidad: ['unidad', 'unit', 'uom'],
        precio: ['costo', 'c unit', 'c. unit', 'costo unitario', 'precio', 'precio unitario', 'precio_unitario', 'price'],
        utilidad: ['% util', '% util.', 'utilidad', 'util', 'margen', '% utilidad'],
        descuento: ['desc%', 'desc', 'descuento', 'descuento_porcentaje'],
        iva: ['iva', 'tasa_iva', 'tasa iva'],
    };

    return rows.map((row) => {
        const descripcion = String(getExcelCell(row, aliases.descripcion) || '').trim();
        if (!descripcion) return null;

        const origen = String(getExcelCell(row, aliases.origen) || '').trim().slice(0, 100);
        const cantidad = Math.max(0.01, parseFloat(getExcelCell(row, aliases.cantidad)) || 1);
        const unidad = String(getExcelCell(row, aliases.unidad) || 'PZA').trim().slice(0, 10) || 'PZA';
        const precio = Math.max(0, parseFloat(getExcelCell(row, aliases.precio)) || 0);
        const utilRaw = getExcelCell(row, aliases.utilidad);
        let utilidad = '';
        if (utilRaw !== '' && utilRaw != null) {
            const u = parseFloat(utilRaw);
            if (!Number.isNaN(u) && u > 0 && u < 100) utilidad = u;
        }
        const descuento = Math.min(100, Math.max(0, parseFloat(getExcelCell(row, aliases.descuento)) || 0));
        const tasa_iva = parseTasaIva(getExcelCell(row, aliases.iva));

        return {
            id: null,
            codigo: '-',
            origen,
            nombre: descripcion,
            cantidad,
            unidad,
            precio,
            utilidad,
            descuento,
            tasa_iva,
            manual: true,
            sugerencia_id: null,
            tiempo_entrega: '',
            imagenesExistentes: [], imagenesUrls: [], imagenesNuevas: [], previewNuevas: [],
        };
    }).filter(Boolean);
}

function aplicarImportacion(imported) {
    if (!productos.length) {
        productos = imported;
        renderProductos();
        return;
    }

    pendingImportRows = imported;
    document.getElementById('modalImportacionPartidas').classList.add('show');
}

function cerrarModalImportacion() {
    pendingImportRows = null;
    document.getElementById('modalImportacionPartidas').classList.remove('show');
}

function importarReemplazarTodo() {
    if (!pendingImportRows) return;
    productos = pendingImportRows;
    cerrarModalImportacion();
    renderProductos();
}

function importarActualizarFilas() {
    if (!pendingImportRows) return;
    const imported = pendingImportRows;
    cerrarModalImportacion();
    imported.forEach((item, idx) => {
        if (idx < productos.length) {
            const existing = productos[idx];
            productos[idx] = {
                ...existing,
                origen: item.origen || '',
                nombre: item.nombre,
                cantidad: item.cantidad,
                unidad: item.unidad,
                precio: item.precio,
                utilidad: item.utilidad === '' || item.utilidad == null ? '' : item.utilidad,
                descuento: item.descuento,
                tasa_iva: item.tasa_iva,
            };
        } else {
            productos.push(item);
        }
    });
    renderProductos();
}

function procesarImportExcel(event) {
    const file = event.target.files[0];
    if (!file) return;

    if (typeof XLSX === 'undefined') {
        alert('No se pudo cargar la librería de Excel. Recarga la página e intenta de nuevo.');
        event.target.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = (e) => {
        try {
            const wb = XLSX.read(e.target.result, { type: 'array' });
            const sheet = wb.Sheets[wb.SheetNames[0]];
            const rows = XLSX.utils.sheet_to_json(sheet, { defval: '' });
            const imported = parseImportRows(rows);

            if (!imported.length) {
                alert('El archivo no contiene partidas válidas. Verifica las columnas de la plantilla.');
                return;
            }

            aplicarImportacion(imported);
        } catch (err) {
            console.error(err);
            alert('No se pudo leer el archivo. Verifica que sea un Excel válido.');
        } finally {
            event.target.value = '';
        }
    };
    reader.readAsArrayBuffer(file);
}

document.addEventListener('DOMContentLoaded', () => {

    // Cargar productos existentes al editar (misma coherencia que al crear)
    if (Array.isArray(cotizacionDetallesIniciales) && cotizacionDetallesIniciales.length > 0) {
        productos = cotizacionDetallesIniciales.map(function (d) {
            return {
                id: d.id,
                codigo: d.codigo,
                origen: d.origen || '',
                nombre: d.nombre,
                cantidad: d.cantidad,
                unidad: d.unidad || 'PZA',
                precio: d.precio,
                utilidad: d.utilidad === '' || d.utilidad == null ? '' : d.utilidad,
                descuento: d.descuento,
                tasa_iva: d.tasa_iva,
                manual: d.manual,
                sugerencia_id: d.sugerencia_id || null,
                tiempo_entrega: d.tiempo_entrega || '',
                imagenesExistentes: Array.isArray(d.imagenes_existentes) ? d.imagenes_existentes.slice() : [],
                imagenesUrls: Array.isArray(d.imagenes_urls) ? d.imagenes_urls.slice() : [],
                imagenesNuevas: [],
                previewNuevas: [],
            };
        });
        renderProductos();
    }

    initUnsavedGuard();

    // Sincroniza visibilidad, disabled y validación HTML5 de días (evita "not focusable" si está oculto con min incompatible)
    onTipoVentaChange();

    // Buscador cliente
    document.getElementById('buscarCliente').addEventListener('input', function() {
        clearTimeout(timerCliente);
        const q = this.value.trim();
        if (q.length < 2) { closeDropdown('clienteResults'); return; }
        timerCliente = setTimeout(() => buscarClientes(q), 400);
    });

    // Buscador producto
    document.getElementById('buscarProducto').addEventListener('input', function() {
        clearTimeout(timerProducto);
        const q = this.value.trim();
        if (q.length < 2) { closeDropdown('productoResults'); return; }
        timerProducto = setTimeout(() => buscarProductos(q), 400);
    });

    // Cerrar dropdowns al hacer click fuera (no cerrar sugerencias si el clic es dentro del flotante)
    document.addEventListener('click', e => {
        if (!e.target.closest('.search-box') && !e.target.closest('#sugerenciaResultsFlotante')) {
            closeDropdown('clienteResults');
            closeDropdown('productoResults');
            closeDropdown('productoListaResults');
            closeSugerenciaFlotante();
        }
    });

    @if($isEdit)
    document.getElementById('clienteInfo').style.display = 'block';
    document.getElementById('clienteNombre').textContent = '{{ $cotizacion->cliente->nombre }}';
    document.getElementById('clienteRfc').textContent = 'RFC: {{ $cotizacion->cliente->rfc }}';
    document.getElementById('cardListaPrecios').style.display = 'block';
    fetchListasPreciosCliente({{ $cotizacion->cliente_id }});
    @endif

    captureInitialSnapshot();
    serverAutosaveReady = true;
    if (isFormDirty() && document.getElementById('cliente_id')?.value && productos.length) {
        scheduleServerAutosave();
    }
});

function closeDropdown(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('show');
}

async function buscarClientes(q) {
    if (abortCliente) abortCliente.abort();
    abortCliente = new AbortController();
    try {
        const r = await fetch(`{{ route('clientes.buscar') }}?q=${encodeURIComponent(q)}`, { signal: abortCliente.signal });
        const data = await r.json();
        const box = document.getElementById('clienteResults');
        if (!data.length) {
            box.innerHTML = '<div class="autocomplete-item"><div class="autocomplete-item-name text-muted">Sin resultados</div></div>';
        } else {
            box.innerHTML = data.map(c => `
                <div class="autocomplete-item" onclick='seleccionarCliente(${JSON.stringify(c)})'>
                    <div class="autocomplete-item-name">${c.nombre}</div>
                    <div class="autocomplete-item-sub">RFC: ${c.rfc}</div>
                </div>
            `).join('');
        }
        box.classList.add('show');
    } catch(e) {
        if (e.name !== 'AbortError') console.error(e);
    }
}

function aplicaRetencionIsrPm(tipoPersona) {
    const esResico = empresaIsrConfig.tipo_persona === 'fisica'
        && empresaIsrConfig.regimen_fiscal === empresaIsrConfig.regimen_resico;
    return esResico && tipoPersona === 'moral';
}

function calcularRetencionIsrPm(subtotal, descuento) {
    const base = Math.max(0, subtotal - descuento);
    return Math.round(base * empresaIsrConfig.tasa_retencion * 100) / 100;
}

function seleccionarCliente(c) {
    document.getElementById('cliente_id').value = c.id;
    document.getElementById('buscarCliente').value = c.nombre;
    document.getElementById('clienteNombre').textContent = c.nombre;
    document.getElementById('clienteRfc').textContent = `RFC: ${c.rfc}`;
    clienteTipoPersona = c.tipo_persona || 'fisica';
    document.getElementById('clienteInfo').style.display = 'block';
    document.getElementById('cardListaPrecios').style.display = 'block';
    closeDropdown('clienteResults');
    fetchListasPreciosCliente(c.id);
    // Auto-configurar crédito y forma de pago
    if (c.dias_credito > 0) {
        document.getElementById('tipoVenta').value = 'credito';
        document.getElementById('diasCredito').value = c.dias_credito;
    } else {
        document.getElementById('tipoVenta').value = 'contado';
        document.getElementById('diasCredito').value = '0';
    }
    onTipoVentaChange();
    const fpSelect = document.getElementById('formaPagoCotizacion');
    if (fpSelect && c.forma_pago) {
        fpSelect.value = c.forma_pago;
    }
    calcTotales();
}

function limpiarCliente() {
    document.getElementById('cliente_id').value = '';
    document.getElementById('buscarCliente').value = '';
    clienteTipoPersona = 'fisica';
    document.getElementById('clienteInfo').style.display = 'none';
    document.getElementById('cardListaPrecios').style.display = 'none';
    document.getElementById('selectListaPrecio').innerHTML = '<option value="">— Selecciona una lista —</option>';
    document.getElementById('btnCargarLista').disabled = true;
    document.getElementById('searchListaPrecioBox').style.display = 'none';
    document.getElementById('buscarProductoLista').value = '';
    document.getElementById('productoListaResults').classList.remove('show');
    productosDeLista = [];
    document.getElementById('buscarCliente').focus();
    calcTotales();
}

function onTipoVentaChange() {
    const tipo = document.getElementById('tipoVenta').value;
    const grupo = document.getElementById('diasCreditoGroup');
    const input = document.getElementById('diasCredito');
    const formaPagoGroup = document.getElementById('formaPagoGroup');
    const esCredito = tipo === 'credito';
    grupo.style.display = esCredito ? 'block' : 'none';
    // Contado: forma de pago a ancho completo. Crédito: comparte fila con días.
    if (formaPagoGroup) {
        formaPagoGroup.style.gridColumn = esCredito ? 'auto' : '1 / -1';
    }
    // Los campos disabled no participan en la validación del formulario (evita error al guardar en contado con grupo oculto)
    input.disabled = !esCredito;
    if (!esCredito) {
        input.value = '0';
    }
}

async function fetchListasPreciosCliente(clienteId) {
    try {
        const r = await fetch(`{{ route('cotizaciones.listas-precios-cliente') }}?cliente_id=${clienteId}`);
        const data = await r.json();
        const sel = document.getElementById('selectListaPrecio');
        sel.innerHTML = '<option value="">— Selecciona una lista —</option>' +
            (data.length ? data.map(l => `<option value="${l.id}">${l.nombre}</option>`).join('') : '');
        document.getElementById('btnCargarLista').disabled = !data.length;
    } catch (e) { console.error(e); }
}

let productosDeLista = [];
let timerBuscarLista;

const selLista = document.getElementById('selectListaPrecio');
const btnCargar = document.getElementById('btnCargarLista');
let abortBuscarLista = null;
const productosListaPrecioUrl = @json(route('cotizaciones.productos-lista-precio'));
if (selLista) selLista.addEventListener('change', function() {
    const listaId = this.value;
    if (btnCargar) btnCargar.disabled = !listaId;
    const searchBox = document.getElementById('searchListaPrecioBox');
    const buscarInput = document.getElementById('buscarProductoLista');
    productosDeLista = [];
    if (abortBuscarLista) abortBuscarLista.abort();
    if (listaId) {
        searchBox.style.display = 'block';
        document.getElementById('cardListaPreciosBody').style.gridTemplateColumns = '1fr 1fr';
        if (buscarInput) buscarInput.value = '';
        document.getElementById('productoListaResults').classList.remove('show');
    } else {
        searchBox.style.display = 'none';
        document.getElementById('cardListaPreciosBody').style.gridTemplateColumns = '1fr';
    }
});

document.getElementById('buscarProductoLista')?.addEventListener('input', function() {
    clearTimeout(timerBuscarLista);
    const q = this.value.trim();
    const box = document.getElementById('productoListaResults');
    const listaId = document.getElementById('selectListaPrecio')?.value;
    if (!listaId || q.length < 2) {
        if (abortBuscarLista) abortBuscarLista.abort();
        box.classList.remove('show');
        return;
    }
    timerBuscarLista = setTimeout(async () => {
        if (abortBuscarLista) abortBuscarLista.abort();
        abortBuscarLista = new AbortController();
        try {
            const r = await fetch(
                `${productosListaPrecioUrl}?lista_id=${encodeURIComponent(listaId)}&q=${encodeURIComponent(q)}`,
                { signal: abortBuscarLista.signal }
            );
            const list = await r.json();
            window._productosListaFiltrados = Array.isArray(list) ? list : [];
            box.innerHTML = window._productosListaFiltrados.length ? window._productosListaFiltrados.map((p, i) => `
                <div class="autocomplete-item" onclick="cargarProductoListaByIdx(${i})">
                    <div class="autocomplete-item-name">${(p.nombre || '').replace(/</g,'&lt;')}</div>
                    <div class="autocomplete-item-sub">${(p.codigo || '')} — $${parseFloat(p.precio).toFixed(2)}</div>
                </div>
            `).join('') : '<div class="autocomplete-item"><div class="autocomplete-item-name text-muted">Sin resultados</div></div>';
            box.classList.add('show');
        } catch (e) {
            if (e && e.name === 'AbortError') return;
            console.error(e);
        }
    }, 400);
});

function cargarProductoListaByIdx(i) {
    const p = (window._productosListaFiltrados || [])[i];
    if (!p) return;
    if (productos.find(x => x.id === p.id)) { alert('Este producto ya está en la cotización'); return; }
    productos.push({
        id: p.id, codigo: p.codigo, origen: '', nombre: p.nombre,
        cantidad: 1, unidad: p.unidad || 'PZA', precio: parseFloat(p.precio),
        utilidad: '', descuento: 0, tasa_iva: p.tasa_iva, manual: false,
        tiempo_entrega: '',
        imagenesExistentes: [], imagenesUrls: [], imagenesNuevas: [], previewNuevas: [],
    });
    document.getElementById('buscarProductoLista').value = '';
    document.getElementById('productoListaResults').classList.remove('show');
    renderProductos();
}

if (btnCargar) btnCargar.addEventListener('click', async function() {
    const listaId = document.getElementById('selectListaPrecio')?.value;
    if (!listaId) return;
    try {
        const r = await fetch(`${productosListaPrecioUrl}?lista_id=${encodeURIComponent(listaId)}&todas=1`);
        const items = await r.json();
        if (!items.length) { alert('La lista no tiene productos.'); return; }
        items.forEach(p => {
            if (!productos.find(x => x.id === p.id)) {
                productos.push({
                    id: p.id, codigo: p.codigo, origen: '', nombre: p.nombre,
                    cantidad: 1, unidad: p.unidad || 'PZA', precio: parseFloat(p.precio),
                    utilidad: '', descuento: 0, tasa_iva: p.tasa_iva, manual: false,
                    tiempo_entrega: '',
                    imagenesExistentes: [], imagenesUrls: [], imagenesNuevas: [], previewNuevas: [],
                });
            }
        });
        renderProductos();
    } catch (e) { console.error(e); alert('Error al cargar la lista.'); }
});

async function buscarProductos(q) {
    if (abortProducto) abortProducto.abort();
    abortProducto = new AbortController();
    try {
        const r = await fetch(`{{ route('cotizaciones.buscar-productos') }}?q=${encodeURIComponent(q)}`, { signal: abortProducto.signal });
        const data = await r.json();
        window._busquedaProductosTemp = data;
        const box = document.getElementById('productoResults');
        if (!data.length) {
            box.innerHTML = '<div class="autocomplete-item"><div class="autocomplete-item-name text-muted">Sin resultados</div></div>';
        } else {
            box.innerHTML = data.map((item, idx) => {
                const esc = (v) => (v || '').replace(/</g,'&lt;').replace(/"/g,'&quot;');
                let precio = item.precio_venta;
                let badge = '📦 Producto';
                let extraClass = '';
                if (item.tipo === 'sugerencia') {
                    precio = item.precio_unitario;
                    badge = '💡 Sugerencia';
                    extraClass = 'autocomplete-item-sugerencia';
                }
                const label = item.codigo ? `${esc(item.codigo)} — ${esc(item.nombre)}` : esc(item.nombre);
                return `<div class="autocomplete-item ${extraClass}" data-idx="${idx}" onclick="agregarDesdeBusqueda(window._busquedaProductosTemp[this.dataset.idx])">
                    <div class="autocomplete-item-name">${label}</div>
                    <div class="autocomplete-item-sub">${badge} — $${parseFloat(precio).toFixed(2)}${item.unidad ? ' · ' + esc(item.unidad) : ''}</div>
                </div>`;
            }).join('');
        }
        box.classList.add('show');
    } catch(e) {
        if (e.name !== 'AbortError') console.error(e);
    }
}

function agregarDesdeBusqueda(item) {
    if (item.tipo === 'sugerencia') {
        if (productos.find(x => x.sugerencia_id === item.id)) { alert('Esta sugerencia ya está en la cotización'); return; }
        productos.push({
            id: null, codigo: item.codigo || '-', origen: '', nombre: item.nombre,
            cantidad: 1, unidad: item.unidad || 'PZA', precio: parseFloat(item.precio_unitario),
            utilidad: '', descuento: 0, tasa_iva: 0.16, manual: true, sugerencia_id: item.id,
            tiempo_entrega: '',
            imagenesExistentes: [], imagenesUrls: [], imagenesNuevas: [], previewNuevas: [],
        });
    } else {
        if (productos.find(x => x.id === item.id && !x.manual)) { alert('Este producto ya está en la cotización'); return; }
        productos.push({
            id: item.id, codigo: item.codigo, origen: '', nombre: item.nombre,
            cantidad: 1, unidad: item.unidad || 'PZA', precio: parseFloat(item.precio_venta),
            utilidad: '', descuento: 0, tasa_iva: item.tasa_iva, manual: false,
            tiempo_entrega: '',
            imagenesExistentes: [], imagenesUrls: [], imagenesNuevas: [], previewNuevas: [],
        });
    }
    document.getElementById('buscarProducto').value = '';
    closeDropdown('productoResults');
    renderProductos();
}

function agregarProducto(p) {
    if (productos.find(x => x.id === p.id && !x.manual)) { alert('Este producto ya está en la lista'); return; }
    productos.push({
        id: p.id, codigo: p.codigo, origen: '', nombre: p.nombre,
        cantidad: 1, unidad: p.unidad || 'PZA', precio: parseFloat(p.precio_venta),
        utilidad: '', descuento: 0, tasa_iva: p.tasa_iva, manual: false,
        tiempo_entrega: '',
        imagenesExistentes: [], imagenesUrls: [], imagenesNuevas: [], previewNuevas: [],
    });
    document.getElementById('buscarProducto').value = '';
    closeDropdown('productoResults');
    renderProductos();
}

function agregarManual() {
    productos.push({
        id: null, codigo: '-', origen: '', nombre: '', cantidad: 1, unidad: 'PZA', precio: 0, utilidad: '', descuento: 0, tasa_iva: 0.16,
        manual: true, sugerencia_id: null,
        tiempo_entrega: '',
        imagenesExistentes: [], imagenesUrls: [], imagenesNuevas: [], previewNuevas: [],
    });
    renderProductos();
}

function initImagenesPartida(p) {
    if (!p.imagenesExistentes) p.imagenesExistentes = [];
    if (!p.imagenesUrls) p.imagenesUrls = [];
    if (!p.imagenesNuevas) p.imagenesNuevas = [];
    if (!p.previewNuevas) p.previewNuevas = [];
}

function contarImagenesPartida(p) {
    initImagenesPartida(p);
    return (p.imagenesExistentes?.length || 0) + (p.imagenesNuevas?.length || 0);
}

function liberarPreviewNuevas(p) {
    (p.previewNuevas || []).forEach(url => { try { URL.revokeObjectURL(url); } catch (e) {} });
    p.previewNuevas = [];
}

function abrirOpcionesPartida(i) {
    if (!productos[i]) return;
    partidaOpcionesIndex = i;
    const numEl = document.getElementById('modalOpcionesPartidaNum');
    if (numEl) numEl.textContent = '#' + (i + 1);
    const btnImg = document.getElementById('btnModalAdjImagen');
    const lleno = contarImagenesPartida(productos[i]) >= MAX_IMAGENES_PARTIDA;
    if (btnImg) {
        btnImg.disabled = lleno;
        btnImg.title = lleno
            ? 'Máximo ' + MAX_IMAGENES_PARTIDA + ' imágenes por partida'
            : 'Adjuntar imagen';
        btnImg.style.opacity = lleno ? '0.55' : '1';
    }
    document.getElementById('modalOpcionesPartida').classList.add('show');
}

function cerrarModalOpcionesPartida() {
    partidaOpcionesIndex = null;
    document.getElementById('modalOpcionesPartida').classList.remove('show');
}

function desdeModalAdjuntarImagen() {
    const i = partidaOpcionesIndex;
    cerrarModalOpcionesPartida();
    if (i == null) return;
    agregarImagenPartida(i);
}

function desdeModalAbrirTiempoEntrega() {
    const i = partidaOpcionesIndex;
    cerrarModalOpcionesPartida();
    if (i == null) return;
    abrirModalTiempoEntregaPartida(i);
}

function abrirModalTiempoEntregaPartida(i) {
    const p = productos[i];
    if (!p) return;
    partidaTiempoEntregaIndex = i;
    const numEl = document.getElementById('modalTiempoEntregaPartidaNum');
    if (numEl) numEl.textContent = String(i + 1);
    const input = document.getElementById('inputTiempoEntregaPartida');
    if (input) {
        input.value = (p.tiempo_entrega || '').trim();
        requestAnimationFrame(() => { input.focus(); input.select(); });
    }
    document.getElementById('modalTiempoEntregaPartida').classList.add('show');
}

function cerrarModalTiempoEntregaPartida() {
    partidaTiempoEntregaIndex = null;
    document.getElementById('modalTiempoEntregaPartida').classList.remove('show');
}

function guardarTiempoEntregaPartidaModal() {
    const i = partidaTiempoEntregaIndex;
    if (i == null || !productos[i]) return;
    const raw = (document.getElementById('inputTiempoEntregaPartida')?.value || '').trim();
    productos[i].tiempo_entrega = raw.slice(0, 120);
    cerrarModalTiempoEntregaPartida();
    renderProductos();
}

function quitarTiempoEntregaPartidaModal() {
    const i = partidaTiempoEntregaIndex;
    if (i == null || !productos[i]) return;
    productos[i].tiempo_entrega = '';
    cerrarModalTiempoEntregaPartida();
    renderProductos();
}

function agregarImagenPartida(i) {
    const p = productos[i];
    if (!p) return;
    initImagenesPartida(p);
    if (contarImagenesPartida(p) >= MAX_IMAGENES_PARTIDA) {
        alert('Máximo ' + MAX_IMAGENES_PARTIDA + ' imágenes por partida.');
        return;
    }
    const input = document.getElementById('imagenInput_' + i);
    if (input) {
        input.value = '';
        input.click();
    }
}

function onImagenPartidaSelected(i, input) {
    const p = productos[i];
    if (!p || !input?.files?.length) return;
    initImagenesPartida(p);
    const restantes = MAX_IMAGENES_PARTIDA - contarImagenesPartida(p);
    if (restantes <= 0) {
        alert('Máximo ' + MAX_IMAGENES_PARTIDA + ' imágenes por partida.');
        input.value = '';
        return;
    }
    const aceptados = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    Array.from(input.files).slice(0, restantes).forEach(file => {
        if (!aceptados.includes(file.type)) return;
        if (file.size > 5 * 1024 * 1024) {
            alert('Cada imagen no debe superar 5 MB.');
            return;
        }
        p.imagenesNuevas.push(file);
        p.previewNuevas.push(URL.createObjectURL(file));
    });
    input.value = '';
    renderProductos();
}

function quitarImagenExistente(i, idx) {
    const p = productos[i];
    if (!p?.imagenesExistentes) return;
    p.imagenesExistentes.splice(idx, 1);
    p.imagenesUrls.splice(idx, 1);
    renderProductos();
}

function quitarImagenNueva(i, idx) {
    const p = productos[i];
    if (!p?.imagenesNuevas) return;
    if (p.previewNuevas[idx]) {
        try { URL.revokeObjectURL(p.previewNuevas[idx]); } catch (e) {}
    }
    p.imagenesNuevas.splice(idx, 1);
    p.previewNuevas.splice(idx, 1);
    renderProductos();
}

function renderEntregaPreview(i, p) {
    const txt = (p.tiempo_entrega || '').trim();
    if (!txt) return '';
    const esc = txt
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    return `<button type="button" class="partida-entrega-chip" onclick="abrirModalTiempoEntregaPartida(${i})" title="${esc}">
        <span aria-hidden="true">🚚</span><span>${esc}</span>
    </button>`;
}

function renderImagenesPreview(i, p) {
    initImagenesPartida(p);
    const items = [];
    (p.imagenesUrls || []).forEach((url, j) => {
        const src = (url || '').replace(/"/g, '&quot;');
        items.push(`<div class="partida-imagen-thumb" title="Imagen guardada">
            <img src="${src}" alt="">
            <button type="button" onclick="quitarImagenExistente(${i}, ${j})" title="Quitar">×</button>
        </div>`);
    });
    (p.previewNuevas || []).forEach((url, j) => {
        const src = (url || '').replace(/"/g, '&quot;');
        items.push(`<div class="partida-imagen-thumb" title="Nueva imagen">
            <img src="${src}" alt="">
            <button type="button" onclick="quitarImagenNueva(${i}, ${j})" title="Quitar">×</button>
        </div>`);
    });
    const thumbs = items.length ? `<div class="partida-imagenes-preview">${items.join('')}</div>` : '';
    const entrega = renderEntregaPreview(i, p);
    if (!thumbs && !entrega) return '';
    return `<div class="partida-meta-preview">${entrega}${thumbs}</div>`;
}

function syncImagenesAlFormulario() {
    const container = document.getElementById('imagenesHiddenContainer');
    if (!container) return;
    container.innerHTML = '';
    productos.forEach((p, i) => {
        initImagenesPartida(p);
        (p.imagenesExistentes || []).forEach(path => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = `productos[${i}][imagenes_mantener][]`;
            inp.value = path;
            container.appendChild(inp);
        });
        (p.imagenesNuevas || []).forEach(file => {
            const dt = new DataTransfer();
            dt.items.add(file);
            const inp = document.createElement('input');
            inp.type = 'file';
            inp.name = `productos[${i}][imagenes][]`;
            inp.files = dt.files;
            inp.style.display = 'none';
            container.appendChild(inp);
        });
    });
}

function renderProductos() {
    const tbody = document.getElementById('productosBody');
    if (!productos.length) {
        tbody.innerHTML = `<tr id="emptyRow"><td colspan="11">
            <div class="empty-state" style="padding:28px 20px;">
                <div class="empty-state-icon">📦</div>
                <div class="empty-state-title">Sin productos</div>
                <div class="empty-state-text">Usa el buscador para agregar</div>
            </div></td></tr>`;
        calcTotales();
        if (typeof scheduleServerAutosave === 'function') scheduleServerAutosave();
        return;
    }
    tbody.innerHTML = productos.map((p, i) => {
        const origenEsc = (p.origen || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
        const nombreEsc = (p.nombre || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
        if (p.utilidad === undefined || p.utilidad === null) p.utilidad = '';
        const precioVenta = precioUnitarioVenta(p.precio, p.utilidad);
        const sub = p.cantidad * precioVenta;
        const desc = sub * (p.descuento / 100);
        const base = sub - desc;
        const iva = p.tasa_iva != null ? base * p.tasa_iva : 0;
        const total = base + iva;
        const utilVal = p.utilidad === '' || p.utilidad == null ? '' : p.utilidad;
        return `<tr>
            <td class="td-center">
                <input type="text" name="productos[${i}][origen]" value="${origenEsc}" maxlength="100"
                       onchange="upd(${i},'origen',this.value)" oninput="upd(${i},'origen',this.value)"
                       placeholder="—" class="form-control form-control-numeric" style="text-align:center; width:100%; font-size:13px;" autocomplete="off">
            </td>
            <td>
                ${p.manual
                    ? `<div class="search-box search-box-manual">
                       <textarea id="manualDesc_${i}" rows="1" onchange="upd(${i},'nombre',this.value)" oninput="onManualDescInput(${i},this.value)" onkeydown="onManualDescKeydown(${i},event)" onfocus="lastSugerenciaRowIndex=${i}" placeholder="Buscar producto o escribir descripción..." class="form-control manual-desc-auto" style="font-size:13px;" autocomplete="off" data-row="${i}">${nombreEsc}</textarea>
                       </div>
                       ${p.codigo && p.codigo !== '-' ? `<span class="producto-row-code">${(p.codigo || '').replace(/</g,'&lt;')}</span>` : ''}
                       <input type="hidden" name="productos[${i}][es_producto_manual]" value="1">
                       <input type="hidden" name="productos[${i}][sugerencia_id]" value="${p.sugerencia_id || ''}">
                       <input type="hidden" name="productos[${i}][codigo]" value="${(p.codigo || '').replace(/"/g,'&quot;')}">`
                    : `<textarea id="catalogDesc_${i}" rows="1" onchange="upd(${i},'nombre',this.value)" oninput="onCatalogDescInput(${i},this.value)" placeholder="Descripción..." class="form-control manual-desc-auto" style="font-size:13px;" autocomplete="off">${nombreEsc}</textarea>
                       ${p.codigo ? `<span class="producto-row-code">${(p.codigo || '').replace(/</g,'&lt;')}</span>` : ''}`}
                <input type="hidden" name="productos[${i}][producto_id]" value="${p.id || ''}">
                <input type="hidden" name="productos[${i}][descripcion]" value="${(p.nombre||'').replace(/"/g,'&quot;')}">
            </td>
            <td class="td-center">
                <input type="number" name="productos[${i}][cantidad]" value="${p.cantidad}" min="0.01" step="0.01"
                       onchange="upd(${i},'cantidad',+this.value)" class="form-control form-control-numeric" style="text-align:center; width:100%;">
            </td>
            <td class="td-center">
                <input type="text" name="productos[${i}][unidad]" value="${(p.unidad || 'PZA').replace(/"/g, '&quot;')}" 
                       onchange="upd(${i},'unidad',this.value)" class="form-control form-control-numeric" style="text-align:center; width:100%;" placeholder="PZA" maxlength="10">
            </td>
            <td class="td-center">
                <input type="number" name="productos[${i}][precio_unitario]" value="${(parseFloat(p.precio)||0).toFixed(2)}" min="0" step="0.01"
                       onchange="upd(${i},'precio',+this.value)" class="form-control form-control-numeric" style="text-align:right; width:100%;" title="Costo unitario">
            </td>
            <td class="td-center">
                <input type="number" name="productos[${i}][utilidad]" value="${utilVal}" min="0" max="99.99" step="0.01"
                       oninput="updUtilidadLive(${i}, this.value)"
                       onchange="upd(${i},'utilidad',this.value===''?'':+this.value)" placeholder="—"
                       class="form-control form-control-numeric" style="text-align:center; width:100%;" title="Margen % (ej. 30.28, no 0.30)">
            </td>
            <td class="td-center">
                <input type="number" name="productos[${i}][descuento_porcentaje]" value="${(parseFloat(p.descuento)||0).toFixed(2)}" min="0" max="100" step="0.01"
                       onchange="upd(${i},'descuento',+this.value)" class="form-control form-control-numeric" style="text-align:center; width:100%;" title="Descuento % (ej. 4.50)">
            </td>
            <td class="td-center">
                ${p.manual
                    ? `<select name="productos[${i}][tasa_iva]" onchange="upd(${i},'tasa_iva',this.value===''?null:+this.value)" class="form-control form-control-numeric" style="width:100%;">
                           <option value="0.16" ${p.tasa_iva==0.16?'selected':''}>16%</option>
                           <option value="0"    ${p.tasa_iva==0?'selected':''}>0%</option>
                           <option value=""     ${p.tasa_iva==null?'selected':''}>Exento</option>
                       </select>`
                    : `<span class="fw-600" style="font-size:13px;">${p.tasa_iva == null ? 'Exento' : (p.tasa_iva*100)+'%'}</span>
                       <input type="hidden" name="productos[${i}][tasa_iva]" value="${p.tasa_iva!=null?p.tasa_iva:''}">`}
            </td>
            <td class="td-right text-mono" data-line-sub="${i}" style="font-size:13px;" title="Precio venta: $${fmtMonto(precioVenta)}">$${fmtMonto(sub)}</td>
            <td class="td-right text-mono fw-bold" data-line-total="${i}" style="color: var(--color-secondary); font-size:13.5px;">$${fmtMonto(total)}</td>
            <td class="td-right">
                <div class="partida-acciones">
                    <div class="partida-orden">
                        <button type="button" onclick="moverProducto(${i}, -1)" class="btn btn-outline btn-icon btn-sm"
                                title="Subir partida" ${i === 0 ? 'disabled' : ''}>▲</button>
                        <span class="partida-orden-num" title="Partida ${i + 1}">${i + 1}</span>
                        <button type="button" onclick="moverProducto(${i}, 1)" class="btn btn-outline btn-icon btn-sm"
                                title="Bajar partida" ${i === productos.length - 1 ? 'disabled' : ''}>▼</button>
                    </div>
                    <div class="partida-acciones-btns">
                        <button type="button" onclick="abrirOpcionesPartida(${i})" class="btn btn-outline btn-icon btn-sm"
                                title="Imagen o tiempo de entrega (${contarImagenesPartida(p)}/${MAX_IMAGENES_PARTIDA} fotos)">+</button>
                        <button type="button" onclick="quitarProducto(${i})" class="btn btn-danger btn-icon btn-sm" title="Quitar partida">✕</button>
                    </div>
                    ${renderImagenesPreview(i, p)}
                </div>
                <input type="hidden" name="productos[${i}][tiempo_entrega]" value="${(p.tiempo_entrega || '').replace(/"/g,'&quot;')}">
                <input type="file" accept="image/jpeg,image/jpg,image/png,image/gif,image/webp" multiple
                       id="imagenInput_${i}" style="display:none" onchange="onImagenPartidaSelected(${i}, this)">
            </td>
        </tr>`;
    }).join('');
    calcTotales();
    requestAnimationFrame(() => autoResizeAllManualDescs());
    if (typeof scheduleServerAutosave === 'function') scheduleServerAutosave();
}

function moverProducto(i, direccion) {
    const destino = i + direccion;
    if (destino < 0 || destino >= productos.length) return;
    closeSugerenciaFlotante();
    const tmp = productos[i];
    productos[i] = productos[destino];
    productos[destino] = tmp;
    renderProductos();
}

function upd(i, field, val) {
    productos[i][field] = val;
    if (field === 'nombre' || field === 'origen') {
        if (field === 'nombre') {
            document.querySelectorAll(`input[name="productos[${i}][descripcion]"]`).forEach(el => el.value = val);
        }
    } else {
        renderProductos();
    }
}

/** Actualiza % Util. en vivo sin re-render (mantiene el foco al teclear). */
function updUtilidadLive(i, raw) {
    if (!productos[i]) return;
    productos[i].utilidad = (raw === '' || raw == null) ? '' : (Number.isNaN(parseFloat(raw)) ? '' : parseFloat(raw));
    actualizarLineaImportes(i);
    calcTotales();
}

function actualizarLineaImportes(i) {
    const p = productos[i];
    if (!p) return;
    const precioVenta = precioUnitarioVenta(p.precio, p.utilidad);
    const sub = (parseFloat(p.cantidad) || 0) * precioVenta;
    const desc = sub * ((parseFloat(p.descuento) || 0) / 100);
    const base = sub - desc;
    const iva = p.tasa_iva != null ? base * p.tasa_iva : 0;
    const total = base + iva;
    const subEl = document.querySelector(`[data-line-sub="${i}"]`);
    const totEl = document.querySelector(`[data-line-total="${i}"]`);
    if (subEl) {
        subEl.textContent = '$' + fmtMonto(sub);
        subEl.title = 'Precio venta: $' + fmtMonto(precioVenta);
    }
    if (totEl) totEl.textContent = '$' + fmtMonto(total);
}

function onCatalogDescInput(rowIndex, value) {
    upd(rowIndex, 'nombre', value);
    autoResizeManualDesc(document.getElementById('catalogDesc_' + rowIndex));
}

function onManualDescInput(rowIndex, value) {
    upd(rowIndex, 'nombre', value);
    const el = document.getElementById('manualDesc_' + rowIndex);
    autoResizeManualDesc(el);
    clearTimeout(timerSugerencia[rowIndex]);
    const q = (value || '').trim();
    // Mismo umbral que el buscador superior (productos desde 2; sugerencias efectivas desde 3 en backend)
    if (q.length < 2) {
        closeSugerenciaFlotante();
        return;
    }
    timerSugerencia[rowIndex] = setTimeout(() => buscarSugerencias(rowIndex, q), 400);
}

const MANUAL_DESC_MAX_LINES = 9;

function autoResizeManualDesc(el) {
    if (!el || el.tagName !== 'TEXTAREA') return;
    const cs = getComputedStyle(el);
    const fontSize = parseFloat(cs.fontSize) || 13;
    let lineHeight = parseFloat(cs.lineHeight);
    if (!lineHeight || Number.isNaN(lineHeight)) lineHeight = fontSize * 1.45;
    const padY = (parseFloat(cs.paddingTop) || 0) + (parseFloat(cs.paddingBottom) || 0);
    const borderY = (parseFloat(cs.borderTopWidth) || 0) + (parseFloat(cs.borderBottomWidth) || 0);
    const fallbackMin = Math.ceil(lineHeight + padY + borderY);
    const row = el.closest('tr');
    const refInput = row && row.querySelector('.form-control-numeric');
    const minH = (refInput && refInput.offsetHeight > 0) ? refInput.offsetHeight : fallbackMin;
    const maxH = Math.ceil(lineHeight * MANUAL_DESC_MAX_LINES + padY + borderY);

    el.style.overflowY = 'hidden';
    el.style.height = minH + 'px';
    const contentH = el.scrollHeight;
    if (contentH <= minH + 1) {
        el.style.height = minH + 'px';
        el.style.overflowY = 'hidden';
    } else if (contentH <= maxH) {
        el.style.height = contentH + 'px';
        el.style.overflowY = 'hidden';
    } else {
        el.style.height = maxH + 'px';
        el.style.overflowY = 'auto';
    }
    repositionSugerenciaFlotante(el);
}

function autoResizeAllManualDescs() {
    document.querySelectorAll('textarea.manual-desc-auto').forEach(autoResizeManualDesc);
}

function getActiveManualDescInput() {
    return document.getElementById('manualDesc_' + lastSugerenciaRowIndex);
}

function repositionSugerenciaFlotante(input) {
    const flotante = document.getElementById('sugerenciaResultsFlotante');
    if (!flotante || !flotante.classList.contains('show')) return;
    const el = input || getActiveManualDescInput();
    if (!el) {
        closeSugerenciaFlotante();
        return;
    }
    const rect = el.getBoundingClientRect();
    const viewH = window.innerHeight || document.documentElement.clientHeight;
    const viewW = window.innerWidth || document.documentElement.clientWidth;
    // Si el campo ya no está visible, cerrar (evita el “viaje” suelto al hacer scroll)
    if (rect.bottom < 0 || rect.top > viewH || rect.right < 0 || rect.left > viewW) {
        closeSugerenciaFlotante();
        return;
    }
    const width = Math.max(rect.width, 420);
    const left = Math.min(Math.max(8, rect.left), Math.max(8, viewW - width - 8));
    flotante.style.top = (rect.bottom + 6) + 'px';
    flotante.style.left = left + 'px';
    flotante.style.width = width + 'px';
    flotante.style.minWidth = '380px';
}

function closeSugerenciaFlotante() {
    const flotante = document.getElementById('sugerenciaResultsFlotante');
    if (flotante) { flotante.innerHTML = ''; flotante.classList.remove('show'); flotante.style.display = 'none'; }
}

function onManualDescKeydown(rowIndex, e) {
    if (e.key !== 'Enter') return;
    const flotante = document.getElementById('sugerenciaResultsFlotante');
    if (!flotante || !flotante.classList.contains('show')) return;
    const first = flotante.querySelector('.autocomplete-item');
    if (first) { first.click(); e.preventDefault(); }
}

let timerManualDescResize = null;
window.addEventListener('resize', () => {
    clearTimeout(timerManualDescResize);
    timerManualDescResize = setTimeout(() => {
        autoResizeAllManualDescs();
        repositionSugerenciaFlotante();
    }, 120);
});

// capture:true para capturar scroll de window y contenedores internos (tabla, layout, etc.)
window.addEventListener('scroll', () => repositionSugerenciaFlotante(), true);

let abortSugerencia = null;
window._busquedaDescTemp = [];

async function buscarSugerencias(rowIndex, q) {
    if (abortSugerencia) abortSugerencia.abort();
    abortSugerencia = new AbortController();
    lastSugerenciaRowIndex = rowIndex;
    try {
        // Mismo endpoint mixto del buscador superior: catálogo + sugerencias
        const r = await fetch(`{{ route('cotizaciones.buscar-productos') }}?q=${encodeURIComponent(q)}`, {
            signal: abortSugerencia.signal,
        });
        const data = await r.json();
        window._busquedaDescTemp = Array.isArray(data) ? data : [];
        const input = document.getElementById('manualDesc_' + rowIndex);
        const flotante = document.getElementById('sugerenciaResultsFlotante');
        if (!input || !flotante) return;
        closeSugerenciaFlotante();
        if (!window._busquedaDescTemp.length) {
            flotante.innerHTML = '<div class="autocomplete-item"><div class="autocomplete-item-name text-muted">Sin resultados</div></div>';
        } else {
            const esc = (v) => String(v || '').replace(/</g,'&lt;').replace(/"/g,'&quot;');
            flotante.innerHTML = window._busquedaDescTemp.map((item, idx) => {
                let precio = item.precio_venta;
                let badge = '📦 Producto';
                let extraClass = '';
                if (item.tipo === 'sugerencia') {
                    precio = item.precio_unitario;
                    badge = '💡 Sugerencia';
                    extraClass = 'autocomplete-item-sugerencia';
                }
                const label = item.codigo ? `${esc(item.codigo)} — ${esc(item.nombre)}` : esc(item.nombre);
                return `<div class="autocomplete-item ${extraClass}" data-idx="${idx}" onclick="aplicarDesdeDescripcion(${rowIndex}, ${idx})">
                    <div class="autocomplete-item-name autocomplete-item-desc-full">${label}</div>
                    <div class="autocomplete-item-sub">${badge} — $${parseFloat(precio || 0).toFixed(2)}${item.unidad ? ' · ' + esc(item.unidad) : ''}</div>
                </div>`;
            }).join('');
        }
        flotante.classList.add('show');
        flotante.style.display = 'block';
        repositionSugerenciaFlotante(input);
    } catch (e) {
        if (e && e.name === 'AbortError') return;
        console.error(e);
    }
}

function aplicarDesdeDescripcion(rowIndex, idx) {
    const item = window._busquedaDescTemp && window._busquedaDescTemp[idx];
    if (!item) return;
    if (item.tipo === 'sugerencia') {
        aplicarSugerenciaAFila(rowIndex, item);
    } else {
        aplicarProductoAFila(rowIndex, item);
    }
}

function aplicarProductoAFila(rowIndex, item) {
    if (!item || item.id == null) return;
    if (productos.find((x, i) => i !== rowIndex && x.id === item.id && !x.manual)) {
        alert('Este producto ya está en la cotización');
        return;
    }
    const p = productos[rowIndex];
    if (!p) return;
    p.id = item.id;
    p.codigo = item.codigo || '';
    p.nombre = item.nombre || '';
    p.unidad = item.unidad || 'PZA';
    p.precio = parseFloat(item.precio_venta) || 0;
    p.utilidad = '';
    p.tasa_iva = item.tasa_iva;
    p.manual = false;
    p.sugerencia_id = null;
    closeSugerenciaFlotante();
    renderProductos();
}

function aplicarSugerenciaAFila(rowIndex, item) {
    if (!item || item.id == null) return;
    if (productos.find((x, i) => i !== rowIndex && x.sugerencia_id === item.id)) {
        alert('Esta sugerencia ya está en la cotización');
        return;
    }
    const p = productos[rowIndex];
    if (!p) return;
    p.id = null;
    p.codigo = item.codigo || '-';
    p.nombre = item.nombre || '';
    p.unidad = item.unidad || 'PZA';
    p.precio = parseFloat(item.precio_unitario) || 0;
    p.utilidad = '';
    p.tasa_iva = 0.16;
    p.manual = true;
    p.sugerencia_id = item.id;
    closeSugerenciaFlotante();
    renderProductos();
}

/** Compat: Enter / handlers antiguos que pasaban el elemento del DOM */
function aplicarSugerencia(rowIndex, el) {
    if (!el || !el.dataset) return;
    if (el.dataset.idx != null && el.dataset.idx !== '') {
        aplicarDesdeDescripcion(rowIndex, parseInt(el.dataset.idx, 10));
        return;
    }
    const id = el.dataset.id;
    if (!id) return;
    aplicarSugerenciaAFila(rowIndex, {
        id: id,
        codigo: el.dataset.codigo || '',
        nombre: el.dataset.desc || '',
        unidad: el.dataset.unidad || 'PZA',
        precio_unitario: parseFloat(el.dataset.precio) || 0,
        tipo: 'sugerencia',
    });
}

function quitarProducto(i) {
    const p = productos[i];
    if (p) liberarPreviewNuevas(p);
    closeSugerenciaFlotante();
    productos.splice(i, 1);
    renderProductos();
}

    function fmtMonto(n) {
        return (typeof n === 'number' ? n : parseFloat(n) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

function calcTotales() {
    let sub = 0, desc = 0, iva = 0, utilidad = 0;
    productos.forEach(p => {
        const precioVenta = precioUnitarioVenta(p.precio, p.utilidad);
        const s = p.cantidad * precioVenta;
        const d = s * (p.descuento / 100);
        sub += s; desc += d;
        if (p.tasa_iva != null) iva += (s - d) * p.tasa_iva;
        utilidad += utilidadMontoLinea(p.cantidad, p.precio, p.utilidad, p.descuento);
    });
    const isr = aplicaRetencionIsrPm(clienteTipoPersona) ? calcularRetencionIsrPm(sub, desc) : 0;
    document.getElementById('tSubtotal').textContent = '$' + fmtMonto(sub);
    document.getElementById('tUtilidad').textContent = '$' + fmtMonto(utilidad);
    document.getElementById('tDescuento').textContent = '−$' + fmtMonto(desc);
    document.getElementById('tIva').textContent = '$' + fmtMonto(iva);
    document.getElementById('tIsrRetenido').textContent = '−$' + fmtMonto(isr);
    document.getElementById('tTotal').textContent = '$' + fmtMonto((sub - desc) + iva - isr);
    document.getElementById('rowDescuento').style.display = desc > 0 ? 'flex' : 'none';
    document.getElementById('rowIsrRetenido').style.display = isr !== 0 ? 'flex' : 'none';
}

document.getElementById('cotizacionForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (persistInFlight) return;

    if (!document.getElementById('cliente_id').value) {
        alert('⚠️ Selecciona un cliente');
        document.getElementById('buscarCliente').focus();
        return;
    }
    if (!productos.length) {
        alert('⚠️ Agrega al menos un producto');
        document.getElementById('buscarProducto').focus();
        return;
    }
    if (typeof navigator !== 'undefined' && navigator.onLine === false) {
        mostrarModalGuardarFallido('Sin conexión con el servidor. El avance quedó en este equipo; cuando vuelva la red, pulsa Guardar de nuevo.');
        return;
    }

    syncImagenesAlFormulario();
    clearTimeout(serverAutosaveTimer);
    persistInFlight = true;
    if (window.cotizacionAutosave) window.cotizacionAutosave.pause();
    const FASE_GUARDANDO_MS = 1500;
    const FASE_LISTO_MS = 1500;
    const sleep = (ms) => new Promise(function (resolve) { setTimeout(resolve, ms); });
    setGuardandoOverlay(true, 'Guardando cotización…', 'No navegues ni crees otra cotización hasta confirmar el guardado.');
    setServerSaveBadge('saving', 'Guardando…');
    const btn = document.getElementById('btnGuardarCotizacion');
    if (btn) btn.disabled = true;

    try {
        const form = document.getElementById('cotizacionForm');
        const fd = new FormData(form);
        if (cotizacionServerId) {
            fd.set('cotizacion_id', String(cotizacionServerId));
        }

        const fetchPromise = fetch(STORE_URL, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: fd,
        });
        // Fase 1: el texto "Guardando…" se lee completo aunque el servidor responda al instante.
        const minGuardando = sleep(FASE_GUARDANDO_MS);
        const res = await fetchPromise;
        await minGuardando;

        if (res.status === 401 || res.status === 419) {
            if (window.cotizacionAutosave) {
                window.cotizacionAutosave.resume();
                window.cotizacionAutosave.flush();
            }
            setServerSaveBadge('error', 'Sesión inválida — no se perdió el borrador local');
            mostrarModalGuardarFallido('Tu sesión expiró o se cerró en otro dispositivo. Tus datos siguen aquí; vuelve a iniciar sesión y pulsa Guardar.');
            return;
        }

        let data = null;
        try { data = await res.json(); } catch (_) {}

        if (!res.ok || !data?.ok) {
            const msg = data?.message
                || (data?.errors ? Object.values(data.errors).flat().join(' ') : null)
                || ('No se pudo guardar (HTTP ' + res.status + '). Tus datos siguen en pantalla.');
            if (window.cotizacionAutosave) {
                window.cotizacionAutosave.resume();
                window.cotizacionAutosave.flush();
            }
            setServerSaveBadge('error', 'No se guardó — corrige e intenta de nuevo');
            mostrarModalGuardarFallido(msg);
            return;
        }

        adoptServerCotizacion(data);
        markServerConfirmed();
        if (window.cotizacionAutosave) {
            window.cotizacionAutosave.close();
        }
        // Liberar candados ANTES del redirect (evita alerta nativa del navegador).
        allowNavigation = true;
        persistInFlight = false;
        setServerSaveBadge('ok', 'Guardado · ' + (formatHoraBadge(data.saved_at) || 'ok'));
        // Fase 2: mensaje de éxito visible antes de abrir el show.
        setGuardandoOverlay(true, 'Cotización guardada', 'Listo. Abriendo la ficha…');
        await sleep(FASE_LISTO_MS);
        setGuardandoOverlay(false);
        const showUrl = data.show_url || ('/cotizaciones/' + data.id);
        try {
            const u = new URL(showUrl, window.location.origin);
            u.searchParams.set('guardado', data.created ? 'creada' : 'actualizada');
            window.location.assign(u.pathname + u.search);
        } catch (_) {
            window.location.assign(showUrl + (showUrl.indexOf('?') >= 0 ? '&' : '?') + 'guardado=' + (data.created ? 'creada' : 'actualizada'));
        }
        setTimeout(function () {
            if (btn) btn.disabled = false;
        }, 2500);
        return;
    } catch (err) {
        if (window.cotizacionAutosave) {
            window.cotizacionAutosave.resume();
            window.cotizacionAutosave.flush();
        }
        setServerSaveBadge('error', 'Error de red — borrador conservado');
        mostrarModalGuardarFallido('Error de red al guardar. Tus datos siguen en esta pantalla; reintenta cuando haya conexión.');
    } finally {
        if (!allowNavigation) {
            persistInFlight = false;
            setGuardandoOverlay(false);
            if (btn) btn.disabled = false;
        }
    }
});

document.body.dataset.conexionBloqueo = '1';
if (window.PromafiConexion) {
    window.PromafiConexion.enableBloqueo();
}
initServerAutosave();

function cotizacionAutosaveTieneContenido(data) {
    if (!data) return false;
    if (data.cliente_id) return true;
    const textos = [data.tiempo_entrega, data.condiciones_pago, data.observaciones, data.referencia_comercial, data.referencia_url, data.referencia_url_2, data.referencia_url_3];
    if (textos.some(t => String(t || '').trim() !== '')) return true;
    const prods = data.productos || [];
    if (prods.length > 1) return true;
    return prods.some(p => {
        if (String(p.nombre || '').trim() !== '') return true;
        if (String(p.origen || '').trim() !== '') return true;
        if (String(p.tiempo_entrega || '').trim() !== '') return true;
        const precio = parseFloat(p.precio);
        if (!Number.isNaN(precio) && precio > 0) return true;
        const cant = parseFloat(p.cantidad);
        if (!Number.isNaN(cant) && cant !== 1) return true;
        return false;
    });
}

function restaurarCotizacionAutosave(data) {
    if (!data) return;
    document.getElementById('cliente_id').value = data.cliente_id || '';
    document.getElementById('buscarCliente').value = data.clienteLabel || '';
    if (data.cliente_id && data.clienteLabel) {
        document.getElementById('clienteInfo').style.display = 'block';
        document.getElementById('clienteNombre').textContent = data.clienteLabel;
        document.getElementById('cardListaPrecios').style.display = 'block';
        fetchListasPreciosCliente(data.cliente_id);
    }
    clienteTipoPersona = data.clienteTipoPersona || 'fisica';
    if (data.tipo_venta) document.getElementById('tipoVenta').value = data.tipo_venta;
    if (data.dias_credito != null) document.getElementById('diasCredito').value = data.dias_credito;
    onTipoVentaChange();
    const form = document.getElementById('cotizacionForm');
    const setVal = (name, val) => {
        const el = form.querySelector('[name="' + name + '"]');
        if (el && val != null) el.value = val;
    };
    setVal('forma_pago', data.forma_pago);
    setVal('tiempo_entrega', data.tiempo_entrega);
    setVal('fecha', data.fecha);
    setVal('fecha_vencimiento', data.fecha_vencimiento);
    setVal('condiciones_pago', data.condiciones_pago);
    setVal('observaciones', data.observaciones);
    setVal('referencia_comercial', data.referencia_comercial);
    setVal('referencia_url', data.referencia_url);
    setVal('referencia_url_2', data.referencia_url_2);
    setVal('referencia_url_3', data.referencia_url_3);
    productos = Array.isArray(data.productos) ? data.productos.map(p => ({
        id: p.id || null,
        codigo: p.codigo || '',
        origen: p.origen || '',
        nombre: p.nombre || '',
        cantidad: p.cantidad ?? 1,
        unidad: p.unidad || 'PZA',
        precio: p.precio ?? 0,
        utilidad: p.utilidad === '' || p.utilidad == null ? '' : p.utilidad,
        descuento: p.descuento ?? 0,
        tasa_iva: p.tasa_iva,
        manual: !!p.manual,
        sugerencia_id: p.sugerencia_id || null,
        tiempo_entrega: p.tiempo_entrega || '',
        imagenesExistentes: [],
        imagenesUrls: [],
        imagenesNuevas: [],
        previewNuevas: [],
    })) : [];
    renderProductos();
    captureInitialSnapshot();
    if (typeof scheduleServerAutosave === 'function') scheduleServerAutosave();
}

window.cotizacionAutosave = window.PromafiFormAutosave.create({
    form: '#cotizacionForm',
    statusEl: '#promafiAutosaveStatus',
    key: @json('promafi:cotizacion-draft:' . ($isEdit ? 'edit' : 'create') . ':' . auth()->id() . ':' . ($isEdit ? $cotizacion->id : 'new')),
    pointerKey: @json('promafi:cotizacion-pointer:' . auth()->id()),
    modo: @json($isEdit ? 'edit' : 'create'),
    editUrl: @json($isEdit ? route('cotizaciones.create') . '?id=' . $cotizacion->id : ''),
    folio: @json($folioMostrar),
    entityId: @json($isEdit ? $cotizacion->id : null),
    entityIdField: 'cotizacionId',
    skipRestore: @json(old('cliente_id') !== null || $errors->any()),
    serialize() {
        const snap = JSON.parse(getFormSnapshot());
        const editUrl = cotizacionServerId
            ? (CREATE_URL_BASE + '?id=' + cotizacionServerId)
            : '';
        return Object.assign({}, snap, {
            contexto: {
                tipo: cotizacionServerId ? 'edit' : 'create',
                cotizacionId: cotizacionServerId || null,
                editUrl: editUrl,
                folio: cotizacionServerFolio || '',
            },
            clienteLabel: document.getElementById('buscarCliente').value || '',
            clienteTipoPersona: clienteTipoPersona,
        });
    },
    hasContent: cotizacionAutosaveTieneContenido,
    restore: restaurarCotizacionAutosave,
});
</script>
@endpush