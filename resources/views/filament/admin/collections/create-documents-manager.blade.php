@php
    $types = $this->getCollectionDocumentTypes();
    $files = $this->collectionFiles ?? [];
@endphp

<div class="expense-documents-embedded lf-doc-collection" data-embedded-documents data-documents-variant="collection">
    <div class="lf-doc-collection-head">
        <div>
            <h3 class="lf-doc-collection-title">Documentos y comprobantes</h3>
            <p class="lf-doc-collection-desc">PDF, JPG, PNG o WEBP — Máximo 10 MB por archivo.</p>
        </div>
        <x-filament::button type="button" color="primary" size="sm" icon="heroicon-m-plus" data-doc-select>
            Adjuntar
        </x-filament::button>
    </div>

    @if ($errors->any())
        <ul class="lf-doc-errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="lf-doc-upload-zone" data-doc-upload tabindex="0" role="button" aria-label="Seleccionar archivos para adjuntar">
        <div class="lf-doc-upload-icon" aria-hidden="true">
            <x-filament::icon icon="heroicon-o-arrow-up-tray" class="h-5 w-5" />
        </div>
        <div class="lf-doc-upload-copy">
            <strong><button type="button" class="lf-doc-link-btn" data-doc-select>Seleccionar archivos</button> <span class="lf-doc-muted">o arrastrarlos aquí</span></strong>
            <small>PDF, JPG, PNG o WEBP — hasta 10 MB por archivo.</small>
        </div>
    </div>

    <div class="lf-doc-native-upload lf-doc-native-upload--hidden" data-doc-native-upload>
        <input type="file" wire:model="collectionUploads" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" />
    </div>

    <div class="lf-doc-list" role="list" aria-label="Documentos adjuntos">
        @if (count($files))
            <div class="lf-doc-list-head">
                <span>Archivos adjuntos</span>
                <span>{{ count($files) }} {{ count($files) === 1 ? 'documento' : 'documentos' }}</span>
            </div>
        @endif

        @foreach ($files as $index => $file)
            <div class="expense-document-row lf-doc-row" wire:key="collection-create-pending-{{ $index }}-{{ $file->getFilename() }}">
                <button type="button" class="lf-doc-thumb" wire:click="previewCollectionPending({{ $index }})" aria-label="Vista previa de {{ $file->getClientOriginalName() }}">
                    @if (str_starts_with((string) $file->getMimeType(), 'image/'))
                        <img src="{{ $file->temporaryUrl() }}" alt="Miniatura de {{ $file->getClientOriginalName() }}" loading="lazy" />
                    @else
                        <span class="lf-doc-thumb-icon">
                            <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5" />
                            <small>{{ $file->getMimeType() === 'application/pdf' ? 'PDF' : 'ARCHIVO' }}</small>
                        </span>
                    @endif
                </button>

                <div class="expense-file-info lf-doc-file-main">
                    <div class="lf-doc-file-meta">
                        <button type="button" class="lf-doc-name-btn" wire:click="previewCollectionPending({{ $index }})" title="{{ $file->getClientOriginalName() }}">
                            <strong>{{ $file->getClientOriginalName() }}</strong>
                        </button>
                        <small>{{ number_format($file->getSize() / 1024, 1, ',', '.') }} KB · {{ $file->getMimeType() === 'application/pdf' ? 'PDF' : 'Imagen' }} · Pendiente de guardar</small>
                    </div>
                </div>

                <div class="lf-doc-type-field">
                    <x-filament::input.select wire:model="collectionFileTypes.{{ $index }}" aria-label="Tipo de documento para {{ $file->getClientOriginalName() }}">
                        <option value="">Tipo de documento *</option>
                        @foreach ($types as $typeId => $typeName)
                            <option value="{{ $typeId }}">{{ $typeName }}</option>
                        @endforeach
                    </x-filament::input.select>
                </div>

                <div class="expense-document-actions lf-doc-actions">
                    <x-filament::icon-button color="gray" icon="heroicon-o-eye" label="Visualizar" title="Visualizar" wire:click="previewCollectionPending({{ $index }})" />
                    <x-filament::icon-button color="gray" icon="heroicon-o-arrow-down-tray" label="Descargar" title="Descargar" wire:click="downloadCollectionPending({{ $index }})" />
                    <x-filament::icon-button color="danger" icon="heroicon-o-trash" label="Eliminar" title="Eliminar" wire:click="removeCollectionPending({{ $index }})" wire:confirm="¿Eliminar este archivo de la lista?" />
                </div>
            </div>
        @endforeach

        @if (count($files) === 0)
            <div class="lf-doc-empty">
                Todavía no hay documentos adjuntos.
            </div>
        @endif
    </div>

    <p class="lf-doc-collection-desc">Los archivos se guardan al crear la recaudación.</p>

    <x-filament::modal id="collection-create-document-preview" width="5xl">
        <x-slot name="heading">Vista previa del documento</x-slot>
        @if (! empty($collectionPreview))
            @include('filament.documents.file-preview', ['preview' => $collectionPreview])
        @endif
    </x-filament::modal>
</div>

@script
    <script>
        const root = $wire.$el;
        if (!root || root.dataset.lfDocBound === '1') return;
        root.dataset.lfDocBound = '1';

        const pick = () => {
            const input = root.querySelector('input[type="file"]');
            if (input && !input.disabled) input.click();
        };

        root.querySelectorAll('[data-doc-select]').forEach((btn) => {
            btn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); pick(); });
        });

        const zone = root.querySelector('[data-doc-upload]');
        if (zone) {
            zone.addEventListener('click', (e) => {
                if (e.target.closest('[data-doc-select]') || e.target.closest('input[type="file"]')) return;
                pick();
            });
            zone.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); }
            });
            ['dragover', 'dragleave', 'drop'].forEach((eventName) => {
                zone.addEventListener(eventName, (event) => {
                    if (eventName === 'dragleave') { zone.classList.remove('lf-doc-upload-dragover'); return; }
                    event.preventDefault();
                    if (eventName === 'dragover') { zone.classList.add('lf-doc-upload-dragover'); return; }
                    zone.classList.remove('lf-doc-upload-dragover');
                    const input = root.querySelector('input[type="file"]');
                    const files = Array.from(event.dataTransfer?.files || []);
                    if (!input || !files.length) return;
                    try {
                        const transfer = new DataTransfer();
                        (input.multiple ? files : files.slice(0, 1)).forEach((file) => transfer.items.add(file));
                        input.files = transfer.files;
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    } catch {}
                });
            });
        }
    </script>
@endscript<style>
    .lf-doc-collection { display: grid; gap: .75rem; min-width: 0; }
    .lf-doc-collection-head { display:flex; justify-content:space-between; gap:1rem; align-items:flex-start; flex-wrap:wrap; }
    .lf-doc-collection-title { margin:0; font-size: .95rem; font-weight: 600; color: rgb(24 24 27); }
    .lf-doc-collection-desc { margin:.25rem 0 0; font-size:.75rem; color: rgb(113 113 122); line-height:1.45; }
    .dark .lf-doc-collection-title { color: rgb(244 244 245); }
    .dark .lf-doc-collection-desc, .dark .lf-doc-muted { color: rgb(161 161 170); }
    .lf-doc-upload-zone {
        display:flex; align-items:center; gap:.875rem; padding: .9rem 1rem;
        border:1px dashed rgb(161 161 170 / .9); border-radius:.75rem; background: rgb(250 250 250);
        cursor:pointer; min-width:0;
    }
    .lf-doc-upload-zone:hover, .lf-doc-upload-zone:focus-visible, .lf-doc-upload-zone.lf-doc-upload-dragover {
        border-color: var(--primary-600, #16803d); background: color-mix(in srgb, var(--primary-600, #16803d) 5%, transparent); outline: none;
    }
    .lf-doc-upload-icon { display:grid; place-items:center; width:2.5rem; height:2.5rem; border-radius:.75rem; color: var(--primary-600, #16803d); background: color-mix(in srgb, var(--primary-600, #16803d) 10%, transparent); flex-shrink:0; }
    .lf-doc-upload-copy { display:grid; gap:.15rem; min-width:0; }
    .lf-doc-upload-copy strong { font-size:.875rem; color: rgb(39 39 42); }
    .lf-doc-upload-copy small { color: rgb(113 113 122); font-size:.75rem; }
    .dark .lf-doc-upload-zone { background: rgb(39 39 42 / .35); border-color: rgb(113 113 122 / .8); }
    .dark .lf-doc-upload-copy strong { color: rgb(244 244 245); }
    .dark .lf-doc-upload-copy small { color: rgb(161 161 170); }
    .lf-doc-link-btn { background:none; border:0; padding:0; color: var(--primary-600, #16803d); font:inherit; font-weight:600; cursor:pointer; }
    .dark .lf-doc-link-btn { color: var(--primary-400, #4ade80); }
    .lf-doc-muted { color: rgb(113 113 122); font-weight: 400; }
    .lf-doc-native-upload--hidden { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }
    .lf-doc-errors { margin:0; padding-left:1.1rem; color: rgb(185 28 28); font-size:.8125rem; display:grid; gap:.25rem; }
    .dark .lf-doc-errors { color: rgb(248 113 113); }
    .lf-doc-row { display:flex; align-items:center; gap:.75rem; padding:.75rem 0; border-bottom:1px solid rgb(228 228 231); min-width:0; }
    .lf-doc-row:last-child { border-bottom:0; }
    .dark .lf-doc-row { border-color: rgb(63 63 70); }
    .lf-doc-file-main { min-width:0; flex:1 1 12rem; }
    .lf-doc-file-meta { min-width:0; display:grid; gap:.1rem; }
    .lf-doc-file-meta strong { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; color: rgb(39 39 42); }
    .dark .lf-doc-file-meta strong { color: rgb(244 244 245); }
    .lf-doc-file-meta small { color: rgb(113 113 122); font-size:.72rem; }
    .dark .lf-doc-file-meta small { color: rgb(161 161 170); }
    .lf-doc-name-btn { background:none; border:0; padding:0; margin:0; text-align:left; min-width:0; cursor:pointer; }
    .lf-doc-type-field { width:min(100%, 13rem); flex:0 1 13rem; min-width:10rem; }
    .lf-doc-actions { display:flex; align-items:center; gap:.125rem; flex-shrink:0; margin-left:auto; }
    .lf-doc-thumb { width:2.9rem; height:3.4rem; border:1px solid rgb(228 228 231); border-radius:.5rem; overflow:hidden; background: rgb(244 244 245); display:grid; place-items:center; padding:0; cursor:pointer; flex-shrink:0; }
    .lf-doc-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
    .lf-doc-thumb-icon { display:grid; justify-items:center; gap:.2rem; color: rgb(82 82 91); font-size:.55rem; font-weight:700; }
    .lf-doc-thumb--static { cursor:default; }
    .dark .lf-doc-thumb { border-color: rgb(63 63 70); background: rgb(39 39 42); }
    .dark .lf-doc-thumb-icon { color: rgb(212 212 216); }
    .lf-doc-empty { padding: .9rem 1rem; border:1px dashed rgb(212 212 216); border-radius:.75rem; color: rgb(113 113 122); font-size:.8125rem; text-align:center; }
    .dark .lf-doc-empty { border-color: rgb(82 82 91); color: rgb(161 161 170); }
    .lf-doc-savebar { display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; padding-top:.25rem; }
    .lf-doc-list { min-width:0; }
    @media (max-width: 900px) {
        .lf-doc-row { flex-wrap:wrap; align-items:flex-start; }
        .lf-doc-type-field { order: 4; flex-basis: 100%; width:100%; max-width:none; }
        .lf-doc-actions { margin-left:auto; }
    }
    @media (max-width: 520px) {
        .lf-doc-collection-head { flex-direction:column; align-items:stretch; }
        .lf-doc-upload-zone { align-items:flex-start; }
        .lf-doc-row { gap:.6rem; }
        .lf-doc-actions { width:100%; justify-content:flex-end; }
    }
</style>

