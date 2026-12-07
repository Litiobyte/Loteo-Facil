<style>
    .lf-owner-layout > .fi-grid { align-items: start; gap: 20px; }
    .lf-owner-layout > .fi-grid > *, .lf-owner-personal, .lf-owner-account { min-width: 0; }
    .lf-owner-personal .fi-sc { row-gap: 13px; }
    .lf-owner-personal .fi-section:not(.fi-section-not-contained) { border-radius: 12px; }
    .lf-owner-personal .fi-section-not-contained > .fi-section-header { padding-block: 4px 7px; border-bottom: 1px solid #ececef; margin-bottom: 10px; }
    .lf-owner-personal .fi-section-not-contained .fi-section-header-heading { font-size: 12px; color: #71717a; }
    .lf-owner-personal .fi-fo-field-label-content { font-size: 12px; }
    .lf-owner-account { background: white; border: 1px solid #e4e4e7; border-radius: 12px; box-shadow: 0 1px 2px #00000006; color: #18181b; font-size: 13px; }
    .lf-account-head { padding: 16px 18px; border-bottom: 1px solid #ececef; display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    .lf-account-head h2 { font-size: 15px; font-weight: 650; }
    .lf-account-head p, .lf-account-balance > div > span, .lf-account-metrics span { color: #71717a; font-size: 12px; }
    .lf-account-head p { margin-top: 5px; }
    .lf-account-body { padding: 18px; }
    .lf-account-balance { background: #fffaf0; border: 1px solid #f0dfb8; border-radius: 9px; padding: 13px 14px; display: flex; justify-content: space-between; align-items: center; gap: 8px; }
    .lf-account-balance strong { display: block; font-size: 27px; color: #85571b; letter-spacing: -.6px; font-weight: 700; }
    .lf-account-status { font-size: 11px; color: #85571b; background: #f8ecd0; padding: 4px 7px; border-radius: 5px; }
    .lf-account-metrics { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin: 12px 0; }
    .lf-account-metrics > div { border: 1px solid #e7e7ea; border-radius: 8px; padding: 11px; min-width: 0; }
    .lf-account-metrics b { display: block; font-size: 19px; margin-top: 4px; letter-spacing: -.5px; overflow-wrap: anywhere; }
    .lf-account-green { color: #18743c; }
    .lf-account-line { display: flex; justify-content: space-between; gap: 12px; padding: 10px 0; border-bottom: 1px solid #eee; }
    .lf-account-line dd { font-weight: 650; white-space: nowrap; }
    .lf-account-line:last-child, .lf-account-movement:last-of-type { border: 0; }
    .lf-account-body h3 { font-size: 13px; font-weight: 650; margin: 17px 0 4px; }
    .lf-account-movement { display: flex; align-items: center; gap: 10px; padding: 11px 0; border-bottom: 1px solid #eee; }
    .lf-account-symbol { border-radius: 8px; background: #f4f4f5; width: 32px; height: 32px; display: grid; place-items: center; flex: none; color: #666; font-size: 18px; }
    .lf-account-movement-name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .lf-account-movement-name b { font-size: 12px; }
    .lf-account-movement-name p { font-size: 11px; color: #71717a; }
    .lf-account-movement > strong { font-size: 13px; white-space: nowrap; }
    .lf-account-button { border: 1px solid #dddde2; border-radius: 7px; background: white; padding: 8px 12px; color: #3f3f46; font-weight: 550; font-size: 12px; cursor: pointer; }
    .lf-account-button:hover { background: #f4f4f5; }
    .lf-account-button:focus-visible { outline: 2px solid #21834b; outline-offset: 2px; }
    .lf-account-full { width: 100%; margin-top: 12px; }
    .lf-account-note { font-size: 11px; color: #71717a; line-height: 1.5; margin-top: 12px; }
    .lf-owner-statement p { margin-bottom: 12px; }
    .lf-account-table-wrap { overflow-x: auto; }
    .lf-owner-statement table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
    .lf-owner-statement td, .lf-owner-statement th { padding: 12px; border-bottom: 1px solid #e4e4e7; }
    .lf-owner-statement td:last-child, .lf-owner-statement th:last-child { text-align: right; white-space: nowrap; }
    .dark .lf-owner-account, .dark .lf-account-button { background: #18181b; color: #f4f4f5; border-color: #3f3f46; }
    .dark .lf-account-balance { background: #302719; border-color: #6b512b; }
    .dark .lf-account-balance strong { color: #f0cf93; }
    .dark .lf-account-green { color: #76c995; }
    .dark .lf-account-head, .dark .lf-account-line, .dark .lf-account-movement, .dark .lf-account-metrics > div { border-color: #3f3f46; }
    .dark .lf-account-symbol { background: #27272a; color: #a1a1aa; }
    @media (min-width: 768px) {
        .lf-owner-layout > .fi-grid { grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr) !important; }
    }
    @media (min-width: 768px) and (max-width: 1050px) {
        .lf-owner-layout > .fi-grid { grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr) !important; gap: 12px; }
        .lf-account-body, .lf-account-head { padding: 13px; }
        .lf-account-metrics b { font-size: 16px; }
        .lf-account-balance strong { font-size: 23px; }
    }
    @media (max-width: 767px) {
        .lf-owner-layout > .fi-grid { grid-template-columns: minmax(0, 1fr) !important; }
    }
</style>
