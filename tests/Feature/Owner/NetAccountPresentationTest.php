<?php

namespace Tests\Feature\Owner;

use App\Domain\Collections\Services\CollectionApplicationService;
use App\Filament\Owner\Pages\Dashboard;
use App\Filament\Owner\Pages\EstadoDeCuenta;
use App\Filament\Owner\Resources\Cobros\MisCobrosResource;
use App\Filament\Owner\Resources\Cobros\Pages\ListMisCobros;
use App\Filament\Owner\Resources\Collections\Pages\ListMyCollections;
use App\Models\Collection;
use App\Models\CollectionAllocation;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Number;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NetAccountPresentationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('paymentScenarios')]
    public function test_owner_balance_is_independent_of_payment_application(float $paid, float $due, float $credit): void
    {
        Role::findOrCreate('propietario', 'web');
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $owner = Propietario::factory()->create(['user_id' => $user->id]);
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id, 'amount' => 50, 'paid_amount' => 0,
            'due_date' => today()->subDays(5),
        ]);
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id, 'amount' => 150, 'paid_amount' => 0,
            'due_date' => today()->subDays(2),
        ]);
        $payment = Collection::factory()->pendingApplication()->create([
            'propietario_id' => $owner->id, 'amount' => $paid,
            'collection_date' => today(), 'reference' => 'MI-PAGO',
        ]);
        Collection::factory()->cancelled()->create(['propietario_id' => $owner->id, 'amount' => 99999]);
        PartnerCharge::factory()->create(['amount' => 99999, 'description' => 'COBRO-AJENO']);
        Collection::factory()->create(['amount' => 99999, 'reference' => 'PAGO-AJENO']);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('owner'));

        $this->assertOwnerBalances($due, $credit, $paid);
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame(200.0, (float) $owner->charges()->sum('remaining_amount'));

        $applications = app(CollectionApplicationService::class);
        $applications->applyCollectionManually($payment, [['charge_id' => $charge->id, 'amount' => 50]]);
        $this->assertOwnerBalances($due, $credit, $paid);
        $applications->applyCollectionAutomatically($payment->fresh());
        $this->assertOwnerBalances($due, $credit, $paid);
        $this->assertSame(2, CollectionAllocation::query()->where('collection_id', $payment->id)->count());

        $this->assertSame(50.0, (float) $charge->fresh()->amount);
        $this->assertSame($paid, (float) $payment->fresh()->amount);
    }

    public static function paymentScenarios(): array
    {
        return [
            'partial payment' => [150.0, 50.0, 0.0],
            'exact payment' => [200.0, 0.0, 0.0],
            'overpayment' => [250.0, 0.0, 50.0],
        ];
    }

    private function assertOwnerBalances(float $due, float $credit, float $paid): void
    {
        $this->assertSame($due > 0 ? 'Pendiente' : null, MisCobrosResource::getNavigationBadge());

        Livewire::test(Dashboard::class)
            ->assertViewHas('amountDue', $due)
            ->assertViewHas('creditBalance', $credit)
            ->assertViewHas('movements', fn ($rows): bool => $rows->every(fn (array $row): bool => in_array($row['type'], ['charge', 'payment'], true)))
            ->assertSee(
                '<p class="od-number '.($due > 0 ? 'od-number-danger' : 'od-number-success').'">'.
                e($due > 0 ? Number::currency($due, 'CLP', locale: 'es_CL') : 'Estás al día').'</p>',
                false,
            )
            ->assertSee('<p class="od-number">'.e(Number::currency($credit - $due, 'CLP', locale: 'es_CL')).'</p>', false)
            ->assertSee($due > 0 ? 'Saldo negativo: deuda pendiente' : 'Excedente después de cubrir tu deuda')
            ->assertSee(Number::currency($due, 'CLP', locale: 'es_CL'))
            ->assertDontSee('Aplicaciones')->assertDontSee('Tienes cobros vencidos')
            ->assertDontSee('COBRO-AJENO')->assertDontSee('PAGO-AJENO');
        Livewire::test(ListMisCobros::class)
            ->assertViewHas('pendingBalance', $due)
            ->assertViewHas('creditBalance', $credit)
            ->assertViewHas('paidTotal', $paid)
            ->assertDontSee('Aplicaciones')->assertDontSee('COBRO-AJENO');
        Livewire::test(ListMyCollections::class)
            ->assertViewHas('amountDue', $due)
            ->assertViewHas('availableTotal', $credit)
            ->assertViewHas('paidTotal', $paid)
            ->assertDontSee('Sin aplicar')->assertDontSee('PAGO-AJENO');
        Livewire::test(EstadoDeCuenta::class)
            ->assertViewHas('resumen', fn (array $summary): bool => (float) $summary['pendiente'] === $due && (float) $summary['disponible'] === $credit && $summary['pagado'] === $paid)
            ->assertViewHas('timeline', fn ($rows): bool => $rows->every(fn (array $row): bool => in_array($row['type'], ['charge', 'payment'], true)))
            ->assertDontSee('Aplicación')->assertDontSee('COBRO-AJENO')->assertDontSee('PAGO-AJENO')
            ->call('setQuickFilter', 'this_month')
            ->assertViewHas('resumen', fn (array $summary): bool => (float) $summary['pendiente'] === $due && (float) $summary['disponible'] === $credit);
    }
}
