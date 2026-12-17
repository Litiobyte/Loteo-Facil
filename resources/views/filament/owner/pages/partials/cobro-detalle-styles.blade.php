<style>
    .owner-charge-detail{--cd-soft:#edf7ef;--cd-green:#24663a;display:grid;gap:18px;color:#202824;font-size:14px}
    .owner-charge-detail .cd-heading{display:flex;justify-content:space-between;align-items:center;gap:16px}
    .owner-charge-detail h1{font-size:28px;font-weight:700;line-height:1.2;letter-spacing:-.6px;overflow-wrap:anywhere}
    .owner-charge-detail .cd-muted,.owner-charge-detail dt{color:#6b756e;font-size:13px}
    .owner-charge-detail .cd-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
    .owner-charge-detail .cd-metric-label{display:flex;align-items:center;justify-content:space-between;gap:12px;color:#6b756e;font-weight:500}
    .owner-charge-detail .cd-icon{width:24px;height:24px;color:var(--cd-green);flex:none}
    .owner-charge-detail .cd-value{display:block;font-size:30px;font-weight:750;letter-spacing:-.7px;font-variant-numeric:tabular-nums;padding:6px 0}
    .owner-charge-detail .cd-highlight{background:var(--cd-soft)}
    .owner-charge-detail .cd-pending{background:#fff5e3}
    .owner-charge-detail .cd-pending .cd-icon{color:#9a651c}
    .owner-charge-detail .cd-status{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
    .owner-charge-detail .cd-notice{display:flex;justify-content:space-between;align-items:center;gap:16px;background:var(--cd-soft);border:1px solid #d8eadc;border-radius:10px;padding:16px}
    .owner-charge-detail .cd-columns{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:stretch}
    .owner-charge-detail .cd-columns>*{min-width:0}
    .owner-charge-detail .cd-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
    .owner-charge-detail dt{margin-bottom:4px}
    .owner-charge-detail dd{font-weight:600;overflow-wrap:anywhere}
    .owner-charge-detail .cd-wide{grid-column:1/-1}
    .owner-charge-detail .cd-total{display:flex;justify-content:space-between;align-items:center;gap:12px;border-top:1px solid #e4e7e8;margin-top:18px;padding:16px 0}
    .owner-charge-detail .cd-total strong{font-size:23px}
    .owner-charge-detail .cd-bases>div{background:#f7f8fa;border-radius:8px;padding:12px}
    .owner-charge-detail .cd-bases dd{font-size:23px}
    .owner-charge-detail .cd-proportion{display:flex;justify-content:space-between;gap:12px;margin-top:16px;color:#6b756e}
    .owner-charge-detail .cd-proportion strong{color:var(--cd-green)}
    .owner-charge-detail .cd-progress{display:block;width:100%;height:7px;margin-top:6px;border:0;border-radius:10px;overflow:hidden;accent-color:#34834d;background:#e4e7e8}
    .owner-charge-detail .cd-progress::-webkit-progress-bar{background:#e4e7e8}
    .owner-charge-detail .cd-progress::-webkit-progress-value{background:#34834d;border-radius:10px}
    .owner-charge-detail .cd-progress::-moz-progress-bar{background:#34834d}
    .owner-charge-detail .cd-formula{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;background:var(--cd-soft);color:var(--cd-green);border-radius:9px;padding:14px;margin-top:16px}
    .owner-charge-detail .cd-formula>strong{font-size:25px;font-weight:750}
    .owner-charge-detail .cd-explanation{margin-top:12px;font-size:12px}
    .owner-charge-detail .cd-history-row{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:12px 0;border-bottom:1px solid #e4e7e8;overflow-wrap:anywhere}
    .owner-charge-detail .cd-history-row>strong{flex:none}
    .dark .owner-charge-detail{--cd-soft:#233b2c;--cd-green:#9adea9;color:#e9edea}
    .dark .owner-charge-detail .cd-muted,.dark .owner-charge-detail dt,.dark .owner-charge-detail .cd-metric-label,.dark .owner-charge-detail .cd-proportion{color:#a3aca6}
    .dark .owner-charge-detail .cd-bases>div{background:#151817}
    .dark .owner-charge-detail .cd-notice{border-color:#35543e}
    .dark .owner-charge-detail .cd-pending{background:#3c3120}
    .dark .owner-charge-detail .cd-pending .cd-icon{color:#e3b362}
    .dark .owner-charge-detail .cd-total,.dark .owner-charge-detail .cd-history-row{border-color:#363d39}
    @media(max-width:900px){.owner-charge-detail .cd-metrics{gap:10px}.owner-charge-detail .cd-value{font-size:24px}.owner-charge-detail .cd-notice{align-items:flex-start;flex-direction:column}}
    @media(max-width:680px){.owner-charge-detail .cd-columns,.owner-charge-detail .cd-metrics{grid-template-columns:1fr}.owner-charge-detail .cd-heading{align-items:flex-start;flex-direction:column}.owner-charge-detail h1{font-size:24px}.owner-charge-detail .cd-total{flex-wrap:wrap}}
    @media(max-width:360px){.owner-charge-detail .cd-fields{grid-template-columns:1fr}.owner-charge-detail .cd-history-row{align-items:flex-start;flex-direction:column}}
</style>
