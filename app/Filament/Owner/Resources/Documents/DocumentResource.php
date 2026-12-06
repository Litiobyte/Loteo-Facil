<?php

namespace App\Filament\Owner\Resources\Documents;

use App\Domain\Documents\Services\DocumentAuthorizationService;
use App\Filament\Concerns\HasDocumentCategoryNavigation;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use App\Filament\Owner\Resources\Documents\Pages\ManageDocuments;
use App\Models\Collection;
use App\Models\Document;
use App\Models\DocumentCategory;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class DocumentResource extends Resource
{
    use HasDocumentCategoryNavigation;

    protected static ?string $model = Document::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Mis Datos';

    protected static ?string $navigationLabel = 'Mis documentos';

    protected static ?string $modelLabel = 'Documento';

    protected static ?string $pluralModelLabel = 'Mis documentos';

    public static function canAccess(): bool
    {
        return (auth()->user()?->hasRole('propietario') ?? false) && auth()->user()?->propietario !== null;
    }

    public static function getEloquentQuery(): Builder
    {
        return app(DocumentAuthorizationService::class)->visibleQuery(auth()->user())
            ->with(['category', 'type', 'links.documentable']);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('original_name')->label('Nombre')->searchable(),
            TextColumn::make('type.name')->label('Tipo'),
            TextColumn::make('category.name')->label('Categoría')->placeholder('Sin categoría'),
            TextColumn::make('document_date')->label('Fecha')->date('d/m/Y')->placeholder('-'),
        ])->filters([
            SelectFilter::make('document_category_id')->label('Categoría')->options(fn (): array => DocumentCategory::options()),
        ])->recordActions([
            Action::make('preview')->label('Vista previa')
                ->modalHeading('Vista previa del documento')
                ->modalWidth(Width::FiveExtraLarge)
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Cerrar')
                ->modalContent(fn (Document $record): View => view('filament.documents.file-preview', [
                    'preview' => [
                        'name' => $record->original_name,
                        'mime' => $record->mime_type,
                        'size' => $record->file_size,
                        'previewUrl' => route('documents.file', [$record, 'preview']),
                        'downloadUrl' => route('documents.file', [$record, 'download']),
                    ],
                ]))
                ->visible(fn (Document $record): bool => auth()->user()->can('view', $record)),
            Action::make('download')->label('Descargar')->url(fn (Document $record): string => route('documents.file', [$record, 'download'])),
            Action::make('origin')->label('Ir al pago')
                ->url(fn (Document $record): ?string => self::originUrl($record))
                ->visible(fn (Document $record): bool => self::originUrl($record) !== null),
        ]);
    }

    public static function can(string|UnitEnum $action, ?Model $record = null): bool
    {
        return $record instanceof Document
            ? auth()->user()?->can($action, $record) ?? false
            : static::canAccess();
    }

    private static function originUrl(Document $document): ?string
    {
        $entity = $document->links->first()?->documentable;

        return $entity instanceof Collection && $entity->propietario_id === auth()->user()?->propietario?->id
            ? MyCollectionsResource::getUrl('view', ['record' => $entity], panel: 'owner')
            : null;
    }

    public static function getPages(): array
    {
        return ['index' => ManageDocuments::route('/')];
    }
}
