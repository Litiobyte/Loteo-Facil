<?php

namespace App\Filament\Owner\Resources\Collections\Pages;

use App\Domain\Balances\Services\PartnerBalanceService;
use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListMyCollections extends ListRecords
{
    protected static string $resource = MyCollectionsResource::class;

    protected string $view = 'filament.owner.pages.mis-pagos';

    public function getHeading(): string
    {
        return '';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function table(Table $table): Table
    {
        return $table
            ->content(view('filament.owner.pages.partials.mis-pagos-records'))
            ->searchPlaceholder('Buscar referencia o método…');
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Todos'),
            'pending' => Tab::make('Pendientes')->modifyQueryUsing(
                fn (Builder $query): Builder => $query->where('confirmation_status', CollectionConfirmationStatus::Pending->value),
            ),
            'registered' => Tab::make('Registrados')->modifyQueryUsing(
                fn (Builder $query): Builder => $query
                    ->where('confirmation_status', CollectionConfirmationStatus::Confirmed->value)
                    ->where('status', '!=', CollectionStatus::Cancelled),
            ),
            'rejected' => Tab::make('Rechazados')->modifyQueryUsing(
                fn (Builder $query): Builder => $query->where('confirmation_status', CollectionConfirmationStatus::Rejected->value),
            ),
            'cancelled' => Tab::make('Cancelados')->modifyQueryUsing(
                fn (Builder $query): Builder => $query->where('status', CollectionStatus::Cancelled),
            ),
        ];
    }

    protected function getViewData(): array
    {
        $owner = Auth::user()?->propietario;
        $balances = app(PartnerBalanceService::class);
        $summary = $owner ? $balances->getBalanceSummary($owner) : [];

        return [
            'paidTotal' => $summary['total_collections'] ?? 0,
            'amountDue' => max(0, -($summary['net_balance'] ?? 0)),
            'availableTotal' => max(0, $summary['net_balance'] ?? 0),
            'paymentCount' => MyCollectionsResource::getEloquentQuery()->count(),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(MyCollectionsResource::canViewAny(), 403);

        $query = $this->getFilteredSortedTableQuery();

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['ID', 'Fecha', 'Método', 'Referencia', 'Monto', 'Estado'], ';', '"', '');

            foreach ($query->lazy(200) as $payment) {
                $row = [
                    $payment->id, $payment->collection_date?->format('Y-m-d'),
                    MyCollectionsResource::paymentMethodLabel($payment->collection_method),
                    $payment->reference ?? '', $payment->amount, MyCollectionsResource::confirmationLabel($payment->confirmation_status),
                ];
                $row = array_map(
                    fn (mixed $value): mixed => is_string($value) && preg_match('/^[\s]*[=+\-@]/u', $value) ? "'".$value : $value,
                    $row,
                );
                fputcsv($output, $row, ';', '"', '');
            }

            fclose($output);
        }, 'mis-pagos.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
