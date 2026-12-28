<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\GlobalSearch;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use App\Services\GlobalSearchService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function userWithRole(?string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['name' => 'Quem Pesquisa', ...$attributes]);

        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function asset(array $attributes = []): Asset
    {
        return Asset::factory()->create([
            'name' => 'Item qualquer',
            'type' => 'MONITOR',
            'status' => AssetStatus::DISPONIVEL,
            ...$attributes,
        ]);
    }

    /** @return array<string, list<string>> grupo => rótulos */
    private function labels(User $user, string $term): array
    {
        return array_map(
            fn (array $items) => array_column($items, 'label'),
            app(GlobalSearchService::class)->search($user, $term),
        );
    }

    #[Test]
    public function the_header_has_the_search_on_every_screen(): void
    {
        $this->actingAs($this->userWithRole('viewer'))
            ->get(route('assets.index'))
            ->assertOk()
            ->assertSeeLivewire(GlobalSearch::class)
            ->assertSee('id="busca-geral"', false);

        $this->actingAs($this->userWithRole(null))
            ->get(route('profile.edit'))
            ->assertDontSee('id="busca-geral"', false);
    }

    #[Test]
    public function finds_assets_by_bmp_code_serial_and_description_ignoring_case(): void
    {
        $this->asset(['name' => 'Notebook da Seção', 'patrimony_number' => 'BMP-7788', 'qr_code' => 'TI-000123', 'serial_number' => 'SNXYZ99']);
        $admin = $this->userWithRole('admin');

        foreach (['bmp-7788', 'ti-000123', 'snxyz', 'da seção'] as $term) {
            $this->assertSame(['Notebook da Seção'], $this->labels($admin, $term)['Ativos'] ?? [], $term);
        }
    }

    #[Test]
    public function finds_custody_by_number_and_military_by_name(): void
    {
        $soldier = User::factory()->create(['name' => 'Fulano Procurado', 'rank' => null]);
        $log = CustodyLog::factory()->create(['cautela_number' => 'C-2026-0042', 'user_id' => $soldier->id]);
        $admin = $this->userWithRole('admin');

        $found = app(GlobalSearchService::class)->search($admin, '2026-0042');
        $this->assertSame(['Cautelas'], array_keys($found));
        $this->assertSame(route('custody.show', $log), $found['Cautelas'][0]['url']);

        $found = app(GlobalSearchService::class)->search($admin, 'procurado');
        $this->assertSame(['Militares'], array_keys($found));
        $this->assertSame(route('admin.users.show', $soldier), $found['Militares'][0]['url']);
    }

    #[Test]
    public function each_group_stops_at_five_results(): void
    {
        foreach (range(1, 7) as $i) {
            $soldier = User::factory()->create(['name' => "Lote {$i}"]);
            $this->asset(['name' => "Lote {$i}"]);
            CustodyLog::factory()->create(['cautela_number' => "Lote-{$i}", 'user_id' => $soldier->id]);
        }

        $found = $this->labels($this->userWithRole('admin'), 'lote');

        $this->assertSame(['Ativos' => 5, 'Cautelas' => 5, 'Militares' => 5], array_map(count(...), $found));
    }

    public static function groupsByRole(): array
    {
        return [
            'administrador' => ['admin', ['Ativos', 'Cautelas', 'Militares']],
            'operador' => ['operator', ['Ativos', 'Cautelas']],
            'auditor' => ['auditor', ['Ativos', 'Cautelas']],
            'consulta' => ['viewer', ['Ativos']],
            'sem papel' => [null, []],
        ];
    }

    #[Test]
    #[DataProvider('groupsByRole')]
    public function each_group_only_appears_to_who_can_see_the_record(?string $role, array $groups): void
    {
        $soldier = User::factory()->create(['name' => 'Alvo Militar']);
        $this->asset(['name' => 'Alvo Ativo']);
        CustodyLog::factory()->create(['cautela_number' => 'Alvo-Cautela', 'user_id' => $soldier->id]);
        $user = $this->userWithRole($role);

        $this->assertSame($groups, array_keys($this->labels($user, 'alvo')));

        // O mesmo pelo componente: o que o papel não vê nem chega ao HTML.
        $screen = Livewire::actingAs($user)->test(GlobalSearch::class)->set('term', 'alvo');

        // O nome de quem recebeu aparece na cautela; o registro do militar é o link para a ficha dele.
        foreach ([
            'Ativos' => 'Alvo Ativo',
            'Cautelas' => 'Alvo-Cautela',
            'Militares' => route('admin.users.show', $soldier),
        ] as $group => $text) {
            in_array($group, $groups, true)
                ? $screen->assertSeeHtml('aria-label="'.$group.'"')->assertSeeHtml($text)
                : $screen->assertDontSeeHtml('aria-label="'.$group.'"')->assertDontSeeHtml($text);
        }
    }

    #[Test]
    public function asset_link_opens_the_screen_or_the_sheet_according_to_the_permission(): void
    {
        $monitor = $this->asset(['name' => 'Ficha monitor']);
        $computer = $this->asset(['name' => 'Ficha servidor', 'type' => 'SERVIDOR']);
        $search = app(GlobalSearchService::class);

        $asViewer = array_column($search->search($this->userWithRole('viewer'), 'ficha')['Ativos'], 'url', 'label');
        $this->assertSame(route('assets.sheet', $monitor), $asViewer['Ficha monitor']);
        $this->assertSame(route('assets.edit', $computer), $asViewer['Ficha servidor']);

        $asOperator = array_column($search->search($this->userWithRole('operator'), 'ficha')['Ativos'], 'url', 'label');
        $this->assertSame(route('assets.edit', $monitor), $asOperator['Ficha monitor']);
    }

    #[Test]
    public function starts_at_two_characters(): void
    {
        $this->asset(['name' => 'Xerox antiga']);
        $screen = Livewire::actingAs($this->userWithRole('admin'))->test(GlobalSearch::class);

        foreach (['x', ' x ', ''] as $short) {
            $screen->set('term', $short)->assertDontSee('Xerox antiga')->assertDontSee('Nenhum resultado');
        }

        $screen->set('term', 'xe')->assertSee('Xerox antiga');
        $screen->set('term', 'zz')->assertSee('Nenhum resultado');
    }

    #[Test]
    public function percent_and_underscore_are_plain_text(): void
    {
        $this->asset(['name' => 'Cabo 100% cobre']);
        $this->asset(['name' => 'Cabo 1000 metros']);
        $this->asset(['name' => 'Rack_A1']);
        $this->asset(['name' => 'Rack BA1']);
        $this->asset(['name' => 'Pasta C:\\temp']);
        $admin = $this->userWithRole('admin');

        $this->assertSame(['Cabo 100% cobre'], $this->labels($admin, '100%')['Ativos']);
        $this->assertSame(['Rack_A1'], $this->labels($admin, 'k_')['Ativos']);
        $this->assertSame(['Pasta C:\\temp'], $this->labels($admin, ':\\t')['Ativos']);
        $this->assertSame([], $this->labels($admin, '%%'));
        $this->assertSame([], $this->labels($admin, '__'));
    }

    #[Test]
    public function invalid_input_searches_nothing(): void
    {
        $this->asset();

        foreach (["It\0em", "It\xC3em", str_repeat('a', 256), ['Item']] as $value) {
            $this->assertNull(app(GlobalSearchService::class)->term($value));
        }

        Livewire::actingAs($this->userWithRole('admin'))->test(GlobalSearch::class)
            ->set('term', ['Item'])
            ->assertOk()
            ->assertDontSee('Item qualquer');
    }

    #[Test]
    public function exact_bmp_comes_first(): void
    {
        // Pelo nome, os que só contêm o número viriam antes; e cinco deles encheriam o grupo.
        foreach (range(1, 6) as $i) {
            $this->asset(['name' => "A{$i}", 'patrimony_number' => "ab500{$i}"]);
        }
        $this->asset(['name' => 'Zebra', 'patrimony_number' => 'AB500']);

        $found = $this->labels($this->userWithRole('admin'), 'ab500')['Ativos'];

        $this->assertSame('Zebra', $found[0]);
        $this->assertCount(5, $found);
    }
}
