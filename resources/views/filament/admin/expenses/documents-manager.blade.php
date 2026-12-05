@livewire(\App\Livewire\DocumentManager::class, [
    'entity' => $expense,
    'moduleKey' => 'finanzas',
    'embedded' => true,
    'readOnly' => $readOnly,
    'existingOnly' => $existingOnly,
], key('expense-documents-'.$expense->getKey().'-'.$documentRevision.'-'.(int) $existingOnly))
