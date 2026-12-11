<?php

namespace Tests\Feature;

use App\Filament\Resources\Propietarios\Pages\EditPropietario;
use App\Models\Comuna;
use App\Models\Propietario;
use App\Models\Region;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PropietarioPhoneTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('validPhones')]
    public function test_model_and_database_accept_valid_phone(?string $phone): void
    {
        $owner = Propietario::factory()->create(['telefono' => $phone]);
        $this->assertSame($phone, $owner->fresh()->telefono);
        DB::table('propietarios')->where('id', $owner->id)->update(['telefono' => $phone]);
        $this->assertSame($phone, $owner->fresh()->telefono);
    }

    public static function validPhones(): array
    {
        return [[null], ['0'], ['123456789012345'], ['+123456789012345']];
    }

    public function test_admin_form_rejects_sixteen_digits_and_accepts_fifteen_with_optional_plus(): void
    {
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $region = Region::create(['nombre' => 'Región de prueba']);
        $commune = Comuna::create(['nombre' => 'Comuna de prueba', 'region_id' => $region->id]);
        $owner = Propietario::factory()->create(['region_id' => $region->id, 'comuna_id' => $commune->id, 'rut' => '12345678-5']);
        $owner->user->assignRole('propietario');

        $page = Livewire::test(EditPropietario::class, ['record' => $owner->getRouteKey()])
            ->fillForm(['telefono' => '1234567890123456'])
            ->call('save')->assertHasFormErrors(['telefono' => 'regex']);

        $page->fillForm(['telefono' => '+123456789012345'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('+123456789012345', $owner->fresh()->telefono);
    }

    #[DataProvider('invalidPhones')]
    public function test_model_rejects_invalid_phone(string $phone): void
    {
        $this->expectException(ValidationException::class);
        Propietario::factory()->create(['telefono' => $phone]);
    }

    #[DataProvider('invalidPhones')]
    public function test_database_rejects_invalid_phone_updates(string $phone): void
    {
        $owner = Propietario::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('propietarios')->where('id', $owner->id)->update(['telefono' => $phone]);
    }

    #[DataProvider('invalidPhones')]
    public function test_database_rejects_invalid_phone_inserts(string $phone): void
    {
        $owner = Propietario::factory()->make(['telefono' => null]);
        $this->expectException(QueryException::class);
        DB::table('propietarios')->insert(array_replace($owner->getAttributes(), ['telefono' => $phone]));
    }

    public static function invalidPhones(): array
    {
        return [
            ['1234567890123456'], ['+1234567890123456'], ['+'], [''], ['abc'],
            ['12 34'], ['12-34'], ['++123'], ["123\n"], ['１２３'], ["123\0abc"],
        ];
    }

    public function test_migration_refuses_invalid_existing_data_without_truncation_and_is_reversible(): void
    {
        $migration = require database_path('migrations/2026_12_11_133409_constrain_propietario_telefono.php');
        $owner = Propietario::factory()->create(['telefono' => '+56912345678']);
        $migration->down();
        $legacy = '+56 9 1234 5678';
        DB::table('propietarios')->where('id', $owner->id)->update(['telefono' => $legacy]);

        try {
            $migration->up();
            $this->fail('La migración debe rechazar teléfonos incompatibles sin alterarlos.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('No se han truncado datos', $exception->getMessage());
            $this->assertSame($legacy, $owner->fresh()->telefono);
        }

        DB::table('propietarios')->where('id', $owner->id)->update(['telefono' => '+56912345678']);
        $migration->up();
        $this->expectException(QueryException::class);
        DB::table('propietarios')->where('id', $owner->id)->update(['telefono' => '1234567890123456']);
    }
}
