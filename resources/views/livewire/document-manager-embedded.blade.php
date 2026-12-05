<div class="expense-documents-embedded" data-embedded-documents>
    @if (! $readOnly)
        <p>{{ $moduleKey === 'comunidad' ? 'Arrastra o selecciona varios archivos, elige el tipo de cada uno y presiona Subir archivos para guardarlos.' : ($existingOnly ? 'Los nuevos archivos se adjuntan con Guardar cambios. Eliminar o reemplazar un archivo existente se aplica de inmediato.' : 'Las cargas y eliminaciones se guardan inmediatamente, por separado de los cambios del gasto.') }}</p>
    @else
        @include('filament.documents.attachments-heading')
    @endif
    @if ($errors->any())
        <ul role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @if (! $readOnly && ! $existingOnly)
    @can('create', \App\Models\Document::class)
        {{ $this->form }}
    @endcan
    @include('filament.documents.attachments-heading')
    @can('create', \App\Models\Document::class)
        @foreach ($files as $index => $file)
            <div class="expense-document-row" wire:key="pending-file-{{ $index }}-{{ $file->getFilename() }}">
                <label>
                    <span class="fi-sr-only">Tipo de documento *</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model="fileTypes.{{ $index }}" aria-label="Tipo de documento para {{ $file->getClientOriginalName() }}">
                            <option value="">Selecciona un tipo</option>
                            @foreach ($types as $type)
                                <option value="{{ $type->id }}">{{ $type->name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                @include('filament.documents.pending-file', ['file' => $file])
                <div class="expense-document-actions">
                    <x-filament::icon-button color="gray" icon="heroicon-o-eye" label="Visualizar" title="Visualizar" wire:click="previewPending({{ $index }})" />
                    <x-filament::icon-button color="gray" icon="heroicon-o-arrow-down-tray" label="Descargar" title="Descargar" wire:click="downloadPending({{ $index }})" />
                    <x-filament::icon-button color="danger" icon="heroicon-o-trash" label="Eliminar" title="Eliminar" wire:click="removePending({{ $index }})" wire:confirm="¿Eliminar este archivo de la lista?" />
                </div>
            </div>
        @endforeach
        @if (count($files))
            <x-filament::button type="button" wire:click="saveDocuments" wire:loading.attr="disabled" wire:target="saveDocuments,files,incomingFiles">{{ $moduleKey === 'comunidad' ? 'Subir archivos' : 'Guardar documentos' }}</x-filament::button>
            <span wire:loading wire:target="saveDocuments,incomingFiles" role="status">Guardando documentos…</span>
        @endif
    @endcan
    @endif
    <div role="list" aria-label="Archivos adjuntos">
        @forelse ($documents as $document)
            <div class="expense-document-row" wire:key="saved-document-{{ $document->id }}" role="listitem">
                <strong class="expense-document-type" title="{{ $document->type?->name }}">{{ $document->type?->name }}</strong>
                <div class="expense-file-info">
                    @include('filament.documents.file-format', ['mime' => $document->mime_type])
                    <div>
                        <strong title="{{ $document->original_name }}">{{ $document->original_name }}</strong>
                        <small>{{ number_format($document->file_size / 1024, 1, ',', '.') }} KB</small>
                    </div>
                </div>
                <div class="expense-document-actions">
                    <x-filament::icon-button color="gray" icon="heroicon-o-eye" label="Visualizar" title="Visualizar" wire:click="previewDocument({{ $document->id }})" />
                    <x-filament::icon-button tag="a" :href="route('documents.file', [$document, 'download'])" color="gray" icon="heroicon-o-arrow-down-tray" label="Descargar" title="Descargar" />
                    @if (! $readOnly)
                    @can('delete', $document)
                        <x-filament::icon-button color="danger" icon="heroicon-o-trash" label="Eliminar" title="Eliminar" wire:click="remove({{ $document->id }})" wire:confirm="¿Eliminar este documento del gasto?" />
                    @endcan
                    @can('update', $document)
                        <x-filament::icon-button color="gray" icon="heroicon-o-arrow-path" label="Reemplazar" title="Reemplazar" wire:click="beginReplacement({{ $document->id }})" />
                    @endcan
                    @endif
                </div>
            </div>
        @empty
            <p>Todavía no hay documentos adjuntos.</p>
        @endforelse
    </div>
    {{ $documents->links() }}
    <x-filament::modal :id="'document-preview-'.$this->getId()" width="5xl">
        <x-slot name="heading">Vista previa del documento</x-slot>
        @if ($preview)
            @include('filament.documents.file-preview', ['preview' => $preview])
        @endif
    </x-filament::modal>
    @if (! $readOnly)
    <x-filament::modal :id="'document-replacement-'.$this->getId()" width="lg">
        <x-slot name="heading">Reemplazar archivo</x-slot>
        {{ $this->replacementForm }}
        <x-filament::button type="button" wire:click="replaceSelected" wire:loading.attr="disabled" wire:target="replaceSelected,replacement">Reemplazar</x-filament::button>
    </x-filament::modal>
    @endif
</div>
