<div>
    <x-filament::section heading="Documentos y comprobantes" icon="heroicon-o-document-text">
        <div class="grid gap-3">
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm">
                    <caption class="sr-only">Documentos adjuntos al registro</caption>
                    <thead>
                        <tr class="text-gray-950 dark:text-white">
                            <th scope="col" class="p-3 text-start">Documento</th>
                            <th scope="col" class="p-3 text-start">Tipo</th>
                            <th scope="col" class="p-3 text-start">Tamaño</th>
                            <th scope="col" class="p-3 text-start">Fecha</th>
                            <th scope="col" class="p-3 text-start">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-700 dark:text-gray-300">
                        @forelse ($documents as $document)
                            <tr wire:key="document-{{ $document->id }}">
                                <td class="p-3">{{ $document->original_name }}</td>
                                <td class="p-3">{{ $document->type?->name }}</td>
                                <td class="p-3">{{ number_format($document->file_size / 1024, 1, ',', '.') }} KB</td>
                                <td class="p-3">{{ $document->created_at?->format('d/m/Y') }}</td>
                                <td class="p-3">
                                    <div class="flex flex-wrap gap-2">
                                        <x-filament::button wire:click="previewDocument({{ $document->id }})" color="gray" outlined icon="heroicon-o-eye" size="sm">Vista previa</x-filament::button>
                                        <x-filament::button tag="a" href="{{ route('documents.file', [$document, 'download']) }}" color="gray" outlined icon="heroicon-o-arrow-down-tray" size="sm">Descargar</x-filament::button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-3">No hay documentos disponibles.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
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
