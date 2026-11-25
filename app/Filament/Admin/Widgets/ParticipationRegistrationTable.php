<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Resources\ShareHoldingResource;
use App\Models\ShareHolding;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class ParticipationRegistrationTable extends TableWidget
{
    #[Locked]
    public int $ownerId;

    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        abort_unless(ShareHoldingResource::canAccess(), 403);
        $table = ShareHoldingResource::operationsTable($table, $this->ownerId);
        foreach ($table->getHeaderActions() as $action) {
            $action->fillForm(fn (): array => [
                'propietario_id' => $this->ownerId,
                'operation_key' => (string) Str::uuid(),
                'acquired_at' => today()->toDateString(),
            ]);
        }

        return $table->query(ShareHolding::query()->whereRaw('1 = 0'))
            ->heading('Registrar adquisición / aporte')
            ->columns([])->filters([])->recordActions([])->paginated(false)
            ->emptyStateHeading('Seleccione una operación')
            ->emptyStateDescription('El saldo histórico admite importe desconocido. Las nuevas adquisiciones requieren fecha y aporte explícitos.');
    }
}
