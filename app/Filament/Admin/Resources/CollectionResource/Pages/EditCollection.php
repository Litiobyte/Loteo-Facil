<?php

namespace App\Filament\Admin\Resources\CollectionResource\Pages;

use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Collections\Services\CollectionApplicationService;
use App\Filament\Admin\Resources\CollectionResource;
use App\Models\Collection;
use App\Models\CollectionAllocation;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;

class EditCollection extends EditRecord
{
    protected static string $resource = CollectionResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function getHeaderActionsAlignment(): ?Alignment
    {
        return Alignment::End;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('apply_automatically')
                ->label('Aplicar automáticamente')
                ->icon('heroicon-o-calculator')
                ->color('success')
                ->visible(fn (Collection $record): bool => CollectionResource::canApplyCollection($record))
                ->requiresConfirmation()
                ->modalHeading('Aplicar pago automáticamente')
                ->modalDescription(fn (Collection $record): string => CollectionResource::buildAutomaticPreviewDescription($record))
                ->modalSubmitActionLabel('Aplicar pago')
                ->action(function (Collection $record): void {
                    try {
                        $allocationCount = CollectionResource::applyAutomatically($record);
                        Notification::make()->title('Recaudación aplicada correctamente')->body("Se generaron {$allocationCount} asignaciones.")->success()->send();
                        $this->refreshFormData(['status', 'applied_amount', 'unapplied_amount', 'confirmation_status']);
                    } catch (DomainException $exception) {
                        Notification::make()->title('No se pudo aplicar el pago')->body($exception->getMessage())->danger()->send();
                    }
                }),
            CollectionResource::manualApplyAction()
                ->after(function (): void {
                    $this->refreshFormData(['status', 'applied_amount', 'unapplied_amount']);
                }),
            Action::make('reverse_last_allocation')
                ->label('Revertir última asignación')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('warning')
                ->visible(fn (Collection $record): bool => $record->allocations()->exists())
                ->requiresConfirmation()
                ->modalHeading('Revertir última asignación')
                ->modalDescription('Se eliminará la última asignación aplicada y se recalcularán saldos de pago y cobro.')
                ->action(function (Collection $record): void {
                    try {
                        $allocation = $record->allocations()->latest('allocated_at')->latest('id')->first();
                        if (! $allocation instanceof CollectionAllocation) {
                            Notification::make()->title('No hay asignaciones para revertir')->warning()->send();

                            return;
                        }
                        app(CollectionApplicationService::class)->reverseAllocation($allocation);
                        Notification::make()->title('Asignación revertida correctamente')->success()->send();
                        $this->refreshFormData(['status', 'applied_amount', 'unapplied_amount']);
                    } catch (DomainException $exception) {
                        Notification::make()->title('No se pudo revertir la asignación')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('cancel_payment')
                ->label('Cancelar pago')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (Collection $record): bool => $record->status !== CollectionStatus::Cancelled)
                ->requiresConfirmation()
                ->modalHeading('Cancelar pago')
                ->modalDescription('Esta acción marcará el pago como cancelado y bloqueará su edición.')
                ->action(function (Collection $record): void {
                    CollectionResource::cancelCollection($record);
                    Notification::make()->title('Recaudación cancelada')->success()->send();
                    $this->refreshFormData(['status']);
                }),
            DeleteAction::make()
                ->icon('heroicon-o-trash')
                ->visible(fn (Collection $record): bool => CollectionResource::canDelete($record)),
        ];
    }

    public function getRelationManagers(): array
    {
        return [
            CollectionResource\RelationManagers\AllocationsRelationManager::class,
        ];
    }
}
