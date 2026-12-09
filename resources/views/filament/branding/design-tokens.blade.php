{{-- Tokens del sistema de diseño (docs/design-system.md, sección 2.3).
    Single source de las variables --lf-*; se inyecta en <head> de ambos paneles
    vía PanelsRenderHook::HEAD_END. Consumir con var(--lf-*) y fallback solo en
    estilos legacy. No añadir HEX nuevos aquí sin actualizar docs/design-system.md. --}}
<style>
    .document-files-table {
        min-width: 0;
        width: 100%;
    }

    .document-files-table .fi-ta-table {
        width: 100%;
    }

    .document-files-table .document-name-cell {
        min-width: 10rem;
        max-width: 0;
    }

    .document-files-table .document-type-cell {
        min-width: 13rem;
    }

    .document-files-table .document-name-cell .fi-ta-col,
    .document-files-table .document-name-text {
        min-width: 0;
        max-width: 100%;
    }

    .document-files-table .document-name-text .fi-ta-text-item,
    .document-files-table .document-name-text.fi-ta-text-item {
        display: block;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    .document-files-table .fi-ta-cell:not(.document-name-cell) .fi-ta-text-item {
        max-width: 13rem;
        overflow-wrap: anywhere;
    }

    .fi-wi-stats-overview-stat.lf-secondary-stat {
        padding: 1rem;
    }

    .lf-secondary-stat .fi-wi-stats-overview-stat-value {
        font-size: 1.5rem;
        line-height: 2rem;
    }

    .participation-history:has(tbody > tr:nth-child(4)) .fi-ta-content {
        overflow-y: auto;
        overscroll-behavior-y: contain;
    }

    .participation-history .fi-ta-table thead {
        position: sticky;
        top: 0;
        z-index: 1;
        background: var(--lf-surface);
    }

    .participation-histories {
        display: grid;
        gap: 1.5rem;
        align-items: start;
    }

    .participation-histories > * {
        min-width: 0;
    }

    @media (min-width: 80rem) {
        .participation-histories {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    :root {
        --lf-green: #1e6432;
        --lf-blue: #0b2e57;
        --lf-white: #ffffff;
        --lf-charcoal: #333333;

        --lf-bg: #f7f9f8;
        --lf-surface: #ffffff;
        --lf-surface-subtle: #edf4ef;
        --lf-text: #172B24;
        --lf-text-muted: #5d6b63;
        --lf-border: #dce5df;

        --lf-primary: #1e6432;
        --lf-primary-hover: #174f28;
        --lf-focus: #0b2e57;
        --lf-success: #1e6432;
        --lf-warning: #936000;
        --lf-danger: #b42318;
        --lf-info: #0b2e57;

        --lf-radius-sm: 6px;
        --lf-radius-md: 10px;
        --lf-radius-lg: 14px;
        --lf-shadow-card: 0 2px 10px rgb(11 46 87 / 5%);
    }

    /* Logo horizontal en login: 200–280 px de ancho (docs/design-system.md 1.4). */
    .fi-simple-layout .fi-logo {
        width: 15rem;
        height: auto !important;
    }
</style>
