<?php

namespace Tests\Feature;

use App\Filament\Resources\Propietarios\Pages\ListPropietarios;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FilamentSpanishTranslationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_panels_use_spanish_table_controls_and_pluralization(): void
    {
        $this->assertSame('es', app()->getLocale());

        $labels = [
            'actions.open_bulk_actions.label' => 'Acciones masivas',
            'actions.column_manager.label' => 'Columnas',
            'column_manager.heading' => 'Columnas',
            'column_manager.actions.apply.label' => 'Aplicar columnas',
            'column_manager.actions.reset.label' => 'Restablecer columnas',
            'fields.search.placeholder' => 'Buscar',
            'filters.heading' => 'Filtros',
            'filters.actions.apply.label' => 'Aplicar filtros',
            'filters.actions.reset.label' => 'Restablecer filtros',
            'selection_indicator.actions.select_all.label' => 'Seleccionar todos (25)',
            'selection_indicator.actions.deselect_all.label' => 'Deseleccionar todos',
            'empty.heading' => 'No se encontraron registros',
            'loading' => 'Cargando...',
            'sorting.fields.direction.options.asc' => 'Ascendente',
            'sorting.fields.direction.options.desc' => 'Descendente',
        ];

        foreach (['admin', 'owner'] as $panel) {
            Filament::setCurrentPanel(Filament::getPanel($panel));

            foreach ($labels as $key => $expected) {
                $this->assertSame($expected, __("filament-tables::table.{$key}", ['count' => 25]), "{$panel}: {$key}");
            }

            foreach ([1, 2, 25] as $count) {
                $expected = $count === 1 ? '1 registro seleccionado' : "{$count} registros seleccionados";
                $this->assertSame($expected, trans_choice('filament-tables::table.selection_indicator.selected_count', $count));
            }

            $this->assertSame('Siguiente', __('filament::components/pagination.actions.next.label'));
            $this->assertSame('Anterior', __('filament::components/pagination.actions.previous.label'));
        }
    }

    public function test_admin_tables_render_spanish_controls_and_email_headers(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach ([ManageUsers::class, ListPropietarios::class] as $page) {
            $component = Livewire::test($page)
                ->assertOk()
                ->assertSee('Buscar')
                ->assertSee('Filtros')
                ->assertSee('Aplicar filtros')
                ->assertSee('Aplicar columnas')
                ->assertSee('Correo electrónico')
                ->assertDontSee('Bulk actions')
                ->assertDontSee('Apply filters')
                ->assertDontSee('Apply columns')
                ->assertDontSee('Deselect all');

            $this->assertSame('Correo electrónico', $component->instance()->getTable()->getColumn('email')->getLabel());
            $this->assertSame('Acciones masivas', $component->instance()->getTable()->getToolbarActions()[0]->getLabel());
        }
    }
}
