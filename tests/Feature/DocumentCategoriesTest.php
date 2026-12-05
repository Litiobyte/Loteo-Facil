<?php

namespace Tests\Feature;

use App\Domain\Documents\Services\DocumentService;
use App\Filament\Admin\Resources\DocumentCategories\Pages\ManageDocumentCategories;
use App\Filament\Admin\Resources\Documents\DocumentResource;
use App\Filament\Admin\Resources\Documents\Pages\ManageDocuments;
use App\Filament\Owner\Resources\Documents\DocumentResource as OwnerResource;
use App\Filament\Owner\Resources\Documents\Pages\ManageDocuments as OwnerDocuments;
use App\Livewire\DocumentManager;
use App\Models\CommunitySetting;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DocumentCategoriesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function upload(?DocumentCategory $category = null, string $visibility = 'community'): Document
    {
        $type = DocumentType::create(['name' => fake()->uuid(), 'default_visibility' => $visibility]);
        $type->modules()->create(['module_key' => 'comunidad']);

        return app(DocumentService::class)->upload(auth()->user(), CommunitySetting::current(), $type,
            UploadedFile::fake()->createWithContent('archivo.pdf', "%PDF-1.4\nfile"), categoryId: $category?->id);
    }

    public function test_admin_manages_unique_categories_and_deletion_preserves_files(): void
    {
        Livewire::test(ManageDocumentCategories::class)->callAction('create', ['name' => 'Actas', 'sort_order' => 2])
            ->assertHasNoActionErrors();
        $category = DocumentCategory::sole();
        Livewire::test(ManageDocumentCategories::class)->callAction('create', ['name' => 'Actas', 'sort_order' => 0])
            ->assertHasActionErrors(['name']);
        Livewire::test(ManageDocumentCategories::class)->callTableAction('edit', $category, ['name' => 'Asambleas', 'sort_order' => 1])
            ->assertHasNoTableActionErrors();
        $document = $this->upload($category);
        Livewire::test(ManageDocumentCategories::class)->callTableAction('delete', $category)->assertHasNoTableActionErrors();
        $this->assertNull($document->fresh()->document_category_id);
        $this->assertSame('community', $document->fresh()->visibility);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_navigation_and_category_filters_keep_owner_permissions(): void
    {
        $category = DocumentCategory::create(['name' => 'Actas', 'sort_order' => 2]);
        $other = DocumentCategory::create(['name' => 'Reglamentos', 'sort_order' => 1]);
        $public = $this->upload($category);
        $private = $this->upload($category, 'admin');
        $uncategorized = $this->upload();
        $otherDocument = $this->upload($other);
        $this->assertSame(['Todos los documentos', 'Reglamentos', 'Actas'], array_map(fn ($item) => $item->getLabel(), DocumentResource::getNavigationItems()));
        $this->get(DocumentResource::getUrl('index'))->assertOk()->assertSee('Archivos')->assertSee('Todos los documentos');
        Livewire::withQueryParams(['filters' => ['document_category_id' => ['value' => $category->id]]])
            ->test(ManageDocuments::class)
            ->assertCanSeeTableRecords([$public, $private])->assertCanNotSeeTableRecords([$uncategorized, $otherDocument]);
        Livewire::withQueryParams([])->test(ManageDocuments::class)->assertCanSeeTableRecords([$public, $private, $uncategorized, $otherDocument])
            ->filterTable('document_category_id', $category->id)
            ->assertCanSeeTableRecords([$public, $private])->assertCanNotSeeTableRecords([$uncategorized, $otherDocument]);
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $this->actingAs($owner->user);
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $this->assertCount(3, OwnerResource::getNavigationItems());
        $this->get(OwnerResource::getUrl('index'))->assertOk()->assertSee('Archivos');
        Livewire::test(OwnerDocuments::class)->filterTable('document_category_id', $category->id)
            ->assertCanSeeTableRecords([$public])->assertCanNotSeeTableRecords([$private, $uncategorized, $otherDocument]);
        $this->get(route('documents.file', [$private, 'download']))->assertForbidden();
        Livewire::test(ManageDocumentCategories::class)->assertForbidden();
    }

    public function test_documents_can_be_reclassified_and_uncategorized_without_changing_visibility(): void
    {
        $category = DocumentCategory::create(['name' => 'Actas']);
        $first = $this->upload();
        $second = $this->upload(null, 'admin');
        Livewire::test(ManageDocuments::class)->callTableBulkAction('categorize', [$first, $second], ['document_category_id' => $category->id])
            ->assertHasNoTableActionErrors();
        $this->assertSame($category->id, $first->fresh()->document_category_id);
        $this->assertSame($category->id, $second->fresh()->document_category_id);
        $this->assertSame('admin', $second->fresh()->visibility);
        Livewire::test(ManageDocuments::class)->callTableBulkAction('categorize', [$second], ['document_category_id' => null])
            ->assertHasNoTableActionErrors();
        $this->assertNull($second->fresh()->document_category_id);
        Livewire::test(ManageDocuments::class)->callTableAction('edit', $first, ['document_category_id' => null])
            ->assertHasNoTableActionErrors();
        $this->assertNull($first->fresh()->document_category_id);
    }

    public function test_multiple_upload_uses_preselected_optional_category(): void
    {
        $category = DocumentCategory::create(['name' => 'Actas']);
        $type = DocumentType::create(['name' => 'Acta', 'default_visibility' => 'community']);
        $type->modules()->create(['module_key' => 'comunidad']);
        Livewire::test(DocumentManager::class, [
            'entity' => CommunitySetting::current(), 'moduleKey' => 'comunidad', 'embedded' => true, 'categoryId' => $category->id,
        ])->assertSet('categoryId', $category->id)->set('incomingFiles', [
            UploadedFile::fake()->createWithContent('uno.pdf', "%PDF-1.4\nfile"),
            UploadedFile::fake()->createWithContent('dos.pdf', "%PDF-1.4\nfile"),
        ])->set('fileTypes', [$type->id, $type->id])->call('saveDocuments')->assertHasNoErrors();
        $this->assertSame(2, Document::where('document_category_id', $category->id)->count());
    }

    public function test_category_from_another_community_cannot_be_assigned(): void
    {
        $id = DB::table('document_categories')->insertGetId(['community_id' => 2, 'name' => 'Ajena', 'sort_order' => 0]);
        $this->assertArrayNotHasKey($id, DocumentCategory::options());
        $document = $this->upload();
        $this->expectException(ValidationException::class);
        $document->update(['document_category_id' => $id]);
    }

    public function test_upload_rejects_foreign_category_without_storing_a_file(): void
    {
        $id = DB::table('document_categories')->insertGetId(['community_id' => 2, 'name' => 'Ajena', 'sort_order' => 0]);
        $type = DocumentType::create(['name' => 'Acta', 'default_visibility' => 'community']);
        $type->modules()->create(['module_key' => 'comunidad']);
        Livewire::test(DocumentManager::class, [
            'entity' => CommunitySetting::current(), 'moduleKey' => 'comunidad', 'embedded' => true,
        ])->set('categoryId', $id)->set('incomingFiles', [
            UploadedFile::fake()->createWithContent('uno.pdf', "%PDF-1.4\nfile"),
        ])->set('fileTypes', [$type->id])->call('saveDocuments')->assertHasErrors('categoryId');
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }
}
