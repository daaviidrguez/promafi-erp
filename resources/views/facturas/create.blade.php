@extends('layouts.app')

@section('title', 'Nueva Factura')
@section('page-title', '➕ Nueva Factura')
@section('page-subtitle', 'Crear comprobante fiscal CFDI 4.0')

@php
$breadcrumbs = [
    ['title' => 'Facturas', 'url' => route('facturas.index')],
    ['title' => 'Nueva Factura']
];
$clientePreseleccionadoJson = $clientePreseleccionado ? [
    'id' => $clientePreseleccionado->id,
    'nombre' => $clientePreseleccionado->nombre,
    'rfc' => $clientePreseleccionado->rfc,
    'regimen_fiscal' => $clientePreseleccionado->regimen_fiscal,
    'tipo_persona' => $clientePreseleccionado->tipo_persona ?? 'fisica',
    'uso_cfdi_default' => $clientePreseleccionado->uso_cfdi_default,
    'forma_pago' => $clientePreseleccionado->forma_pago ?? '03',
    'dias_credito' => $clientePreseleccionado->dias_credito,
] : null;
@endphp

@section('content')

<form method="POST" action="{{ route('facturas.store') }}" id="formFactura">
    @csrf
    @if(!empty($remisionId))
        <input type="hidden" name="remision_id" value="{{ $remisionId }}">
    @endif

    <div class="factura-create-layout responsive-grid">

        {{-- Columna izquierda --}}
        <div>

            {{-- Datos del Cliente --}}
            <div class="card card-search">
                <div class="card-header">
                    <div class="card-title">👤 Datos del Cliente</div>
                </div>
                <div class="card-body">
                    @include('partials.cliente-search-field', [
                        'clienteIdValue' => old('cliente_id', $clientePreseleccionado?->id),
                        'clienteNombreValue' => $clientePreseleccionado?->nombre ?? '',
                    ])

                    <div id="infoCliente" style="display: {{ $clientePreseleccionado ? 'block' : 'none' }};">
                        <div style="background: var(--color-gray-50); border: 1.5px solid var(--color-gray-200); border-radius: var(--radius-md); padding: 12px 16px;">
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; font-size: 13px;">
                                <div>
                                    <span class="text-muted">RFC: </span>
                                    <span class="text-mono fw-600" id="infoRFC">{{ $clientePreseleccionado->rfc ?? '' }}</span>
                                </div>
                                <div>
                                    <span class="text-muted">Régimen: </span>
                                    <span id="infoRegimen">{{ $clientePreseleccionado->regimen_fiscal ?? 'N/A' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Productos / Conceptos --}}
            <div class="card">
                <div class="card-header">
                    <div class="card-title">📦 Conceptos</div>
                    <button type="button" onclick="agregarProducto()" class="btn btn-primary btn-sm">
                        ➕ Agregar
                    </button>
                </div>
                <div class="card-body" style="padding: 0;">
                    <div class="table-container table-container--scroll" style="border: none; box-shadow: none; border-radius: 0; margin-bottom: 0; overflow-y: visible; position: relative;">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width: 48%;">Descripción</th>
                                    <th class="td-center" style="width: 10%;">Cantidad</th>
                                    <th class="td-right" style="width: 14%;">Precio Unit.</th>
                                    <th class="td-center" style="width: 12%;">Desc%</th>
                                    <th class="td-right" style="width: 13%;">Importe</th>
                                    <th style="width: 5%;"></th>
                                </tr>
                            </thead>
                            <tbody id="productosContainer"></tbody>
                        </table>
                    </div>
                    <div id="productoResultsFlotanteFactura" class="autocomplete-results autocomplete-results-flotante" style="display:none; position:fixed; z-index:2000;"></div>

                    <div id="emptyProductos" style="padding: 40px 20px; text-align: center; color: var(--color-gray-500);">
                        <div style="font-size: 36px; margin-bottom: 10px; opacity: 0.3;">📦</div>
                        <div class="fw-600">Sin conceptos agregados</div>
                        <div style="font-size: 13px; margin-top: 4px;">Haz clic en "Agregar" para añadir productos</div>
                    </div>

                    {{-- Mismo Agregar abajo a la izquierda: evita subir al header con muchos conceptos --}}
                    <div class="factura-conceptos-footer">
                        <button type="button" onclick="agregarProducto()" class="btn btn-primary btn-sm">
                            ➕ Agregar
                        </button>
                    </div>
                </div>
            </div>

        </div>

        {{-- Columna derecha --}}
        <div>

            {{-- Datos de la Factura --}}
            <div class="card">
                <div class="card-header">
                    <div class="card-title">📋 Datos de la Factura</div>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label class="form-label">Folio</label>
                        <div class="form-control" style="background: var(--color-gray-50); font-weight: 600; font-variant-numeric: tabular-nums;" id="visorFolio" readonly tabindex="-1">
                            {{ $folioFactura ?? 'FB-0001' }}
                        </div>
                        <span class="form-hint">Serie y folio consecutivo para contado y crédito</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Orden de compra</label>
                        <input type="text"
                               name="orden_compra"
                               value="{{ old('orden_compra', $ordenCompraPreseleccionado ?? '') }}"
                               placeholder="Referencia libre (ej. OC-0001)"
                               class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Fecha de Emisión <span class="req">*</span></label>
                        <input type="date" name="fecha_emision" class="form-control"
                               value="{{ old('fecha_emision', now()->format('Y-m-d')) }}" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Forma de Pago <span class="req">*</span></label>
                        <select name="forma_pago" id="forma_pago" class="form-control" required>
                            @foreach($formasPago ?? [] as $fp)
                                <option value="{{ $fp->clave }}" {{ old('forma_pago', optional($clientePreseleccionado)->forma_pago ?? '03') == $fp->clave ? 'selected' : '' }}>{{ $fp->etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Método de Pago <span class="req">*</span></label>
                        <select name="metodo_pago" id="metodo_pago" class="form-control" required>
                            @foreach($metodosPago ?? [] as $mp)
                                <option value="{{ $mp->clave }}" {{ old('metodo_pago', ($clientePreseleccionado && ($clientePreseleccionado->dias_credito ?? 0) > 0) ? 'PPD' : 'PUE') == $mp->clave ? 'selected' : '' }}>{{ $mp->etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Uso de CFDI <span class="req">*</span></label>
                        <select name="uso_cfdi" id="uso_cfdi" class="form-control" required>
                            @foreach($usosCfdi ?? [] as $u)
                                <option value="{{ $u->clave }}" {{ old('uso_cfdi', 'G03') == $u->clave ? 'selected' : '' }}>{{ $u->etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Observaciones</label>
                        <textarea name="observaciones" class="form-control" rows="3"></textarea>
                    </div>
                </div>
            </div>

            {{-- Relación de CFDI (sustitución de CFDI con errores - SAT 2026) --}}
            <div class="card">
                <div class="card-header">
                    <div class="card-title">🔗 Relación de CFDI</div>
                </div>
                <div class="card-body">
                    <p class="text-muted" style="font-size: 13px; margin-bottom: 12px;">
                        Si esta factura sustituye un CFDI emitido con errores, indique el UUID del comprobante que se reemplaza (tipo de relación 04 - Sustitución).
                    </p>
                    <div class="form-group">
                        <label class="form-label">¿Sustituir un CFDI con errores?</label>
                        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <label style="display: flex; align-items: center; gap: 6px; cursor: pointer;">
                                <input type="checkbox" id="checkSustituirCfdi" name="sustituir_cfdi" value="1" {{ old('sustituir_cfdi') ? 'checked' : '' }}>
                                <span>Sí, esta factura sustituye un CFDI previo</span>
                            </label>
                        </div>
                    </div>
                    <div id="bloqueCfdiSustituir" class="form-group" style="display: none;">
                        <label class="form-label">CFDI a sustituir (UUID)</label>
                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                            <input type="text" id="inputUuidReferenciaDisplay" class="form-control" readonly placeholder="Seleccione el CFDI emitido con errores" value="{{ old('uuid_referencia') }}" style="flex: 1; min-width: 200px; background: var(--color-gray-50);">
                            <input type="hidden" name="uuid_referencia" id="inputUuidReferencia" value="{{ old('uuid_referencia') }}">
                            <input type="hidden" name="tipo_relacion" id="inputTipoRelacion" value="04">
                            <button type="button" class="btn btn-outline-primary" onclick="abrirModalSeleccionarCfdiSustituir()">
                                Seleccionar CFDI a sustituir
                            </button>
                            <button type="button" class="btn btn-light btn-sm" onclick="limpiarCfdiSustituir()">Quitar</button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Totales --}}
            <div class="card">
                <div class="card-header">
                    <div class="card-title">💰 Totales</div>
                </div>
                <div class="card-body">
                    <div class="totales-panel">
                        <div class="totales-row">
                            <span>Subtotal</span>
                            <span class="monto" id="subtotalDisplay">$0.00</span>
                        </div>
                        <div class="totales-row descuento" id="rowDescuento" style="display: none;">
                            <span>Descuento</span>
                            <span class="monto" id="descuentoDisplay">−$0.00</span>
                        </div>
                        <div class="totales-row">
                            <span>IVA</span>
                            <span class="monto" id="ivaDisplay">$0.00</span>
                        </div>
                        <div class="totales-row descuento" id="rowIsrRetenido" style="display: none;">
                            <span>ISR retenido</span>
                            <span class="monto" id="isrRetenidoDisplay">−$0.00</span>
                        </div>
                        <div class="totales-row grand">
                            <span>TOTAL</span>
                            <span class="monto" id="totalDisplay">$0.00</span>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    {{-- Botones --}}
    <div class="card">
        <div class="card-body" style="display: flex; flex-direction: column; align-items: flex-end; gap: 8px;">
            <div id="promafiAutosaveStatus" class="promafi-autosave-status" style="display:none;"></div>
            <div style="display: flex; gap: 12px; justify-content: flex-end; width: 100%;">
                <a href="{{ route('facturas.index') }}" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">✓ Guardar Factura</button>
            </div>
        </div>
    </div>

</form>

@include('partials.form_local_autosave')

@include('facturas.partials.modal-cfdi-sustituir', [
    'descripcion' => 'Elija la factura timbrada que fue emitida con errores y que esta nueva factura sustituye.',
])

@endsection

@push('styles')
<style>
.factura-conceptos-footer {
    display: flex;
    justify-content: flex-start;
    align-items: center;
    padding: 12px 16px 16px;
    border-top: 1px solid var(--color-gray-200, #e5e7eb);
}
</style>
@endpush

@push('scripts')
@include('partials.cliente-search-js')
<script>
let productoIndex = 0;
let filaBusquedaActiva = null;
let clienteTipoPersonaActual = @json($clientePreseleccionado?->tipo_persona ?? 'fisica');
const productosBusquedaCache = {};
const timersBusquedaProducto = {};
const abortBusquedaProducto = {};
const buscarProductosUrl = @json(route('facturas.buscar-productos'));
const empresaIsrConfig = {
    tipo_persona: @json($empresa->tipo_persona ?? 'moral'),
    regimen_fiscal: @json($empresa->regimen_fiscal ?? ''),
    regimen_resico: @json(config('isr_resico.regimen_clave', '626')),
    tasa_retencion: @json((float) config('isr_resico.tasa_retencion_pm_a_resico', 0.0125)),
};

function getClienteTipoPersona() {
    return clienteTipoPersonaActual || 'fisica';
}

function aplicaRetencionIsrPm(clienteTipoPersona) {
    const esResico = empresaIsrConfig.tipo_persona === 'fisica'
        && empresaIsrConfig.regimen_fiscal === empresaIsrConfig.regimen_resico;
    return esResico && clienteTipoPersona === 'moral';
}

function calcularRetencionIsrPm(subtotal, descuento) {
    const base = Math.max(0, subtotal - descuento);
    return Math.round(base * empresaIsrConfig.tasa_retencion * 100) / 100;
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

document.addEventListener('click', function (e) {
    if (!e.target.closest('.search-box') && !e.target.closest('#productoResultsFlotanteFactura')) {
        cerrarFlotanteProductosFactura();
    }
});

// Info cliente al seleccionar en búsqueda
function aplicarClienteFactura(c) {
    const info = document.getElementById('infoCliente');
    if (!c || !c.id) {
        clienteTipoPersonaActual = 'fisica';
        if (info) info.style.display = 'none';
        return;
    }
    clienteTipoPersonaActual = c.tipo_persona || 'fisica';
    document.getElementById('infoRFC').textContent = c.rfc || '';
    document.getElementById('infoRegimen').textContent = c.regimen_fiscal || 'N/A';
    document.getElementById('uso_cfdi').value = c.uso_cfdi_default || 'G03';
    document.getElementById('forma_pago').value = c.forma_pago || '03';
    document.getElementById('metodo_pago').value = parseInt(c.dias_credito, 10) > 0 ? 'PPD' : 'PUE';
    if (info) info.style.display = 'block';
    calcularTotales();
}

const clientePreseleccionado = @json($clientePreseleccionadoJson);

document.addEventListener('DOMContentLoaded', function () {
    ClienteSearch.init({
        onSelect: aplicarClienteFactura,
        onClear: function () {
            clienteTipoPersonaActual = 'fisica';
            document.getElementById('infoCliente').style.display = 'none';
            calcularTotales();
        },
        initial: clientePreseleccionado,
    });
});

// Prefill desde remisión (cuando se llega con `?remision_id=...`)
const remisionLineasPrefill = @json($remisionLineasJson ?? []);
const clientePreId = @json($clientePreseleccionado?->id ?? null);
const observacionesPreValue = @json($observacionesPre ?? null);

function prefillFacturaDesdeRemision() {
    if (!Array.isArray(remisionLineasPrefill) || remisionLineasPrefill.length === 0) return;

    const container = document.getElementById('productosContainer');
    const emptyProductos = document.getElementById('emptyProductos');

    if (container) container.innerHTML = '';
    // Reiniciar contador para que los ids de filas sigan la convención prod-{i}
    productoIndex = 0;
    if (emptyProductos) emptyProductos.style.display = 'none';

    remisionLineasPrefill.forEach((line) => {
        agregarProducto({
            producto_id: line.producto_id,
            codigo: line.codigo || '',
            nombre: line.descripcion,
            cantidad: line.cantidad,
            valor_unitario: line.valor_unitario,
            descuento: 0,
            tasa_iva: line.tasa_iva ?? 0,
        });
    });

    // Pre-cargar cliente (y disparar change para que se actualice método/folio)
    if (clientePreId && clientePreseleccionado) {
        ClienteSearch.apply(clientePreseleccionado, {
            inputId: 'buscarCliente',
            hiddenId: 'cliente_id',
            resultsId: 'clienteResults',
            onSelect: aplicarClienteFactura,
        });
    }

    // Observaciones
    const obs = document.querySelector('textarea[name="observaciones"]');
    if (obs && observacionesPreValue) obs.value = String(observacionesPreValue ?? '');
}

document.addEventListener('DOMContentLoaded', prefillFacturaDesdeRemision);

/** Precio unitario: hasta 4 decimales (importe/totales siguen en 2). */
function fmtValorUnitarioInput(n) {
    const v = Number(n);
    if (!Number.isFinite(v)) return '';
    return String(Number(v.toFixed(4)));
}

/** Desc% acotado 0–100 (misma lógica que cotización). */
function clampDescPct(pct) {
    const n = parseFloat(pct);
    if (!Number.isFinite(n) || n < 0) return 0;
    return Math.min(100, n);
}

function descuentoMontoDesdePct(cantidad, precio, pct) {
    const bruto = (parseFloat(cantidad) || 0) * (parseFloat(precio) || 0);
    return Math.round(bruto * (clampDescPct(pct) / 100) * 100) / 100;
}

/** Recupera % desde monto guardado en BD/CFDI (p. ej. al editar o autosave antiguo). */
function descuentoPctDesdeMonto(cantidad, precio, monto) {
    const bruto = (parseFloat(cantidad) || 0) * (parseFloat(precio) || 0);
    if (bruto <= 0) return 0;
    return clampDescPct(((parseFloat(monto) || 0) / bruto) * 100);
}

function resolverDescPctInicial(datos, cant, precio) {
    if (!datos) return 0;
    if (datos.descuento_porcentaje != null && datos.descuento_porcentaje !== '') {
        return clampDescPct(datos.descuento_porcentaje);
    }
    return descuentoPctDesdeMonto(cant, precio, datos.descuento ?? 0);
}

function agregarProducto(datos = null) {
    document.getElementById('emptyProductos').style.display = 'none';
    const i = productoIndex++;

    const desc = datos ? (datos.nombre || datos.descripcion || '') : '';
    const prodId = datos ? (datos.producto_id || '') : '';
    const cant = datos ? datos.cantidad : 1;
    const precio = datos != null && datos.valor_unitario !== undefined && datos.valor_unitario !== null && datos.valor_unitario !== ''
        ? fmtValorUnitarioInput(datos.valor_unitario)
        : '';
    const descPct = resolverDescPctInicial(datos, cant, precio).toFixed(2);
    const descMonto = descuentoMontoDesdePct(cant, precio, descPct).toFixed(2);
    const tasaIva = datos ? (datos.tasa_iva ?? 0) : 0;

    let buscarValor = '';
    if (prodId || datos?.codigo || desc) {
        const partes = [datos?.codigo || '', desc].filter(Boolean);
        buscarValor = partes.join(' — ').trim();
    }

    const tr = document.createElement('tr');
    tr.id = `prod-${i}`;
    tr.innerHTML = `
        <td style="min-width: 520px;">
            <div class="search-box" style="position: relative; margin-bottom: 6px;">
                <input type="text"
                       class="form-control"
                       style="font-size: 13px; width: 100%;"
                       placeholder="Buscar producto por código o nombre..."
                       value="${escapeHtml(buscarValor)}"
                       oninput="buscarProductosFila(${i}, this.value)"
                       onfocus="filaBusquedaActiva=${i}"
                       autocomplete="off">
            </div>
            <input type="hidden" name="productos[${i}][producto_id]" class="input-producto-id" value="${prodId}">
            <input type="hidden" class="input-tasa-iva" value="${tasaIva}">
            <input type="text" name="productos[${i}][descripcion]"
                   placeholder="Descripción *" class="form-control" style="font-size: 13px; width: 100%; min-width: 500px;" value="${escapeHtml(desc)}" required>
        </td>
        <td class="td-center">
            <input type="number" name="productos[${i}][cantidad]"
                   class="form-control" style="text-align: center; width: 70px;"
                   value="${cant}" min="0.01" step="0.01" onchange="calcularTotales()" required>
        </td>
        <td class="td-right">
            <input type="number" name="productos[${i}][valor_unitario]"
                   class="form-control" style="text-align: right; width: 110px;"
                   value="${precio}" min="0" step="0.0001" onchange="calcularTotales()" required>
        </td>
        <td class="td-center">
            <input type="number" class="form-control input-descuento-pct" style="text-align: center; width: 80px;"
                   value="${descPct}" min="0" max="100" step="0.01" onchange="calcularTotales()"
                   title="Descuento % (ej. 4.50)">
            <input type="hidden" name="productos[${i}][descuento]" class="input-descuento-monto" value="${descMonto}">
        </td>
        <td class="td-right text-mono fw-600" id="importe-${i}">$0.00</td>
        <td class="td-center">
            <button type="button" onclick="quitarProducto(${i})"
                    style="background: none; border: none; cursor: pointer; color: var(--color-danger); font-size: 18px;">
                🗑️
            </button>
        </td>
    `;
    document.getElementById('productosContainer').appendChild(tr);
    calcularTotales();
}

function buscarProductosFila(i, query) {
    filaBusquedaActiva = i;
    const flotante = document.getElementById('productoResultsFlotanteFactura');
    const row = document.getElementById(`prod-${i}`);
    const input = row ? row.querySelector('.search-box input[type="text"]') : null;
    if (!flotante || !input) return;
    const q = (query || '').trim();
    if (q.length < 2) {
        clearTimeout(timersBusquedaProducto[i]);
        if (abortBusquedaProducto[i]) abortBusquedaProducto[i].abort();
        cerrarFlotanteProductosFactura();
        return;
    }

    clearTimeout(timersBusquedaProducto[i]);
    timersBusquedaProducto[i] = setTimeout(async () => {
        if (abortBusquedaProducto[i]) abortBusquedaProducto[i].abort();
        abortBusquedaProducto[i] = new AbortController();
        try {
            const r = await fetch(`${buscarProductosUrl}?q=${encodeURIComponent(q)}`, {
                signal: abortBusquedaProducto[i].signal,
            });
            const encontrados = await r.json();
            if (filaBusquedaActiva !== i) return;
            if (!Array.isArray(encontrados) || !encontrados.length) {
                posicionarFlotanteProductosFactura(input, flotante);
                flotante.innerHTML = '<div class="autocomplete-item"><div class="autocomplete-item-name text-muted">Sin resultados</div></div>';
                flotante.classList.add('show');
                flotante.style.display = 'block';
                return;
            }

            encontrados.forEach(p => { productosBusquedaCache[p.id] = p; });
            posicionarFlotanteProductosFactura(input, flotante);
            flotante.innerHTML = encontrados.map(p => `
                <div class="autocomplete-item" onclick="seleccionarProductoPorId(${i}, ${p.id})">
                    <div class="autocomplete-item-name">${escapeHtml(p.nombre)}</div>
                    <div class="autocomplete-item-sub">${escapeHtml(p.codigo || '')} — ${escapeHtml(p.unidad || 'PZA')}</div>
                </div>
            `).join('');
            flotante.classList.add('show');
            flotante.style.display = 'block';
        } catch (e) {
            if (e && e.name === 'AbortError') return;
            console.error(e);
        }
    }, 400);
}

function seleccionarProductoPorId(i, productoId) {
    const p = productosBusquedaCache[productoId];
    if (!p) return;
    const row = document.getElementById(`prod-${i}`);
    if (!row) return;
    const inputBuscar = row.querySelector('.search-box input[type="text"]');
    const tasa = p.tipo_factor === 'Exento' ? 0 : (parseFloat(p.tasa_iva) || 0);
    if (inputBuscar) {
        const etiquetaProducto = `${p.codigo || ''} — ${p.nombre || ''}`.trim();
        inputBuscar.value = etiquetaProducto;
        inputBuscar.title = etiquetaProducto;
    }
    row.querySelector('.input-tasa-iva').value = String(tasa);
    row.querySelector('[name*="[descripcion]"]').value        = p.nombre || '';
    row.querySelector('[name*="[valor_unitario]"]').value      = fmtValorUnitarioInput(p.precio_venta || 0);
    row.querySelector('.input-producto-id').value             = p.id;
    cerrarFlotanteProductosFactura();
    calcularTotales();
}

function posicionarFlotanteProductosFactura(input, flotante) {
    const rect = input.getBoundingClientRect();
    flotante.style.top = (rect.bottom + 6) + 'px';
    flotante.style.left = rect.left + 'px';
    flotante.style.width = Math.max(rect.width, 420) + 'px';
    flotante.style.minWidth = '380px';
}

function cerrarFlotanteProductosFactura() {
    const flotante = document.getElementById('productoResultsFlotanteFactura');
    if (!flotante) return;
    flotante.innerHTML = '';
    flotante.classList.remove('show');
    flotante.style.display = 'none';
}

function quitarProducto(i) {
    document.getElementById(`prod-${i}`)?.remove();
    calcularTotales();
    if (!document.querySelectorAll('#productosContainer tr').length) {
        document.getElementById('emptyProductos').style.display = 'block';
    }
}

function fmt(n) { return '$' + n.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,'); }

function calcularTotales() {
    let subtotal = 0, descuento = 0, iva = 0;
    document.querySelectorAll('#productosContainer tr').forEach((tr) => {
        const cantidad = parseFloat(tr.querySelector('[name*="[cantidad]"]')?.value) || 0;
        const precio   = parseFloat(tr.querySelector('[name*="[valor_unitario]"]')?.value) || 0;
        const pctInput = tr.querySelector('.input-descuento-pct');
        const pct = clampDescPct(pctInput?.value);
        if (pctInput && document.activeElement !== pctInput) {
            pctInput.value = pct.toFixed(2);
        }
        const desc = descuentoMontoDesdePct(cantidad, precio, pct);
        const hiddenDesc = tr.querySelector('.input-descuento-monto');
        if (hiddenDesc) hiddenDesc.value = desc.toFixed(2);
        const importe  = cantidad * precio;
        subtotal  += importe;
        descuento += desc;
        const baseImpuesto = importe - desc;
        const tasa = parseFloat(tr.querySelector('.input-tasa-iva')?.value || 0) || 0;
        iva += baseImpuesto * tasa;
        const imp = tr.querySelector('[id^="importe-"]');
        if (imp) imp.textContent = fmt(importe);
    });
    const retencionIsr = aplicaRetencionIsrPm(getClienteTipoPersona())
        ? calcularRetencionIsrPm(subtotal, descuento)
        : 0;
    const total = subtotal - descuento + iva - retencionIsr;
    document.getElementById('subtotalDisplay').textContent  = fmt(subtotal);
    document.getElementById('descuentoDisplay').textContent = '−' + fmt(descuento);
    document.getElementById('ivaDisplay').textContent       = fmt(iva);
    document.getElementById('isrRetenidoDisplay').textContent = '−' + fmt(retencionIsr);
    document.getElementById('totalDisplay').textContent      = fmt(total);
    document.getElementById('rowDescuento').style.display     = descuento > 0 ? 'flex' : 'none';
    document.getElementById('rowIsrRetenido').style.display   = retencionIsr !== 0 ? 'flex' : 'none';
}

document.getElementById('formFactura').addEventListener('submit', function(e) {
    calcularTotales();
    if (!document.getElementById('cliente_id').value) {
        e.preventDefault();
        alert('⚠️ Selecciona un cliente antes de continuar.');
        return;
    }
    if (!document.querySelectorAll('#productosContainer tr').length) {
        e.preventDefault();
        alert('⚠️ Agrega al menos un concepto a la factura.');
        return;
    }
    if (window.facturaAutosave) {
        window.facturaAutosave.close();
    }
});

document.body.dataset.conexionBloqueo = '1';
if (window.PromafiConexion) {
    window.PromafiConexion.enableBloqueo();
}

function serializarFacturaAutosave() {
    const form = document.getElementById('formFactura');
    const productos = [];
    document.querySelectorAll('#productosContainer tr').forEach(function (tr) {
        const cantidad = parseFloat(tr.querySelector('[name*="[cantidad]"]')?.value) || 0;
        const valorUnitario = parseFloat(tr.querySelector('[name*="[valor_unitario]"]')?.value) || 0;
        const descuentoPorcentaje = clampDescPct(tr.querySelector('.input-descuento-pct')?.value);
        productos.push({
            producto_id: tr.querySelector('.input-producto-id')?.value || '',
            descripcion: tr.querySelector('[name*="[descripcion]"]')?.value || '',
            cantidad: cantidad,
            valor_unitario: valorUnitario,
            descuento_porcentaje: descuentoPorcentaje,
            descuento: descuentoMontoDesdePct(cantidad, valorUnitario, descuentoPorcentaje),
            tasa_iva: parseFloat(tr.querySelector('.input-tasa-iva')?.value || 0) || 0,
        });
    });
    return {
        contexto: {
            tipo: 'create',
            facturaId: null,
            editUrl: '',
            folio: document.getElementById('visorFolio')?.textContent?.trim() || '',
        },
        cliente_id: document.getElementById('cliente_id')?.value || '',
        clienteLabel: document.getElementById('buscarCliente')?.value || '',
        clienteTipoPersona: clienteTipoPersonaActual,
        orden_compra: form.querySelector('[name="orden_compra"]')?.value || '',
        fecha_emision: form.querySelector('[name="fecha_emision"]')?.value || '',
        forma_pago: form.querySelector('[name="forma_pago"]')?.value || '',
        metodo_pago: form.querySelector('[name="metodo_pago"]')?.value || '',
        uso_cfdi: form.querySelector('[name="uso_cfdi"]')?.value || '',
        observaciones: form.querySelector('[name="observaciones"]')?.value || '',
        sustituir_cfdi: !!document.getElementById('checkSustituirCfdi')?.checked,
        uuid_referencia: document.getElementById('inputUuidReferencia')?.value || '',
        productos: productos,
    };
}

function facturaAutosaveTieneContenido(data) {
    if (!data) return false;
    if (data.cliente_id) return true;
    if (String(data.observaciones || '').trim()) return true;
    if (String(data.orden_compra || '').trim()) return true;
    if (data.sustituir_cfdi && String(data.uuid_referencia || '').trim()) return true;
    const prods = data.productos || [];
    if (prods.length > 1) return true;
    return prods.some(function (p) {
        if (String(p.descripcion || '').trim()) return true;
        const precio = parseFloat(p.valor_unitario);
        if (!Number.isNaN(precio) && precio > 0) return true;
        const cant = parseFloat(p.cantidad);
        if (!Number.isNaN(cant) && cant !== 1) return true;
        return false;
    });
}

function restaurarFacturaAutosave(data) {
    if (!data) return;
    const form = document.getElementById('formFactura');
    if (data.cliente_id && data.clienteLabel) {
        document.getElementById('cliente_id').value = data.cliente_id;
        document.getElementById('buscarCliente').value = data.clienteLabel;
        document.getElementById('infoCliente').style.display = 'block';
    }
    clienteTipoPersonaActual = data.clienteTipoPersona || 'fisica';
    const setVal = function (name, val) {
        const el = form.querySelector('[name="' + name + '"]');
        if (el && val != null) el.value = val;
    };
    setVal('orden_compra', data.orden_compra);
    setVal('fecha_emision', data.fecha_emision);
    setVal('forma_pago', data.forma_pago);
    setVal('metodo_pago', data.metodo_pago);
    setVal('uso_cfdi', data.uso_cfdi);
    setVal('observaciones', data.observaciones);
    const checkSust = document.getElementById('checkSustituirCfdi');
    if (checkSust) {
        checkSust.checked = !!data.sustituir_cfdi;
        toggleBloqueCfdiSustituir();
    }
    const uuidHidden = document.getElementById('inputUuidReferencia');
    const uuidDisplay = document.getElementById('inputUuidReferenciaDisplay');
    if (uuidHidden) uuidHidden.value = data.uuid_referencia || '';
    if (uuidDisplay) uuidDisplay.value = data.uuid_referencia || '';
    document.getElementById('productosContainer').innerHTML = '';
    productoIndex = 0;
    document.getElementById('emptyProductos').style.display = 'none';
    (data.productos || []).forEach(function (p) {
        agregarProducto({
            producto_id: p.producto_id,
            codigo: p.codigo || '',
            nombre: p.descripcion,
            cantidad: p.cantidad,
            valor_unitario: p.valor_unitario,
            descuento_porcentaje: p.descuento_porcentaje,
            descuento: p.descuento,
            tasa_iva: p.tasa_iva,
        });
    });
    calcularTotales();
}

window.facturaAutosave = window.PromafiFormAutosave.create({
    form: '#formFactura',
    statusEl: '#promafiAutosaveStatus',
    key: @json('promafi:factura-draft:create:' . auth()->id()),
    pointerKey: @json('promafi:factura-pointer:' . auth()->id()),
    modo: 'create',
    editUrl: '',
    folio: @json($folioFactura ?? ''),
    entityId: null,
    entityIdField: 'facturaId',
    skipRestore: @json(!empty($remisionId) || old('cliente_id') !== null || $errors->any()),
    serialize: serializarFacturaAutosave,
    hasContent: facturaAutosaveTieneContenido,
    restore: restaurarFacturaAutosave,
});

// Relación de CFDI (sustitución)
@include('facturas.partials.modal-cfdi-sustituir-js')
function toggleBloqueCfdiSustituir() {
    const checked = document.getElementById('checkSustituirCfdi').checked;
    document.getElementById('bloqueCfdiSustituir').style.display = checked ? 'block' : 'none';
    if (!checked) limpiarCfdiSustituir();
}
document.getElementById('checkSustituirCfdi').addEventListener('change', toggleBloqueCfdiSustituir);
if (document.getElementById('checkSustituirCfdi').checked) toggleBloqueCfdiSustituir();
</script>
@endpush