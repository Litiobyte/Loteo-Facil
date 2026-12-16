{{-- Motor compartido de los date pickers de Loteo Fácil (lfDatePicker):
    un único calendario Alpine para modo single y range. Se inyecta en <head>
    de ambos paneles vía render hook, igual que filament.branding.design-tokens.
    Los textos llegan traducidos desde PHP (lang/es/datepickers.php). --}}
<style>
    .lf-dp-panel {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        z-index: 70;
        min-width: 17rem;
        max-width: min(40rem, calc(100vw - 2rem));
        padding: 0.625rem;
        background: var(--lf-surface, #ffffff);
        color: var(--lf-text, #172b24);
        border: 1px solid var(--lf-border, #dce5df);
        border-radius: var(--lf-radius-md, 10px);
        box-shadow: 0 10px 24px rgb(11 46 87 / 12%), var(--lf-shadow-card, 0 2px 10px rgb(11 46 87 / 5%));
    }

    /* El wrapper del input es el ancla del panel absoluto: sin esto, si ningún
       ancestro está posicionado, el panel se ancla al documento y aparece
       corrido o al final de la página. */
    .lf-dp {
        position: relative;
    }

    .lf-dp-panel-up {
        top: auto;
        bottom: calc(100% + 6px);
    }

    /* Modo range: dos calendarios completos lado a lado (cada uno con el
       ancho del panel single). En viewports angostos el max-width recorta
       y la media query apila. */
    .lf-dp-panel-range {
        min-width: 34rem;
    }

    .lf-dp-shortcuts,
    .lf-dp-presets {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        padding-bottom: 0.5rem;
        margin-bottom: 0.5rem;
        border-bottom: 1px solid var(--lf-border, #dce5df);
    }

    .lf-dp-shortcut,
    .lf-dp-preset {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--lf-primary, #1e6432);
        background: var(--lf-surface-subtle, #edf4ef);
        border: 1px solid transparent;
        border-radius: 999px;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }

    .lf-dp-shortcut:hover:not(:disabled),
    .lf-dp-preset:hover {
        background: color-mix(in srgb, var(--lf-surface-subtle, #edf4ef) 70%, var(--lf-primary, #1e6432) 15%);
    }

    .lf-dp-shortcut:disabled {
        opacity: 0.4;
        cursor: not-allowed;
    }

    .lf-dp-preset-active {
        border-color: var(--lf-primary, #1e6432);
        font-weight: 600;
    }

    .lf-dp-manual {
        display: flex;
        align-items: end;
        gap: 0.375rem;
        padding-bottom: 0.5rem;
        margin-bottom: 0.5rem;
        border-bottom: 1px solid var(--lf-border, #dce5df);
    }

    .lf-dp-manual-field {
        display: flex;
        flex: 1;
        flex-direction: column;
        gap: 0.125rem;
        min-width: 0;
    }

    .lf-dp-manual-label {
        font-size: 0.6875rem;
        color: var(--lf-text-muted, #5d6b63);
    }

    .lf-dp-manual-field input {
        width: 100%;
        padding: 0.3125rem 0.5rem;
        font-size: 0.8125rem;
        color: inherit;
        background: transparent;
        border: 1px solid var(--lf-border, #dce5df);
        border-radius: var(--lf-radius-sm, 6px);
    }

    .lf-dp-manual-field input:focus {
        outline: 2px solid var(--lf-focus, #0b2e57);
        outline-offset: 1px;
        border-color: transparent;
    }

    .lf-dp-manual-separator {
        padding-bottom: 0.4rem;
        color: var(--lf-text-muted, #5d6b63);
    }

    .lf-dp-input-invalid {
        border-color: var(--lf-danger, #b42318) !important;
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--lf-danger, #b42318) 25%, transparent);
    }

    .lf-dp-calendars {
        display: grid;
        gap: 0.75rem;
    }

    /* Modo single: un calendario ocupa todo el ancho del panel (el header
       necesita espacio para el nombre del mes y el año completos). */
    .lf-dp-calendars-single {
        grid-template-columns: minmax(0, 1fr);
    }

    /* Modo range: dos meses lado a lado; en pantallas angostas se apilan
       (ambos meses siempre visibles). */
    .lf-dp-calendars-range {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .lf-dp-calendar {
        min-width: 0;
    }

    .lf-dp-header {
        display: flex;
        align-items: center;
        gap: 0.25rem;
        padding-bottom: 0.375rem;
        margin-bottom: 0.25rem;
    }

    .lf-dp-header-static {
        min-height: 2rem;
    }

    .lf-dp-nav {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: none;
        width: 1.5rem;
        height: 1.5rem;
        font-size: 0.875rem;
        line-height: 1;
        color: var(--lf-text-muted, #5d6b63);
        background: transparent;
        border: 1px solid transparent;
        border-radius: var(--lf-radius-sm, 6px);
        cursor: pointer;
    }

    .lf-dp-nav:hover:not(:disabled) {
        background: var(--lf-surface-subtle, #edf4ef);
        color: var(--lf-text, #172b24);
    }

    .lf-dp-nav:disabled {
        opacity: 0.3;
        cursor: not-allowed;
    }

    .lf-dp-header-selects {
        display: flex;
        flex: 1;
        align-items: center;
        justify-content: center;
        gap: 0.25rem;
        min-width: 0;
    }

    .lf-dp-month-select,
    .lf-dp-year-select {
        min-width: 0;
        padding: 0.1875rem 0.25rem;
        font-size: 0.8125rem;
        font-weight: 600;
        color: inherit;
        background: transparent;
        border: 1px solid transparent;
        border-radius: var(--lf-radius-sm, 6px);
        text-overflow: ellipsis;
    }

    .lf-dp-month-select {
        flex: 1 1 0;
    }

    /* El año nunca se comprime: siempre legible. */
    .lf-dp-year-select {
        flex: 0 0 4.25rem;
    }

    .lf-dp-month-select:hover,
    .lf-dp-year-select:hover {
        border-color: var(--lf-border, #dce5df);
    }

    .lf-dp-month-label {
        flex: 1;
        font-size: 0.8125rem;
        font-weight: 600;
        text-align: center;
    }

    .lf-dp-grid {
        display: block;
        outline: none;
    }

    .lf-dp-row {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 1px;
    }

    .lf-dp-dayhead {
        padding: 0.25rem 0;
        font-size: 0.6875rem;
        font-weight: 600;
        color: var(--lf-text-muted, #5d6b63);
        text-align: center;
        text-transform: uppercase;
    }

    .lf-dp-day {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        height: 1.875rem;
        padding: 0;
        font-size: 0.8125rem;
        color: inherit;
        background: transparent;
        border: 1px solid transparent;
        border-radius: var(--lf-radius-sm, 6px);
        cursor: pointer;
        transition: background-color 0.12s ease;
    }

    .lf-dp-day:hover:not(:disabled):not(.lf-dp-day-selected) {
        background: var(--lf-surface-subtle, #edf4ef);
    }

    .lf-dp-day:focus-visible {
        outline: 2px solid var(--lf-focus, #0b2e57);
        outline-offset: 1px;
    }

    .lf-dp-day-today {
        box-shadow: inset 0 0 0 1px var(--lf-primary, #1e6432);
    }

    .lf-dp-day-selected {
        color: #ffffff;
        background: var(--lf-primary, #1e6432);
        font-weight: 600;
    }

    .lf-dp-day-inrange,
    .lf-dp-day-preview {
        background: color-mix(in srgb, var(--lf-primary, #1e6432) 14%, transparent);
        border-radius: 0;
    }

    .lf-dp-day-start,
    .lf-dp-day-end {
        color: #ffffff;
        background: var(--lf-primary, #1e6432);
        font-weight: 600;
    }

    .lf-dp-day-inrange:hover,
    .lf-dp-day-preview:hover {
        background: color-mix(in srgb, var(--lf-primary, #1e6432) 22%, transparent);
    }

    .lf-dp-day-inrange.lf-dp-day-start:first-child,
    .lf-dp-day-inrange.lf-dp-day-start {
        border-radius: 0;
    }

    .lf-dp-row .lf-dp-day.lf-dp-day-start:first-child,
    .lf-dp-row .lf-dp-day.lf-dp-day-preview:first-child,
    .lf-dp-row .lf-dp-day.lf-dp-day-inrange:first-child {
        border-top-left-radius: var(--lf-radius-sm, 6px);
        border-bottom-left-radius: var(--lf-radius-sm, 6px);
    }

    .lf-dp-row .lf-dp-day.lf-dp-day-end:last-child,
    .lf-dp-row .lf-dp-day.lf-dp-day-preview:last-child,
    .lf-dp-row .lf-dp-day.lf-dp-day-inrange:last-child {
        border-top-right-radius: var(--lf-radius-sm, 6px);
        border-bottom-right-radius: var(--lf-radius-sm, 6px);
    }

    .lf-dp-day-disabled {
        color: var(--lf-text-muted, #5d6b63);
        opacity: 0.35;
        cursor: not-allowed;
    }

    .lf-dp-day-empty {
        cursor: default;
    }

    .lf-dp-footer {
        display: flex;
        gap: 0.375rem;
        padding-top: 0.5rem;
        margin-top: 0.5rem;
        border-top: 1px solid var(--lf-border, #dce5df);
    }

    .lf-dp-footer-spacer {
        flex: 1;
    }

    .lf-dp-footer-action {
        padding: 0.3125rem 0.75rem;
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--lf-text, #172b24);
        background: transparent;
        border: 1px solid var(--lf-border, #dce5df);
        border-radius: var(--lf-radius-sm, 6px);
        cursor: pointer;
        transition: background-color 0.15s ease;
    }

    .lf-dp-footer-action:hover {
        background: var(--lf-surface-subtle, #edf4ef);
    }

    .lf-dp-footer-apply {
        color: #ffffff;
        background: var(--lf-primary, #1e6432);
        border-color: var(--lf-primary, #1e6432);
    }

    .lf-dp-footer-apply:hover {
        background: var(--lf-primary-hover, #174f28);
    }

    .lf-dp-footer-reset {
        color: var(--lf-danger, #b42318);
    }

    [x-cloak].lf-dp-panel {
        display: none !important;
    }

    /* Componentes Blade planos (fuera de Filament forms) */
    .lf-dp-standalone {
        position: relative;
        display: block;
        width: 100%;
    }

    .lf-dp-standalone-input {
        display: flex;
        align-items: center;
        padding: 0.5rem 0.625rem;
        background: var(--lf-surface, #ffffff);
        border: 1px solid var(--lf-border, #dce5df);
        border-radius: var(--lf-radius-md, 10px);
        gap: 0.375rem;
    }

    .lf-dp-standalone-input:focus-within {
        border-color: var(--lf-primary, #1e6432);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--lf-primary, #1e6432) 20%, transparent);
    }

    .lf-dp-standalone-input input {
        flex: 1;
        min-width: 0;
        font-size: 0.875rem;
        color: var(--lf-text, #172b24);
        background: transparent;
        border: 0;
        outline: none;
    }

    .dark .lf-dp-standalone-input {
        background: rgb(255 255 255 / 5%);
        border-color: rgb(255 255 255 / 12%);
        color: #e5e7eb;
    }

    .dark .lf-dp-standalone-input input {
        color: #e5e7eb;
    }

    .lf-dp-standalone-clear {
        flex: none;
        width: 1.25rem;
        height: 1.25rem;
        font-size: 0.875rem;
        line-height: 1;
        color: var(--lf-text-muted, #5d6b63);
        background: transparent;
        border: 0;
        border-radius: 999px;
        cursor: pointer;
    }

    .lf-dp-standalone-clear:hover {
        background: var(--lf-surface-subtle, #edf4ef);
    }

    @media (max-width: 639px) {
        .lf-dp-calendars-range {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .dark .lf-dp-panel {
        --lf-dp-surface: rgb(17 24 39 / 100%);
        background: #111827;
        color: #e5e7eb;
        border-color: rgb(255 255 255 / 10%);
        box-shadow: 0 10px 24px rgb(0 0 0 / 40%);
    }

    .dark .lf-dp-shortcut,
    .dark .lf-dp-preset {
        color: #6ee7a0;
        background: rgb(30 100 50 / 25%);
    }

    .dark .lf-dp-preset-active {
        border-color: #6ee7a0;
    }

    .dark .lf-dp-day:hover:not(:disabled):not(.lf-dp-day-selected),
    .dark .lf-dp-nav:hover:not(:disabled),
    .dark .lf-dp-footer-action:hover {
        background: rgb(255 255 255 / 8%);
    }

    .dark .lf-dp-manual-field input,
    .dark .lf-dp-month-select,
    .dark .lf-dp-year-select {
        border-color: rgb(255 255 255 / 12%);
    }

    .dark .lf-dp-dayhead,
    .dark .lf-dp-manual-label,
    .dark .lf-dp-nav,
    .dark .lf-dp-day-disabled {
        color: #9ca3af;
    }

    .dark .lf-dp-day-selected,
    .dark .lf-dp-day-start,
    .dark .lf-dp-day-end {
        color: #ffffff;
        background: var(--lf-green, #1e6432);
    }

    .dark .lf-dp-day-inrange,
    .dark .lf-dp-day-preview {
        background: rgb(30 100 50 / 30%);
    }

    .dark .lf-dp-footer {
        border-top-color: rgb(255 255 255 / 10%);
    }

    .dark .lf-dp-shortcuts,
    .dark .lf-dp-presets,
    .dark .lf-dp-manual {
        border-bottom-color: rgb(255 255 255 / 10%);
    }
</style>

<script>
    (function () {
        'use strict';

        var pad2 = function (n) { return String(n).padStart(2, '0'); };

        var parseIso = function (value) {
            var match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value ?? '').trim());
            return match ? { y: +match[1], m: +match[2], d: +match[3] } : null;
        };

        var toIso = function (p) { return p.y + '-' + pad2(p.m) + '-' + pad2(p.d); };

        var daysInMonth = function (y, m) { return new Date(Date.UTC(y, m, 0)).getUTCDate(); };

        var addDays = function (p, n) {
            var d = new Date(Date.UTC(p.y, p.m - 1, p.d) + n * 86400000);
            return { y: d.getUTCFullYear(), m: d.getUTCMonth() + 1, d: d.getUTCDate() };
        };

        var addMonths = function (p, n) {
            var t = p.y * 12 + (p.m - 1) + n;
            return { y: Math.floor(t / 12), m: t % 12 + 1 };
        };

        var utcTime = function (p) { return Date.UTC(p.y, p.m - 1, p.d); };

        var cmp = function (a, b) { return utcTime(a) - utcTime(b); };

        var todayParts = function () {
            var d = new Date();
            return { y: d.getFullYear(), m: d.getMonth() + 1, d: d.getDate() };
        };

        var utcDow = function (p) { return new Date(Date.UTC(p.y, p.m - 1, p.d)).getUTCDay(); };

        var escapeRe = function (s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); };

        var monthName = function (locale, m, variant) {
            try {
                return new Intl.DateTimeFormat(locale, { month: variant, timeZone: 'UTC' })
                    .format(new Date(Date.UTC(2021, m - 1, 1)));
            } catch (e) {
                return String(m);
            }
        };

        // Parser leniente para el formato de visualización (tokens day.js):
        // soporta DD/MM/YYYY, D/M/YYYY, MM/YYYY (Mes/Año), Y-m-d, etc.
        var makeParser = function (format) {
            var tokens = [];
            var pattern = '';
            var i = 0;
            while (i < format.length) {
                var matched = false;
                for (var t = 0; t < TOKENS.length; t++) {
                    var token = TOKENS[t];
                    if (format.startsWith(token, i)) {
                        tokens.push(token);
                        pattern += token === 'YYYY' ? '(\\d{4})' : '(\\d{1,2})';
                        i += token.length;
                        matched = true;
                        break;
                    }
                }
                if (! matched) {
                    pattern += escapeRe(format[i]);
                    i++;
                }
            }
            var regex = new RegExp('^\\s*' + pattern + '\\s*$');
            return function (input) {
                var match = regex.exec(String(input ?? '').trim());
                if (! match) return null;
                var now = todayParts();
                var parts = { y: now.y, m: 1, d: 1 };
                tokens.forEach(function (token, index) {
                    var v = parseInt(match[index + 1], 10);
                    if (Number.isNaN(v)) return;
                    if (token === 'YYYY') parts.y = v;
                    else if (token === 'YY') parts.y = 2000 + v;
                    else if (token === 'MMM') return; // meses textuales no se parsean
                    else if (token === 'MM' || token === 'M') parts.m = v;
                    else parts.d = v;
                });
                if (parts.m < 1 || parts.m > 12) return null;
                if (parts.d < 1 || parts.d > daysInMonth(parts.y, parts.m)) return null;
                return parts;
            };
        };

        var TOKENS = ['YYYY', 'MMM', 'MM', 'DD', 'YY', 'M', 'D'];

        var fmtParts = function (p, format, locale) {
            return format.replace(/(YYYY|MMM|MM|DD|YY|M|D)/g, function (token) {
                switch (token) {
                    case 'YYYY': return String(p.y);
                    case 'YY': return pad2(p.y % 100);
                    case 'MMM': return monthName(locale, p.m, 'short');
                    case 'MM': return pad2(p.m);
                    case 'M': return String(p.m);
                    case 'DD': return pad2(p.d);
                    case 'D': return String(p.d);
                    default: return token;
                }
            });
        };

        document.addEventListener('alpine:init', function () {
            Alpine.data('lfDatePicker', function (cfg) {
                cfg = cfg || {};
                return {
                    mode: cfg.mode ?? 'single',
                    locale: cfg.locale ?? 'es',
                    displayFormat: cfg.displayFormat ?? 'DD/MM/YYYY',
                    minDate: cfg.minDate ?? null,
                    maxDate: cfg.maxDate ?? null,
                    disabledDates: cfg.disabledDates ?? [],
                    firstDayOfWeek: cfg.firstDayOfWeek ?? 1,
                    closeOnSelect: cfg.closeOnSelect ?? true,
                    autoApply: cfg.autoApply ?? false,
                    isAutofocused: cfg.isAutofocused ?? false,
                    isDisabledFlag: cfg.isDisabledFlag ?? false,
                    isReadOnlyFlag: cfg.isReadOnlyFlag ?? false,
                    shortcuts: cfg.shortcuts ?? [],
                    presets: cfg.presets ?? [],
                    labels: cfg.labels ?? {},
                    state: cfg.state ?? null,
                    from: cfg.from ?? null,
                    to: cfg.to ?? null,

                    isPanelOpen: false,
                    openUp: false,
                    inputInvalid: false,
                    editing: false,
                    editText: '',
                    focusedMonth: null,
                    hoverIso: null,
                    focusIso: null,
                    draft: { from: null, to: null },
                    manualText: { from: '', to: '' },
                    manualInvalid: null,
                    activePreset: null,

                    init: function () {
                        this._parser = makeParser(this.displayFormat);
                        this.focusedMonth = this.initialMonth();
                        if (this.isAutofocused) {
                            var self = this;
                            this.$nextTick(function () { self.$refs.input && self.$refs.input.focus(); });
                        }
                    },

                    // ---- utilidades ----

                    normIso: function (value) {
                        var p = parseIso(value);
                        return p ? toIso(p) : null;
                    },

                    get parser() { return this._parser; },

                    parseDisplay: function (text) {
                        var parser = this.parser || (this._parser = makeParser(this.displayFormat));
                        return parser(text);
                    },

                    formatIso: function (iso) {
                        var p = parseIso(iso);
                        return p ? fmtParts(p, this.displayFormat, this.locale) : '';
                    },

                    get todayIso() { return toIso(todayParts()); },

                    initialMonth: function () {
                        var anchor = this.mode === 'single' ? this.stateIso : (this.normIso(this.from) ?? this.normIso(this.to));
                        var p = parseIso(anchor) ?? todayParts();
                        if (this.minDate) {
                            var min = parseIso(this.minDate);
                            if (min && cmp(p, min) < 0) p = min;
                        }
                        if (this.maxDate) {
                            var max = parseIso(this.maxDate);
                            if (max && cmp(p, max) > 0) p = max;
                        }
                        return { y: p.y, m: p.m };
                    },

                    // ---- calendario ----

                    get monthNames() {
                        var out = [];
                        for (var i = 1; i <= 12; i++) out.push(monthName(this.locale, i, 'long'));
                        return out;
                    },

                    get dayLabels() {
                        var formatter;
                        try {
                            // Una sola letra por día (L M X J V S D en es).
                            formatter = new Intl.DateTimeFormat(this.locale, { weekday: 'narrow', timeZone: 'UTC' });
                        } catch (e) {
                            return ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
                        }
                        var labels = [];
                        for (var i = 0; i < 7; i++) labels.push(formatter.format(new Date(Date.UTC(2024, 0, 7 + i))));
                        // Si el locale devuelve más de una letra, recortamos a la primera.
                        labels = labels.map(function (label) { return label.charAt(0); });
                        var offset = (this.firstDayOfWeek ?? 1) % 7;
                        return labels.slice(offset).concat(labels.slice(0, offset));
                    },

                    get firstDayOffset() { return (this.firstDayOfWeek ?? 1) % 7; },

                    computeWeeks: function (ym) {
                        var lead = (new Date(Date.UTC(ym.y, ym.m - 1, 1)).getUTCDay() - this.firstDayOffset + 7) % 7;
                        var total = daysInMonth(ym.y, ym.m);
                        var cells = [];
                        for (var i = 0; i < lead; i++) cells.push(null);
                        for (var d = 1; d <= total; d++) cells.push({ y: ym.y, m: ym.m, d: d, iso: ym.y + '-' + pad2(ym.m) + '-' + pad2(d) });
                        var weeks = [];
                        for (var j = 0; j < cells.length; j += 7) weeks.push(cells.slice(j, j + 7));
                        return weeks;
                    },

                    get weeks() { return this.computeWeeks(this.focusedMonth); },

                    get focusedMonthKey() { return this.focusedMonth ? this.focusedMonth.y + '-' + this.focusedMonth.m : ''; },

                    get focusedMonthIndex() { return this.focusedMonth ? this.focusedMonth.m - 1 : 0; },
                    set focusedMonthIndex(v) { if (this.focusedMonth) this.focusedMonth = { y: this.focusedMonth.y, m: Number(v) + 1 }; },

                    get focusedYearValue() { return this.focusedMonth ? this.focusedMonth.y : todayParts().y; },
                    set focusedYearValue(v) { if (this.focusedMonth) this.focusedMonth = { y: Number(v), m: this.focusedMonth.m }; },

                    get yearOptions() {
                        var min = this.minDate ? parseIso(this.minDate).y : todayParts().y - 60;
                        var max = this.maxDate ? parseIso(this.maxDate).y : todayParts().y + 60;
                        if (min > max) { var t = min; min = max; max = t; }
                        var lo = Math.min(min, this.focusedMonth ? this.focusedMonth.y : min);
                        var hi = Math.max(max, this.focusedMonth ? this.focusedMonth.y : max);
                        var out = [];
                        for (var y = lo; y <= hi; y++) out.push(y);
                        return out;
                    },

                    get secondMonth() { return addMonths(this.focusedMonth, 1); },

                    get secondWeeks() { return this.computeWeeks(this.secondMonth); },

                    get secondMonthKey() { var m = this.secondMonth; return m.y + '-' + m.m; },

                    get secondMonthLabel() {
                        var m = this.secondMonth;
                        return monthName(this.locale, m.m, 'long') + ' ' + m.y;
                    },

                    isDayDisabled: function (iso) {
                        if (! iso) return false;
                        if (this.minDate && iso < this.minDate) return true;
                        if (this.maxDate && iso > this.maxDate) return true;
                        return this.disabledDates.indexOf(iso) !== -1;
                    },

                    monthHasEnabled: function (ym) {
                        if (! this.minDate && ! this.maxDate) return true;
                        var start = { y: ym.y, m: ym.m, d: 1 };
                        var end = { y: ym.y, m: ym.m, d: daysInMonth(ym.y, ym.m) };
                        var min = this.minDate ? parseIso(this.minDate) : null;
                        var max = this.maxDate ? parseIso(this.maxDate) : null;
                        var lo = min && cmp(min, start) > 0 ? min : start;
                        var hi = max && cmp(max, end) < 0 ? max : end;
                        return cmp(hi, lo) >= 0;
                    },

                    canShiftMonth: function (n) {
                        return this.focusedMonth && this.monthHasEnabled(addMonths(this.focusedMonth, n));
                    },

                    shiftMonth: function (n) {
                        if (! this.focusedMonth) return;
                        var target = addMonths(this.focusedMonth, n);
                        if (this.monthHasEnabled(target)) this.focusedMonth = target;
                    },

                    // ---- estado single ----

                    get stateIso() {
                        return this.mode === 'single' ? this.normIso(this.state) : null;
                    },

                    get displayText() {
                        if (this.editing) return this.editText;
                        return this.stateIso ? this.formatIso(this.stateIso) : '';
                    },

                    onEditInput: function (event) {
                        this.editing = true;
                        this.editText = event.target.value;
                        this.inputInvalid = false;
                    },

                    commitEdit: function () {
                        if (this.mode !== 'single' || ! this.editing) return;
                        var text = String(this.editText ?? '').trim();
                        this.editing = false;
                        if (! text) {
                            this.state = null;
                            this.inputInvalid = false;
                            return;
                        }
                        var parts = this.parseDisplay(text);
                        if (! parts || this.isDayDisabled(toIso(parts))) {
                            this.inputInvalid = true;
                            return;
                        }
                        this.inputInvalid = false;
                        this.commitIso(toIso(parts), { y: parts.y, m: parts.m });
                    },

                    commitIso: function (iso, parts) {
                        this.state = iso;
                        this.inputInvalid = false;
                        this.editing = false;
                        if (parts) this.focusedMonth = { y: parts.y, m: parts.m };
                    },

                    clearState: function () {
                        this.state = null;
                        this.editing = false;
                        this.inputInvalid = false;
                    },

                    applyShortcut: function (index) {
                        var shortcut = this.shortcuts[index];
                        if (! shortcut || ! shortcut.value) return;
                        // Los atajos respetan min/max/días deshabilitados.
                        if (this.isDayDisabled(shortcut.value)) return;
                        var parts = parseIso(shortcut.value);
                        this.commitIso(shortcut.value, parts);
                        if (this.closeOnSelect) this.close(true);
                    },

                    // ---- estado range ----

                    get rangeText() {
                        var f = this.normIso(this.from);
                        var t = this.normIso(this.to);
                        if (! f && ! t) return '';
                        if (f && ! t) return this.formatIso(f) + ' — ';
                        if (! f && t) return '— ' + this.formatIso(t);
                        return this.formatIso(f) + ' — ' + this.formatIso(t);
                    },

                    get rangeEndPreview() {
                        if (this.draft.to) return this.draft.to;
                        if (this.draft.from && this.hoverIso && this.hoverIso > this.draft.from) return this.hoverIso;
                        return null;
                    },

                    dayIsSelected: function (iso) {
                        if (this.mode === 'single') return iso === this.stateIso;
                        return iso === this.draft.from || iso === this.draft.to;
                    },

                    dayClass: function (iso) {
                        var cls = [];
                        if (this.mode === 'single') {
                            if (iso === this.stateIso) cls.push('lf-dp-day-selected');
                        } else {
                            var from = this.draft.from;
                            var to = this.rangeEndPreview;
                            if (from && iso === from) cls.push('lf-dp-day-start');
                            if (to && iso === to) cls.push(to !== from ? 'lf-dp-day-end' : 'lf-dp-day-start');
                            if (from && to && iso > from && iso < to) cls.push('lf-dp-day-inrange');
                            if (from && ! this.draft.to && this.hoverIso && iso > from && iso <= this.hoverIso) cls.push('lf-dp-day-preview');
                        }
                        if (iso === this.focusIso) cls.push('lf-dp-day-focused');
                        if (iso === this.todayIso) cls.push('lf-dp-day-today');
                        if (this.isDayDisabled(iso)) cls.push('lf-dp-day-disabled');
                        return cls.join(' ');
                    },

                    selectDay: function (cell) {
                        var iso = cell.iso;
                        if (this.isDayDisabled(iso)) return;
                        if (this.mode === 'single') {
                            this.commitIso(iso, { y: cell.y, m: cell.m });
                            if (this.closeOnSelect) this.close(true);
                            return;
                        }
                        if (! this.draft.from || this.draft.to) {
                            this.draft = { from: iso, to: null };
                            this.activePreset = null;
                        } else if (iso < this.draft.from) {
                            this.draft = { from: iso, to: null };
                            this.activePreset = null;
                        } else {
                            this.draft = { from: this.draft.from, to: iso };
                            this.focusIso = iso;
                            if (this.autoApply) {
                                this.commitRange();
                                this.close(true);
                            }
                            return;
                        }
                        this.focusIso = iso;
                    },

                    applyPreset: function (index) {
                        var preset = this.presets[index];
                        if (! preset) return;
                        this.activePreset = index;
                        this.draft = { from: this.normIso(preset.from), to: this.normIso(preset.to) };
                        this.manualText = { from: '', to: '' };
                        this.manualInvalid = null;
                        var from = this.draft.from ? parseIso(this.draft.from) : null;
                        if (from) {
                            this.focusedMonth = { y: from.y, m: from.m };
                            this.focusIso = toIso(from);
                        }
                        if (this.autoApply) {
                            this.commitRange();
                            this.close(true);
                        }
                    },

                    commitManual: function (which) {
                        var text = String((this.manualText || {})[which] ?? '').trim();
                        this.manualText[which] = '';
                        if (! text) {
                            this.draft[which] = null;
                            this.activePreset = null;
                            return;
                        }
                        var parts = this.parseDisplay(text);
                        if (! parts || this.isDayDisabled(toIso(parts))) {
                            this.manualInvalid = which;
                            return;
                        }
                        this.manualInvalid = null;
                        var iso = toIso(parts);
                        if (which === 'from') {
                            if (this.draft.to && iso > this.draft.to) this.draft = { from: iso, to: null };
                            else this.draft = { from: iso, to: this.draft.to };
                            this.focusedMonth = { y: parts.y, m: parts.m };
                        } else if (! this.draft.from || iso < this.draft.from) {
                            this.draft = { from: iso, to: null };
                        } else {
                            this.draft = { from: this.draft.from, to: iso };
                        }
                        this.activePreset = null;
                    },

                    commitRange: function () {
                        this.from = this.draft.from ?? null;
                        this.to = this.draft.to ?? null;
                        this.manualInvalid = null;
                    },

                    applyRange: function () {
                        this.commitRange();
                        this.close(true);
                    },

                    cancelRange: function () {
                        this.draft = { from: this.normIso(this.from), to: this.normIso(this.to) };
                        this.manualText = { from: '', to: '' };
                        this.manualInvalid = null;
                        this.close(true);
                    },

                    resetRange: function () {
                        this.draft = { from: null, to: null };
                        this.commitRange();
                        this.close(true);
                    },

                    // ---- apertura / cierre / teclado ----

                    openPanel: function (focusGrid) {
                        if (this.isDisabledFlag || this.isReadOnlyFlag || this.isPanelOpen) return;
                        if (this.mode === 'range') {
                            this.draft = { from: this.normIso(this.from), to: this.normIso(this.to) };
                            this.activePreset = this.matchedPreset();
                            this.manualText = { from: '', to: '' };
                            this.manualInvalid = null;
                            this.focusIso = this.draft.from ?? this.clampIso(this.todayIso);
                        } else {
                            this.focusIso = this.stateIso ?? this.clampIso(this.todayIso);
                        }
                        var parts = parseIso(this.focusIso) ?? todayParts();
                        this.focusedMonth = { y: parts.y, m: parts.m };
                        this.isPanelOpen = true;
                        var self = this;
                        this.$nextTick(function () {
                            self.positionPanel();
                            if (focusGrid) self.focusCell(self.focusIso);
                        });
                    },

                    matchedPreset: function () {
                        var f = this.normIso(this.from);
                        var t = this.normIso(this.to);
                        if (! f && ! t) return null;
                        for (var i = 0; i < this.presets.length; i++) {
                            if (this.normIso(this.presets[i].from) === f && this.normIso(this.presets[i].to) === t) return i;
                        }
                        return null;
                    },

                    clampIso: function (iso) {
                        var p = parseIso(iso);
                        if (! p) return iso;
                        if (this.minDate) {
                            var min = parseIso(this.minDate);
                            if (min && cmp(p, min) < 0) return toIso(min);
                        }
                        if (this.maxDate) {
                            var max = parseIso(this.maxDate);
                            if (max && cmp(p, max) > 0) return toIso(max);
                        }
                        return iso;
                    },

                    close: function (refocus) {
                        this.isPanelOpen = false;
                        this.editing = false;
                        this.inputInvalid = false;
                        this.hoverIso = null;
                        if (refocus) {
                            var self = this;
                            this.$nextTick(function () { self.$refs.input && self.$refs.input.focus(); });
                        }
                    },

                    positionPanel: function () {
                        var input = this.$refs.input;
                        var panel = this.$refs.panel;
                        if (! input || ! panel) return;
                        var rect = input.getBoundingClientRect();
                        var spaceBelow = window.innerHeight - rect.bottom;
                        this.openUp = spaceBelow < panel.offsetHeight + 8 && rect.top > panel.offsetHeight + 8;
                    },

                    focusCell: function (iso) {
                        var self = this;
                        this.$nextTick(function () {
                            var cell = self.$refs.panel && self.$refs.panel.querySelector('[data-date="' + iso + '"]');
                            if (cell && ! cell.disabled) cell.focus();
                        });
                    },

                    handleGridKeydown: function (event) {
                        var key = event.key;
                        var cur = parseIso(this.focusIso) ?? parseIso(this.todayIso);
                        if (! cur) return;
                        var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[key];
                        var next = null;
                        if (step !== undefined) {
                            next = addDays(cur, step);
                        } else if (key === 'PageUp' || key === 'PageDown') {
                            var shifted = addMonths(cur, key === 'PageUp' ? -1 : 1);
                            var d = Math.min(cur.d, daysInMonth(shifted.y, shifted.m));
                            next = { y: shifted.y, m: shifted.m, d: d };
                        } else if (key === 'Home' || key === 'End') {
                            var dow = utcDow(cur);
                            var offset = (dow - this.firstDayOffset + 7) % 7;
                            next = addDays(cur, key === 'Home' ? -offset : 6 - offset);
                        } else {
                            return;
                        }
                        var guard = 0;
                        var dir = step !== undefined ? step : 1;
                        while (this.isDayDisabled(toIso(next)) && guard++ < 400) next = addDays(next, dir);
                        if (guard >= 400) {
                            event.preventDefault();
                            return;
                        }
                        event.preventDefault();
                        event.stopPropagation();
                        this.focusIso = toIso(next);
                        if (next.m !== this.focusedMonth.m || next.y !== this.focusedMonth.y) {
                            this.focusedMonth = { y: next.y, m: next.m };
                        }
                        this.focusCell(this.focusIso);
                    },
                };
            });
        });
    })();
</script>
