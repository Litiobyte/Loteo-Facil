<?php

namespace App\Filament\Admin\Resources\ExpenseResource\Pages;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Admin\Widgets\ExpensesOverviewWidget;
use App\Models\Expense;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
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
                ->action(fn () => $this->switchScope('monthly')),
            CreateAction::make()->label('Crear gasto'),
        ];
    }

    /** @return array<class-string> */
    public function getHeaderWidgets(): array
    {
        return [ExpensesOverviewWidget::class];
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->applyScope($query))
            ->pushToolbarActions([
                $this->scopeAction('current', 'Actuales e históricos', fn (): int => Expense::query()->whereDate('expense_date', '<=', today())->count(), 'lf-expense-scope-start'),
                $this->scopeAction('future', 'Programados', fn (): int => Expense::query()
                    ->where('status', '!=', ExpenseStatus::Cancelled->value)
                    ->whereDate('expense_date', '>', today())
                    ->count()),
                $this->scopeAction('monthly', 'Mensuales', fn (): int => Expense::query()->where('is_recurring', true)->count()),
                $this->scopeAction('all', 'Todos', fn (): int => Expense::query()->count(), 'lf-expense-scope-end'),
            ]);
    }

    private function scopeAction(string $scope, string $label, Closure $badge, string $edgeClass = ''): Action
    {
        return Action::make("view_{$scope}")
            ->label($label)
            ->button()
            ->outlined(fn (): bool => $this->activeTab !== $scope)
            ->color(fn (): string => $this->activeTab === $scope ? 'primary' : 'gray')
            ->badge($badge)
            ->badgeColor('gray')
            ->extraAttributes(['class' => 'lf-expense-scope '.$edgeClass])
            ->action(fn () => $this->switchScope($scope));
    }

    private function switchScope(string $scope): void
    {
        if ($this->activeTab === $scope) {
            return;
        }

        $this->activeTab = $scope;

        $this->resetPage();
    }

    private function applyScope(Builder $query): Builder
    {
        return match ($this->activeTab) {
            'future' => $query
                ->where('status', '!=', ExpenseStatus::Cancelled->value)
                ->whereDate('expense_date', '>', today()),
            'monthly' => $query->where('is_recurring', true),
            'all' => $query,
            default => $query->whereDate('expense_date', '<=', today()),
        };
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(ExpenseResource::canViewAny(), 403);

        $query = $this->getFilteredSortedTableQuery();

        return ExpenseResource::exportExpensesCsv($query);
    }
}
