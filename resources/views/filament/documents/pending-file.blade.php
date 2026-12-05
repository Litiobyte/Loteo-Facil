@if ($file)
    <div class="expense-file-info">
        @include('filament.documents.file-format', ['mime' => $file->getMimeType()])
        <div>
            <strong title="{{ $file->getClientOriginalName() }}">{{ $file->getClientOriginalName() }}</strong>
            <small>{{ number_format($file->getSize() / 1024, 1, ',', '.') }} KB · Pendiente de guardar</small>
        </div>
    </div>
@endif
