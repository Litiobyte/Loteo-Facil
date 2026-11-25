<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\ShareContributionResource;
use App\Models\ShareContribution;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\Locked;

class ParticipationContributionsTable extends TableWidget
{
    #[Locked]
    public int $ownerId;

    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        abort_unless(ShareContributionResource::canAccess(), 403);

        return ShareContributionResource::historyTable($table)
            ->query(ShareContribution::query()->with('propietario')->where('propietario_id', $this->ownerId))
            ->heading('Historial de aportes / movimientos')
            ->description('Importes, adquisiciones y correcciones · Ver detalle, comprobantes y Corregir aporte en el menú de cada movimiento.')
            ->paginated(false)
            ->extraAttributes(['class' => 'participation-history']);
    }
}
