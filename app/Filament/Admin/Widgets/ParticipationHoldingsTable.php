<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\ShareHoldingResource;
use App\Models\ShareHolding;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\Locked;

class ParticipationHoldingsTable extends TableWidget
{
    #[Locked]
    public int $ownerId;

    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        abort_unless(ShareHoldingResource::canAccess(), 403);

        return ShareHoldingResource::table($table)
            ->query(ShareHolding::query()->with('propietario')->where('propietario_id', $this->ownerId))
            ->heading('Adquisiciones · ajustar y transferir')
            ->description('El ajuste fija la cantidad final de la adquisición seleccionada, no una variación del total. La equivalencia histórica se conserva.')
            ->headerActions([])
            ->paginated([10, 25, 50]);
    }
}
