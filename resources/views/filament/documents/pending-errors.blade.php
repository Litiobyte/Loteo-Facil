@php
    $documentErrors = collect($getLivewire()->getErrorBag()->getMessages())
        ->filter(fn ($messages, $key) => str_starts_with($key, 'data.attachments') || str_starts_with($key, 'data.incomingAttachments'))
        ->flatten();
@endphp
@if ($documentErrors->isNotEmpty())
    <x-filament::callout color="danger" heading="Revisa los archivos pendientes">
        <ul role="alert">
            @foreach ($documentErrors as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </x-filament::callout>
@endif
