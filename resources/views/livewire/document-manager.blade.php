{{-- Standardized like the imports wizard upload section (x-filament components + drag & drop zone). --}}
<div class="lf-doc">
    <x-filament::section
        heading="Documentos y comprobantes"
        description="Suba los documentos y comprobantes asociados a este registro."
        icon="heroicon-o-cloud-arrow-up"
    >
        <div class="grid gap-6">
            @if ($required)
                <x-filament::callout
                    color="info"
                    icon="heroicon-o-information-circle"
                    heading="Documento obligatorio"
                    description="Se requiere al menos un documento para este registro."
                />
            @endif

            @if ($errors->any())
                <x-filament::callout
                    color="danger"
                    icon="heroicon-o-x-circle"
                    heading="No pudimos completar la operación"
                    description="Revise los campos señalados y vuelva a intentarlo."
                >
                    <x-slot:footer>
                        <ul role="alert" class="list-disc space-y-1 ps-5 text-sm leading-6">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-slot:footer>
                </x-filament::callout>
            @endif

            @can('create', \App\Models\Document::class)
                <form wire:submit="saveDocuments" class="grid gap-6">
                    <div class="grid gap-2">
                        <label for="lf-doc-type" class="text-sm font-semibold text-gray-950 dark:text-white">Tipo de documento <span class="text-danger-600" aria-hidden="true">*</span></label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="lf-doc-type" wire:model="typeId" required>
                                <option value="">Seleccione un tipo</option>
                                @foreach ($types as $type)
                                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>

                    <div class="grid gap-2">
                        <label for="lf-doc-files" class="text-sm font-semibold text-gray-950 dark:text-white">Archivo{{ $multiple ? 's' : '' }} <span class="text-danger-600" aria-hidden="true">*</span></label>
                        <div class="lf-doc-upload" data-doc-upload>
                            <span class="lf-doc-upload-icon" aria-hidden="true"><x-filament::icon icon="heroicon-o-cloud-arrow-up" class="h-8 w-8" /></span>
                            <strong>Seleccione {{ $multiple ? 'sus documentos' : 'su documento' }} para comenzar</strong>
                            <span class="text-sm text-gray-500 dark:text-gray-400">Haga clic o arrastre {{ $multiple ? 'los archivos' : 'un archivo' }} aquí para cargarlo.</span>
                            <x-filament::badge color="gray">PDF, JPG, PNG o WEBP · Máximo 10 MB</x-filament::badge>
                            <x-filament::input.wrapper>
                                @if ($multiple)
                                    <x-filament::input id="lf-doc-files" type="file" wire:model="files" accept=".pdf,.jpg,.jpeg,.png,.webp" multiple required aria-describedby="lf-doc-files-help" />
                                @else
                                    <x-filament::input id="lf-doc-files" type="file" wire:model="singleFile" accept=".pdf,.jpg,.jpeg,.png,.webp" required aria-describedby="lf-doc-files-help" />
                                @endif
                            </x-filament::input.wrapper>
                            <span wire:loading wire:target="saveDocuments" role="status" class="text-sm text-gray-500 dark:text-gray-400">Procesando archivos…</span>
                        </div>
                        <p id="lf-doc-files-help" class="text-sm leading-6 text-gray-500 dark:text-gray-400">Hasta 20 archivos por carga. El tipo seleccionado aplica a todos los archivos de la carga.</p>
                    </div>

                    <div class="flex justify-end">
                        <x-filament::button type="submit" icon="heroicon-o-arrow-up-tray" wire:loading.attr="disabled" wire:target="saveDocuments">Subir documentos</x-filament::button>
                    </div>
                </form>
            @endcan

            <div class="lf-doc-list" role="list" aria-label="Documentos disponibles">
                @if ($documents->isNotEmpty())
                    <div class="lf-doc-list-head">
                        <span>Archivos adjuntos</span>
                        <span>{{ $documents->total() }} {{ $documents->total() === 1 ? 'documento' : 'documentos' }}</span>
                    </div>
                @endif
                @forelse ($documents as $document)
                    <div wire:key="document-{{ $document->id }}" role="listitem" class="lf-doc-file">
                        <span class="lf-doc-upload-icon lf-doc-file-icon" aria-hidden="true"><x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5" /></span>
                        <div class="lf-doc-file-main min-w-0">
                            <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $document->original_name }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $document->type?->name }} · {{ number_format($document->file_size / 1024, 1, ',', '.') }} KB · {{ $document->created_at?->format('d/m/Y') }}</p>
                        </div>
                        <div class="lf-doc-actions">
                            <x-filament::icon-button wire:click="previewDocument({{ $document->id }})" color="gray" icon="heroicon-o-eye" size="sm" label="Vista previa" tooltip="Vista previa" />
                            <x-filament::icon-button tag="a" href="{{ route('documents.file', [$document, 'download']) }}" color="gray" icon="heroicon-o-arrow-down-tray" size="sm" label="Descargar" tooltip="Descargar" />
                            @can('update', $document)
                                <x-filament::icon-button wire:click="startReplace({{ $document->id }})" color="gray" icon="heroicon-o-arrow-path" size="sm" label="Reemplazar" tooltip="Reemplazar" />
                            @endcan
                            @can('delete', $document)
                                <x-filament::icon-button color="danger" icon="heroicon-o-trash" size="sm" label="Quitar" tooltip="Quitar" wire:click="remove({{ $document->id }})" wire:confirm="¿Quitar este documento?" />
                            @endcan
                        </div>
                        @if ($replacementDocumentId === $document->id)
                            @can('update', $document)
                                <form wire:submit="replace({{ $document->id }})" class="lf-doc-replace">
                                    <label class="grid gap-1 text-sm min-w-0 flex-1">
                                        <span class="font-medium text-gray-950 dark:text-white">Archivo de reemplazo</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input type="file" wire:model="replacement" accept=".pdf,.jpg,.jpeg,.png,.webp" />
                                        </x-filament::input.wrapper>
                                    </label>
                                    <div class="flex items-center gap-2">
                                        <x-filament::button type="submit" color="gray" size="sm" wire:loading.attr="disabled">Guardar</x-filament::button>
                                        <x-filament::button type="button" color="gray" outlined size="sm" wire:click="$set('replacementDocumentId', null)">Cancelar</x-filament::button>
                                    </div>
                                </form>
                            @endcan
                        @endif
                    </div>
                @empty
                    <div class="lf-doc-empty">
                        <p class="text-sm text-gray-500 dark:text-gray-400">Todavía no hay documentos adjuntos.</p>
                    </div>
                @endforelse
            </div>
            {{ $documents->links() }}
        </div>
    </x-filament::section>
    <x-filament::modal :id="'document-preview-'.$this->getId()" width="5xl">
        <x-slot name="heading">Vista previa del documento</x-slot>
        @if ($preview)
            @include('filament.documents.file-preview', ['preview' => $preview])
        @endif
    </x-filament::modal>
</div>

<style>
    .lf-doc { min-width: 0; }
    .lf-doc .lf-doc-upload {
        display: grid; justify-items: center; gap: .75rem; padding: 2rem 1rem; cursor: pointer;
        border: 1px dashed var(--lf-border); border-radius: .75rem; background: transparent; text-align: center;
    }
    .lf-doc .lf-doc-upload:focus-within { border-color: var(--lf-primary); outline: 2px solid color-mix(in srgb, var(--lf-primary) 25%, transparent); outline-offset: 2px; }
    .lf-doc .lf-doc-upload.lf-doc-upload-dragover { border-color: var(--lf-primary); background: color-mix(in srgb, var(--lf-primary) 5%, transparent); }
    .lf-doc .lf-doc-upload > .fi-input-wrp { width: min(100%, 30rem); text-align: left; }
    .lf-doc .lf-doc-upload-icon {
        display: grid; place-items: center; width: 3rem; height: 3rem; flex-shrink: 0;
        border-radius: .75rem; background: color-mix(in srgb, var(--lf-primary) 8%, transparent); color: var(--lf-primary);
    }
    .lf-doc .lf-doc-upload-icon > svg { width: 1.5rem; height: 1.5rem; }
    .lf-doc .lf-doc-list { display: grid; gap: .5rem; }
    .lf-doc .lf-doc-list-head { display:flex; justify-content:space-between; gap:.75rem; font-size:.75rem; color: rgb(113 113 122); padding: 0 .25rem; }
    .lf-doc .lf-doc-file {
        display: flex; flex-wrap: wrap; align-items: center; gap: .75rem;
        padding: .75rem .25rem; border-bottom: 1px solid var(--lf-border); border-radius: 0; background: transparent;
    }
    .lf-doc .lf-doc-file:last-child { border-bottom: 0; }
    .lf-doc .lf-doc-file-main { flex: 1 1 12rem; min-width: 0; }
    .lf-doc .lf-doc-file-icon { width: 2.5rem; height: 2.5rem; border-radius: .625rem; }
    .lf-doc .lf-doc-file-icon > svg { width: 1.25rem; height: 1.25rem; }
    .lf-doc .lf-doc-actions { display: flex; align-items: center; gap: .125rem; margin-left: auto; }
    .lf-doc .lf-doc-actions .fi-icon-btn { color: rgb(82 82 91); }
    .lf-doc .lf-doc-actions .fi-icon-btn:hover { background: color-mix(in srgb, currentColor 8%, transparent); }
    .lf-doc .lf-doc-replace {
        display: flex; flex-wrap: wrap; align-items: end; gap: .75rem;
        flex-basis: 100%; padding-top: .75rem; margin-top: .25rem; border-top: 1px dashed var(--lf-border);
    }
    .lf-doc .lf-doc-empty { padding: .875rem 1rem; border: 1px dashed var(--lf-border); border-radius: .75rem; }
    .dark .lf-doc .lf-doc-upload { border-color: rgb(255 255 255 / 14%); }
    .dark .lf-doc .lf-doc-file { border-color: rgb(255 255 255 / 10%); }
    .dark .lf-doc .lf-doc-upload-icon { background: rgb(255 255 255 / 6%); color: var(--color-primary-400); }
    .dark .lf-doc .lf-doc-list-head, .dark .lf-doc .lf-doc-actions .fi-icon-btn { color: rgb(161 161 170); }
    .dark .lf-doc .lf-doc-empty { border-color: rgb(255 255 255 / 14%); }
</style>

@script
    <script>
        const docRoot = $wire.$el;

        for (const eventName of ['click', 'dragover', 'dragleave', 'drop']) {
            docRoot.addEventListener(eventName, (event) => {
                const container = event.target.closest('[data-doc-upload]');
                if (! container) return;

                const input = container.querySelector('input[type="file"]');
                if (! input || input.disabled) return;

                if (eventName === 'click') {
                    if (event.target !== input) input.click();
                    return;
                }

                if (eventName === 'dragleave') {
                    if (! container.contains(event.relatedTarget)) {
                        container.classList.remove('lf-doc-upload-dragover');
                    }
                    return;
                }

                event.preventDefault();

                if (eventName === 'dragover') {
                    event.dataTransfer.dropEffect = 'copy';
                    container.classList.add('lf-doc-upload-dragover');
                    return;
                }

                container.classList.remove('lf-doc-upload-dragover');
                const files = Array.from(event.dataTransfer.files);
                if (! files.length) return;

                try {
                    const transfer = new DataTransfer();
                    (input.multiple ? files : files.slice(0, 1)).forEach((file) => transfer.items.add(file));
                    input.files = transfer.files;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                } catch {
                    // Navegador sin soporte DataTransfer: use el selector de archivos.
                }
            });
        }
    </script>
@endscript
