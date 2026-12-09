<?php

namespace App\Filament\Admin\Resources\CollectionResource\Pages;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Filament\Admin\Resources\CollectionResource;
use App\Filament\Forms\FinancialReceipt;
use Filament\Resources\Pages\CreateRecord;

class CreateCollection extends CreateRecord
{
    protected static string $resource = CollectionResource::class;

    private array $receipt = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->receipt = FinancialReceipt::take($data);
        $data['status'] = CollectionStatus::PendingApplication;
        $data['confirmation_status'] = CollectionConfirmationStatus::Confirmed;
        $data['submitted_by_owner'] = false;
        $data['applied_amount'] = 0;
        $data['unapplied_amount'] = (float) ($data['amount'] ?? 0);
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        FinancialReceipt::attach($this->record, $this->receipt);
    }
}
