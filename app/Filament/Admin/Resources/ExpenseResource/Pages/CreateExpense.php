<?php

namespace App\Filament\Admin\Resources\ExpenseResource\Pages;

use App\Domain\Expenses\Services\RecurringExpenseService;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Forms\ExpenseAttachments;
use App\Filament\Forms\FinancialReceipt;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateExpense extends CreateRecord
{
    protected static string $resource = ExpenseResource::class;

    private array $receipt = [];

    private array $attachments = [];

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! ExpenseResource::isManualDistribution($data['distribution_type'] ?? null)) {
            $data['manual_distribution'] = null;
        }

        ExpenseResource::assertManualDistributionTotal($data);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $this->receipt = FinancialReceipt::take($data);
        $this->attachments = $data['attachments'] ?? [];
        unset($data['attachments']);
        $data['created_by'] = auth()->id();

        if ($data['is_recurring'] ?? false) {
            try {
                return app(RecurringExpenseService::class)->createRecurringSeries($data);
            } catch (\DomainException $exception) {
                Notification::make()->title('No se pudo crear la serie')->body($exception->getMessage())->danger()->send();

                throw new Halt;
            }
        }

        $data['recurrence_end_date'] = null;

        return parent::handleRecordCreation($data);
    }

    protected function afterCreate(): void
    {
        FinancialReceipt::attach($this->record, $this->receipt);
        ExpenseAttachments::attach($this->record, $this->attachments, $this->receipt['receipt'] ?? null);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        if ($this->record->is_recurring) {
            return sprintf('%d instancias creadas', $this->record->children()->count() + 1);
        }

        return 'Gasto creado';
    }
}
