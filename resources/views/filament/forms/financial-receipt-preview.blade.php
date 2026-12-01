@if ($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile)
    @php
        $mimeType = $file->getMimeType();
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'financial-receipts.preview',
            now()->addMinutes(15),
            ['filename' => $file->getFilename(), 'user' => auth()->id()],
        );
    @endphp

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5">
        @if ($mimeType === 'application/pdf')
            <iframe title="Vista previa del comprobante PDF" src="{{ $url }}" class="h-40 w-full" loading="lazy"></iframe>
        @elseif (in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true))
            <img src="{{ $url }}" alt="Vista previa del comprobante" class="h-40 w-full object-contain" />
        @endif
    </div>
@endif
