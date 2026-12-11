<?php

namespace Tests\Feature;

use App\Domain\Owners\Enums\PropietarioStatus;
use App\Filament\Resources\Propietarios\Pages\ListPropietarios;
use App\Filament\Resources\Propietarios\PropietarioResource;
use App\Models\Comuna;
use App\Models\Lote;
use App\Models\Propietario;
use App\Models\Region;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PropietariosCsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_csv_contains_propietario_data_and_escapes_formulas(): void
    {
        $region = Region::query()->create(['nombre' => 'Región de Exportación']);
        $comuna = Comuna::query()->create(['nombre' => 'Comuna de Exportación', 'region_id' => $region->id]);
        $owner = Propietario::factory()->create([
            'region_id' => $region->id,
            'comuna_id' => $comuna->id,
            'nombre' => 'Carlos',
            'apellido' => 'Pérez',
            'rut' => '12345678-5',
            'email' => 'carlos@example.com',
            'telefono' => '+56911111111',
            'direccion' => '=SUMA(A1)',
        ]);
        $inactive = Propietario::factory()->inactive()->create();
        $lote = Lote::factory()->create(['estado' => 'vendido', 'metros_cuadrados' => 20000]);
        $owner->lotes()->attach($lote, ['assigned_at' => now(), 'status' => 'active']);

        $query = PropietarioResource::getEloquentQuery()->with(['region', 'comuna']);
        $content = $this->streamCsv($query);

        $this->assertSame("\xEF\xBB\xBF", substr($content, 0, 3));
        $rows = $this->csvRows($content);
        $this->assertSame([
            'ID', 'Estado', 'Nombre', 'Apellido', 'RUT', 'Correo electrónico', 'Telefono',
            'Direccion', 'Region', 'Comuna', 'Nacionalidad', 'Profesion', 'Estado civil',
            'N lotes asignados', 'Hectareas totales',
        ], $rows[0]);

        $ownerRow = $rows[1];
        $this->assertSame((string) $owner->id, $ownerRow[0]);
        $this->assertSame(PropietarioStatus::Active->getLabel(), $ownerRow[1]);
        $this->assertSame('Carlos', $ownerRow[2]);
        $this->assertSame('Pérez', $ownerRow[3]);
        $this->assertSame('12345678-5', $ownerRow[4]);
        $this->assertSame('carlos@example.com', $ownerRow[5]);
        $this->assertSame("'=SUMA(A1)", $ownerRow[7]);
        $this->assertSame('Región de Exportación', $ownerRow[8]);
        $this->assertSame('Comuna de Exportación', $ownerRow[9]);
        $this->assertSame('1', $ownerRow[13]);
        $this->assertSame('2,00', $ownerRow[14]);

        $inactiveRow = $rows[2];
        $this->assertSame((string) $inactive->id, $inactiveRow[0]);
        $this->assertSame(PropietarioStatus::Inactive->getLabel(), $inactiveRow[1]);
        $this->assertSame('0', $inactiveRow[13]);
    }

    public function test_admin_can_download_csv_from_propietarios_page(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $owner = Propietario::factory()->create();

        $page = Livewire::test(ListPropietarios::class)
            ->assertActionVisible('export_csv')
            ->callAction('export_csv')
            ->assertFileDownloaded();
    }

    public function test_users_without_access_cannot_export(): void
    {
        Role::findOrCreate('propietario', 'web');
        $owner = User::factory()->create();
        $owner->assignRole('propietario');
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListPropietarios::class)->assertForbidden();
    }

    /**
     * @param  Builder<Propietario>  $query
     */
    private function streamCsv(Builder $query): string
    {
        $response = PropietarioResource::exportPropietariosCsv($query);

        return TestResponse::fromBaseResponse($response)->streamedContent();
    }

    /**
     * @return list<list<string>>
     */
    private function csvRows(string $content): array
    {
        $rows = [];
        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, substr($content, 3));
        rewind($handle);

        while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }
}
