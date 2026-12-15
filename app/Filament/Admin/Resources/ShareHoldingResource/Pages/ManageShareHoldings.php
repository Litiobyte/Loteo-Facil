<?php

namespace App\Filament\Admin\Resources\ShareHoldingResource\Pages;

use App\Domain\Owners\Services\ShareContributionService;
use App\Filament\Admin\Resources\ShareHoldingResource;
use App\Filament\Admin\Widgets\ShareContributionsStatWidget;
use App\Models\Propietario;
use App\Models\ShareHolding;
use App\Support\AdminTableColumns;
use App\Support\ChileanNumber;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ManageRecords;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ManageShareHoldings extends ManageRecords
{
    protected static string $resource = ShareHoldingResource::class;

    public function getTitle(): string
    {
        return 'Participaciones y aportes';
    }

    public function getHeaderWidgets(): array
    {
        return [ShareContributionsStatWidget::class];
    }

    public function getSubheading(): ?string
    {
        return 'Acciones y capital aportado por socio. Los aportes son independientes de gastos comunes y caja; los importes desconocidos no se presumen $0.';
    }

    public function table(Table $table): Table
    {
        $table = ShareHoldingResource::table($table);
        $url = fn (Propietario $record): string => ShareHoldingResource::getUrl('view', ['owner' => $record]);
        $table->query(Propietario::query()
            ->with(['shareHoldings', 'shareContributions'])
            ->withSum(['shareHoldings as active_quantity' => fn (Builder $query) => $query->where('status', 'active')], 'quantity')
            ->withSum('shareContributions as contribution_total', 'amount')
            ->addSelect([
                'active_area' => ShareHolding::query()->selectRaw('SUM(quantity * square_meters_per_share)')
                    ->whereColumn('propietario_id', 'propietarios.id')->where('status', 'active'),
                'last_acquisition' => ShareHolding::query()->selectRaw('MAX(acquired_at)')
                    ->whereColumn('propietario_id', 'propietarios.id')
                    ->whereHas('movements', fn (Builder $query) => $query->whereIn('type', ['acquire', 'historical_opening'])),
            ]))
            ->defaultSort('nombre')->recordUrl($url)->columns([
                TextColumn::make('nombre_completo')->label('Socio')->searchable(['nombre', 'apellido'])
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('nombre', $direction)->orderBy('apellido', $direction))->url($url),
                TextColumn::make('rut')->label('RUT')->searchable()->sortable(),
                TextColumn::make('active_quantity')->label('Acciones vigentes')->default('0')
                    ->formatStateUsing(fn ($state): string => ShareHolding::displayQuantity((string) $state))->sortable(),
                TextColumn::make('active_area')->label('Superficie equivalente (ha)')->default('0')
                    ->formatStateUsing(fn ($state): ?string => ChileanNumber::formatHectares($state))->sortable(),
                TextColumn::make('last_acquisition')->label('Última adquisición')->date()->placeholder('Desconocida')->sortable(),
                TextColumn::make('contribution_total')->label('Total de aportes')->money('CLP', locale: 'es_CL')->placeholder('No informado')->sortable(),
                TextColumn::make('informacion')->label('Estado de información')->badge()
                    ->state(fn (Propietario $record): string => app(ShareContributionService::class)->summary($record)['has_unknown_history']
                        || $record->shareContributions->isEmpty() ? 'Historial desconocido' : 'Historial conocido'),
            ])->filters([
                SelectFilter::make('informacion')->label('Estado de información')
                    ->options(['desconocida' => 'Historial desconocido', 'completa' => 'Historial completo'])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }
                        $ids = app(ShareContributionService::class)->ownerIdsWithUnknownHistory();

                        return $data['value'] === 'desconocida'
                            ? $query->where(fn (Builder $query) => $query->whereKey($ids)->orWhereDoesntHave('shareContributions'))
                            : $query->whereNotIn('id', $ids)->whereHas('shareContributions');
                    }),
                SelectFilter::make('participacion')->label('Participación vigente')->options(['active' => 'Con acciones vigentes', 'none' => 'Sin acciones vigentes'])
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query
                        : ($data['value'] === 'active'
                            ? $query->whereHas('shareHoldings', fn (Builder $query) => $query->where('status', 'active')->where('quantity', '>', 0))
                            : $query->whereDoesntHave('shareHoldings', fn (Builder $query) => $query->where('status', 'active')->where('quantity', '>', 0)))),
            ])->recordActions([
                ActionGroup::make([
                    Action::make('history')->label('Historial')->url($url),
                    Action::make('adjust')->label('Ajustar acciones')->url(fn (Propietario $record): string => $url($record).'#adquisiciones'),
                    Action::make('transfer')->label('Transferir acciones')->url(fn (Propietario $record): string => $url($record).'#adquisiciones'),
                ]),
            ]);
        foreach ($table->getColumns() as $column) {
            $column->toggleable();
        }
        AdminTableColumns::contentSized($table->getColumns());

        return $table;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
