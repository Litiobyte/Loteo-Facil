<div>
    @if (strtolower(pathinfo($entry->receipt_path, PATHINFO_EXTENSION)) === 'pdf')
        <iframe src="{{ route('participations.receipt', [$entry, 'preview']) }}" title="Comprobante original AP-{{ $entry->id }}" style="width:100%;height:65vh;border:0"></iframe>
    @else
        <img src="{{ route('participations.receipt', [$entry, 'preview']) }}" alt="Comprobante original AP-{{ $entry->id }}" style="max-width:100%;max-height:70vh;object-fit:contain;margin:auto">
    @endif
    <x-filament::button tag="a" :href="route('participations.receipt', [$entry, 'download'])" color="gray" icon="heroicon-o-arrow-down-tray">Descargar</x-filament::button>
</div>
