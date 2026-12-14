<?php

namespace App\Filament\Admin\Resources\CollectionResource\RelationManagers;

use App\Domain\Collections\Services\CollectionApplicationService;
use App\Models\CollectionAllocation;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class AllocationsRelationManager extends RelationManager
{
    protected static string $relationship = 'allocations';

    protected static ?string $title = 'Asignaciones realizadas para este pago';

    protected static ?string $recordTitleAttribute = 'id';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('charge.id')
                    ->label('Cobro')
                    ->formatStateUsing(fn ($state): string => $state ? '#'.$state : '-')
                    ->sortable(),
                TextColumn::make('charge.description')
                    ->label('Descripción')
                    ->state(fn (CollectionAllocation $record): string => $record->charge?->description ?? "Cobro #{$record->partner_charge_id}")
                    ->wrap(),
                TextColumn::make('allocated_at')
                    ->label('Fecha de asignación')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Monto asignado')
                    ->money('CLP', locale: 'es_CL')
                    ->alignEnd()
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('reverse_allocation')
                    ->label('Revertir')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Revertir asignación')
                    ->modalDescription('Esta acción deshará la asignación y recalculará saldos del cobro y del pago.')
                    ->action(function (CollectionAllocation $record): void {
                        try {
                            app(CollectionApplicationService::class)->reverseAllocation($record);

                            Notification::make()
                                ->title('Asignación revertida correctamente')
                                ->success()
                                ->send();
                        } catch (DomainException $exception) {
                            Notification::make()
                                ->title('No se pudo revertir la asignación')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title('Error inesperado al revertir')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->defaultSort('allocated_at', 'desc')
            ->heading('Asignaciones realizadas para este pago')
            ->description('Cobros que recibieron una aplicación de esta recaudación.')
            ->emptyState(fn (): Htmlable => new HtmlString(
                '<div class="fi-ta-empty-state" role="status">'
                .'<div class="fi-ta-empty-state-content" style="align-items:flex-end; text-align:right; width:100%;">'
                .'<p class="fi-ta-empty-state-description" style="text-align:right; width:100%;">No hay asignaciones registradas. El pago permanece sin aplicar.</p>'
                .'</div></div>'
            ))
            ->paginated([10, 25, 50]);
    }
}
