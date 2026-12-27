<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\MaintenanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Tests\TestCase;

/**
 * O PDF é binário: o teste lê o HTML que vai para o gerador, com os dados do controller.
 */
class ReportContentTest extends TestCase
{
    use RefreshDatabase;

    private string $html = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->adminUser());

        // A fachada resolve 'dompdf.wrapper' a cada chamada
        $this->app->bind('dompdf.wrapper', fn () => new class(fn (string $html) => $this->html = $html)
        {
            public function __construct(private \Closure $keep) {}

            public function loadView(string $view, array $data): self
            {
                ($this->keep)(view($view, $data)->render());

                return $this;
            }

            public function stream(): Response
            {
                return new Response('pdf');
            }
        });
    }

    public function test_assets_report_shows_patrimony_number_values_and_total(): void
    {
        $category = Category::factory()->create(['name' => 'Informática da Seção']);
        Asset::factory()->create(['category_id' => $category->id, 'patrimony_number' => 'BMP-111', 'purchase_value' => 1500.50]);
        Asset::factory()->create(['category_id' => $category->id, 'patrimony_number' => 'BMP-222', 'purchase_value' => 2000]);

        $this->get(route('reports.assets', ['category_id' => $category->id]))->assertOk();

        foreach (['BMP-111', 'BMP-222', 'R$ 1.500,50', 'R$ 2.000,00', 'R$ 3.500,50', 'Categoria: Informática da Seção'] as $text) {
            $this->assertStringContainsString($text, $this->html);
        }

        $this->assertStringNotContainsString("Categoria: {$category->id}", $this->html);
    }

    public function test_term_shows_patrimony_number_values_total_and_city(): void
    {
        $user = User::factory()->create();
        Asset::factory()->create(['custodian_user_id' => $user->id, 'patrimony_number' => 'BMP-333', 'purchase_value' => 1200]);
        Asset::factory()->create(['custodian_user_id' => $user->id, 'patrimony_number' => 'BMP-444', 'purchase_value' => 34.56]);

        $this->get(route('reports.term', ['user_id' => $user->id]))->assertOk();

        foreach (['BMP-333', 'BMP-444', 'R$ 1.200,00', 'R$ 34,56', 'R$ 1.234,56', 'Campo Grande,'] as $text) {
            $this->assertStringContainsString($text, $this->html);
        }

        config(['app.city' => 'Anápolis']);
        $this->get(route('reports.term', ['user_id' => $user->id]))->assertOk();
        $this->assertStringContainsString('Anápolis,', $this->html);
    }

    public function test_maintenance_report_filters_by_the_stored_type(): void
    {
        MaintenanceRecord::factory()->create(['type' => 'preventiva', 'description' => 'Limpeza interna', 'cost' => 80]);
        MaintenanceRecord::factory()->create(['type' => 'corretiva', 'description' => 'Troca de fonte', 'cost' => 250]);

        $this->get(route('reports.maintenance', ['type' => 'preventiva']))->assertOk();
        $this->assertStringContainsString('Limpeza interna', $this->html);
        $this->assertStringContainsString('Preventiva', $this->html);
        $this->assertStringContainsString('R$ 80,00', $this->html);
        $this->assertStringNotContainsString('Troca de fonte', $this->html);

        $this->get(route('reports.maintenance', ['type' => 'corretiva']))->assertOk();
        $this->assertStringContainsString('Troca de fonte', $this->html);
        $this->assertStringNotContainsString('Limpeza interna', $this->html);
    }

    public function test_report_screen_offers_the_stored_types(): void
    {
        $this->get(route('reports.index'))
            ->assertSee('value="preventiva"', false)
            ->assertSee('value="corretiva"', false);
    }
}
