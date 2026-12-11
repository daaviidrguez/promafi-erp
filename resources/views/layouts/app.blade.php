<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="promafi-route" content="{{ Route::currentRouteName() }}">
    <meta name="promafi-rendimiento-pagina" content="{{ route('rendimiento.pagina') }}">
    <title>@yield('title', 'Dashboard') — PROMAFI ERP</title>

    @PwaHead

    @vite(['resources/css/app.css'])
    @stack('styles')
</head>
<body class="page-wrapper">

    @include('layouts.partials.sidebar')

    <div class="sidebar-overlay" onclick="toggleSidebarMobile()"></div>

    <div class="main-content">

        {{-- ===== HEADER ===== --}}
    @include('layouts.partials.header')

        {{-- ===== CONTENIDO ===== --}}
        <div class="content-wrapper">

            {{-- Page Header (título + subtítulo) --}}
            @hasSection('page-title')
            <div class="page-header">
                <div class="page-header-main">
                    <div class="page-header-title-row">
                        <h1 class="page-title">@yield('page-title')</h1>
                        @hasSection('page-title-aside')
                            @php
                                $pageTitleAside = trim($__env->yieldContent('page-title-aside'));
                            @endphp
                            @if($pageTitleAside !== '')
                                <div class="page-title-aside">{!! $pageTitleAside !!}</div>
                            @endif
                        @endif
                    </div>
                    @hasSection('page-meta')
                        <div class="page-meta">@yield('page-meta')</div>
                    @endif
                    @hasSection('page-subtitle')
                        <p class="page-subtitle">@yield('page-subtitle')</p>
                    @endif
                </div>
                @hasSection('page-actions')
                    @php
                        $pageActions = trim($__env->yieldContent('page-actions'));
                    @endphp
                    @if($pageActions !== '')
                        <div class="page-header-actions">{!! $pageActions !!}</div>
                    @endif
                @endif
            </div>
            @endif

            @yield('content')

        </div>

        @include('layouts.partials.footer')

    </div>

    {{-- Flash session → toast top-right (éxito / error / warning / info) --}}
    @php
        $promafiFlashDuration = session('toast_duration');
        $promafiFlashPayload = [];
        foreach (['success', 'error', 'warning', 'info'] as $flashType) {
            if (session()->has($flashType) && filled(session($flashType))) {
                $promafiFlashPayload[] = [
                    'type' => $flashType,
                    'message' => (string) session($flashType),
                    'duration' => $promafiFlashDuration,
                ];
            }
        }
    @endphp
    <div class="promafi-toast-host" id="promafi-toast-host" aria-live="polite" aria-relevant="additions"></div>

    <script>
    /** Toast flotante top-right (flash de sesión + runtime). */
    window.PromafiFlash = (function () {
        const LEAVE_MS = 280;
        const BASE_MS = { success: 4000, info: 6500, warning: 6500, danger: 8000 };
        const TIER_MS = { short: 3500, normal: 5000, long: 9000 };
        const timers = new WeakMap();

        function normalizeType(type) {
            type = String(type || 'success').toLowerCase();
            if (type === 'error') return 'danger';
            if (['success', 'danger', 'warning', 'info'].indexOf(type) === -1) return 'info';
            return type;
        }

        function iconFor(type) {
            if (type === 'success') return '✓';
            if (type === 'danger') return '✗';
            if (type === 'warning') return '⚠';
            return 'ℹ';
        }

        function escapeHtml(value) {
            return String(value == null ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function parseMessage(message) {
            if (message && typeof message === 'object' && !Array.isArray(message)) {
                return {
                    title: String(message.title || message.message || '').trim(),
                    detail: String(message.detail || message.body || '').trim(),
                    duration: message.duration != null ? message.duration : message.durationMs,
                };
            }
            const raw = String(message == null ? '' : message).trim();
            if (!raw) return { title: '', detail: '', duration: null };
            const parts = raw.split(/\n+/);
            if (parts.length < 2) return { title: raw, detail: '', duration: null };
            return {
                title: parts[0].trim(),
                detail: parts.slice(1).join('\n').trim(),
                duration: null,
            };
        }

        function isDenseFiscalText(text) {
            return /SAT|timbr|cancelaci[oó]n|UUID|PAC|CFDI|Facturama|c[oó]digo\s*SAT|acuse|estatus/i.test(text);
        }

        function resolveDuration(variant, parsed, opts) {
            opts = opts || {};
            const explicit = opts.duration != null ? opts.duration
                : (opts.durationMs != null ? opts.durationMs : parsed.duration);

            if (typeof explicit === 'number' && isFinite(explicit) && explicit > 0) {
                return Math.min(Math.max(explicit, 2000), 15000);
            }
            if (typeof explicit === 'string') {
                const tier = explicit.toLowerCase();
                if (TIER_MS[tier]) return TIER_MS[tier];
                const asNum = parseInt(explicit, 10);
                if (!isNaN(asNum) && asNum > 0) {
                    return Math.min(Math.max(asNum, 2000), 15000);
                }
            }

            let ms = BASE_MS[variant] || BASE_MS.success;
            const text = ((parsed.title || '') + ' ' + (parsed.detail || '')).trim();
            const len = text.length;
            const dense = isDenseFiscalText(text);

            if (len >= 140 || (dense && len >= 60)) {
                ms = Math.max(ms, 9000);
            } else if (len >= 80 || dense || parsed.detail) {
                ms = Math.max(ms, 7000);
            }

            return ms;
        }

        function hostEl() {
            let host = document.getElementById('promafi-toast-host');
            if (!host) {
                host = document.createElement('div');
                host.id = 'promafi-toast-host';
                host.className = 'promafi-toast-host';
                host.setAttribute('aria-live', 'polite');
                document.body.appendChild(host);
            }
            return host;
        }

        function dismiss(el) {
            if (!el || el.classList.contains('is-leaving')) return;
            const t = timers.get(el);
            if (t) clearTimeout(t);
            el.classList.remove('is-visible');
            el.classList.add('is-leaving');
            setTimeout(function () { el.remove(); }, LEAVE_MS);
        }

        /**
         * @param {string|object} message
         * @param {string} [type]
         * @param {object|string|number} [opts] duration: 'short'|'normal'|'long'|ms
         */
        function show(message, type, opts) {
            if (typeof opts === 'string' || typeof opts === 'number') {
                opts = { duration: opts };
            }
            opts = opts || {};

            const parsed = parseMessage(message);
            if (!parsed.title && !parsed.detail) return;

            const variant = normalizeType(type || (message && message.type) || 'success');
            const durationMs = resolveDuration(variant, parsed, opts);
            const el = document.createElement('div');
            el.className = 'promafi-toast promafi-toast--' + variant;
            el.setAttribute('role', variant === 'danger' ? 'alert' : 'status');

            let html = '<div class="promafi-toast__bar" aria-hidden="true"></div>';
            html += '<div class="promafi-toast__icon" aria-hidden="true">' + iconFor(variant) + '</div>';
            html += '<div class="promafi-toast__body">';
            if (parsed.title) {
                html += '<p class="promafi-toast__title">' + escapeHtml(parsed.title) + '</p>';
            }
            if (parsed.detail) {
                html += '<p class="promafi-toast__detail">' + escapeHtml(parsed.detail) + '</p>';
            }
            html += '</div>';
            html += '<button type="button" class="promafi-toast__close" aria-label="Cerrar">×</button>';
            el.innerHTML = html;

            el.querySelector('.promafi-toast__close').addEventListener('click', function () {
                dismiss(el);
            });

            hostEl().appendChild(el);
            requestAnimationFrame(function () {
                el.classList.add('is-visible');
            });

            timers.set(el, setTimeout(function () { dismiss(el); }, durationMs));
            return el;
        }

        return { show: show, dismiss: dismiss };
    })();

    @if(!empty($promafiFlashPayload))
    (function () {
        var flashes = @json($promafiFlashPayload);
        flashes.forEach(function (item) {
            if (window.PromafiFlash) {
                window.PromafiFlash.show(item.message, item.type, { duration: item.duration });
            }
        });
    })();
    @endif

    /**
     * UX de export sync (ERP): al confirmar, cierra el modal y muestra toast.
     * La descarga sigue por el submit nativo del formulario.
     */
    window.PromafiExportUi = {
        bind: function (opts) {
            opts = opts || {};
            const form = typeof opts.form === 'string' ? document.getElementById(opts.form) : opts.form;
            const modal = typeof opts.modal === 'string' ? document.getElementById(opts.modal) : opts.modal;
            if (!form) return;

            form.setAttribute('data-no-nav-loader', '');
            form.addEventListener('submit', function () {
                if (typeof opts.beforeSubmit === 'function') {
                    opts.beforeSubmit();
                }
                if (modal) modal.classList.remove('show');

                const formatoEl = form.querySelector('[name="formato"]');
                const formato = formatoEl ? String(formatoEl.value || '').toLowerCase() : '';
                const label = formato === 'xlsx' ? 'Excel' : (formato === 'pdf' ? 'PDF' : 'archivo');
                if (window.PromafiFlash) {
                    window.PromafiFlash.show('La descarga de ' + label + ' comenzó.');
                }
                if (window.PromafiNavLoader && typeof window.PromafiNavLoader.hide === 'function') {
                    window.PromafiNavLoader.hide();
                }
            });
        },
    };

    function toggleSidebar() {
        document.body.classList.toggle('sidebar-collapsed');
        const icon = document.getElementById('toggleIcon');
        const isCollapsed = document.body.classList.contains('sidebar-collapsed');
        if (icon) icon.textContent = isCollapsed ? '▶' : '◀';
        localStorage.setItem('sidebarCollapsed', isCollapsed);
    }

    function toggleSidebarMobile() {
        document.body.classList.toggle('sidebar-open');
    }

    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 1024) {
            const sidebar = document.querySelector('.sidebar');
            const btn = document.querySelector('.mobile-menu-btn');
            if (document.body.classList.contains('sidebar-open')
                && sidebar && !sidebar.contains(e.target)
                && btn && !btn.contains(e.target)) {
                document.body.classList.remove('sidebar-open');
            }
        }
        const dd = document.getElementById('userDropdown');
        const user = document.querySelector('.header-user');
        if (dd && user && !user.contains(e.target) && !dd.contains(e.target)) {
            dd.style.display = 'none';
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        if (localStorage.getItem('sidebarCollapsed') === 'true') {
            document.body.classList.add('sidebar-collapsed');
            const icon = document.getElementById('toggleIcon');
            if (icon) icon.textContent = '▶';
        }

        // Tablas responsivas: envolver en contenedor con scroll horizontal
        const content = document.querySelector('.content-wrapper');
        if (content) {
            const tables = content.querySelectorAll('table');
            tables.forEach((table) => {
                if (!table || table.closest('.table-container') || table.classList.contains('table-no-scroll')) return;

                const wrapper = document.createElement('div');
                wrapper.className = 'table-container';

                const parent = table.parentNode;
                if (!parent) return;

                parent.insertBefore(wrapper, table);
                wrapper.appendChild(table);
            });
        }

        // Coherencia móvil/PWA: los enlaces "Ver PDF" no abren en nueva pestaña.
        // Evita que el botón atrás cierre la app al salir de un contexto externo.
        const isMobile = window.matchMedia('(max-width: 1024px)').matches;
        const isStandalonePwa = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        if (isMobile || isStandalonePwa) {
            const verPdfLinks = Array.from(document.querySelectorAll('a[target="_blank"]'))
                .filter((a) => {
                    const href = (a.getAttribute('href') || '').toLowerCase();
                    const text = (a.textContent || '').toLowerCase();
                    return href.includes('/ver-pdf') || text.includes('ver pdf') || text.includes('ver factura');
                });
            verPdfLinks.forEach((a) => a.removeAttribute('target'));
        }

        document.querySelectorAll('form.form-timbrar-protegido').forEach(function (form) {
            form.addEventListener('submit', function () {
                const btn = form.querySelector('button[type="submit"]');
                if (!btn || btn.disabled) {
                    return;
                }
                btn.disabled = true;
                const loadingText = form.getAttribute('data-loading-text') || 'Emitiendo…';
                if (!btn.dataset.originalText) {
                    btn.dataset.originalText = btn.textContent.trim();
                }
                btn.textContent = loadingText;
                btn.style.opacity = '0.65';
                btn.style.cursor = 'wait';
            });
        });
    });

    function toggleUserMenu() {
        const dd = document.getElementById('userDropdown');
        if (dd) dd.style.display = dd.style.display === 'none' ? 'block' : 'none';
    }

    function logout() {
        if (confirm('¿Cerrar sesión?')) {
            document.getElementById('logout-form').submit();
        }
    }
    </script>

    @RegisterServiceWorkerScript

    {{-- Tras deploy: activar SW nuevo sin dejar versión vieja pegada (PWA + pestaña). --}}
    <script>
    (function () {
        if (!('serviceWorker' in navigator)) return;
        var refreshing = false;
        navigator.serviceWorker.addEventListener('controllerchange', function () {
            if (refreshing) return;
            refreshing = true;
            window.location.reload();
        });
        navigator.serviceWorker.ready.then(function (reg) {
            if (reg && typeof reg.update === 'function') {
                try { reg.update(); } catch (e) { /* ignore */ }
            }
        }).catch(function () { /* ignore */ });
    })();
    </script>

    @include('partials.conexion_status', ['conexionPart' => 'body'])

    {{-- Overlay al navegar (tablas/filtros/menú). No sustituye “Timbrando…” del PAC. --}}
    <div id="promafiNavLoading" class="nav-loading" hidden role="status" aria-live="polite" aria-busy="true">
        <div class="nav-loading__panel">
            <div class="nav-loading__spinner" aria-hidden="true"></div>
            <p class="nav-loading__text">Cargando, espere…</p>
        </div>
    </div>
    <script>
    (function () {
        if (window.PromafiNavLoader && window.PromafiNavLoader._initDone) return;

        const DELAY_MS = 200;
        const FAILSAFE_MS = 15000;
        /** Si tras mostrar el velo no hubo navegación (descargas attachment, etc.), ocultarlo. */
        const SAME_PAGE_GUARD_MS = 4000;
        let showTimer = null;
        let failsafeTimer = null;
        let samePageGuard = null;
        let visible = false;

        function overlay() {
            return document.getElementById('promafiNavLoading');
        }

        function clearSamePageGuard() {
            clearTimeout(samePageGuard);
            samePageGuard = null;
        }

        function showNow() {
            const el = overlay();
            if (!el) return;
            visible = true;
            el.hidden = false;
            document.documentElement.style.cursor = 'wait';
            clearTimeout(failsafeTimer);
            // Evita overlay eterno en PWA si la navegación no dispara pageshow.
            failsafeTimer = setTimeout(function () {
                if (visible) hide();
            }, FAILSAFE_MS);
        }

        function hide() {
            clearTimeout(showTimer);
            showTimer = null;
            clearTimeout(failsafeTimer);
            failsafeTimer = null;
            clearSamePageGuard();
            visible = false;
            const el = overlay();
            if (el) el.hidden = true;
            document.documentElement.style.cursor = '';
        }

        function scheduleShow() {
            clearTimeout(showTimer);
            clearSamePageGuard();
            const hrefAtSchedule = window.location.href;
            showTimer = setTimeout(showNow, DELAY_MS);
            // Content-Disposition: attachment no dispara pageshow; sin esto el velo queda hasta el failsafe.
            samePageGuard = setTimeout(function () {
                samePageGuard = null;
                if (window.location.href === hrefAtSchedule) {
                    hide();
                }
            }, SAME_PAGE_GUARD_MS);
        }

        /** Si otro handler canceló la navegación tras capture, no dejar el overlay. */
        function cancelIfPrevented(e) {
            setTimeout(function () {
                if (e.defaultPrevented) hide();
            }, 0);
        }

        function isModifiedClick(e) {
            return e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button === 1;
        }

        function isDownloadLikeUrl(url) {
            const path = url.pathname.toLowerCase();
            if (path.includes('/descargar') || path.includes('/download') || path.includes('/export')) {
                return true;
            }
            if (/(?:^|[?&])descargar=/.test(url.search)) {
                return true;
            }
            return false;
        }

        function shouldSkipLink(a) {
            if (!a) return true;
            if (a.hasAttribute('download')) return true;
            if (a.getAttribute('data-no-nav-loader') !== null) return true;
            const target = (a.getAttribute('target') || '').toLowerCase();
            if (target === '_blank') return true;
            const href = a.getAttribute('href');
            if (!href || href === '#' || href.startsWith('#')) return true;
            const lower = href.toLowerCase();
            if (lower.startsWith('javascript:') || lower.startsWith('mailto:') || lower.startsWith('tel:')) return true;
            try {
                const url = new URL(href, window.location.href);
                if (url.origin !== window.location.origin) return true;
                if (isDownloadLikeUrl(url)) return true;
                if (url.pathname === window.location.pathname
                    && url.search === window.location.search
                    && url.hash) {
                    return true;
                }
            } catch (err) {
                return true;
            }
            return false;
        }

        function shouldSkipForm(form) {
            if (!form) return true;
            if (form.getAttribute('data-no-nav-loader') !== null) return true;
            if (form.classList.contains('form-timbrar-protegido')) return true;
            const target = (form.getAttribute('target') || '').toLowerCase();
            if (target === '_blank') return true;
            try {
                const action = form.getAttribute('action') || window.location.href;
                const url = new URL(action, window.location.href);
                if (isDownloadLikeUrl(url)) return true;
            } catch (err) {
                // ignore
            }
            return false;
        }

        document.addEventListener('click', function (e) {
            if (isModifiedClick(e)) return;
            const a = e.target.closest && e.target.closest('a[href]');
            if (!a || shouldSkipLink(a)) return;
            if (e.defaultPrevented) return;
            scheduleShow();
            cancelIfPrevented(e);
        }, true);

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (shouldSkipForm(form)) return;
            if (e.defaultPrevented) return;
            scheduleShow();
            cancelIfPrevented(e);
        }, true);

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && visible) hide();
        });

        const navEl = overlay();
        if (navEl) {
            navEl.addEventListener('click', function () {
                if (visible) hide();
            });
        }

        window.addEventListener('pageshow', function () {
            hide();
        });
        window.addEventListener('pagehide', function () {
            clearTimeout(showTimer);
            clearTimeout(failsafeTimer);
            clearSamePageGuard();
        });
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') hide();
        });

        window.PromafiNavLoader = {
            _initDone: true,
            show: scheduleShow,
            showNow: showNow,
            hide: hide,
            get visible() { return visible; },
        };
    })();
    </script>

    {{-- Beacon UX: DOMContentLoaded (siempre ≥2 s; verdes muestreados en servidor). --}}
    <script>
    (function () {
        if (window.PromafiPageBeacon && window.PromafiPageBeacon._done) return;
        window.PromafiPageBeacon = { _done: true };

        function meta(name) {
            var el = document.querySelector('meta[name="' + name + '"]');
            return el ? el.getAttribute('content') : '';
        }

        function enviar() {
            var url = meta('promafi-rendimiento-pagina');
            var csrf = meta('csrf-token');
            if (!url || !csrf || !window.performance || !performance.getEntriesByType) return;

            var nav = performance.getEntriesByType('navigation')[0];
            if (!nav) return;

            var dcl = Math.max(0, (nav.domContentLoadedEventEnd || 0) / 1000);
            var load = Math.max(0, (nav.loadEventEnd || 0) / 1000);
            var ttfb = Math.max(0, ((nav.responseStart || 0) - (nav.requestStart || 0)) / 1000);
            if (dcl <= 0 && load <= 0) return;

            // Espejo del servidor: verdes (~10%) se filtran en el endpoint.
            var body = JSON.stringify({
                path: window.location.pathname + window.location.search,
                route: meta('promafi-route') || null,
                dcl_s: Math.round(dcl * 100) / 100,
                load_s: Math.round(load * 100) / 100,
                ttfb_s: Math.round(ttfb * 100) / 100,
            });

            try {
                if (navigator.sendBeacon) {
                    var blob = new Blob([body], { type: 'application/json' });
                    // sendBeacon no manda CSRF fácil: usamos fetch keepalive
                }
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: body,
                    credentials: 'same-origin',
                    keepalive: true,
                }).catch(function () {});
            } catch (e) {}
        }

        if (document.readyState === 'complete') {
            setTimeout(enviar, 0);
        } else {
            window.addEventListener('load', function () { setTimeout(enviar, 0); });
        }
    })();
    </script>

    @stack('scripts')
</body>
</html>