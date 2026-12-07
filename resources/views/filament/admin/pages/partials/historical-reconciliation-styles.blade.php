<style>
    .historical-reconciliation {
        --hr-bg: #f7f7f8; --hr-surface: #fff; --hr-ink: #20242a; --hr-muted: #71717a;
        --hr-border: #e4e4e7; --hr-green: #21834b; --hr-amber: #a16207;
        --hr-ok-bg: #e8f5eb; --hr-ok-ink: #166534; --hr-notice: #fffbeb; --hr-pill: #fff3d4; --hr-pill-ink: #92400e;
        background: var(--hr-bg); color: var(--hr-ink); padding: 28px; border-radius: 12px;
        font: 14px/1.5 system-ui, sans-serif; min-width: 0;
    }
    .dark .historical-reconciliation {
        --hr-bg: #18181b; --hr-surface: #232326; --hr-ink: #f4f4f5; --hr-muted: #a1a1aa;
        --hr-border: #3f3f46; --hr-green: #4ade80; --hr-amber: #fcd34d;
        --hr-ok-bg: #143522; --hr-ok-ink: #86efac; --hr-notice: #352b16; --hr-pill: #403019; --hr-pill-ink: #fcd34d;
    }
    .historical-reconciliation * { box-sizing: border-box; }
    .historical-reconciliation h2 { font-size: 15px; font-weight: 650; margin: 0; }
    .historical-reconciliation h3 { font-size: 13px; font-weight: 650; margin: 0; }
    .historical-reconciliation p { margin: 8px 0 14px; }
    .historical-reconciliation small, .historical-reconciliation .hr-muted { color: var(--hr-muted); font-size: 12px; }
    .historical-reconciliation .hr-intro { max-width: 760px; margin: 8px 0 24px; line-height: 1.6; color: var(--hr-muted); }
    .historical-reconciliation .hr-card { background: var(--hr-surface); border: 1px solid var(--hr-border); border-radius: 12px; padding: 18px; box-shadow: 0 1px 2px #00000008; min-width: 0; }
    .historical-reconciliation .hr-cols { display: grid; grid-template-columns: 1.55fr 1fr; gap: 16px; align-items: start; }
    .historical-reconciliation .hr-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
    .historical-reconciliation .hr-evidence { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
    .historical-reconciliation .hr-section { margin-top: 16px; }
    .historical-reconciliation .hr-heading { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 20px 0 12px; }
    .historical-reconciliation .hr-owner { font-size: 19px; }
    .historical-reconciliation .hr-steps { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin: 20px 0; color: var(--hr-muted); font-size: 13px; }
    .historical-reconciliation .hr-steps > span > span { display: inline-grid; place-items: center; width: 25px; height: 25px; border: 1px solid var(--hr-border); border-radius: 50%; margin-right: 6px; }
    .historical-reconciliation .hr-current { color: var(--hr-green); font-weight: 700; }
    .historical-reconciliation .hr-current > span { background: #21834b; color: white; border-color: #21834b; }
    .historical-reconciliation .hr-guide p { line-height: 1.6; margin: 6px 0 18px; color: var(--hr-muted); }
    .historical-reconciliation .hr-guide h2 { margin-bottom: 16px; }
    .historical-reconciliation .hr-footer { display: flex; justify-content: end; gap: 8px; margin-top: 22px; border-top: 1px solid var(--hr-border); padding-top: 16px; }
    .historical-reconciliation .hr-primary { background: #21834b; color: white; border: 1px solid #21834b; border-radius: 7px; padding: 9px 11px; font: inherit; font-weight: 600; cursor: pointer; }
    .historical-reconciliation .hr-primary:disabled { opacity: .5; cursor: not-allowed; }
    .historical-reconciliation .hr-link { color: var(--hr-green); font-weight: 600; white-space: nowrap; cursor: pointer; }
    .historical-reconciliation .hr-value { font-size: 25px; font-weight: 700; letter-spacing: -.7px; margin: 6px 0; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .historical-reconciliation .hr-amber { color: var(--hr-amber); }
    .historical-reconciliation .hr-green { color: var(--hr-green); }
    .historical-reconciliation .hr-line { display: flex; justify-content: space-between; align-items: start; gap: 12px; padding: 11px 0; border-bottom: 1px solid var(--hr-border); }
    .historical-reconciliation .hr-line:last-child { border: 0; }
    .historical-reconciliation .hr-line dd { font-weight: 650; text-align: right; font-variant-numeric: tabular-nums; }
    .historical-reconciliation .hr-notice { border-left: 3px solid #d4a044; padding: 8px 12px; background: var(--hr-notice); font-size: 13px; margin: 14px 0; }
    .historical-reconciliation .hr-pill { font-size: 12px; background: var(--hr-pill); color: var(--hr-pill-ink); padding: 5px 9px; border-radius: 6px; }
    .historical-reconciliation .hr-ok { background: var(--hr-ok-bg); color: var(--hr-ok-ink); border-color: #21834b; }
    .historical-reconciliation .hr-neutral { background: var(--hr-bg); color: var(--hr-muted); border-color: #a1a1aa; }
    .historical-reconciliation .hr-bar { height: 9px; background: var(--hr-border); border-radius: 8px; overflow: hidden; margin: 5px 0 14px; }
    .historical-reconciliation .hr-bar span { display: block; height: 100%; background: #21834b; transition: width .2s ease; }
    .historical-reconciliation .hr-bar .hr-bar-calculated { background: #64748b; }
    .historical-reconciliation .hr-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .historical-reconciliation .hr-actions > .fi-btn:first-child { background: #21834b; color: white; }
    .historical-reconciliation .hr-tabs { display: flex; gap: 18px; flex-wrap: wrap; border-bottom: 1px solid var(--hr-border); margin-bottom: 12px; }
    .historical-reconciliation .hr-tabs button { border: 0; border-bottom: 2px solid transparent; padding: 10px 0; color: var(--hr-muted); font-weight: 600; cursor: pointer; }
    .historical-reconciliation .hr-tabs .hr-active { color: var(--hr-green); border-color: var(--hr-green); }
    .historical-reconciliation .hr-empty { padding: 26px; text-align: center; color: var(--hr-muted); }
    .historical-reconciliation .hr-record { flex-wrap: wrap; }
    .historical-reconciliation .hr-audit { padding: 16px 0; border-bottom: 1px solid var(--hr-border); }
    .historical-reconciliation .hr-audit:last-child { border-bottom: 0; }
    .historical-reconciliation [x-cloak] { display: none !important; }
    .historical-reconciliation :is(button, input):focus-visible { outline: 2px solid var(--hr-green); outline-offset: 3px; }
    @media (max-width: 1000px) {
        .historical-reconciliation { padding: 16px; }
        .historical-reconciliation .hr-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .historical-reconciliation .hr-value { font-size: 22px; }
    }
    @media (max-width: 767px) {
        .historical-reconciliation .hr-cols { grid-template-columns: minmax(0, 1fr); }
        .historical-reconciliation .hr-grid { gap: 8px; }
        .historical-reconciliation .hr-evidence { grid-template-columns: minmax(0, 1fr); }
        .historical-reconciliation .hr-card { padding: 12px; }
        .historical-reconciliation .hr-value { font-size: 19px; }
        .historical-reconciliation .hr-heading { align-items: start; flex-wrap: wrap; }
        .historical-reconciliation .hr-tabs { gap: 10px; }
        .historical-reconciliation .hr-line { overflow-wrap: anywhere; }
    }
    @media (prefers-reduced-motion: reduce) {
        .historical-reconciliation .hr-bar span { transition: none; }
    }
</style>
