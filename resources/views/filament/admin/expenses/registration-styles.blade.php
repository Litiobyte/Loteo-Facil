<style>
    .expense-delete-action { margin-inline-start: auto; }
    .expense-attachments-heading { font-size: 14px; font-weight: 600; }
    .expense-workspace { color: var(--lf-text); min-width: 0; }
    .expense-workspace > .fi-sc { align-items: start; gap: 24px; }
    .expense-workspace .expense-sheet { min-width: 0; }
    .expense-workspace .fi-section,
    .expense-workspace .fi-section-content-ctn,
    .expense-workspace .fi-section-content,
    .expense-workspace .fi-section-header,
    .expense-workspace .fi-section-header-content,
    .expense-workspace .fi-section-header-text-ctn,
    .expense-workspace .fi-sc-section,
    .expense-workspace .fi-sc-component,
    .expense-workspace .fi-grid-col { min-width: 0; max-width: 100%; }
    .expense-workspace .fi-section-header-heading,
    .expense-workspace .fi-section-header-description { min-width: 0; max-width: 100%; overflow-wrap: anywhere; }
    .expense-sheet .fi-sc { gap: 16px; }
    .expense-sheet .fi-section-header-heading { font-size: 14px; }
    .expense-sheet .fi-section-header-description { font-size: 12px; }
    .expense-guide { min-width: 0; background: var(--lf-surface); border: 1px solid var(--lf-border); border-radius: 12px; overflow: hidden; }
    .expense-guide header { display: flex; align-items: start; gap: 10px; }
    .expense-guide :is(header,section) { padding: 16px 18px; }
    .expense-guide section { border-top: 1px solid var(--lf-border); }
    .expense-guide-icon { width: 21px; height: 21px; flex-shrink: 0; color: var(--lf-text-muted); }
    .expense-guide h2 { font-size: 15px; font-weight: 600; margin-bottom: 4px; }
    .expense-guide h3 { font-size: 13px; font-weight: 600; margin-bottom: 8px; }
    .expense-guide h4 { font-size: 12px; font-weight: 600; }
    .expense-guide p { color: var(--lf-text-muted); font-size: 12px; line-height: 1.6; }
    .expense-guide-choice { padding: 8px 10px; margin-top: 8px; border: 1px solid transparent; border-radius: 7px; }
    .expense-guide-choice.is-selected { background: var(--lf-surface-subtle); border-color: var(--lf-border); }
    .expense-guide-choice.is-selected h4 { color: var(--lf-primary); }
    .expense-guide .expense-guide-context { background: var(--lf-surface-subtle); padding: 9px 10px; border-radius: 6px; margin-top: 10px; color: var(--lf-text); }
    .expense-guide-fine { margin-top: 8px; }
    .expense-documents-embedded { display: grid; gap: 14px; min-width: 0; }
    .expense-documents-embedded > p { font-size: 12px; color: var(--lf-text-muted); }
    .expense-document-upload { display: grid; justify-items: center; gap: 8px; padding: 14px; border: 1px dashed var(--lf-border); border-radius: 8px; background: var(--lf-surface-subtle); cursor: pointer; font-size: 12px; }
    .expense-document-upload input { max-width: 100%; }
    .expense-file-info { display: flex; gap: 10px; align-items: center; min-width: 0; }
    .expense-file-info > div { min-width: 0; }
    .expense-file-info strong { display: block; font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .expense-file-info small { display: block; color: var(--lf-text-muted); font-size: 11px; }
    .expense-document-row .expense-file-info small, .expense-attachment-table .expense-file-info small { display: none; }
    .expense-file-format { display: grid; justify-items: center; gap: 2px; flex-shrink: 0; font-size: 10px; font-weight: 600; }
    .expense-file-icon { width: 26px; height: 26px; }
    .expense-document-row { display: grid; grid-template-columns: minmax(90px, 24%) minmax(0, 1fr) auto; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--lf-border); align-items: center; }
    .expense-document-type { font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .expense-document-actions { display: flex; gap: 2px; flex-wrap: nowrap; justify-content: end; }
    .expense-attachment-table { min-width: 0; overflow-x: auto; }
    .expense-attachment-table table { table-layout: fixed; min-width: 450px; }
    .expense-attachment-table .fi-sc-actions .fi-ac { flex-wrap: nowrap; gap: 2px; }
    .expense-file-preview { display: grid; gap: 16px; }
    .expense-file-preview iframe { width: 100%; height: 65vh; border: 0; }
    .expense-file-preview img { width: 100%; max-height: 65vh; object-fit: contain; }
    .dark .expense-workspace { --lf-surface: #111827; --lf-surface-subtle: #1f2937; --lf-text: #f3f4f6; --lf-text-muted: #9ca3af; --lf-border: #374151; --lf-primary: #6ee7b7; }
    @media (min-width: 64rem) {
        .expense-workspace > .fi-sc { grid-template-columns: minmax(0, 1fr) minmax(230px, 28%); }
        .expense-workspace > .fi-sc > :last-child { position: sticky; top: 6rem; }
    }
    @media (min-width: 80rem) {
        .expense-workspace > .fi-sc { grid-template-columns: minmax(0, 1fr) 320px; }
    }
    @media (max-width: 40rem) {
        .expense-guide :is(header,section) { padding: 14px; }
        .expense-document-row { grid-template-columns: minmax(75px, 25%) minmax(0, 1fr) auto; gap: 5px; }
        .expense-document-actions .fi-icon-btn { width: 32px; height: 34px; }
        .expense-document-row .expense-file-format { display: none; }
    }
</style>
