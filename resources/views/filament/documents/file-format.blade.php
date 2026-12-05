@php
    $format = match (true) {
        $mime === 'application/pdf' => 'PDF',
        in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) => 'Imagen',
        str_contains($mime, 'spreadsheet'), str_contains($mime, 'excel') => 'Excel',
        str_contains($mime, 'word'), $mime === 'application/msword' => 'Word',
        default => 'Archivo',
    };
@endphp
<span class="expense-file-format">
    <x-filament::icon :icon="$format === 'Imagen' ? 'heroicon-o-photo' : 'heroicon-o-document-text'" class="expense-file-icon" />
    <span>{{ $format }}</span>
</span>
