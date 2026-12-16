<?php

namespace App\Filament\Admin\Resources\Documents;

use App\Domain\Documents\Services\DocumentAuthorizationService;
use App\Domain\Documents\Services\DocumentService;
use App\Filament\Admin\Resources\Documents\Pages\ManageDocuments;
use App\Filament\Concerns\HasDocumentCategoryNavigation;
use App\Models\Collection;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\ShareContribution;
use App\Models\ShareHolding;
use App\Models\ShareMovement;
use App\Support\FilterDate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use UnitEnum;

class DocumentResource extends Resource
{
    use HasDocumentCategoryNavigation;

    protected static ?string $model = Document::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Documentos';

    protected static ?string $modelLabel = 'Documento';

    protected static ?string $pluralModelLabel = 'Documentos';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'super_admin']) ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return app(DocumentAuthorizationService::class)->visibleQuery(auth()->user())
            ->with(['category', 'type']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('document_category_id')->label('Categoría')->placeholder('Sin categoría')
                ->options(fn (): array => DocumentCategory::options())->searchable()
                ->rules([Rule::exists('document_categories', 'id')->where('community_id', 1)]),
            Textarea::make('description')->label('Descripción')->maxLength(2000),
            DatePicker::make('document_date')->label('Fecha del documento')->native(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'document-files-table'])->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('original_name')->label('Nombre')->searchable()->sortable()
                ->width('100%')
                ->extraCellAttributes(['class' => 'document-name-cell'])
                ->extraAttributes(['class' => 'document-name-text'])
                ->tooltip(fn (Document $record): string => $record->original_name),
            TextColumn::make('type.name')->label('Tipo')->sortable()->wrap()
                ->extraCellAttributes(['class' => 'document-type-cell']),
            TextColumn::make('category.name')->label('Categoría')->placeholder('Sin categoría')->sortable()->wrap(),
            TextColumn::make('visibility')->label('Visibilidad')->badge(),
            TextColumn::make('document_date')->label('Fecha')->date('d/m/Y')->placeholder('-')->sortable(),
        ])->filters([
            SelectFilter::make('document_category_id')->label('Categoría')->options(fn (): array => DocumentCategory::options()),
            SelectFilter::make('document_type_id')->label('Tipo')->options(fn (): array => DocumentType::query()->where('community_id', 1)->orderBy('name')->pluck('name', 'id')->all()),
            SelectFilter::make('module')->label('Módulo')->options(['acciones' => 'Acciones', 'finanzas' => 'Finanzas', 'comunidad' => 'Comunidad', 'lotes' => 'Lotes'])
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, string $value): Builder => $query->whereHas('type.modules', fn (Builder $module) => $module->where('module_key', $value)))),
            SelectFilter::make('visibility')->label('Visibilidad')->options(['admin' => 'Administración', 'owner' => 'Propietario', 'community' => 'Comunidad', 'custom' => 'Personalizada']),
            SelectFilter::make('entity')->label('Entidad')->options([
                Propietario::class => 'Propietario', ShareHolding::class => 'Participación', ShareMovement::class => 'Movimiento de acciones', ShareContribution::class => 'Aporte por acciones',
                Expense::class => 'Gasto', ExpenseFundingPayment::class => 'Egreso', Collection::class => 'Recaudación',
                Lote::class => 'Lote',
            ])->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null,
                fn (Builder $query, string $value): Builder => $query->whereHas('links', fn (Builder $links) => $links->where('documentable_type', $value)))),
            SelectFilter::make('owner')->label('Propietario')->searchable()
                ->options(fn (): array => Propietario::query()->orderBy('nombre')->get()->mapWithKeys(fn (Propietario $owner): array => [$owner->id => $owner->nombre_completo])->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, $ownerId): Builder => $query->whereHas('links', fn (Builder $links): Builder => $links
                    ->whereHasMorph('documentable', [Propietario::class], fn (Builder $entity) => $entity->whereKey($ownerId))
                    ->orWhereHasMorph('documentable', [Collection::class, PartnerCharge::class, ShareHolding::class, ShareContribution::class], fn (Builder $entity) => $entity->where('propietario_id', $ownerId))
                    ->orWhereHasMorph('documentable', [ShareMovement::class], fn (Builder $entity) => $entity->whereIn('share_holding_id', ShareHolding::query()->where('propietario_id', $ownerId)->select('id')))))),
            Filter::make('document_date')->schema([
                DatePicker::make('from')->label('Desde'),
                DatePicker::make('until')->label('Hasta'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when(FilterDate::normalise($data['from'] ?? null), fn (Builder $query, string $date) => $query->whereDate('document_date', '>=', $date))
                ->when(FilterDate::normalise($data['until'] ?? null), fn (Builder $query, string $date) => $query->whereDate('document_date', '<=', $date))),
        ])->toolbarActions([
            BulkAction::make('categorize')->label('Cambiar categoría')->authorize(fn (): bool => static::canAccess())
                ->schema([
                    Select::make('document_category_id')->label('Categoría')->placeholder('Sin categoría')
                        ->options(fn (): array => DocumentCategory::options())
                        ->rules([Rule::exists('document_categories', 'id')->where('community_id', 1)]),
                ])->action(function (EloquentCollection $records, array $data): void {
                    foreach ($records as $record) {
                        Gate::authorize('update', $record);
                        $record->update(['document_category_id' => $data['document_category_id'] ?? null]);
                    }
                })->deselectRecordsAfterCompletion(),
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
                ->icon('heroicon-o-eye')->iconButton()->tooltip('Vista previa')
                ->visible(fn (Document $record): bool => auth()->user()->can('view', $record)),
            Action::make('download')->label('Descargar')->url(fn (Document $record): string => route('documents.file', [$record, 'download']))
                ->icon('heroicon-o-arrow-down-tray')->iconButton()->tooltip('Descargar')
                ->visible(fn (Document $record): bool => auth()->user()->can('view', $record)),
            EditAction::make()->label('Editar')->icon('heroicon-o-pencil-square')->iconButton()->tooltip('Editar'),
            DeleteAction::make()->label('Eliminar')->icon('heroicon-o-trash')->iconButton()->tooltip('Eliminar')
                ->requiresConfirmation()
                ->using(function (Document $record): bool {
                    app(DocumentService::class)->delete(auth()->user(), $record);

                    return true;
                }),
        ]);
    }

    public static function can(string|UnitEnum $action, ?Model $record = null): bool
    {
        return auth()->user()?->can($action, $record ?? static::getModel()) ?? false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageDocuments::route('/')];
    }
}
