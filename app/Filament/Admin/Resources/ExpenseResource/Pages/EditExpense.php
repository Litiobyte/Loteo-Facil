<?php

namespace App\Filament\Admin\Resources\ExpenseResource\Pages;

use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Concerns\HasDocumentManager;
use Filament\Resources\Pages\EditRecord;

class EditExpense extends EditRecord
{
    use HasDocumentManager;

    protected static string $resource = ExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
