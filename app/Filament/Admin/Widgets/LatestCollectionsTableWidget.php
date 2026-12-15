<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Collections\Enums\CollectionStatus;
use App\Filament\Admin\Resources\CollectionResource;
use App\Models\Collection;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestCollectionsTableWidget extends TableWidget
{
    protected static ?int $sort = 40;

    protected int|string|array $columnSpan = ['default' => 'full', 'md' => 5, 'xl' => 5, '2xl' => 8];

    public function table(Table $table): Table
    {
        return $table
            ->heading('Últimas recaudaciones')
            ->records(fn (): array => $this->getRows())
            ->columns([
                TextColumn::make('id')->label('ID')->formatStateUsing(fn (int $state): string => '#'.$state),
                TextColumn::make('owner_name')->label('Propietario')
                    ->url(fn (array $record): string => CollectionResource::getUrl('view', ['record' => $record['id']], true, 'admin')),
                TextColumn::make('collection_date')->label('Fecha'),
                TextColumn::make('collection_method')->label('Método'),
                TextColumn::make('amount')->label('Monto')->money('CLP', locale: 'es_CL')->alignEnd(),
                TextColumn::make('status_label')->label('Estado')->badge()->color(fn (array $record): string => $record['status_color'])->alignEnd(),
            ])
            ->headerActions([
                Action::make('viewCollections')
                    ->label('Ver todas las recaudaciones')
                    ->url(fn (): string => CollectionResource::getUrl('index', [], true, 'admin'))
                    ->color('info'),
            ])
            ->emptyStateHeading('No hay recaudaciones registradas.')
            ->filters([])
            ->searchable(false)
            ->paginated(false)
            ->poll('60s');
    }

    private function getRows(): array
    {
        $rows = Collection::query()
            ->confirmed()
            ->with('propietario')
            ->orderByDesc('collection_date')
            ->orderByDesc('id')
            ->limit(7)
            ->get()
            ->map(function (Collection $collection): array {
                return [
                    'id' => $collection->id,
                    'owner_name' => $collection->propietario?->nombre_completo ?? '-',
                    'collection_date' => $collection->collection_date?->format('d/m/Y') ?? '-',
                    'collection_method' => $collection->collection_method->getLabel(),
                    'amount' => round((float) $collection->amount, 2),
                    'status_label' => $this->statusLabel($collection->status),
                    'status_color' => $this->statusColor($collection->status),
                ];
            })
            ->all();

        return $rows;
    }

    private function statusLabel(CollectionStatus $status): string
    {
        return match ($status) {
            CollectionStatus::PendingApplication => 'Pendiente aplicación',
            CollectionStatus::PartiallyApplied => 'Parcialmente aplicado',
            CollectionStatus::FullyApplied => 'Totalmente aplicado',
            CollectionStatus::Cancelled => 'Cancelado',
        };
    }

    private function statusColor(CollectionStatus $status): string
    {
        return match ($status) {
            CollectionStatus::PendingApplication => 'gray',
            CollectionStatus::PartiallyApplied => 'warning',
            CollectionStatus::FullyApplied => 'success',
            CollectionStatus::Cancelled => 'danger',
        };
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
