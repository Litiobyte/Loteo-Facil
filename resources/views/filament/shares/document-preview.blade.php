<div class="participation-document-preview">
    @if (str_starts_with($document->mime_type, 'image/'))
        <img src="{{ route('documents.file', [$document, 'preview']) }}" alt="{{ $document->original_name }}" style="max-width:100%;max-height:70vh;object-fit:contain;margin:auto">
    @elseif ($document->mime_type === 'application/pdf')
        <iframe src="{{ route('documents.file', [$document, 'preview']) }}" title="Vista previa de {{ $document->original_name }}" style="width:100%;height:65vh;border:0"></iframe>
    @else
        <p>Vista previa no disponible para este formato.</p>
    @endif
    <x-filament::button tag="a" :href="route('documents.file', [$document, 'download'])" color="gray" icon="heroicon-o-arrow-down-tray">Descargar</x-filament::button>
</div>
