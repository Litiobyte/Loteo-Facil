<?php

namespace App\Filament\Concerns;

use App\Models\DocumentCategory;
use Filament\Navigation\NavigationItem;

use function Filament\Support\original_request;

trait HasDocumentCategoryNavigation
{
    public static function getNavigationItems(): array
    {
        $selected = fn (): mixed => data_get(original_request()->query('filters', []), 'document_category_id.value');
        $items = [
            NavigationItem::make('Todos los documentos')
                ->key(static::class.'-all')->group('Archivos')->icon('heroicon-o-document-text')->sort(0)
                ->url(static::getUrl('index'))
                ->activeWhen(fn (): bool => original_request()->routeIs(static::getNavigationItemActiveRoutePattern()) && blank($selected())),
        ];
        foreach (DocumentCategory::options() as $id => $name) {
            $items[] = NavigationItem::make($name)
                ->key(static::class.'-category-'.$id)->group('Archivos')->icon('heroicon-o-folder')->sort(count($items))
                ->url(static::getUrl('index', ['filters' => ['document_category_id' => ['value' => $id]], 'activeTab' => 'all']))
                ->activeWhen(fn (): bool => original_request()->routeIs(static::getNavigationItemActiveRoutePattern()) && (string) $selected() === (string) $id);
        }

        return $items;
    }
}
