<?php

namespace App\Filament\Resources\Propietarios\Pages;

use App\Domain\Statements\Services\AdminOwnerStatementService;
use App\Filament\Resources\Propietarios\PropietarioResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View as ViewContract;
use Livewire\Attributes\Computed;

class EditPropietario extends EditRecord
{
    protected static string $resource = PropietarioResource::class;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(1)->extraAttributes(['class' => 'lf-owner-layout'])->schema([
                Section::make('Datos del propietario')
                    ->description('Información personal y de contacto')
                    ->extraAttributes(['class' => 'lf-owner-personal'])
                    ->schema([$this->getFormContentComponent()]),
                View::make('filament.admin.propietarios.account-summary'),
            ]),
            $this->getRelationManagersContentComponent(),
        ]);
    }

    #[Computed]
    public function accountStatement(): array
    {
        return app(AdminOwnerStatementService::class)->generate($this->getRecord());
    }

    public function statementAction(): Action
    {
        return Action::make('statement')
            ->label('Consultar estado de cuenta completo')
            ->modalHeading('Estado de cuenta completo · '.$this->getRecord()->nombre_completo)
            ->modalContent(fn (): ViewContract => view('filament.admin.propietarios.account-statement', [
                'account' => $this->accountStatement,
                'ownerName' => $this->getRecord()->nombre_completo,
            ]))
            ->modalWidth('5xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->requiresConfirmation()
                ->modalDescription('Se eliminará el propietario y su historial de destinatarios, aperturas y lecturas de comunicaciones. No elimina al usuario ni los comunicados. Se mantienen las restricciones financieras.'),
        ];
    }
}
