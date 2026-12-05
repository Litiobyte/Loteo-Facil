<?php

namespace App\Filament\Admin\Resources\DocumentCategories;

use App\Filament\Admin\Resources\DocumentCategories\Pages\ManageDocumentCategories;
use App\Models\DocumentCategory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class DocumentCategoryResource extends Resource
{
    protected static ?string $model = DocumentCategory::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?string $navigationLabel = 'Categorías de archivos';

    protected static ?string $modelLabel = 'Categoría de archivos';

    protected static ?string $pluralModelLabel = 'Categorías de archivos';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'super_admin']) ?? false;
    }

    public static function can(string|\UnitEnum $action, ?Model $record = null): bool
    {
        return static::canAccess() && ($record === null || (int) $record->community_id === 1);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('community_id', 1);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre')->required()->maxLength(100)
                ->rules(fn (?DocumentCategory $record): array => [Rule::unique('document_categories', 'name')->where('community_id', 1)->ignore($record?->id)]),
            TextInput::make('sort_order')->label('Orden en el menú')->numeric()->integer()->minValue(0)->default(0)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->columns([
            TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
            TextColumn::make('sort_order')->label('Orden')->sortable(),
        ])->recordActions([
            EditAction::make(),
            DeleteAction::make()->requiresConfirmation()
                ->modalDescription('Los documentos quedarán sin categoría. No se eliminará ningún archivo.'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDocumentCategories::route('/')];
    }
}
