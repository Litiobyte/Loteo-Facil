<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Components\DateShortcuts;
use App\Filament\Components\EnhancedDatePicker;
use App\Filament\Components\EnhancedDateRangePicker;
use App\Models\ExpenseCategory;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pruebas de los componentes EnhancedDatePicker / EnhancedDateRangePicker
 * y de la resolución server-side de atajos (DateShortcuts).
 */
class EnhancedDatePickersTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_shortcuts_resolve_expected_dates(): void
    {
        $now = Carbon::parse('2026-01-31');

        $this->assertSame('2026-01-31', DateShortcuts::single('today', $now));
        $this->assertSame('2026-01-30', DateShortcuts::single('yesterday', $now));
        $this->assertSame('2026-02-01', DateShortcuts::single('tomorrow', $now));
        $this->assertSame('2026-01-24', DateShortcuts::single('7_days_ago', $now));
        $this->assertSame('2026-02-15', DateShortcuts::single('in_15_days', $now));
        $this->assertSame('2026-03-02', DateShortcuts::single('in_30_days', $now));
        $this->assertSame('2026-01-01', DateShortcuts::single('start_of_month', $now));
        $this->assertSame('2026-01-31', DateShortcuts::single('end_of_month', $now));
        // Enero tiene 31 días: no debe desbordar al 3 de marzo.
        $this->assertSame('2025-12-31', DateShortcuts::single('end_of_previous_month', $now));
        $this->assertNull(DateShortcuts::single('unknown', $now));
    }

    public function test_single_shortcuts_handle_leap_year_and_month_boundaries(): void
    {
        // Año bisiesto: 20-feb-2024 + 15 días incluye el 29 de febrero.
        $leap = Carbon::parse('2024-02-20');
        $this->assertSame('2024-03-06', DateShortcuts::single('in_15_days', $leap));
        $this->assertSame('2024-02-29', DateShortcuts::single('end_of_month', $leap));

        // Fin del mes anterior desde marzo bisiesto.
        $this->assertSame('2024-02-29', DateShortcuts::single('end_of_previous_month', Carbon::parse('2024-03-15')));

        // Año no bisiesto.
        $this->assertSame('2023-02-28', DateShortcuts::single('end_of_month', Carbon::parse('2023-02-10')));
    }

    public function test_range_presets_resolve_expected_bounds(): void
    {
        $now = Carbon::parse('2026-02-15');

        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-03-31'], DateShortcuts::range('this_quarter', $now));
        $this->assertSame(['from' => '2025-10-01', 'to' => '2025-12-31'], DateShortcuts::range('previous_quarter', $now));
        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-01-31'], DateShortcuts::range('previous_month', $now));
        $this->assertSame(['from' => '2026-02-01', 'to' => '2026-02-28'], DateShortcuts::range('this_month', $now));
        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-12-31'], DateShortcuts::range('this_year', $now));
        $this->assertSame(['from' => '2025-01-01', 'to' => '2025-12-31'], DateShortcuts::range('previous_year', $now));
        $this->assertSame(['from' => '2025-03-01', 'to' => '2026-02-28'], DateShortcuts::range('last_12_months', $now));
        $this->assertSame(['from' => '2024-03-01', 'to' => '2026-02-28'], DateShortcuts::range('last_24_months', $now));
        $this->assertSame(['from' => '2026-02-09', 'to' => '2026-02-15'], DateShortcuts::range('last_7_days', $now));
        $this->assertSame(['from' => null, 'to' => null], DateShortcuts::range('custom', $now));
        $this->assertSame(['from' => null, 'to' => null], DateShortcuts::range('unknown', $now));
    }

    public function test_shortcuts_resolve_labels_and_values_for_instances(): void
    {
        $resolved = DateShortcuts::resolveSingle(DateShortcuts::PAYMENT_DATE);

        $this->assertCount(3, $resolved);
        $this->assertSame(__('datepickers.today'), $resolved[0]['label']);
        $this->assertSame(today()->toDateString(), $resolved[0]['value']);

        $custom = DateShortcuts::resolveSingle([
            ['label' => 'Corte', 'value' => 'end_of_month'],
        ]);
        $this->assertSame('Corte', $custom[0]['label']);
        $this->assertSame(today()->copy()->endOfMonth()->toDateString(), $custom[0]['value']);

        $presets = DateShortcuts::resolveRange(DateShortcuts::DASHBOARD_FILTERS);
        $this->assertSame(__('datepickers.last_30_days'), $presets[0]['label']);
    }

    public function test_date_picker_persists_plain_y_m_d_state_without_time_component(): void
    {
        $this->actingAsAdmin();

        // El estado interno ya no es 'Y-m-d H:i:s' como en los pickers de Filament.
        Livewire::test(CreateExpense::class)
            ->fillForm([
                'title' => 'Gasto estado',
                'expense_date' => '2026-01-10',
            ])
            ->assertSet('data.expense_date', '2026-01-10');
    }

    public function test_date_picker_respects_max_date_validation(): void
    {
        $this->actingAsAdmin();

        $category = ExpenseCategory::factory()->create();

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'title' => 'Gasto futuro',
                'expense_category_id' => $category->id,
                'amount' => 1000,
                'expense_date' => now()->addMonthsNoOverflow(7)->toDateString(),
                'distribution_type' => 'equal_by_partner',
            ])
            ->call('create')
            ->assertHasFormErrors(['expense_date']);
    }

    public function test_range_field_validates_order_and_limits(): void
    {
        $field = EnhancedDateRangePicker::make('range')
            ->minDate('2026-01-01')
            ->maxDate('2026-12-31');

        $rules = $field->getValidationRules();

        $valid = Validator::make(['range' => ['from' => '2026-03-01', 'to' => '2026-03-31']], ['range' => $rules]);
        $this->assertTrue($valid->passes());

        $inverted = Validator::make(['range' => ['from' => '2026-03-31', 'to' => '2026-03-01']], ['range' => $rules]);
        $this->assertTrue($inverted->fails());
        $this->assertSame(__('datepickers.invalid_range'), $inverted->errors()->first('range'));

        $beforeMin = Validator::make(['range' => ['from' => '2025-12-31', 'to' => '2026-03-31']], ['range' => $rules]);
        $this->assertTrue($beforeMin->fails());

        $afterMax = Validator::make(['range' => ['from' => '2026-01-01', 'to' => '2027-01-01']], ['range' => $rules]);
        $this->assertTrue($afterMax->fails());

        $malformed = Validator::make(['range' => ['from' => 'not-a-date', 'to' => null]], ['range' => $rules]);
        $this->assertTrue($malformed->fails());
    }

    public function test_single_picker_validation_rules_from_min_and_max_dates(): void
    {
        $field = EnhancedDatePicker::make('expense_date')
            ->minDate('2026-01-01')
            ->maxDate('2026-06-30');

        $rules = ['expense_date' => $field->getValidationRules()];

        $this->assertTrue(Validator::make(['expense_date' => '2026-03-15'], $rules)->passes());
        $this->assertTrue(Validator::make(['expense_date' => '2025-12-31'], $rules)->fails());
        $this->assertTrue(Validator::make(['expense_date' => '2026-07-01'], $rules)->fails());
        $this->assertTrue(Validator::make(['expense_date' => null], $rules)->passes());
    }

    private function actingAsAdmin(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }
}
