<?php

namespace Tests\Feature\Owner;

use App\Filament\Owner\Pages\Dashboard;
use App\Filament\Owner\Pages\EstadoDeCuenta;
use App\Filament\Owner\Resources\Cobros\MisCobrosResource;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use App\Filament\Owner\Resources\CommunicationResource;
use App\Filament\Owner\Resources\Documents\DocumentResource;
use App\Filament\Owner\Resources\ShareHoldingResource;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PanelNavigationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('ownerPages')]
    public function test_owner_pages_do_not_render_manual_breadcrumbs(string $page, string $title, string $breadcrumb): void
    {
        Role::findOrCreate('propietario', 'web');
        $user = User::factory()->create();
        $user->assignRole('propietario');
        Propietario::factory()->create(['user_id' => $user->id]);
        Filament::setCurrentPanel(Filament::getPanel('owner'));

        $this->actingAs($user)->get($page::getUrl())
            ->assertOk()
            ->assertSee($title)
            ->assertDontSee($breadcrumb)
            ->assertDontSee('fi-breadcrumbs', escape: false);
    }

    public static function ownerPages(): array
    {
        return [
            'mi resumen' => [Dashboard::class, 'Mi resumen', 'Inicio / Mi comunidad'],
            'estado de cuenta' => [EstadoDeCuenta::class, 'Mi estado de cuenta', 'Mi comunidad / Finanzas / Estado de cuenta'],
            'mis cobros' => [MisCobrosResource::class, 'Mis cobros', 'Mi comunidad › Finanzas › Mis cobros'],
            'mis pagos' => [MyCollectionsResource::class, 'Mis pagos', 'Mi comunidad / Finanzas / Mis pagos'],
        ];
    }

    #[DataProvider('pagesWithHeadingIcons')]
    public function test_content_heading_displays_an_icon_next_to_its_title(string $resource, string $title, string|Heroicon $icon): void
    {
        Role::findOrCreate('propietario', 'web');
        $user = User::factory()->create();
        $user->assignRole('propietario');
        Propietario::factory()->create(['user_id' => $user->id]);
        Filament::setCurrentPanel(Filament::getPanel('owner'));

        $this->assertSame($resource::getNavigationIcon(), $icon);

        $response = $this->actingAs($user)->get($resource::getUrl())
            ->assertOk();

        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        if (in_array($resource, [ShareHoldingResource::class, CommunicationResource::class, DocumentResource::class], true)) {
            $this->assertCount(1, $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " fi-page ") and contains(concat(" ", normalize-space(@class), " "), " owner-page-inset ")]'));
            $response->assertSee('.owner-page-inset { padding: 26px; }', escape: false)
                ->assertSee('@media (max-width: 640px) { .owner-page-inset { padding: 0; } }', escape: false);
        }

        if ($resource === Dashboard::class) {
            $response->assertSee('padding: 26px; border-radius: 16px;', escape: false)
                ->assertSee('.owner-dashboard { padding: 0; }', escape: false);
        }

        $headings = $xpath->query('//div[@class="owner-content-heading" or @class="od-title-line"]');

        $this->assertCount(1, $headings);
        $this->assertSame($title, trim($xpath->query('.//h1', $headings->item(0))->item(0)->textContent));
        $icons = $xpath->query('.//span[@aria-hidden="true"]//svg', $headings->item(0));
        $this->assertCount(1, $icons);

        $expectedIcon = new \DOMDocument;
        $expectedIcon->loadXML(svg($icon instanceof Heroicon ? $icon->getIconForSize(IconSize::Large) : $icon)->toHtml());
        $this->assertSame(
            $expectedIcon->getElementsByTagName('path')->item(0)->getAttribute('d'),
            $icons->item(0)->getElementsByTagName('path')->item(0)->getAttribute('d'),
        );
    }

    public static function pagesWithHeadingIcons(): array
    {
        return [
            'mi resumen' => [Dashboard::class, 'Mi resumen', 'heroicon-o-home'],
            'mi participación' => [ShareHoldingResource::class, 'Mi Participación', 'heroicon-o-chart-pie'],
            'mis cobros' => [MisCobrosResource::class, 'Mis cobros', 'heroicon-o-currency-dollar'],
            'mis pagos' => [MyCollectionsResource::class, 'Mis pagos', 'heroicon-o-banknotes'],
            'mis comunicados' => [CommunicationResource::class, 'Mis Comunicados', 'heroicon-o-envelope'],
            'mis documentos' => [DocumentResource::class, 'Mis Documentos', Heroicon::OutlinedDocumentText],
        ];
    }

    public function test_breadcrumbs_are_disabled_for_the_owner_panel(): void
    {
        $this->assertFalse(Filament::getPanel('owner')->hasBreadcrumbs());
    }

    public function test_breadcrumbs_remain_enabled_for_the_admin_panel(): void
    {
        $this->assertTrue(Filament::getPanel('admin')->hasBreadcrumbs());
    }
}
