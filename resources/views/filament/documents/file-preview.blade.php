<div class="expense-file-preview">
    <div class="expense-file-info">
        @include('filament.documents.file-format', ['mime' => $preview['mime']])
        <div>
            <strong>{{ $preview['name'] }}</strong>
            <small>{{ number_format($preview['size'] / 1024, 1, ',', '.') }} KB · {{ $preview['mime'] }}</small>
        </div>
    </div>
    @if ($preview['mime'] === 'application/pdf')
        <iframe src="{{ $preview['previewUrl'] }}" title="Vista previa de {{ $preview['name'] }}" style="width: 100%; height: 65vh; border: 0;"></iframe>
    @elseif (in_array($preview['mime'], ['image/jpeg', 'image/png', 'image/webp'], true))
        <img src="{{ $preview['previewUrl'] }}" alt="{{ $preview['name'] }}" style="width: 100%; max-height: 65vh; object-fit: contain;" />
    @else
        <p>Este formato no tiene vista previa integrada. Descarga el archivo para abrirlo en una aplicación compatible.</p>
    @endif
    @if ($preview['downloadUrl'])
        <x-filament::button tag="a" :href="$preview['downloadUrl']" icon="heroicon-o-arrow-down-tray">Descargar</x-filament::button>
    @endif
</div>
