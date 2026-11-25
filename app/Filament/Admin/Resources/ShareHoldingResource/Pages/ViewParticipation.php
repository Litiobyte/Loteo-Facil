<?php

namespace App\Filament\Admin\Resources\ShareHoldingResource\Pages;

use App\Domain\Documents\Services\DocumentAuthorizationService;
use App\Domain\Owners\Services\ShareContributionService;
use App\Domain\Owners\Services\ShareHoldingService;
use App\Filament\Admin\Resources\ShareContributionResource;
use App\Filament\Admin\Resources\ShareHoldingResource;
use App\Livewire\DocumentManager;
use App\Models\CommunitySetting;
use App\Models\Document;
use App\Models\Documentable;
use App\Models\Propietario;
use App\Models\ShareContribution;
use App\Models\ShareHolding;
use App\Models\ShareMovement;
use App\Models\User;
use App\Support\ChileanNumber;
use Brick\Math\BigDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class ViewParticipation extends Page
{
    protected static string $resource = ShareHoldingResource::class;

    protected string $view = 'filament.shares.participation';

    #[Locked]
    public int $ownerId;

    #[Locked]
    public string $historyTab = 'changes';

    #[Locked]
    public ?string $selectedOperation = null;

    #[Locked]
    public ?int $selectedDocument = null;

    public string $documentOrigin = '';

    public string $documentType = '';

    private ?Propietario $participationOwner = null;

    private ?Collection $operationCache = null;

    private ?Collection $documentCache = null;

    public function mount(int $owner): void
    {
        abort_unless(ShareHoldingResource::canAccess(), 403);
        $this->ownerId = Propietario::query()->findOrFail($owner)->id;
    }

    public function owner(): Propietario
    {
        abort_unless(ShareHoldingResource::canAccess(), 403);

        return $this->participationOwner ??= Propietario::query()->with(['shareHoldings', 'shareContributions'])->findOrFail($this->ownerId);
    }

    public function getTitle(): string
    {
        return $this->owner()->nombre_completo;
    }

    public function getHeading(): string
    {
        return '';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function openingAction(): Action
    {
        return ShareHoldingResource::registrationActions($this->ownerId)[0]->after(fn () => $this->refreshParticipation());
    }

    public function acquireAction(): Action
    {
        return ShareHoldingResource::registrationActions($this->ownerId)[1]->after(fn () => $this->refreshParticipation());
    }

    private function holdingField(): Select
    {
        return Select::make('holding_id')->label('Adquisición de origen')->required()
            ->options(fn (): array => $this->owner()->shareHoldings->mapWithKeys(fn (ShareHolding $holding): array => [
                $holding->id => '#'.$holding->id.' · '.ChileanNumber::format($holding->quantity).' acciones · '.($holding->acquired_at?->format('d/m/Y') ?? 'Fecha desconocida').' · '.$holding->status,
            ])->all())
            ->helperText('Seleccione el registro de origen. Se conserva su equivalencia histórica.');
    }

    private function holding(int $id): ShareHolding
    {
        $this->owner();
        $holding = ShareHolding::query()->where('propietario_id', $this->ownerId)->findOrFail($id);
        abort_unless(auth()->user()->can('view', $holding), 403);

        return $holding;
    }

    public function adjustAction(): Action
    {
        return Action::make('adjust')->label('Ajustar acciones')->color('gray')->requiresConfirmation()
            ->authorize(fn (): bool => ShareHoldingResource::canAccess())
            ->visible(fn (): bool => CommunitySetting::current()->usesShares())
            ->modalDescription('La cantidad es el saldo final de la adquisición seleccionada, no una variación del total del socio.')
            ->schema([$this->holdingField(), ...ShareHoldingResource::operationFields(),
                Select::make('status')->label('Estado')->options(['active' => 'Activa', 'inactive' => 'Inactiva'])->default('active')->required()])
            ->action(function (array $data): void {
                ShareHoldingResource::performOperation(fn () => app(ShareHoldingService::class)->adjust(
                    $this->holding((int) $data['holding_id']), (string) $data['quantity'], $data['status'], $data['operation_key'], $data['reason'], auth()->user()
                ));
                $this->refreshParticipation();
            });
    }

    public function transferAction(): Action
    {
        return Action::make('transfer')->label('Transferir')->color('gray')->requiresConfirmation()
            ->authorize(fn (): bool => ShareHoldingResource::canAccess())
            ->visible(fn (): bool => CommunitySetting::current()->usesShares())
            ->modalDescription('Transfiere acciones de la adquisición seleccionada. No traslada aportes monetarios.')
            ->schema([$this->holdingField(), ShareHoldingResource::ownerField('recipient_id'), ...ShareHoldingResource::operationFields()])
            ->action(function (array $data): void {
                ShareHoldingResource::performOperation(fn () => app(ShareHoldingService::class)->transfer(
                    $this->holding((int) $data['holding_id']), Propietario::query()->findOrFail($data['recipient_id']),
                    (string) $data['quantity'], $data['operation_key'], $data['reason'], auth()->user()
                ));
                $this->refreshParticipation();
            });
    }

    public function correctAction(): Action
    {
        return ShareContributionResource::correctAction()
            ->record(fn (): ?ShareContribution => $this->selectedContribution())
            ->visible(fn (): bool => $this->selectedContribution() !== null && $this->selectedContribution()->type !== 'correction')
            ->after(fn () => $this->refreshParticipation());
    }

    private function selectedContribution(): ?ShareContribution
    {
        $operation = $this->operations()->get($this->selectedOperation);

        return isset($operation['contribution_id'])
            ? ShareContribution::query()->where('propietario_id', $this->ownerId)->findOrFail($operation['contribution_id'])
            : null;
    }

    public function attachDocumentsAction(): Action
    {
        return Action::make('attachDocuments')->label('Adjuntar documento')->icon('heroicon-o-plus')
            ->authorize(fn (): bool => ShareHoldingResource::canAccess() && auth()->user()->can('create', Document::class))
            ->modalHeading('Adjuntar documentos')->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')
            ->fillForm(fn (array $arguments): array => ['target' => $arguments['target'] ?? 'owner'])
            ->schema([
                Select::make('target')->label('Asociar a')->required()->live()
                    ->options(fn (): array => ['owner' => 'Ficha del socio · documento general', ...$this->operations()->mapWithKeys(
                        fn (array $operation): array => [$operation['key'] => $operation['title'].' · '.($operation['date']?->format('d/m/Y') ?? 'Fecha desconocida')]
                    )->all()]),
                Livewire::make(DocumentManager::class, fn (Get $get): array => [
                    'entity' => $this->documentEntity($get('target') ?: 'owner'), 'moduleKey' => 'acciones',
                ])->key(fn (Get $get): string => 'participation-upload-'.$this->ownerId.'-'.($get('target') ?: 'owner')),
            ]);
    }

    private function documentEntity(string $target): Model
    {
        if ($target === 'owner') {
            return $this->owner();
        }
        $operation = $this->operations()->get($target);
        abort_unless($operation, 404);

        return match (true) {
            str_starts_with($target, 'contribution:') => ShareContribution::query()->where('propietario_id', $this->ownerId)->findOrFail($operation['contribution_id']),
            str_starts_with($target, 'movement:') => ShareMovement::query()->whereHas('holding', fn (Builder $query) => $query->where('propietario_id', $this->ownerId))->findOrFail($operation['movement_id']),
            default => ShareHolding::query()->where('propietario_id', $this->ownerId)->findOrFail($operation['holding_id']),
        };
    }

    public function previewDocumentAction(): Action
    {
        return Action::make('previewDocument')->label('Ver')->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')
            ->modalContent(function (array $arguments): View {
                $document = $this->documents()->firstWhere('id', (int) ($arguments['document'] ?? 0));
                abort_unless($document, 404);
                auth()->user()->can('view', $document) || abort(403);

                return view('filament.shares.document-preview', ['document' => $document]);
            });
    }

    public function previewReceiptAction(): Action
    {
        return Action::make('previewReceipt')->label('Ver comprobante')->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')
            ->modalContent(function (array $arguments): View {
                $entry = ShareContribution::query()->where('propietario_id', $this->owner()->id)->findOrFail($arguments['contribution'] ?? 0);
                abort_unless($entry->receipt_path && auth()->user()->can('view', $entry), 403);

                return view('filament.shares.receipt-preview', ['entry' => $entry]);
            });
    }

    public function selectHistory(string $tab): void
    {
        abort_unless(in_array($tab, ['changes', 'payments'], true), 404);
        $this->owner();
        $this->historyTab = $tab;
        $this->selectedOperation = $this->operations()->firstWhere('tab', $tab)['key'] ?? null;
        $this->selectedDocument = null;
    }

    public function selectOperation(string $key): void
    {
        $operation = $this->operations()->get($key);
        abort_unless($operation, 404);
        $this->selectedOperation = $key;
        $this->historyTab = $operation['tab'];
        $this->selectedDocument = null;
    }

    public function selectDocument(int $id): void
    {
        abort_unless($this->operationDocuments($this->documents(), $this->operations()->get($this->selectedOperation))->contains('id', $id), 404);
        $this->selectedDocument = $id;
    }

    public function selectLegacyReceipt(): void
    {
        $operation = $this->operations()->get($this->selectedOperation);
        abort_unless($operation && $operation['receipt'] && $operation['contribution_id'], 404);
        $this->selectedDocument = -$operation['contribution_id'];
    }

    public function refreshParticipation(): void
    {
        $this->participationOwner = null;
        $this->operationCache = null;
        $this->documentCache = null;
        $this->owner();
        $this->selectedOperation = null;
        $this->selectedDocument = null;
    }

    #[On('participation-documents-updated')]
    public function refreshDocuments(): void
    {
        $this->owner();
        $this->documentCache = null;
    }

    /** Presentation-only read model; all balances and mutations remain in domain services. */
    public function operations(): Collection
    {
        return $this->operationCache ??= $this->loadOperations();
    }

    private function loadOperations(): Collection
    {
        $owner = $this->owner();
        $movements = ShareMovement::query()->with('holding')->whereHas('holding', fn (Builder $query) => $query->where('propietario_id', $this->ownerId))->latest('id')->get();
        $actors = User::query()->whereIn('id', $movements->pluck('created_by')->merge($owner->shareContributions->pluck('created_by')))->pluck('name', 'id');
        $counterparties = ShareHolding::query()->with('propietario')->whereIn('id', $movements->pluck('counterparty_holding_id')
            ->merge($movements->map(fn (ShareMovement $movement): mixed => $movement->type === 'transfer' ? ($movement->context['request']['holding'] ?? null) : null))->filter())->get()->keyBy('id');
        $rows = collect();
        foreach ($movements as $movement) {
            $contribution = $owner->shareContributions->first(fn (ShareContribution $entry): bool => $movement->operation_key === 'contribution:'.hash('sha256', $entry->operation_key));
            $coveredOpening = in_array($movement->type, ['acquire', 'historical_opening'], true)
                ? $owner->shareContributions->first(fn (ShareContribution $entry): bool => $entry->type === 'opening'
                    && collect($entry->context['holdings'] ?? [])->contains('id', $movement->share_holding_id))
                : null;
            $linkedContribution = $contribution ?? $coveredOpening;
            $counterpartyId = $movement->counterparty_holding_id ?? ($movement->type === 'transfer' ? ($movement->context['request']['holding'] ?? null) : null);
            $counterparty = $counterparties->get($counterpartyId);
            $key = 'movement:'.$movement->id;
            $rows->put($key, [
                'key' => $key, 'tab' => 'changes', 'movement_id' => $movement->id,
                'contribution_id' => $linkedContribution?->id, 'holding_id' => $movement->share_holding_id,
                'title' => match ($movement->type) {
                    'acquire' => 'Adquisición', 'historical_opening' => 'Saldo histórico',
                    'adjust' => 'Ajuste de acciones', 'transfer' => 'Transferencia recibida',
                    'transfer_out' => 'Transferencia enviada', default => $movement->type,
                },
                'date' => in_array($movement->type, ['acquire', 'historical_opening'], true)
                    ? $movement->holding->acquired_at : $movement->created_at,
                'delta' => (string) BigDecimal::of($movement->quantity_after)->minus($movement->quantity_before),
                'before' => $movement->quantity_before, 'after' => $movement->quantity_after,
                'amount' => $contribution?->amount, 'amount_label' => $coveredOpening && ! $contribution
                    ? 'Incluido en saldo histórico AP-'.$coveredOpening->id
                    : (in_array($movement->type, ['acquire', 'historical_opening'], true) ? 'No informado' : 'No aplica'),
                'surface' => $movement->context['square_meters_per_share'] ?? null,
                'reason' => $movement->reason, 'actor' => $movement->created_by, 'actor_name' => $actors->get($movement->created_by), 'created_at' => $movement->created_at,
                'context' => $movement->context, 'counterparty' => $counterpartyId,
                'counterparty_name' => $counterparty?->propietario?->nombre_completo,
                'status_before' => $movement->context['status_before'] ?? null, 'status_after' => $movement->context['status_after'] ?? null,
                'corrects' => null, 'receipt' => $linkedContribution?->receipt_path,
            ]);
        }
        foreach ($owner->shareContributions->sortByDesc('id') as $entry) {
            $directMovement = $movements->firstWhere('operation_key', 'contribution:'.hash('sha256', $entry->operation_key));
            $movement = $directMovement ? $rows->get('movement:'.$directMovement->id) : null;
            $key = 'contribution:'.$entry->id;
            $rows->put($key, [
                'key' => $key, 'tab' => 'payments', 'movement_id' => $movement['movement_id'] ?? null,
                'contribution_id' => $entry->id, 'holding_id' => $entry->share_holding_id,
                'title' => ShareContributionResource::typeLabel($entry->type), 'date' => $entry->reference_date,
                'delta' => $entry->share_holding_id ? ($movement['delta'] ?? null) : null,
                'before' => $entry->share_holding_id ? ($movement['before'] ?? null) : null, 'after' => $entry->share_holding_id ? ($movement['after'] ?? null) : null,
                'amount' => $entry->amount, 'amount_label' => 'No informado', 'surface' => $movement['surface'] ?? null,
                'reason' => $entry->notes, 'actor' => $entry->created_by, 'actor_name' => $actors->get($entry->created_by), 'created_at' => $entry->created_at,
                'context' => $entry->context, 'counterparty' => null, 'counterparty_name' => null, 'status_before' => null, 'status_after' => null,
                'corrects' => $entry->corrects_contribution_id, 'receipt' => $entry->receipt_path,
            ]);
        }
        foreach ($owner->shareHoldings->whereNotIn('id', $movements->pluck('share_holding_id')) as $holding) {
            $opening = $owner->shareContributions->first(fn (ShareContribution $entry): bool => $entry->type === 'opening'
                && collect($entry->context['holdings'] ?? [])->contains('id', $holding->id));
            $key = 'holding:'.$holding->id;
            $rows->put($key, [
                'key' => $key, 'tab' => 'changes', 'holding_id' => $holding->id, 'contribution_id' => $opening?->id,
                'title' => 'Adquisición histórica sin movimiento', 'date' => $holding->acquired_at,
                'delta' => null, 'before' => null, 'after' => $holding->quantity, 'amount' => null,
                'amount_label' => $opening ? 'Incluido en saldo histórico AP-'.$opening->id : 'No informado',
                'surface' => $holding->square_meters_per_share, 'reason' => $holding->notes,
                'actor' => null, 'actor_name' => null, 'created_at' => $holding->created_at, 'context' => [], 'counterparty' => null, 'counterparty_name' => null,
                'status_before' => null, 'status_after' => $holding->status, 'corrects' => null, 'receipt' => $opening?->receipt_path,
            ]);
        }

        return $rows;
    }

    public function documents(): Collection
    {
        return $this->documentCache ??= $this->loadDocuments();
    }

    private function loadDocuments(): Collection
    {
        $owner = $this->owner();
        $holdings = $owner->shareHoldings->pluck('id');
        $links = Documentable::query()->where(function (Builder $query) use ($holdings, $owner): void {
            $query->where(fn (Builder $query) => $query->where('documentable_type', $owner->getMorphClass())->where('documentable_id', $this->ownerId))
                ->orWhere(fn (Builder $query) => $query->where('documentable_type', (new ShareHolding)->getMorphClass())->whereIn('documentable_id', $holdings))
                ->orWhere(fn (Builder $query) => $query->where('documentable_type', (new ShareContribution)->getMorphClass())->whereIn('documentable_id', $owner->shareContributions->pluck('id')))
                ->orWhere(fn (Builder $query) => $query->where('documentable_type', (new ShareMovement)->getMorphClass())->whereIn('documentable_id',
                    ShareMovement::query()->whereIn('share_holding_id', $holdings)->select('id')));
        })->select('document_id');

        return app(DocumentAuthorizationService::class)->visibleQuery(auth()->user())->with(['type', 'links'])->whereIn('id', $links)->latest()->get();
    }

    private function operationDocuments(Collection $documents, ?array $operation): Collection
    {
        if (! $operation) {
            return collect();
        }

        return $documents->filter(fn (Document $document): bool => $document->links->contains(fn (Documentable $link): bool => ($link->documentable_type === (new ShareMovement)->getMorphClass() && $link->documentable_id === ($operation['movement_id'] ?? null))
            || ($link->documentable_type === (new ShareContribution)->getMorphClass() && $link->documentable_id === ($operation['contribution_id'] ?? null))
            || ($link->documentable_type === (new ShareHolding)->getMorphClass() && $link->documentable_id === ($operation['holding_id'] ?? null))));
    }

    protected function getViewData(): array
    {
        $owner = $this->owner();
        $totals = $owner->shareTotals();
        $summary = app(ShareContributionService::class)->summary($owner);
        $operations = $this->operations();
        $history = $operations->where('tab', $this->historyTab);
        $selected = $history->get($this->selectedOperation) ?? $history->first();
        $this->selectedOperation = $selected['key'] ?? null;
        $documents = $this->documents();
        $operationDocuments = $this->operationDocuments($documents, $selected);
        $legacySelected = $selected && $selected['receipt'] && $this->selectedDocument === -($selected['contribution_id'] ?? 0);
        $preview = $legacySelected ? null : ($operationDocuments->firstWhere('id', $this->selectedDocument) ?? $operationDocuments->first());
        $this->selectedDocument = $legacySelected ? $this->selectedDocument : $preview?->id;
        $generalIds = $documents->filter(fn (Document $document): bool => $document->links->contains(fn (Documentable $link): bool => $link->documentable_type === $owner->getMorphClass() && $link->documentable_id === $this->ownerId))->pluck('id');
        $filteredDocuments = $documents->filter(fn (Document $document): bool => ($this->documentType === '' || (string) $document->document_type_id === $this->documentType)
            && ($this->documentOrigin === '' || ($this->documentOrigin === 'general' ? $generalIds->contains($document->id) : ! $generalIds->contains($document->id))));
        $legacyReceipts = $owner->shareContributions->whereNotNull('receipt_path');
        $filteredLegacyReceipts = $this->documentOrigin !== 'general' && in_array($this->documentType, ['', 'legacy'], true) ? $legacyReceipts : collect();
        $lastDate = $operations->where('tab', 'changes')->whereIn('title', ['Adquisición', 'Saldo histórico', 'Adquisición histórica sin movimiento'])->max('date');

        return compact('owner', 'totals', 'summary', 'operations', 'history', 'selected', 'documents', 'operationDocuments', 'preview', 'generalIds', 'filteredDocuments', 'lastDate', 'legacyReceipts', 'filteredLegacyReceipts');
    }
}
