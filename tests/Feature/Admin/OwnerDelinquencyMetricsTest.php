<?php

namespace Tests\Feature\Admin;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Filament\Admin\Widgets\DelinquentOwnersStatWidget;
use App\Filament\Admin\Widgets\OwnersOnTimeStatWidget;
use App\Models\CommunitySetting;
use App\Models\Etapa;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\ShareHolding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerDelinquencyMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_shares_mode_counts_active_holders_with_and_without_unpaid_charges(): void
    {
        CommunitySetting::current()->update(['mode' => 'shares']);
        $delinquent = Propietario::factory()->create();
        $onTime = Propietario::factory()->create();
        $inactive = Propietario::factory()->create();
        $zeroQuantity = Propietario::factory()->create();

        $this->holdShares($delinquent);
        $this->holdShares($delinquent);
        $this->holdShares($onTime);
        $this->holdShares($inactive, 'inactive');
        $this->holdShares($zeroQuantity, 'active', '0');
        PartnerCharge::factory()->create([
            'propietario_id' => $delinquent->id,
            'status' => ChargeStatus::Pending->value,
        ]);
        PartnerCharge::factory()->create([
            'propietario_id' => $inactive->id,
            'status' => ChargeStatus::Pending->value,
        ]);

        $this->assertCounts(1, 1);
    }

    public function test_mixed_mode_counts_each_owner_once_across_lots_and_shares(): void
    {
        CommunitySetting::current()->update(['mode' => 'mixed']);
        $both = Propietario::factory()->create();
        $sharesOnly = Propietario::factory()->create();
        $lotsOnly = Propietario::factory()->create();

        $this->holdShares($both);
        $this->holdShares($sharesOnly);
        $this->attachSoldLot($both);
        $this->attachSoldLot($lotsOnly);
        PartnerCharge::factory()->create([
            'propietario_id' => $both->id,
            'status' => ChargeStatus::Partial->value,
            'amount' => 100000,
            'paid_amount' => 10000,
        ]);

        $this->assertCounts(2, 1);
    }

    public function test_lots_mode_ignores_share_only_owners(): void
    {
        $shareOwner = Propietario::factory()->create();
        $lotOwner = Propietario::factory()->create();
        $this->holdShares($shareOwner);
        $this->attachSoldLot($lotOwner);
        PartnerCharge::factory()->create([
            'propietario_id' => $shareOwner->id,
            'status' => ChargeStatus::Pending->value,
        ]);

        $this->assertCounts(1, 0);
    }

    private function holdShares(Propietario $owner, string $status = 'active', string $quantity = '1'): void
    {
        ShareHolding::query()->create([
            'propietario_id' => $owner->id,
            'quantity' => $quantity,
            'square_meters_per_share' => '800',
            'acquired_at' => today(),
            'status' => $status,
        ]);
    }

    private function attachSoldLot(Propietario $owner): void
    {
        $lot = Lote::factory()->create([
            'etapa_id' => Etapa::factory()->create()->id,
            'estado' => 'vendido',
        ]);
        $owner->lotes()->attach($lot->id, ['status' => 'active', 'assigned_at' => now()]);
    }

    private function assertCounts(int $onTime, int $delinquent): void
    {
        $onTimeStats = (new \ReflectionMethod(OwnersOnTimeStatWidget::class, 'getStats'))->invoke(new OwnersOnTimeStatWidget);
        $delinquentStats = (new \ReflectionMethod(DelinquentOwnersStatWidget::class, 'getStats'))->invoke(new DelinquentOwnersStatWidget);

        $this->assertSame((string) $onTime, (string) $onTimeStats[0]->getValue());
        $this->assertSame((string) $delinquent, (string) $delinquentStats[0]->getValue());
    }
}
