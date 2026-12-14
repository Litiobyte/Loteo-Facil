<?php

namespace App\Filament\Admin\Resources\ExpenseResource\Pages;

use App\Domain\Documents\Services\DocumentService;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Imports\Services\FinancialExpenseImportService;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Forms\FinancialReceipt;
use App\Models\DocumentType;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Facades\FilamentView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditExpense extends EditRecord
{
    protected static string $resource = ExpenseResource::class;

    #[Locked]
    public int $documentRevision = 0;

    private bool $recordSaved = false;

    private array $pendingAttachments = [];

    protected function getHeaderActions(): array
    {
        return [
            ExpenseResource::reverseDistributionAction()
                ->after(fn () => $this->refreshFormData(['status', 'funded_amount', 'notes'])),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            ...parent::getFormActions(),
            DeleteAction::make()
                ->authorize(fn (Model $record): bool => ExpenseResource::canDelete($record->fresh()))
                ->visible(fn (Model $record): bool => ExpenseResource::canDelete($record->fresh()))
                ->extraAttributes(['class' => 'expense-delete-action'])
                ->requiresConfirmation(),
        ];
    }

    protected function authorizeAccess(): void
    {
        $record = $this->getRecord();
        abort_unless(ExpenseResource::canView($record) && in_array($record->status, [
            ExpenseStatus::Registered, ExpenseStatus::Distributed,
        ], true), 403);
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->visible(fn (): bool => ExpenseResource::canEdit($this->getRecord()));
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->getRecord()->status === ExpenseStatus::Registered) {
            if (! ExpenseResource::isManualDistribution($data['distribution_type'] ?? null)) {
                $data['manual_distribution'] = null;
            }

            ExpenseResource::assertManualDistributionTotal($data);
        }

        $this->pendingAttachments = $data['attachments'] ?? [];
        unset($data['status'], $data['funded_amount'], $data['attachments']);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->recordSaved = true;
    }

    protected function getRedirectUrl(): string
    {
        return ExpenseResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    #[Exposed]
    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        $this->recordSaved = false;
        $this->pendingAttachments = [];
        parent::save(shouldRedirect: false, shouldSendSavedNotification: false);
        if (! $this->recordSaved) {
            return;
        }

        foreach ($this->pendingAttachments as $key => $attachment) {
            try {
                $file = FinancialReceipt::previewFile($attachment['file'] ?? null);
                if (! $file) {
                    throw ValidationException::withMessages(['file' => 'Selecciona el archivo nuevamente.']);
                }
                app(DocumentService::class)->upload(
                    auth()->user(), $this->getRecord(), DocumentType::query()->findOrFail($attachment['document_type_id']), $file,
                );
                unset($this->data['attachments'][$key]);
                $this->documentRevision++;
            } catch (\Throwable $exception) {
                $message = 'No se pudo adjuntar el archivo. Reintenta guardar; los archivos ya guardados no se duplicarán.';
                if ($exception instanceof ValidationException) {
                    $message = implode(' ', $exception->validator->errors()->all());
                } else {
                    report($exception);
                }
                $this->addError("data.attachments.{$key}.file", $message);
                Notification::make()->warning()->title('Gasto guardado; documentos pendientes')
                    ->body($message)->persistent()->send();

                return;
            }
        }
        $this->rememberData();
        if ($shouldSendSavedNotification) {
            $this->getSavedNotification()?->send();
        }
        if ($shouldRedirect && ($url = $this->getRedirectUrl())) {
            $this->redirect($url, navigate: FilamentView::hasSpaMode($url));
        }
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->refresh();
        abort_unless(ExpenseResource::canEdit($record), 403);
        unset($data['status'], $data['funded_amount']);
        if ($record->status === ExpenseStatus::Distributed) {
            $data = array_intersect_key($data, array_flip(['title', 'notes']));
        }

        if ($record->historical_distribution_blocked && $record->status === ExpenseStatus::Registered) {
            return app(FinancialExpenseImportService::class)->updateRegisteredExpense($record, $data, auth()->user());
        }

        return parent::handleRecordUpdate($record, $data);
    }
}
