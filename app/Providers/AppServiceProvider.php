<?php

namespace App\Providers;

use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\ShareContribution;
use App\Models\ShareHolding;
use App\Models\ShareMovement;
use App\Models\User;
use App\Notifications\BrandedResetPassword;
use App\Policies\DocumentPolicy;
use App\Policies\DocumentTypePolicy;
use App\Policies\LotePolicy;
use App\Policies\PartnerChargePolicy;
use App\Policies\PropietarioPolicy;
use App\Policies\UserPolicy;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ResetPassword::class, BrandedResetPassword::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        FilamentAsset::register([
            Js::make('chilean-number-input', resource_path('js/chilean-number-input.js'))
                ->html('<script>'.file_get_contents(resource_path('js/chilean-number-input.js')).'</script>'),
        ]);

        // Livewire's direct S3 upload signs an ACL header that R2 does not support.
        config()->set('livewire.temporary_file_upload.disk', 'local');

        Relation::morphMap([
            Propietario::class => Propietario::class,
            ShareHolding::class => ShareHolding::class,
            ShareMovement::class => ShareMovement::class,
            ShareContribution::class => ShareContribution::class,
            Lote::class => Lote::class,
            Expense::class => Expense::class,
            ExpenseFundingPayment::class => ExpenseFundingPayment::class,
            Collection::class => Collection::class,
            CommunitySetting::class => CommunitySetting::class,
            PartnerCharge::class => PartnerCharge::class,
        ]);

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Propietario::class, PropietarioPolicy::class);
        Gate::policy(Lote::class, LotePolicy::class);
        Gate::policy(PartnerCharge::class, PartnerChargePolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(DocumentType::class, DocumentTypePolicy::class);
    }
}
