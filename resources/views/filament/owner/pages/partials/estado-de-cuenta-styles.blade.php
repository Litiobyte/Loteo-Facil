<style>
    .owner-statement {
        --os-green: #138747; --os-green-dark: #0a6535; --os-green-soft: #eaf7ef;
        --os-ink: #152238; --os-muted: #758399; --os-line: #e4e9ee;
        --os-bg: #f5f7f8; --os-white: #fff; --os-red: #c83d42; --os-red-bg: #fff0ef;
        --os-amber: #9a621b; --os-amber-bg: #fff4df;
        color: var(--os-ink); padding: 26px; border-radius: 14px;
        font-family: Inter, ui-sans-serif, system-ui, sans-serif; font-size: 14px; line-height: 1.5; min-width: 0;    }
    .dark .owner-statement {
        --os-ink: #edf4f0; --os-muted: #a4b4ac; --os-line: #35463e; --os-bg: #141e19;
        --os-white: #1c2922; --os-green-dark: #8bdfaa; --os-green-soft: #203e2d;
        --os-red: #ffaaa7; --os-red-bg: #492629; --os-amber: #f5c46c; --os-amber-bg: #49381d;
    }
    .owner-statement svg { width: 22px; height: 22px; flex-shrink: 0; }
    .owner-statement :is(button, a, input, select):focus-visible { outline: 3px solid #79cca1; outline-offset: 2px; }
    .owner-statement button { cursor: pointer; }
    .owner-statement h1 { font-size: 26px; letter-spacing: -.7px; font-weight: 750; }
    .owner-statement h2 { font-size: 15px; letter-spacing: -.2px; font-weight: 700; }
    .os-header, .os-heading, .os-filterbar, .os-dates, .os-metric-top, .os-section-head, .os-sumline, .os-footer { display: flex; justify-content: space-between; gap: 14px; align-items: center; }
    .os-header { align-items: flex-start; margin-bottom: 25px; flex-wrap: wrap; }
    .os-heading { justify-content: flex-start; }
    .os-heading-icon { width: 46px; height: 46px; display: grid; place-items: center; background: var(--os-green-soft); color: var(--os-green-dark); border-radius: 14px; flex-shrink: 0; }
    .os-muted { color: var(--os-muted); font-size: 13px; }
    .os-panel { background: var(--os-white); border: 1px solid var(--os-line); border-radius: 14px; box-shadow: 0 4px 20px rgb(17 34 50 / 3.5%); min-width: 0; overflow: hidden; }
    .os-button { border-radius: 9px; padding: 10px 14px; background: var(--os-green); color: white; font-size: 12px; font-weight: 650; }
    .os-filterbar { padding: 16px 18px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 17px; }
    .owner-statement .os-filter-title { font-size: 12px; margin-bottom: 10px; }
    .os-ranges { display: flex; flex-wrap: wrap; gap: 6px; }
    .os-ranges button { background: var(--os-bg); color: var(--os-muted); border: 1px solid var(--os-line); border-radius: 8px; padding: 8px 11px; font-size: 12px; font-weight: 600; }
    .os-ranges button[aria-pressed="true"] { background: var(--os-green-soft); color: var(--os-green-dark); border-color: var(--os-green); }
    .os-movement-filters { margin-left: auto; justify-content: flex-end; }
    @media print { .os-movement-filters { display: none !important; } }
    .os-dates { gap: 9px; }
    .os-dates select { display: block; border: 1px solid var(--os-line); border-radius: 8px; padding: 9px 10px; margin-top: 5px; color: var(--os-ink); background: var(--os-white); font-size: 12px; }
    .os-dates label { font-size: 11px; color: var(--os-muted); }
    .os-dates input { display: block; border: 1px solid var(--os-line); border-radius: 8px; padding: 9px 10px; margin-top: 5px; color: var(--os-ink); background: var(--os-white); max-width: 155px; font-size: 12px; }
    .os-cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 13px; margin-bottom: 18px; }
    .os-metric { padding: 17px 18px; min-height: 127px; }
    .os-metric-top { color: var(--os-muted); font-size: 12px; font-weight: 600; }
    .os-symbol { width: 32px; height: 32px; display: grid; place-items: center; border-radius: 9px; background: var(--os-bg); flex-shrink: 0; }
    .os-main-metric .os-symbol { background: var(--os-red-bg); color: var(--os-red); }
    .os-number { font-size: 27px; letter-spacing: -.9px; font-weight: 800; margin: 15px 0 5px; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .os-main-metric .os-number { color: var(--os-red); }
    .os-small, .os-note, .os-section-head p, .os-footer, .os-help { font-size: 11px; color: var(--os-muted); }
    .os-mainlayout { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(295px, 1fr); gap: 17px; align-items: start; }
    .os-column { display: grid; gap: 17px; min-width: 0; }
    .os-section-head { padding: 19px 20px 15px; align-items: flex-start; flex-wrap: wrap; }
    .os-section-head p { margin-top: 5px; }
    .os-link { color: var(--os-green-dark); font-size: 12px; font-weight: 700; }
    .os-link:hover { text-decoration: underline; }
    .os-summary { padding: 0 20px 20px; }
    .os-sumline { padding: 12px 0; border-bottom: 1px solid var(--os-line); font-size: 13px; }
    .os-sumline strong { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .os-final { background: var(--os-green-soft); color: var(--os-green-dark); padding: 15px; border: 0; border-radius: 9px; margin-top: 14px; font-weight: 700; flex-wrap: wrap; }
    .os-final strong { font-size: 19px; }
    .os-note { margin-top: 13px; }
    .os-notice { padding: 15px 17px; display: flex; gap: 11px; background: var(--os-amber-bg); border: 1px solid var(--os-line); border-radius: 12px; color: var(--os-amber); font-size: 12px; }
    .os-notice p { margin: 5px 0; }
    .os-tablewrap { overflow-x: auto; }
    .os-table { width: 100%; border-collapse: collapse; text-align: left; min-width: 480px; }
    .os-table th { text-transform: uppercase; font-size: 10px; letter-spacing: .4px; color: var(--os-muted); background: var(--os-bg); padding: 12px 17px; }
    .os-table td { padding: 14px 17px; border-bottom: 1px solid var(--os-line); font-size: 12px; }
    .os-table .os-money { text-align: right; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .os-date { white-space: nowrap; }
    .os-movement-row { position: relative; cursor: pointer; }
    .os-movement-row:hover, .os-movement-row:focus-within { background: var(--os-green-soft); }
    .os-movement-row .os-link::after { content: ''; position: absolute; inset: 0; }
    .os-pagination { padding: 14px 19px; }
    .os-charge-amount { color: var(--os-red); }
    .os-payment-amount { color: var(--os-green-dark); }
    .os-badge { display: inline-flex; padding: 5px 8px; border-radius: 7px; font-size: 10px; font-weight: 700; white-space: nowrap; background: var(--os-bg); color: var(--os-muted); }
    .os-good { background: var(--os-green-soft); color: var(--os-green-dark); }
    .os-warn { background: var(--os-amber-bg); color: var(--os-amber); }
    .os-footer { border-top: 1px solid var(--os-line); padding: 14px 19px; flex-wrap: wrap; }
    .os-empty { padding: 28px 14px; text-align: center; color: var(--os-muted); }
    .os-chart { padding: 0 20px 20px; }
    .os-chart-legend { display: flex; flex-wrap: wrap; gap: 8px 18px; margin-bottom: 8px; font-size: 11px; }
    .os-chart-legend span { display: inline-flex; gap: 6px; align-items: center; }
    .os-chart-swatch { width: 10px; height: 10px; border-radius: 3px; }
    .os-series-charges { background: var(--os-red); }
    .os-series-collections { background: var(--os-green-dark); }
    .os-chart-scroll { overflow-x: auto; }
    .os-chart-plot { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; min-width: 430px; padding-top: 35px; }
    .os-chart-month { min-width: 0; text-align: center; }
    .os-chart-month h3 { font-weight: 700; font-size: 13px; margin-top: 10px; }
    .os-chart-bars { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .os-chart-column { min-width: 0; }
    .os-chart-track { position: relative; height: 180px; border-bottom: 1px solid var(--os-muted); background: repeating-linear-gradient(to top, transparent 0, transparent 44px, var(--os-line) 44px, var(--os-line) 45px); }
    .os-chart-bar { position: absolute; bottom: 0; left: 15%; width: 70%; border-radius: 4px 4px 0 0; }
    .os-chart-value { position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); padding-bottom: 5px; font-size: 10px; white-space: nowrap; font-variant-numeric: tabular-nums; color: var(--os-ink); }
    .os-chart-label { display: block; margin-top: 7px; font-size: 10px; color: var(--os-muted); }
    @media (max-width: 1100px) { .os-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } .os-mainlayout { grid-template-columns: 1fr; } }
    @media (max-width: 620px) {
        .owner-statement { padding: 14px; } .owner-statement h1 { font-size: 22px; }
        .os-cards { gap: 9px; } .os-metric { padding: 13px; } .os-number { font-size: 22px; }
        .os-dates { display: grid; grid-template-columns: 1fr 1fr; width: 100%; } .os-dates input { width: 100%; max-width: none; min-width: 0; }
        .os-section-head { padding: 16px 14px 13px; } .os-summary { padding: 0 14px 15px; }
        .os-chart { padding: 0 14px 15px; }
    }
    @media print {
        html, body { color-scheme: light !important; background-color: #fff !important; }
        .fi-sidebar, .fi-topbar, .fi-header, .fi-notifications, .os-filterbar, .os-print, .owner-statement .fi-ta-header-toolbar, .owner-statement .fi-pagination { display: none !important; }
        .fi-layout { display: block !important; height: auto !important; min-height: 0 !important; overflow: visible !important; }
        .fi-main-ctn { display: block !important; height: auto !important; min-height: 0 !important; opacity: 1 !important; }
        .fi-main { display: block !important; height: auto !important; max-width: none !important; width: 100% !important; margin: 0 !important; padding-inline: 0 !important; }
        .fi-page-main { display: block !important; }
        .fi-body { color: #152238 !important; }
        .owner-statement, .dark .owner-statement {
            --os-green: #138747; --os-green-dark: #0a6535; --os-green-soft: #eaf7ef;
            --os-ink: #152238; --os-muted: #758399; --os-line: #e4e9ee;
            --os-bg: #f5f7f8; --os-white: #fff; --os-red: #c83d42; --os-red-bg: #fff0ef;
            --os-amber: #9a621b; --os-amber-bg: #fff4df;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
            color-scheme: light; padding: 0; background: white;
        }
        .os-mainlayout { display: block; }
        .os-column { display: block; } .os-panel { margin-bottom: 14px; box-shadow: none; }
        .os-table thead, .owner-statement .fi-ta-table thead { display: table-header-group; }
        .os-table tr, .os-sumline, .owner-statement .fi-ta-row { break-inside: avoid; }
        .os-tablewrap { overflow: visible; } .os-table { min-width: 0; }
        .os-chart-month { break-inside: avoid; }
        .os-chart-scroll { overflow: visible; } .os-chart-plot { min-width: 0; break-inside: avoid; }
    }
</style>
