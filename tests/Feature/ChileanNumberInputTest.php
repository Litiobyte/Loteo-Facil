<?php

namespace Tests\Feature;

use App\Domain\Owners\Services\CommunitySettingsService;
use App\Filament\Admin\Resources\CollectionResource\Pages\CreateCollection;
use App\Filament\Admin\Resources\CollectionResource\Pages\ListCollections;
use App\Filament\Admin\Resources\CommunitySettingResource\Pages\ManageCommunitySettings;
use App\Filament\Admin\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\EditExpense;
use App\Filament\Admin\Resources\ShareHoldingResource\Pages\ManageShareHoldings;
use App\Filament\Forms\ChileanNumberInput;
use App\Filament\Resources\Lotes\Pages\ViewLote;
use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\Etapa;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\ShareContribution;
use App\Models\User;
use App\Support\ChileanNumber;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Component;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChileanNumberInputTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_decimal_storage_and_localized_input_have_distinct_boundaries(): void
    {
        $this->assertSame('1.000.000', ChileanNumber::format('1000000.00'));
        $this->assertSame('1.000,125', ChileanNumber::format('1000.1250'));
        $this->assertSame('1000000', ChileanNumber::normalize('1.000.000'));
        $this->assertSame('4000', ChileanNumber::normalize('4000'));
        $this->assertSame('1000.125', ChileanNumber::normalize('1.000,125'));
        $this->assertSame('0', ChileanNumber::normalize('0'));
        $this->assertSame('-1000', ChileanNumber::normalize('-1.000'));
        $this->assertSame('1e6', ChileanNumber::normalize('1e6'));
    }

    public function test_creates_and_edits_large_expense_without_rescaling(): void
    {
        $category = ExpenseCategory::factory()->create();

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'title' => 'Importe localizado',
                'expense_category_id' => $category->id,
                'expense_date' => today()->toDateString(),
                'distribution_type' => 'equal_by_partner',
            ])
            ->set('data.amount', '1.000.000')
            ->call('create')
            ->assertHasNoFormErrors();

        $expense = Expense::query()->where('title', 'Importe localizado')->sole();
        $this->assertSame('1000000.00', $expense->amount);

        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->assertSet('data.amount', '1.000.000')
            ->set('data.amount', '2.000.000')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2000000.00', $expense->fresh()->amount);

        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->fillForm(['notes' => 'Sin cambio de monto'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2000000.00', $expense->fresh()->amount);
    }

    public function test_rejects_fractional_scientific_zero_and_negative_new_expenses(): void
    {
        $category = ExpenseCategory::factory()->create();

        foreach (['1,5', '1e6', '0', '-1.000', '1.00.000', '1,000', '1.000,50', '1000.50', '$1000', 'CLP 1000', '1 000', '1000abc'] as $amount) {
            Livewire::test(CreateExpense::class)
                ->fillForm([
                    'title' => 'Inválido',
                    'expense_category_id' => $category->id,
                    'expense_date' => today()->toDateString(),
                    'distribution_type' => 'equal_by_partner',
                ])
                ->set('data.amount', $amount)
                ->call('create')
                ->assertHasFormErrors(['amount']);
        }

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_editing_notes_preserves_fractional_historical_amount_even_if_tampered(): void
    {
        $expense = Expense::factory()->create(['amount' => '1234.56', 'distribution_type' => 'equal_by_partner']);

        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->assertFormFieldIsReadOnly('amount')
            ->assertFormFieldExists('amount', fn (ChileanNumberInput $field): bool => $field->getMask() === null
                && $field->getExtraInputAttributes() === []
                && $field->getHint() === 'Importe histórico: solo lectura.')
            ->fillForm(['notes' => 'Conservar histórico'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('1234.56', $expense->fresh()->amount);
        $this->assertSame('Conservar histórico', $expense->fresh()->notes);

        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->set('data.amount', '1.235')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('1234.56', $expense->fresh()->amount);
    }

    public function test_lot_surface_keeps_fraction_and_money_uses_integer_groups(): void
    {
        $etapa = Etapa::query()->create(['numero' => 1, 'nombre' => 'Prueba']);
        $lote = Lote::factory()->create(['metros_cuadrados' => '1000.25', 'valor_lote' => '1000000.00', 'etapa_id' => $etapa->id]);

        Livewire::test(ViewLote::class, ['record' => $lote->id])
            ->assertSet('data.metros_cuadrados', '1.000,25')
            ->assertSet('data.valor_lote', '1.000.000')
            ->set('data.metros_cuadrados', '2.500,75')
            ->set('data.valor_lote', '4.000.000')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2500.75', (string) $lote->fresh()->metros_cuadrados);
        $this->assertSame('4000000', (string) $lote->fresh()->valor_lote);
    }

    public function test_collection_and_manual_allocation_keep_localized_millions(): void
    {
        $owner = Propietario::factory()->create();
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id, 'amount' => '1000000', 'paid_amount' => '0',
        ]);

        Livewire::test(CreateCollection::class)
            ->fillForm([
                'propietario_id' => $owner->id,
                'collection_date' => today()->toDateString(),
                'collection_method' => 'transferencia',
            ])
            ->set('data.amount', '2.000.000')
            ->assertSee('$2.000.000')
            ->call('create')
            ->assertHasNoFormErrors();

        $collection = Collection::query()->sole();
        $this->assertSame('2000000.00', $collection->amount);
        $this->assertSame('2000000.00', $collection->unapplied_amount);

        Livewire::test(ListCollections::class)
            ->mountTableAction('apply_manually', $collection)
            ->set('mountedActions.0.data.allocations', ['one' => ['charge_id' => $charge->id, 'amount' => '1.000.000']])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame('1000000.00', $collection->fresh()->applied_amount);
        $this->assertSame('1000000.00', $collection->fresh()->unapplied_amount);
        $this->assertSame('1000000.00', $charge->fresh()->paid_amount);
    }

    public function test_surface_configuration_uses_groups_without_losing_fraction_on_reopening(): void
    {
        $settings = CommunitySetting::current();

        Livewire::test(ManageCommunitySettings::class)
            ->callTableAction('configure', $settings, [
                'mode' => 'shares', 'square_meters_per_share' => '1.000,125',
                'share_precision' => 4, 'authorized_shares' => null, 'reason' => 'Superficie localizada',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('1000.1250', $settings->fresh()->square_meters_per_share);

        Livewire::test(ManageCommunitySettings::class)
            ->mountTableAction('configure', $settings->fresh())
            ->assertSet('mountedActions.0.data.square_meters_per_share', '1.000,125')
            ->set('mountedActions.0.data.reason', 'Sin modificar superficie')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame('1000.1250', $settings->fresh()->square_meters_per_share);
    }

    public function test_form_casts_display_separately_and_reactive_hooks_receive_exact_internal_strings(): void
    {
        Livewire::test(ChileanNumberForm::class, [
            'initial' => ['integer' => '90071992547409931234567890', 'decimal' => '1000.50', 'surface' => '1000.1250'],
        ])
            ->assertSet('data.integer', '90.071.992.547.409.931.234.567.890')
            ->assertSet('data.decimal', '1.000,5')
            ->assertSet('data.surface', '1.000,125')
            ->assertFormSet(['integer' => '90071992547409931234567890', 'decimal' => '1000.5', 'surface' => '1000.125'])
            ->set('data.integer', '-12.500.000')
            ->assertSet('reactiveAmount', '-12500000')
            ->set('data.decimal', '1.000,50')
            ->set('data.surface', '-1.000,1250')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('submitted.integer', '-12500000')
            ->assertSet('submitted.decimal', '1000.50')
            ->assertSet('submitted.surface', '-1000.1250');
    }

    public function test_optional_form_values_distinguish_zero_from_empty_and_null(): void
    {
        foreach ([null, '', '0', '-0'] as $value) {
            $expected = $value === '' ? null : $value;
            Livewire::test(ChileanNumberForm::class)
                ->set('data.integer', $value)
                ->set('data.decimal', $value)
                ->set('data.surface', $value)
                ->call('save')
                ->assertHasNoFormErrors()
                ->assertSet('submitted', ['integer' => $expected, 'decimal' => $expected, 'surface' => $expected]);
        }
    }

    public function test_decimal_modes_reject_excess_precision_and_non_chilean_syntax_on_server(): void
    {
        foreach ([
            ['integer', '1,000'], ['integer', '1000.50'], ['integer', "1000\n"],
            ['decimal', '1.000,501'], ['decimal', '1000.50'], ['decimal', '1e6'],
            ['surface', '1.000,12501'], ['surface', '1000.1250'], ['surface', '1 000,1250'],
        ] as [$field, $value]) {
            Livewire::test(ChileanNumberForm::class)
                ->set('data.'.$field, $value)
                ->call('save')
                ->assertHasFormErrors([$field => 'regex'])
                ->assertSet('submitted', null);
        }
    }

    public function test_rendered_form_uses_one_editor_with_mode_specific_configuration_and_native_wire_binding(): void
    {
        Livewire::test(ChileanNumberForm::class)
            ->assertSeeHtml('window.ChileanNumberInput.mount($el, 0)')
            ->assertSeeHtml('window.ChileanNumberInput.mount($el, 2)')
            ->assertSeeHtml('window.ChileanNumberInput.mount($el, 4)')
            ->assertSeeHtml('wire:model.live="data.integer"')
            ->assertDontSeeHtml('x-mask')
            ->assertFormFieldExists('integer', fn (ChileanNumberInput $field): bool => $field->getPrefixLabel() === '$')
            ->assertFormFieldExists('surface', fn (ChileanNumberInput $field): bool => $field->getPrefixLabel() === null);
    }

    public function test_decimal_amount_and_four_digit_surface_persist_without_rounding(): void
    {
        app(CommunitySettingsService::class)->update([
            'mode' => 'shares', 'square_meters_per_share' => '1000.1251',
            'share_precision' => 4, 'authorized_shares' => null,
        ], 'Precisión de superficie', auth()->user());

        $owner = Propietario::factory()->create();
        Livewire::test(ManageShareHoldings::class)
            ->callTableAction('opening', data: [
                'propietario_id' => $owner->id, 'quantity' => '1', 'amount' => '1.000,50',
                'operation_key' => 'localized-precision',
            ])
            ->assertHasNoTableActionErrors();
        $this->assertSame('1000.50', ShareContribution::query()->sole()->amount);

        $settings = CommunitySetting::current();
        Livewire::test(ManageCommunitySettings::class)
            ->mountTableAction('configure', $settings)
            ->assertSet('mountedActions.0.data.square_meters_per_share', '1.000,1251')
            ->set('mountedActions.0.data.square_meters_per_share', '2.000,2501')
            ->set('mountedActions.0.data.reason', 'Actualizar sin redondear')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $this->assertSame('2000.2501', $settings->fresh()->square_meters_per_share);
    }

    public function test_editor_asset_is_registered_once_inline_without_breaking_asset_publication(): void
    {
        $assets = collect(FilamentAsset::getScripts())
            ->filter(fn (Js $asset): bool => $asset->getId() === 'chilean-number-input');
        $this->assertCount(1, $assets);
        $asset = $assets->sole();
        $this->assertSame(resource_path('js/chilean-number-input.js'), $asset->getPath());
        $this->assertStringContainsString('window.ChileanNumberInput =', (string) $asset->getHtml());
        $this->assertStringNotContainsString('src=', (string) $asset->getHtml());
    }
}

class ChileanNumberForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public array $data = [];

    public ?array $submitted = null;

    public ?string $reactiveAmount = null;

    public function mount(array $initial = []): void
    {
        $this->form->fill($initial);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            ChileanNumberInput::make('integer')->live()
                ->afterStateUpdated(function (?string $state): void {
                    $this->reactiveAmount = $state;
                }),
            ChileanNumberInput::make('decimal')->decimalAmount(),
            ChileanNumberInput::make('surface')->surface(),
        ])->statePath('data');
    }

    public function save(): void
    {
        $this->submitted = $this->form->getState();
    }

    public function render(): string
    {
        return '<div><form wire:submit="save">{{ $this->form }}</form></div>';
    }
}
