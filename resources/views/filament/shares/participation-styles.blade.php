<style>
    .participation-sheet{display:grid;gap:18px;min-width:0;color:var(--lf-text, #18181b)}
    .dark .participation-sheet{--lf-surface:#111827;--lf-surface-subtle:#1f2937;--lf-text:#f3f4f6;--lf-text-muted:#9ca3af;--lf-border:#374151;--lf-primary:#6ee7b7}
    .participation-sheet :is(button,a,select){font:inherit}
    .ps-header,.ps-toolbar,.ps-actions,.ps-detail-title,.ps-attachment-header,.ps-viewer-toolbar{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
    .ps-header{justify-content:space-between;align-items:flex-start}
    .ps-header h1{font-size:26px;font-weight:700;letter-spacing:-.7px;margin:8px 0}
    .ps-header p,.participation-sheet small,.ps-fields dt{color:var(--lf-text-muted,#71717a)}
    .participation-sheet small{font-size:12px;line-height:1.5}
    .ps-back,.ps-link{color:var(--lf-primary,#16734a);cursor:pointer;text-align:left}
    .ps-back{font-size:12px}.ps-link:hover,.ps-back:hover{text-decoration:underline}
    .ps-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
    .ps-stats article,.ps-panel{background:var(--lf-surface,#fff);border:1px solid var(--lf-border,#e4e4e7);border-radius:12px;min-width:0}
    .ps-stats article{padding:10px 14px}
    .ps-stats label{display:block;font-size:12px;color:var(--lf-text-muted,#52525b)}
    .ps-stats strong{display:block;font-size:23px;line-height:1.15;letter-spacing:-.7px;margin:4px 0 2px;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
    .ps-stats small{font-size:11px}
    .ps-toolbar{padding:14px 18px;justify-content:space-between}
    .participation-sheet h2{font-size:17px;font-weight:650}
    .ps-history-layout{display:grid;grid-template-columns:minmax(0,.85fr) minmax(0,1.15fr);border-top:1px solid var(--lf-border,#e4e4e7);align-items:start}
    .ps-history-left{min-width:0;border-right:1px solid var(--lf-border,#e4e4e7)}
    .ps-tabs{display:flex;flex-wrap:wrap;gap:18px;padding:0 16px;border-bottom:1px solid var(--lf-border,#e4e4e7)}
    .ps-tabs button{padding:14px 0;border-bottom:2px solid transparent;font-size:13px;color:var(--lf-text-muted,#71717a)}
    .ps-tabs button[aria-selected=true]{color:var(--lf-primary,#16734a);border-bottom-color:var(--lf-primary,#16734a)}
    .ps-tabs span{padding:2px 5px;border-radius:6px;background:var(--lf-surface-subtle,#f4f4f5);font-size:11px}
    .ps-history-list{max-height:380px;overflow-y:auto;overflow-x:hidden;scrollbar-width:thin;overscroll-behavior-y:contain;scrollbar-gutter:stable}
    .ps-history-row{display:flex;align-items:center;gap:12px;width:100%;height:76px;text-align:left;padding:12px 16px;border-bottom:1px solid var(--lf-border,#e4e4e7)}
    .ps-history-row.chosen{background:color-mix(in srgb,var(--lf-primary,#16734a) 7%,var(--lf-surface,#fff));box-shadow:inset 3px 0 var(--lf-primary,#16734a)}
    .ps-event-icon{display:grid;place-items:center;flex:none;width:32px;height:32px;background:var(--lf-surface-subtle,#edf3ef);border-radius:50%;color:var(--lf-primary,#16734a);font-size:20px}
    .ps-event-text{flex:1;min-width:0}.ps-event-text strong,.ps-event-text small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ps-event-text strong{font-size:13px;font-weight:600}.ps-event-text small{margin-top:5px;font-size:11px}
    .ps-event-amount{color:var(--lf-primary,#16734a);font-size:13px;font-weight:650;font-variant-numeric:tabular-nums;max-width:45%;overflow-wrap:anywhere}
    .ps-history-foot{display:flex;justify-content:space-between;padding:12px 16px}
    .ps-detail{padding:20px;min-width:0;overflow-wrap:anywhere}.ps-detail-title{justify-content:space-between;align-items:flex-start;margin-bottom:18px}.ps-detail-title h2{margin-top:5px}
    .ps-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.ps-fields dt{font-size:12px}.ps-fields dd{font-size:13px;font-weight:600;margin-top:4px}
    .ps-detail-note,.ps-attachments{border-top:1px solid var(--lf-border,#e4e4e7);margin-top:16px;padding-top:12px}.ps-detail-note p{font-size:13px;margin-top:4px;white-space:pre-wrap}
    .ps-attachment-header{justify-content:space-between;margin-bottom:8px;font-size:13px}
    .ps-attachment{display:flex;align-items:center;gap:8px;background:var(--lf-surface-subtle,#fafafa);padding:6px 8px;border-radius:6px;margin:5px 0;font-size:12px;flex-wrap:wrap}.ps-attachment.selected{background:color-mix(in srgb,var(--lf-primary,#16734a) 8%,var(--lf-surface,#fff))}.ps-attachment .ps-document-name{flex:1;min-width:100px}.ps-document-name{overflow-wrap:anywhere;min-width:0}
    .ps-viewer{margin-top:14px;border:1px solid var(--lf-border,#e4e4e7);border-radius:10px;overflow:hidden;min-width:0}.ps-viewer-toolbar{justify-content:space-between;padding:10px;border-bottom:1px solid var(--lf-border,#e4e4e7);font-size:12px}.ps-viewer-canvas{height:340px;overflow:auto;display:flex;align-items:center;justify-content:center;background:var(--lf-surface-subtle,#eef0f1)}.ps-viewer-canvas img{max-width:100%;max-height:100%;object-fit:contain}.ps-viewer-canvas iframe,.ps-legacy-preview{width:100%;height:340px;border:0}.ps-viewer-canvas.zoomed{display:block}.ps-viewer-canvas.zoomed img{max-width:none;max-height:none;width:150%}.ps-viewer-hint{display:block;padding:9px 12px}
    .ps-document-filters{padding-block:10px;border-top:1px solid var(--lf-border,#e4e4e7)}.ps-document-filters select{border:1px solid var(--lf-border,#d4d4d8);border-radius:8px;padding:8px 30px 8px 10px;background-color:var(--lf-surface,#fff);font-size:12px;max-width:100%}
    .ps-document-row{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1.5fr) minmax(80px,.7fr) minmax(100px,.8fr);gap:12px;padding:11px 18px;border-top:1px solid var(--lf-border,#e4e4e7);align-items:center;font-size:12px}.ps-document-row small{display:block;font-size:11px}.ps-document-head{background:var(--lf-surface-subtle,#f8f8f9);font-weight:600}.ps-document-row .ps-actions{justify-content:flex-end}.ps-empty{padding:24px 18px;color:var(--lf-text-muted,#71717a);font-size:13px}.ps-footnote{font-size:12px;color:var(--lf-text-muted,#71717a);line-height:1.6}.ps-sr-only{position:absolute;width:1px;height:1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
    .participation-sheet button:focus-visible,.participation-sheet a:focus-visible{outline:2px solid var(--lf-primary,#16734a);outline-offset:3px}
    @media(max-width:1000px){.ps-header{gap:16px}.ps-history-layout{grid-template-columns:minmax(0,1fr)}.ps-history-left{border-right:0;border-bottom:1px solid var(--lf-border,#e4e4e7)}}
    @media(max-width:600px){.ps-stats{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.ps-stats article{padding:9px 10px}.ps-stats strong{font-size:19px}.ps-header h1{font-size:23px}.ps-detail{padding:14px}.ps-document-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px}.ps-document-head{display:none}.ps-document-row .ps-actions{justify-content:flex-start}.ps-history-row{padding-inline:12px;gap:8px}.ps-event-amount{font-size:12px}.ps-viewer-canvas{height:300px}.ps-document-filters>.ps-actions{width:100%}.ps-document-filters label{max-width:100%}}
</style>
