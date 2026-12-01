<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\ShareHoldingResource;
use App\Models\ShareMovement;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class ParticipationMovementsTable extends TableWidget
{
    #[Locked]
    public int $ownerId;

    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        abort_unless(ShareHoldingResource::canAccess(), 403);

        return $table->query(ShareMovement::query()
            ->with('holding')->whereHas('holding', fn ($query) => $query->where('propietario_id', $this->ownerId)))
            ->heading('Historial de cambios')
            ->description('Adquisiciones, ajustes y transferencias')
            ->defaultSort('id', 'desc')->paginated(false)
            ->extraAttributes(['class' => 'participation-history'])
            ->columns([
                TextColumn::make('id')->label('Operación #')->sortable(),
                TextColumn::make('type')->label('Operación')->formatStateUsing(fn (string $state): string => match ($state) {
                    'acquire' => 'Adquisición', 'historical_opening' => 'Saldo histórico',
                    'adjust' => 'Ajuste', 'transfer' => 'Transferencia recibida',
                    'transfer_out' => 'Transferencia enviada', default => $state,
                })->sortable(),
                TextColumn::make('quantity_before')->label('Antes'),
                TextColumn::make('quantity_after')->label('Después'),
                TextColumn::make('reason')->label('Motivo')->searchable()->wrap(),
                TextColumn::make('created_at')->label('Registrado')->dateTime()->sortable(),
            ])->recordActions([
                Action::make('documents')->label('Documentos')->modalSubmitAction(false)
                    ->authorize(fn (ShareMovement $record): bool => auth()->user()?->can('view', $record->holding) ?? false)
                    ->modalContent(fn (ShareMovement $record): View => view('filament.shares.movement-documents', ['movement' => $record])),
            ]);
    }
}
