<?php

namespace App\Filament\Owner\Resources\Collections\Pages;

use App\Domain\Accounting\Services\MonthlyClosingService;
use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Filament\Forms\FinancialReceipt;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreateCollection extends CreateRecord
{
    protected static string $resource = MyCollectionsResource::class;

    private array $receipt = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $ownerId = Auth::user()?->propietario?->id;

        if (! $ownerId) {
            abort(403);
        }

        if (app(MonthlyClosingService::class)->isDateInClosedPeriod($data['collection_date'] ?? null)) {
            throw ValidationException::withMessages([
                'data.collection_date' => 'La fecha seleccionada pertenece a un período cerrado. Registre el pago con la fecha actual o contacte a la administración.',
            ]);
        }

        $this->receipt = FinancialReceipt::take($data);

        if (blank($this->receipt['receipt'] ?? null)) {
            throw ValidationException::withMessages([
                'data.receipt' => 'El comprobante es obligatorio para enviar el pago.',
            ]);
        }

        $data['propietario_id'] = $ownerId;
        $data['status'] = CollectionStatus::PendingApplication;
        $data['confirmation_status'] = CollectionConfirmationStatus::Pending;
        $data['submitted_by_owner'] = true;
        $data['applied_amount'] = 0;
        $data['unapplied_amount'] = (float) ($data['amount'] ?? 0);
        $data['created_by'] = Auth::id();

        return $data;
    }

    protected function afterCreate(): void
    {
        if (! FinancialReceipt::attach($this->record, $this->receipt)) {
            $this->record->delete();

            throw ValidationException::withMessages([
                'data.receipt' => 'No se pudo guardar el comprobante. Intente nuevamente.',
            ]);
        }

        Notification::make()
            ->title('Pago enviado')
            ->body('Su pago quedó pendiente de confirmación por la administración.')
            ->success()
            ->send();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
