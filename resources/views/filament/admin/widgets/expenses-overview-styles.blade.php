<style>
    .lf-exp-overview {
        --lf-exp-green: #1e6432;
        --lf-exp-green-soft: #edf4ef;
        --lf-exp-amber: #936000;
        --lf-exp-amber-soft: #fff5e3;
        display: grid;
        gap: 9px;
        min-width: 0;
    }

    .lf-exp-summary-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }

    .lf-exp-period-note {
        margin: 0;
        font-size: 12px;
        color: var(--lf-text-muted, #5d6b63);
    }

    .lf-exp-period {
        min-height: 32px;
        border: 1px solid var(--lf-border, #dce5df);
        border-radius: var(--lf-radius-sm, 6px);
        background: var(--lf-surface, #fff);
        color: var(--lf-text, #172b24);
        padding: 4px 9px;
        font-size: 12px;
    }

    .lf-exp-period-controls {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .lf-exp-date-label {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: var(--lf-text-muted, #5d6b63);
    }

    .dark .lf-exp-period {
        color-scheme: dark;
        background: var(--lf-surface, #111827);
        color: var(--lf-text, #f3f4f6);
        border-color: var(--lf-border, #374151);
    }

    .lf-exp-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 13px;
    }

    .lf-exp-stat {
        display: grid;
        align-content: start;
        gap: 3px;
        min-width: 0;
        padding: 13px 15px;
        background: var(--lf-surface, #fff);
        border: 1px solid var(--lf-border, #dce5df);
        border-radius: var(--lf-radius-md, 10px);
        box-shadow: var(--lf-shadow-card, 0 2px 10px rgb(11 46 87 / 5%));
        color: var(--lf-text, #172b24);
    }

    .lf-exp-stat-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        font-size: 12px;
        font-weight: 550;
        color: var(--lf-text-muted, #5d6b63);
    }

    .lf-exp-stat-icon {
        display: grid;
        place-items: center;
        width: 30px;
        height: 30px;
        flex-shrink: 0;
        border-radius: 8px;
        background: var(--lf-exp-green-soft);
        color: var(--lf-exp-green);
    }

    .lf-exp-stat-icon[data-tone='amber'] {
        background: var(--lf-exp-amber-soft);
        color: var(--lf-exp-amber);
    }

    .lf-exp-stat-icon svg {
        width: 18px;
        height: 18px;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.7;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .lf-exp-amount {
        margin-top: 3px;
        font-size: clamp(19px, 1.8vw, 25px);
        font-weight: 700;
        letter-spacing: -0.7px;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    .lf-exp-stat:nth-child(n + 3) .lf-exp-amount {
        color: var(--lf-exp-amber);
    }

    .lf-exp-stat small {
        color: var(--lf-text-muted, #5d6b63);
        font-size: 11.5px;
    }

    .dark .lf-exp-overview {
        --lf-exp-green: #86c99b;
        --lf-exp-green-soft: rgb(30 100 50 / 28%);
        --lf-exp-amber: #e7bc70;
        --lf-exp-amber-soft: rgb(147 96 0 / 24%);
    }

    @media (max-width: 767px) {
        .lf-exp-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 9px;
        }

        .lf-exp-stat {
            padding: 11px;
        }
    }
</style>
