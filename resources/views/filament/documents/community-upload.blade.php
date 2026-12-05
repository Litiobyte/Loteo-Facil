<div>
    @include('filament.admin.expenses.registration-styles')
    @livewire('document-manager', ['entity' => $community, 'moduleKey' => 'comunidad', 'embedded' => true, 'categoryId' => $categoryId ?? null], key('document-center-community-'.($categoryId ?? 'all')))
</div>
