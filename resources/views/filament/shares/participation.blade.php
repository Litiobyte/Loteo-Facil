<x-filament-panels::page>
    <div class="participation-sheet">
        <header class="ps-header">
            <div>
                <a class="ps-back" href="{{ \App\Filament\Admin\Resources\ShareHoldingResource::getUrl() }}">← Participaciones</a>
                <h1>{{ $owner->nombre_completo }}</h1>
                <p>RUT: {{ $owner->rut }} · Ficha consolidada del socio</p>
            </div>
            <div class="ps-actions">
                {{ $this->adjustAction }}
                {{ $this->transferAction }}
                {{ $this->openingAction }}
                {{ $this->acquireAction }}
            </div>
        </header>

        <div class="ps-stats" id="participacion-actual">
            <article><label>Acciones vigentes</label><strong>{{ \App\Support\ChileanNumber::format($totals['quantity']) }}</strong><small>Participación actual</small></article>
            <article><label>Superficie equivalente</label><strong>{{ \App\Support\ChileanNumber::formatHectares($totals['square_meters']) }}</strong><small>No implica asignación de un lote</small></article>
            <article><label>Total aportado</label><strong>{{ $owner->shareContributions->isEmpty() ? 'No informado' : '$'.\App\Support\ChileanNumber::format($summary['recorded_amount']) }}</strong><small>{{ $summary['has_unknown_history'] ? 'Historial desconocido / parcial' : 'Importes registrados, no saldo de caja' }}</small></article>
            <article><label>Última adquisición</label><strong>{{ $lastDate?->format('d/m/Y') ?? 'Desconocida' }}</strong><small>Fecha de referencia conocida</small></article>
        </div>

        <section class="ps-panel" aria-labelledby="participation-history-title">
            <div class="ps-toolbar"><div><h2 id="participation-history-title">Historial de participaciones</h2><small>Selecciona una operación para consultar su detalle y documentos.</small></div></div>
            <div class="ps-history-layout">
                <div class="ps-history-left">
                    <div class="ps-tabs" role="tablist" aria-label="Historial">
                        <button id="historial-cambios" type="button" role="tab" aria-selected="{{ $this->historyTab === 'changes' ? 'true' : 'false' }}" aria-controls="participation-history-list" wire:click="selectHistory('changes')">Cambios de acciones <span>{{ $operations->where('tab', 'changes')->count() }}</span></button>
                        <button id="historial-aportes" type="button" role="tab" aria-selected="{{ $this->historyTab === 'payments' ? 'true' : 'false' }}" aria-controls="participation-history-list" wire:click="selectHistory('payments')">Aportes y movimientos <span>{{ $operations->where('tab', 'payments')->count() }}</span></button>
                    </div>
                    <div class="ps-history-list" id="participation-history-list" role="tabpanel" aria-label="{{ $this->historyTab === 'changes' ? 'Cambios de acciones' : 'Aportes y movimientos' }}">
                        @forelse ($history as $operation)
                            <button type="button" class="ps-history-row {{ $selected['key'] === $operation['key'] ? 'chosen' : '' }}" wire:key="operation-{{ $operation['key'] }}" wire:click="selectOperation('{{ $operation['key'] }}')" aria-pressed="{{ $selected['key'] === $operation['key'] ? 'true' : 'false' }}">
                                <span class="ps-event-icon" aria-hidden="true">{{ str_contains($operation['title'], 'Transferencia') ? '⇄' : '+' }}</span>
                                <span class="ps-event-text"><strong>{{ $operation['title'] }}</strong><small>{{ $operation['date']?->format('d/m/Y') ?? 'Fecha desconocida' }} · {{ isset($operation['contribution_id']) && $operation['tab'] === 'payments' ? 'AP-'.$operation['contribution_id'] : (isset($operation['movement_id']) ? 'OP-'.$operation['movement_id'] : 'ADQ-'.$operation['holding_id']) }}</small></span>
                                <span class="ps-event-amount">{{ $operation['tab'] === 'changes' ? ($operation['delta'] === null ? 'Sin variación conocida' : \App\Support\ChileanNumber::format($operation['delta']).' acc.') : '$'.\App\Support\ChileanNumber::format($operation['amount']) }} <span aria-hidden="true">›</span></span>
                            </button>
                        @empty
                            <p class="ps-empty">Sin registros en este historial.</p>
                        @endforelse
                    </div>
                    <div class="ps-history-foot"><small>{{ $history->count() }} registros</small><small>Selecciona un registro</small></div>
                </div>
                <div class="ps-detail" id="operation-detail" aria-live="polite">
                    @if ($selected)
                        <div wire:key="detail-{{ $selected['key'] }}">
                            <div class="ps-detail-title">
                                <div><small>DETALLE DE OPERACIÓN · {{ isset($selected['contribution_id']) && $selected['tab'] === 'payments' ? 'AP-'.$selected['contribution_id'] : (isset($selected['movement_id']) ? 'OP-'.$selected['movement_id'] : 'ADQ-'.$selected['holding_id']) }}</small><h2>{{ $selected['title'] }}</h2></div>
                                <div class="ps-actions"><x-filament::badge color="gray">Registrado</x-filament::badge>{{ $this->correctAction }}</div>
                            </div>
                            <dl class="ps-fields">
                                <div><dt>Fecha de referencia</dt><dd>{{ $selected['date']?->format('d/m/Y') ?? 'Desconocida' }}</dd></div>
                                <div><dt>Variación de acciones</dt><dd>{{ \App\Support\ChileanNumber::format($selected['delta']) ?? 'No aplica' }}</dd></div>
                                <div><dt>Importe del socio (CLP)</dt><dd>{{ $selected['amount'] === null ? $selected['amount_label'] : '$'.\App\Support\ChileanNumber::format($selected['amount']) }}</dd></div>
                                <div><dt>Superficie por acción</dt><dd>{{ $selected['surface'] === null ? (! empty($selected['context']['holdings']) ? 'Según desglose de adquisiciones' : 'No informada') : \App\Support\ChileanNumber::format($selected['surface']).' m²' }}</dd></div>
                                @if ($selected['before'] !== null || $selected['after'] !== null)
                                    <div><dt>Acciones antes / después</dt><dd>{{ \App\Support\ChileanNumber::format($selected['before']) ?? 'Desconocidas' }} → {{ \App\Support\ChileanNumber::format($selected['after']) ?? 'Desconocidas' }}</dd></div>
                                @endif
                                @if ($selected['holding_id'])
                                    <div><dt>Adquisición de origen</dt><dd>#{{ $selected['holding_id'] }}</dd></div>
                                @endif
                                @if ($selected['status_before'] || $selected['status_after'])
                                    <div><dt>Estado antes / después</dt><dd>{{ $selected['status_before'] ?? 'No aplica' }} → {{ $selected['status_after'] ?? 'No informado' }}</dd></div>
                                @endif
                                @if ($selected['counterparty'])
                                    <div><dt>Contraparte</dt><dd>{{ $selected['counterparty_name'] ?? 'Socio no informado' }} · adquisición #{{ $selected['counterparty'] }}</dd></div>
                                @endif
                                @if ($selected['corrects'])
                                    <div><dt>Corrige aporte</dt><dd><button class="ps-link" wire:click="selectOperation('contribution:{{ $selected['corrects'] }}')">AP-{{ $selected['corrects'] }}</button></dd></div>
                                @endif
                                @if (isset($selected['context']['amount_before']))
                                    <div><dt>Importe anterior / corregido</dt><dd>${{ \App\Support\ChileanNumber::format($selected['context']['amount_before']) }} → ${{ \App\Support\ChileanNumber::format($selected['context']['amount_after']) }}</dd></div>
                                @endif
                                <div><dt>Registrado por</dt><dd>{{ $selected['actor_name'] ?? 'No informado' }}</dd></div>
                                <div><dt>Fecha de registro</dt><dd>{{ $selected['created_at']?->format('d/m/Y H:i') ?? 'Desconocida' }}</dd></div>
                            </dl>
                            @if (! empty($selected['context']['holdings']))
                                <div class="ps-detail-note"><small>Adquisiciones incluidas en el saldo histórico</small>
                                    @foreach ($selected['context']['holdings'] as $snapshot)
                                        <p>#{{ $snapshot['id'] }} · {{ \App\Support\ChileanNumber::format($snapshot['quantity']) }} acciones · {{ \App\Support\ChileanNumber::format($snapshot['square_meters_per_share']) }} m²/acción · {{ $snapshot['status'] }}</p>
                                    @endforeach
                                </div>
                            @endif
                            <div class="ps-detail-note"><small>Observaciones / motivo</small><p>{{ $selected['reason'] ?: 'Sin observaciones' }}</p></div>
                            <div class="ps-attachments">
                                <div class="ps-attachment-header"><strong>Documentos de la operación</strong>{{ ($this->attachDocumentsAction)(['target' => $selected['key']]) }}</div>
                                @forelse ($operationDocuments as $document)
                                    <div class="ps-attachment {{ $preview?->id === $document->id ? 'selected' : '' }}" wire:key="attachment-{{ $selected['key'] }}-{{ $document->id }}">
                                        <button class="ps-link ps-document-name" wire:click="selectDocument({{ $document->id }})">{{ $document->original_name }}</button>
                                        <button class="ps-link" wire:click="mountAction('previewDocument', { document: {{ $document->id }} })">Ver</button>
                                        <a class="ps-link" href="{{ route('documents.file', [$document, 'download']) }}">Descargar</a>
                                    </div>
                                @empty
                                    <small>No hay documentos asociados.</small>
                                @endforelse
                                @if ($selected['receipt'])
                                    <div class="ps-attachment"><button class="ps-link ps-document-name" wire:click="selectLegacyReceipt">Comprobante original del aporte</button><button class="ps-link" wire:click="mountAction('previewReceipt', { contribution: {{ $selected['contribution_id'] }} })">Ver</button><a class="ps-link" href="{{ route('participations.receipt', [$selected['contribution_id'], 'download']) }}">Descargar</a></div>
                                @endif
                                @if ($preview)
                                    <div class="ps-viewer" x-data="{ zoom: false }" wire:key="preview-{{ $selected['key'] }}-{{ $preview->id }}-{{ md5($preview->file_path) }}">
                                        <div class="ps-viewer-toolbar"><strong>{{ $preview->original_name }}</strong><div class="ps-actions">
                                            @if (str_starts_with($preview->mime_type, 'image/'))<button class="ps-link" type="button" @click="zoom = !zoom">Zoom</button>@endif
                                            <button class="ps-link" wire:click="mountAction('previewDocument', { document: {{ $preview->id }} })">Ampliar</button>
                                            <a class="ps-link" href="{{ route('documents.file', [$preview, 'download']) }}">Descargar</a>
                                        </div></div>
                                        <div class="ps-viewer-canvas" :class="{ 'zoomed': zoom }">
                                            @if (str_starts_with($preview->mime_type, 'image/'))
                                                <img src="{{ route('documents.file', [$preview, 'preview']) }}" alt="{{ $preview->original_name }}">
                                            @elseif ($preview->mime_type === 'application/pdf')
                                                <iframe src="{{ route('documents.file', [$preview, 'preview']) }}" title="Vista previa de {{ $preview->original_name }}"></iframe>
                                            @else
                                                <p>Vista previa no disponible. Utiliza Descargar.</p>
                                            @endif
                                        </div>
                                        <small class="ps-viewer-hint">Si el navegador no permite visualizar el archivo, utiliza Descargar.</small>
                                    </div>
                                @elseif ($selected['receipt'])
                                    <div class="ps-viewer"><div class="ps-viewer-toolbar"><strong>Comprobante original del aporte</strong><button class="ps-link" wire:click="mountAction('previewReceipt', { contribution: {{ $selected['contribution_id'] }} })">Ampliar</button></div><div class="ps-viewer-canvas">
                                        @if (strtolower(pathinfo($selected['receipt'], PATHINFO_EXTENSION)) === 'pdf')
                                            <iframe src="{{ route('participations.receipt', [$selected['contribution_id'], 'preview']) }}" title="Comprobante original del aporte"></iframe>
                                        @else
                                            <img src="{{ route('participations.receipt', [$selected['contribution_id'], 'preview']) }}" alt="Comprobante original del aporte">
                                        @endif
                                    </div></div>
                                @endif
                            </div>
                        </div>
                    @else
                        <p class="ps-empty">Selecciona una operación para consultar su detalle.</p>
                    @endif
                </div>
            </div>
        </section>

        <section class="ps-panel" aria-labelledby="participation-documents-title">
            <div class="ps-toolbar"><div><h2 id="participation-documents-title">Documentos y comprobantes</h2><small>Certificados, escrituras, registro de acciones y archivos vinculados a todas las operaciones.</small></div>{{ $this->attachDocumentsAction }}</div>
            <div class="ps-toolbar ps-document-filters">
                <small>{{ $documents->count() + $legacyReceipts->count() }} documentos · {{ $generalIds->count() }} generales · {{ $documents->count() - $generalIds->count() + $legacyReceipts->count() }} de operaciones</small>
                <div class="ps-actions">
                    <label><span class="ps-sr-only">Origen del documento</span><select wire:model.live="documentOrigin"><option value="">Todos los orígenes</option value="general">Ficha del socio</option value="operations">Operaciones</option></select></label>
                    <label><span class="ps-sr-only">Tipo de documento</span><select wire:model.live="documentType"><option value="">Todos los tipos</option>@foreach ($documents->pluck('type')->filter()->unique('id') as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach @if ($legacyReceipts->isNotEmpty())<option value="legacy">Comprobante original (legado)</option>@endif</select></label>
                </div>
            </div>
            <div class="ps-document-list">
                <div class="ps-document-row ps-document-head"><span>Documento / tipo</span><span>Vinculado a</span><span>Fecha</span><span></span></div>
                @forelse ($filteredDocuments as $document)
                    <div class="ps-document-row" wire:key="consolidated-document-{{ $document->id }}">
                        <div><strong class="ps-document-name">{{ $document->original_name }}</strong><small>{{ $document->type?->name }}</small></div>
                        <div>
                            @foreach ($document->links as $link)
                                @if ($link->documentable_type === $owner->getMorphClass() && $link->documentable_id === $owner->id)
                                    <small>Ficha del socio</small>
                                @else
                                    @php($linkedOperation = $operations->first(fn ($operation) => ($link->documentable_type === (new \App\Models\ShareMovement)->getMorphClass() && ($operation['movement_id'] ?? null) === $link->documentable_id) || ($link->documentable_type === (new \App\Models\ShareContribution)->getMorphClass() && ($operation['contribution_id'] ?? null) === $link->documentable_id) || ($link->documentable_type === (new \App\Models\ShareHolding)->getMorphClass() && ($operation['holding_id'] ?? null) === $link->documentable_id)))
                                    @if ($linkedOperation)<button class="ps-link" wire:click="selectOperation('{{ $linkedOperation['key'] }}')">{{ $linkedOperation['title'] }} · #{{ $link->documentable_id }}</button>@endif
                                @endif
                            @endforeach
                        </div>
                        <small>{{ ($document->document_date ?? $document->created_at)?->format('d/m/Y') }}</small>
                        <div class="ps-actions"><button class="ps-link" wire:click="mountAction('previewDocument', { document: {{ $document->id }} })">Ver</button><a class="ps-link" href="{{ route('documents.file', [$document, 'download']) }}">Descargar</a></div>
                    </div>
                @empty
                    @if ($filteredLegacyReceipts->isEmpty())<p class="ps-empty">No hay documentos en esta categoría.</p>@endif
                @endforelse
                    @foreach ($filteredLegacyReceipts as $receipt)
                        <div class="ps-document-row" wire:key="legacy-receipt-{{ $receipt->id }}"><div><strong>Comprobante original AP-{{ $receipt->id }}</strong><small>Comprobante de aporte</small></div><button class="ps-link" wire:click="selectOperation('contribution:{{ $receipt->id }}')">Aporte AP-{{ $receipt->id }}</button><small>{{ $receipt->created_at?->format('d/m/Y') }}</small><div class="ps-actions"><button class="ps-link" wire:click="mountAction('previewReceipt', { contribution: {{ $receipt->id }} })">Ver</button><a class="ps-link" href="{{ route('participations.receipt', [$receipt, 'download']) }}">Descargar</a></div></div>
                    @endforeach
            </div>
        </section>
        <p class="ps-footnote">Los aportes no representan saldo de caja ni modifican gastos comunes. Las correcciones se registran como diferencias auditadas. Las transferencias no trasladan automáticamente el historial monetario.</p>
    </div>
    @include('filament.shares.participation-styles')
</x-filament-panels::page>
