<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class Producto extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'codigo',
        'codigo_barras',
        'nombre',
        'marca',
        'descripcion',
        'clave_sat',
        'clave_unidad_sat',
        'unidad',
        'objeto_impuesto',
        'tipo_impuesto',
        'tipo_factor',
        'costo',
        'costo_promedio',
        'requiere_revision_precio',
        'ultimo_costo',
        'precio_venta',
        'precio_mayoreo',
        'precio_minimo',
        'tasa_iva',
        'aplica_iva',
        'tasa_ieps',
        'stock',
        'stock_minimo',
        'stock_maximo',
        'controla_inventario',
        'categoria_id',
        'imagen_principal',
        'imagenes',
        'catalogo_online_visible',
        'catalogo_online_mostrar_precio',
        'activo',
        'notas',
    ];

    protected $casts = [
        'costo' => 'decimal:2',
        'costo_promedio' => 'decimal:2',
        'requiere_revision_precio' => 'boolean',
        'ultimo_costo' => 'decimal:4',
        'precio_venta' => 'decimal:2',
        'precio_mayoreo' => 'decimal:2',
        'precio_minimo' => 'decimal:2',
        'tasa_iva' => 'decimal:4',
        'aplica_iva' => 'boolean',
        'tasa_ieps' => 'decimal:4',
        'stock' => 'decimal:2',
        'stock_minimo' => 'decimal:2',
        'stock_maximo' => 'decimal:2',
        'controla_inventario' => 'boolean',
        'activo' => 'boolean',
        'imagenes' => 'array',
        'catalogo_online_visible' => 'boolean',
        'catalogo_online_mostrar_precio' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::forceDeleting(function (Producto $producto) {
            $producto->eliminarArchivosImagenesDelDisco();
        });
    }

    /**
     * Rutas relativas guardadas (máx. 3) en disco public.
     *
     * @return array<int, string>
     */
    public function rutasImagenes(): array
    {
        $paths = $this->imagenes;
        if (! is_array($paths) || $paths === []) {
            if (! empty($this->imagen_principal)) {
                return [trim((string) $this->imagen_principal)];
            }

            return [];
        }

        return array_values(array_filter(array_map(static fn ($p) => is_string($p) ? trim($p) : '', $paths)));
    }

    /**
     * URLs públicas para mostrar en vistas (storage link).
     *
     * @return array<int, string>
     */
    public function getImagenesUrlsAttribute(): array
    {
        return array_values(array_filter(array_map(
            fn (string $p) => $p !== '' ? asset('storage/'.ltrim($p, '/')) : null,
            $this->rutasImagenes()
        )));
    }

    /**
     * URL del endpoint JSON de este producto para el catálogo online (API pública con token).
     */
    public function urlApiCatalogoOnline(): string
    {
        $base = rtrim((string) config('catalogo.public_base_url', config('app.url')), '/');

        return $base.'/api/v1/catalogo/productos/'.$this->id;
    }

    public function eliminarArchivosImagenesDelDisco(): void
    {
        $paths = array_unique(array_filter(array_merge(
            $this->rutasImagenes(),
            $this->imagen_principal ? [trim((string) $this->imagen_principal)] : []
        )));

        foreach ($paths as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Relación con Categoría
     */
    public function categoria()
    {
        return $this->belongsTo(CategoriaProducto::class, 'categoria_id');
    }

    /**
     * Clave producto/servicio del catálogo SAT
     */
    public function claveProdServicio()
    {
        return $this->belongsTo(ClaveProdServicio::class, 'clave_sat', 'clave');
    }

    /**
     * Calcular precio con IVA (según tipo_factor y tasa_iva)
     */
    public function getPrecioConIvaAttribute(): float
    {
        if ($this->tipo_factor === 'Exento' || ! $this->aplica_iva) {
            return (float) $this->precio_venta;
        }
        $tasa = (float) ($this->tasa_iva ?? 0);

        return (float) ($this->precio_venta * (1 + $tasa));
    }

    /**
     * Si el concepto es objeto de impuesto y tiene tasa (no exento)
     */
    public function aplicaImpuestoTraslado(): bool
    {
        if (! in_array($this->objeto_impuesto ?? '02', ['02', '03'], true)) {
            return false;
        }

        return ($this->tipo_factor ?? 'Tasa') === 'Tasa' && (float) ($this->tasa_iva ?? 0) > 0;
    }

    /**
     * Costo estándar numérico (sin IVA).
     */
    public function costoEstandarNumerico(): float
    {
        return max(0.0, (float) ($this->costo ?? 0));
    }

    /**
     * Costo promedio numérico (sin IVA). Null o vacío se tratan como 0.
     */
    public function costoPromedioNumerico(): float
    {
        return max(0.0, (float) ($this->costo_promedio ?? 0));
    }

    /**
     * Costo base para precio de venta: el mayor entre estándar y promedio.
     */
    public function getCostoBaseParaPrecioAttribute(): float
    {
        return max($this->costoEstandarNumerico(), $this->costoPromedioNumerico());
    }

    /**
     * Fuente del costo usado para precio: "estandar" | "promedio".
     * Si empatan, se reporta estándar.
     */
    public function getFuenteCostoParaPrecioAttribute(): string
    {
        return $this->costoPromedioNumerico() > $this->costoEstandarNumerico()
            ? 'promedio'
            : 'estandar';
    }

    public function etiquetaFuenteCostoParaPrecio(): string
    {
        return $this->fuente_costo_para_precio === 'promedio'
            ? 'Costo Promedio'
            : 'Costo Estándar';
    }

    /**
     * Margen factorizado (%) sobre el precio de venta:
     * Precio = Costo / (1 - Margen%). Margen = (1 - Costo/Precio) * 100.
     */
    public function getMargenAttribute(): float
    {
        $precio = (float) ($this->precio_venta ?? 0);
        $costo = $this->costo_base_para_precio;

        if ($precio <= 0 || $costo <= 0 || $costo >= $precio) {
            return 0.0;
        }

        return (1 - ($costo / $precio)) * 100;
    }

    /**
     * Calcula precio de venta (sin IVA) desde costo y margen factorizado.
     */
    public static function precioDesdeMargenFactorizado(float $costo, float $margenPct): float
    {
        if ($costo <= 0) {
            return 0.0;
        }

        if ($margenPct <= 0) {
            return round($costo, 2);
        }

        if ($margenPct >= 99.99) {
            return round($costo, 2);
        }

        return round($costo / (1 - ($margenPct / 100)), 2);
    }

    /**
     * Verificar si hay stock disponible
     */
    public function tieneStock(float $cantidad = 1): bool
    {
        if (! $this->controla_inventario) {
            return true;
        }

        return $this->stock >= $cantidad;
    }

    /**
     * Verificar si está bajo en stock
     */
    public function bajoEnStock(): bool
    {
        return $this->controla_inventario && $this->stock <= $this->stock_minimo;
    }

    /**
     * Descontar stock (usar InventarioMovimiento::registrar para trazabilidad)
     */
    public function descontarStock(float $cantidad): void
    {
        if ($this->controla_inventario) {
            $this->decrement('stock', $cantidad);
        }
    }

    /**
     * Aumentar stock (usar InventarioMovimiento::registrar para trazabilidad)
     */
    public function aumentarStock(float $cantidad): void
    {
        if ($this->controla_inventario) {
            $this->increment('stock', $cantidad);
        }
    }

    public function movimientos()
    {
        return $this->hasMany(InventarioMovimiento::class)->orderByDesc('created_at');
    }

    /**
     * Detalles de órdenes de compra (para calcular costo promedio)
     */
    public function ordenesCompraDetalle()
    {
        return $this->hasMany(OrdenCompraDetalle::class)->whereHas('ordenCompra', function ($q) {
            $q->where('estado', 'recibida');
        });
    }

    /**
     * Costo promedio calculado desde compras recibidas (órdenes y facturas de compra).
     * Promedio ponderado: suma(total) / suma(cantidad). Solo se usa como fallback si costo_promedio no está almacenado.
     */
    public function getCostoPromedioCalculadoAttribute(): ?float
    {
        $sumTotal = 0.0;
        $sumCantidad = 0.0;

        $ordenes = \Illuminate\Support\Facades\DB::table('ordenes_compra_detalle as d')
            ->join('ordenes_compra as o', 'o.id', '=', 'd.orden_compra_id')
            ->where('d.producto_id', $this->id)
            ->where('o.estado', 'recibida')
            ->whereNull('o.deleted_at')
            ->selectRaw('COALESCE(SUM(d.total), 0) as sum_total, COALESCE(SUM(d.cantidad), 0) as sum_cantidad')
            ->first();
        if ($ordenes && (float) $ordenes->sum_cantidad > 0) {
            $sumTotal += (float) $ordenes->sum_total;
            $sumCantidad += (float) $ordenes->sum_cantidad;
        }

        $facturas = \Illuminate\Support\Facades\DB::table('facturas_compra_detalle as d')
            ->join('facturas_compra as f', 'f.id', '=', 'd.factura_compra_id')
            ->where('d.producto_id', $this->id)
            ->where('f.estado', 'recibida')
            ->whereNull('f.deleted_at')
            ->selectRaw('COALESCE(SUM(d.importe), 0) as sum_total, COALESCE(SUM(d.cantidad), 0) as sum_cantidad')
            ->first();
        if ($facturas && (float) $facturas->sum_cantidad > 0) {
            $sumTotal += (float) $facturas->sum_total;
            $sumCantidad += (float) $facturas->sum_cantidad;
        }

        if ($sumCantidad <= 0) {
            return null;
        }

        return round($sumTotal / $sumCantidad, 2);
    }

    /**
     * Costo promedio a mostrar: almacenado o calculado desde compras
     */
    public function getCostoPromedioMostrarAttribute(): ?float
    {
        if ($this->costo_promedio !== null && (float) $this->costo_promedio > 0) {
            return (float) $this->costo_promedio;
        }

        return $this->costo_promedio_calculado;
    }

    /**
     * Columnas del index de catálogo (sin imagenes JSON / notas / textos largos).
     * descripcion se acota con LEFT() en el controlador.
     *
     * @return list<string>
     */
    public static function columnasListado(): array
    {
        return [
            'productos.id',
            'productos.codigo',
            'productos.nombre',
            'productos.clave_sat',
            'productos.categoria_id',
            'productos.precio_venta',
            'productos.stock',
            'productos.stock_minimo',
            'productos.controla_inventario',
            'productos.activo',
            'productos.deleted_at',
        ];
    }

    /**
     * Scope para productos activos
     */
    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }

    /**
     * Scope para productos inhabilitados (conservados por trazabilidad).
     */
    public function scopeInactivos($query)
    {
        return $query->where('activo', false);
    }

    /**
     * Puede usarse en operaciones nuevas (cotización, entrada, salida, factura, etc.).
     */
    public function puedeUsarseEnOperaciones(): bool
    {
        return (bool) $this->activo;
    }

    /**
     * Mensaje estándar al intentar operar con un producto inhabilitado.
     */
    public function mensajeNoOperable(): string
    {
        return 'El producto "'.$this->codigo.'" está inhabilitado. No puede usarse en cotizaciones, entradas, salidas ni facturación. Reactívelo desde el catálogo si debe operarse de nuevo.';
    }

    /**
     * True si no tiene vínculos transaccionales/auditoría y puede borrarse físicamente.
     */
    public function puedeEliminarse(): bool
    {
        return ! $this->tieneRelacionesParaAuditoria();
    }

    /**
     * ¿Existe historial o relaciones que exigen conservar el maestro?
     */
    public function tieneRelacionesParaAuditoria(): bool
    {
        $productoId = (int) $this->id;
        if ($productoId < 1) {
            return false;
        }

        if (DB::table('inventario_movimientos')->where('producto_id', $productoId)->exists()) {
            return true;
        }
        if (DB::table('facturas_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (DB::table('notas_credito_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (DB::table('devolucion_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (DB::table('facturas_compra_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (DB::table('ordenes_compra_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (DB::table('cotizaciones_compra_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (DB::table('cotizaciones_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (Schema::hasTable('remisiones_detalle')
            && DB::table('remisiones_detalle')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        // Cabecera remisiones: solo en instalaciones legacy con producto_id; este ERP usa remisiones_detalle.
        if (Schema::hasColumn('remisiones', 'producto_id')
            && DB::table('remisiones')->where('producto_id', $productoId)->whereNotNull('producto_id')->exists()) {
            return true;
        }
        if (DB::table('listas_precios_detalle')->where('producto_id', $productoId)->exists()) {
            return true;
        }
        if (DB::table('producto_proveedores')->where('producto_id', $productoId)->exists()) {
            return true;
        }

        return false;
    }

    /**
     * Inhabilita el producto: conserva historial y lo saca de operaciones nuevas.
     */
    public function inhabilitar(): void
    {
        $this->activo = false;
        $this->catalogo_online_visible = false;
        $this->save();
    }

    /**
     * Reactiva el producto para operaciones nuevas.
     */
    public function reactivar(): void
    {
        $this->activo = true;
        $this->save();
    }

    /**
     * Scope para productos con stock bajo
     */
    public function scopeBajoStock($query)
    {
        return $query->where('controla_inventario', true)
            ->whereColumn('stock', '<=', 'stock_minimo');
    }

    /**
     * Scope para búsqueda
     */
    public function scopeBuscar($query, $search)
    {
        $escaped = addcslashes(trim((string) $search), '%_\\');
        if ($escaped === '') {
            return $query;
        }

        $term = '%'.$escaped.'%';
        $prefix = $escaped.'%';

        return $query->where(function ($q) use ($term, $prefix) {
            $q->where('productos.codigo', 'like', $prefix)
                ->orWhere('productos.codigo', 'like', $term)
                ->orWhere('productos.nombre', 'like', $term)
                ->orWhere('productos.codigo_barras', 'like', $prefix)
                ->orWhere('productos.clave_sat', 'like', $prefix);
        });
    }

    /**
     * Códigos del producto para cada proveedor (catálogo del proveedor).
     */
    public function codigosProveedores()
    {
        return $this->hasMany(ProductoProveedor::class, 'producto_id');
    }
}
