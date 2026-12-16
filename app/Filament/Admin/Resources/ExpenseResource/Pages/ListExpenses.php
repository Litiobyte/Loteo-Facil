<?php

namespace App\Filament\Admin\Resources\ExpenseResource\Pages;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Admin\Widgets\ExpensesOverviewWidget;
use App\Models\Expense;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListExpenses extends ListRecords
{
    protected static string $resource = ExpenseResource::class;

    public function getSubheading(): ?string
    {
        return 'Administra los gastos, su distribución y sus pagos.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_csv')
                ->label('Exportar')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
            Action::make('monthly_expenses')
                ->label('Gastos mensuales')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(fn () => $this->activeTab = 'monthly'),
            CreateAction::make()->label('Crear gasto'),
        ];
    }

    /** @return array<class-string> */
    public function getHeaderWidgets(): array
    {
        return [ExpensesOverviewWidget::class];
    }

    public function getTabs(): array
    {
        return [
            'current' => Tab::make('Actuales e históricos')
                ->badge(fn (): int => Expense::query()->whereDate('expense_date', '<=', today())->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereDate('expense_date', '<=', today())),
            'future' => Tab::make('Programados')
                ->badge(fn (): int => Expense::query()
                    ->where('status', '!=', ExpenseStatus::Cancelled->value)
                    ->whereDate('expense_date', '>', today())
                    ->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('status', '!=', ExpenseStatus::Cancelled->value)
                    ->whereDate('expense_date', '>', today())),
            'monthly' => Tab::make('Mensuales')
                ->badge(fn (): int => Expense::query()->where('is_recurring', true)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_recurring', true)),
            'all' => Tab::make('Todos')
                ->badge(fn (): int => Expense::query()->count()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(ExpenseResource::canViewAny(), 403);

        $query = $this->getFilteredSortedTableQuery();

        return ExpenseResource::exportExpensesCsv($query);
    }
}
