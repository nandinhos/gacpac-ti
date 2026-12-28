<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\AssetCorrection;
use App\Models\AssetDischarge;
use App\Models\AssetPhoto;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\UncataloguedItem;
use App\Models\User;
use App\Notifications\InventoryAssignedNotification;
use App\Services\DemoDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_TABLES = [
        'sectors', 'categories', 'users', 'assets', 'custody_logs', 'inventory_records',
        'maintenance_records', 'uncatalogued_items', 'asset_photos', 'asset_corrections', 'asset_discharges',
        'asset_configuration_changes',
    ];

    private const ALL_TABLES = [
        ...self::DEMO_TABLES,
        'custody_assets', 'custody_returns', 'custody_documents', 'inventory_assets', 'inventory_commission_members', 'reopen_history',
        'notifications', 'personal_access_tokens', 'audit_logs', 'model_has_roles',
    ];

    private const BADGE = '/>\s*Exemplo\s*<\/span>/';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_is_demo_is_an_indexed_boolean_defaulting_to_false(): void
    {
        foreach (self::DEMO_TABLES as $table) {
            $column = collect(Schema::getColumns($table))->firstWhere('name', 'is_demo');

            $this->assertSame('bool', $column['type_name'], $table);
            $this->assertStringContainsString('false', $column['default'], $table);
            $this->assertTrue(Schema::hasIndex($table, ['is_demo']), $table);
        }
    }

    public function test_is_demo_cannot_be_mass_assigned_or_sent_through_the_api(): void
    {
        $models = [
            Sector::class, Category::class, User::class, Asset::class, CustodyLog::class,
            InventoryRecord::class, MaintenanceRecord::class, UncataloguedItem::class, AssetPhoto::class, AssetCorrection::class, AssetDischarge::class,
            AssetConfigurationChange::class,
        ];

        foreach ($models as $model) {
            $this->assertFalse((new $model)->isFillable('is_demo'), $model);
        }

        Sanctum::actingAs($this->adminUser());

        $this->postJson('/api/sectors', ['name' => 'Setor Real', 'is_demo' => true])->assertSuccessful();

        $this->assertFalse(Sector::where('name', 'Setor Real')->firstOrFail()->is_demo);
    }

    public function test_load_creates_a_coherent_set(): void
    {
        $this->artisan('demo:load')->expectsConfirmation('Carregar os dados de exemplo?', 'yes')->assertSuccessful();

        foreach (self::DEMO_TABLES as $table) {
            $this->assertGreaterThan(0, DB::table($table)->where('is_demo', true)->count(), $table);
            $this->assertSame(0, DB::table($table)->where('is_demo', false)->count(), $table);
        }

        $open = CustodyLog::open()->sole();
        $this->assertSame(1, CustodyLog::closed()->count());

        foreach ($open->assets as $asset) {
            $this->assertSame(AssetStatus::EM_USO, $asset->status);
            $this->assertSame($open->user_id, $asset->custodian_user_id);
        }

        foreach (CustodyLog::closed()->sole()->assets as $asset) {
            $this->assertSame(AssetStatus::DISPONIVEL, $asset->status);
        }

        $this->assertEqualsCanonicalizing(
            ['Em Andamento', 'Concluído'],
            InventoryRecord::pluck('status')->all()
        );

        $overdue = MaintenanceRecord::overdue()->sole();
        $this->assertSame(AssetStatus::MANUTENCAO, $overdue->asset->status);
        $this->assertSame(1, Category::whereNotNull('parent_id')->count());
        Storage::disk('local')->assertExists(AssetPhoto::whereNull('moment')->sole()->url);

        // O ciclo inteiro num computador: fábrica, upgrade, fotos e cautela com a configuração nova.
        $upgraded = Asset::where('qr_code', 'EXEMPLO-0009')->sole();
        $this->assertTrue($upgraded->is_modified);
        $this->assertSame(AssetStatus::EM_USO, $upgraded->status);
        $this->assertTrue($upgraded->maintenanceRecords()->sole()->is_upgrade);
        $this->assertSame(['ANTES', 'DEPOIS'], $upgraded->photos()->orderBy('id')->get()->map(fn ($photo) => $photo->moment->value)->all());
        $upgraded->photos->each(fn ($photo) => Storage::disk('local')->assertExists($photo->url));
        $this->assertSame('16 GB DDR4', json_decode($open->assets->find($upgraded->id)->pivot->configuration, true)['MEMORIA']);

        $desktop = Asset::where('qr_code', 'EXEMPLO-0001')->sole();
        $this->assertTrue($desktop->is_modified);
        $this->assertSame(5, $desktop->configurationChanges()->count());

        $correction = AssetCorrection::sole();
        $this->assertSame($correction->corrected_fields['name']['new'], $correction->asset->name);
        Storage::disk('local')->assertExists($correction->document_path);

        $discharge = AssetDischarge::sole();
        $this->assertTrue($discharge->asset->isDischarged());
        $this->assertTrue($discharge->isIntact());
    }

    public function test_loading_twice_does_not_duplicate(): void
    {
        $this->artisan('demo:load --force')->assertSuccessful();
        $before = $this->snapshot();

        $this->artisan('demo:load --force')
            ->expectsOutputToContain('já estão carregados')
            ->assertSuccessful();

        $this->assertEquals($before, $this->snapshot());
    }

    public function test_nobody_can_log_in_as_a_demo_user(): void
    {
        app(DemoDataService::class)->load();

        foreach (User::all() as $user) {
            foreach (['password', '', $user->email, $user->name] as $guess) {
                $this->assertFalse(Auth::validate(['email' => $user->email, 'password' => $guess]));
            }
        }

        $this->assertSame(User::count(), User::pluck('password')->unique()->count());
    }

    public function test_clear_removes_every_demo_trace_and_keeps_real_data_identical(): void
    {
        $real = $this->createRealData();
        $before = $this->snapshot();

        app(DemoDataService::class)->load();

        $demoUser = User::where('is_demo', true)->firstOrFail();
        $demoAsset = Asset::where('is_demo', true)->firstOrFail();
        $demoInventory = InventoryRecord::where('is_demo', true)->firstOrFail();
        $demoCustody = CustodyLog::where('is_demo', true)->firstOrFail();

        $demoUser->createToken('exemplo');
        $demoUser->assignRole('admin');
        $demoUser->notify(new InventoryAssignedNotification($demoInventory));
        // Aviso entregue a um usuário real sobre um registro de exemplo.
        $real->notify(new InventoryAssignedNotification($demoInventory));

        Storage::disk('public')->put('profile-photos/exemplo.png', 'x');
        $demoUser->forceFill(['profile_photo_path' => 'profile-photos/exemplo.png'])->save();
        Storage::disk('local')->put('signed-documents/exemplo.pdf', 'x');
        $demoCustody->update(['signed_term_url' => 'signed-documents/exemplo.pdf']);
        // Termo já trocado, só no histórico: o arquivo também sai.
        Storage::disk('local')->put('signed-documents/trocado.pdf', 'x');
        $demoCustody->documents()->create(['path' => 'signed-documents/trocado.pdf', 'uploaded_by' => $real->id]);
        $demoPhotos = AssetPhoto::where('is_demo', true)->pluck('url')->all();
        $this->assertCount(3, $demoPhotos);
        AssetPhoto::where('is_demo', true)->whereNull('moment')->firstOrFail()->delete();
        InventoryRecord::where('is_demo', true)->where('status', 'Em Andamento')->firstOrFail()->delete();
        $demoAsset->delete(); // excluído logicamente também sai
        // Correção feita na tela sobre um ativo de exemplo não trava a limpeza.
        $extra = AssetCorrection::factory()->create(['asset_id' => $demoAsset->id, 'user_id' => $real->id]);
        Storage::disk('local')->put($extra->document_path, 'x');
        $documents = AssetCorrection::whereIn('asset_id', Asset::withTrashed()->where('is_demo', true)->select('id'))->pluck('document_path')->all();
        $this->assertCount(2, $documents);
        // Configuração registrada na tela sobre um ativo de exemplo também sai com ele.
        AssetConfigurationChange::factory()->create(['asset_id' => $demoAsset->id, 'user_id' => $real->id]);

        $this->artisan('demo:clear')
            ->expectsConfirmation('Apagar todos os dados de exemplo?', 'yes')
            ->assertSuccessful();

        $this->assertEquals($before, $this->snapshot());

        foreach (self::DEMO_TABLES as $table) {
            $this->assertSame(0, DB::table($table)->where('is_demo', true)->count(), $table);
        }

        Storage::disk('local')->assertMissing([...$demoPhotos, 'signed-documents/exemplo.pdf', 'signed-documents/trocado.pdf', ...$documents]);
        Storage::disk('public')->assertMissing('profile-photos/exemplo.png');
        Storage::disk('local')->assertExists('asset-photos/real.png');
    }

    public function test_listings_mark_demo_records_with_the_badge(): void
    {
        app(DemoDataService::class)->load();
        $this->actingAs($this->adminUser());

        $asset = Asset::where('is_demo', true)->where('qr_code', 'EXEMPLO-0002')->sole();
        $sector = $asset->sector;
        $custody = CustodyLog::open()->sole();

        $screens = [
            route('dashboard'),
            route('assets.index'),
            route('custody.index'),
            route('custody.show', $custody),
            route('custody.edit', $custody),
            route('inventory.index'),
            route('inventory.show', InventoryRecord::where('status', 'Em Andamento')->sole()),
            route('maintenance.index', MaintenanceRecord::overdue()->sole()->asset_id),
            route('sectors.index'),
            route('sectors.show', $sector),
            route('categories.index'),
            route('admin.users.index'),
            route('assets.edit', ['asset' => $asset, 'tab' => 'fotos']),
        ];

        foreach ($screens as $url) {
            $this->assertMatchesRegularExpression(self::BADGE, $this->get($url)->assertOk()->getContent(), $url);
        }
    }

    public function test_real_records_have_no_badge(): void
    {
        $this->actingAs($this->createRealData());

        foreach (['dashboard', 'assets.index', 'custody.index', 'inventory.index', 'sectors.index', 'categories.index', 'admin.users.index'] as $route) {
            $this->assertDoesNotMatchRegularExpression(self::BADGE, $this->get(route($route))->assertOk()->getContent(), $route);
        }
    }

    public static function conflicts(): array
    {
        return [
            'cautela de usuário de exemplo' => ['custody_user', 'é de um usuário de exemplo'],
            'cautela real com ativo de exemplo' => ['custody_demo_asset', 'contém o ativo de exemplo'],
            'documento de cautela real' => ['custody_document', 'Documento de cautela #'],
            'cautela de exemplo com ativo real' => ['custody_real_asset', 'contém o ativo real'],
            'ativo em setor' => ['asset_sector', 'está em um setor de exemplo'],
            'ativo em categoria' => ['asset_category', 'usa uma categoria de exemplo'],
            'ativo excluído com usuário' => ['asset_custodian', 'está com um usuário de exemplo'],
            'ativo com peças conferidas' => ['asset_parts_checker', 'teve as peças conferidas'],
            'inventário de setor' => ['inventory_sector', 'é de um setor de exemplo'],
            'inventário com responsável' => ['inventory_responsible', 'tem um responsável de exemplo'],
            'inventário com ativo' => ['inventory_asset', 'contém o ativo de exemplo'],
            'inventário reaberto' => ['inventory_reopen', 'foi reaberto por um usuário de exemplo'],
            'comissão' => ['commission', 'Comissão do inventário'],
            'item em inventário' => ['item_inventory', 'está em um inventário de exemplo'],
            'item com autor' => ['item_creator', 'foi registrado por um usuário de exemplo'],
            'manutenção' => ['maintenance', 'é de um ativo de exemplo'],
            'foto' => ['photo', 'Foto #'],
            'correção' => ['correction', 'foi feita por um usuário de exemplo'],
            'descarga' => ['discharge', 'Descarga #'],
            'configuração com autor' => ['configuration_author', 'foi registrada ou anulada'],
            'configuração anulada' => ['configuration_annuller', 'foi registrada ou anulada'],
            'subcategoria' => ['subcategory', 'Subcategoria #'],
            'usuário em setor' => ['user_sector', 'está em um setor de exemplo'],
        ];
    }

    #[DataProvider('conflicts')]
    public function test_clear_deletes_nothing_when_a_real_record_depends_on_demo(string $case, string $message): void
    {
        app(DemoDataService::class)->load();

        $sector = Sector::where('is_demo', true)->firstOrFail();
        $category = Category::where('is_demo', true)->firstOrFail();
        $user = User::where('is_demo', true)->firstOrFail();
        $asset = Asset::where('is_demo', true)->firstOrFail();
        $inventory = InventoryRecord::where('is_demo', true)->firstOrFail();
        $clean = ['sector_id' => null, 'category_id' => null];
        $realAsset = fn (array $data = []) => Asset::factory()->create($data + $clean);
        $realInventory = fn (array $data = []) => InventoryRecord::factory()->create($data + [
            'sector_id' => null, 'responsible_user_id' => User::factory(),
        ]);

        match ($case) {
            'custody_user' => CustodyLog::factory()->create(['user_id' => $user->id]),
            'custody_demo_asset' => CustodyLog::factory()->create()->assets()->attach($asset),
            'custody_document' => CustodyLog::factory()->create()->documents()->create(['path' => 'signed-documents/x.pdf', 'uploaded_by' => $user->id]),
            'custody_real_asset' => CustodyLog::where('is_demo', true)->firstOrFail()->assets()->attach($realAsset()),
            'asset_sector' => $realAsset(['sector_id' => $sector->id]),
            'asset_category' => $realAsset(['category_id' => $category->id]),
            'asset_custodian' => $realAsset(['custodian_user_id' => $user->id])->delete(),
            'asset_parts_checker' => $realAsset()->forceFill(['upgrade_parts_checked_by' => $user->id])->save(),
            'inventory_sector' => $realInventory(['sector_id' => $sector->id]),
            'inventory_responsible' => $realInventory(['responsible_user_id' => $user->id]),
            'inventory_asset' => $realInventory()->assets()->attach($asset),
            'inventory_reopen' => $realInventory()->reopenHistory()->create([
                'reopened_by_user_id' => $user->id, 'reopened_at' => now(), 'justification' => 'Recontagem',
            ]),
            'commission' => $realInventory()->commissionMembers()->attach($user),
            'item_inventory' => UncataloguedItem::factory()->create(['inventory_id' => $inventory->id]),
            'item_creator' => UncataloguedItem::factory()->create([
                'inventory_id' => $realInventory()->id, 'created_by_user_id' => $user->id,
            ]),
            'maintenance' => MaintenanceRecord::factory()->create(['asset_id' => $asset->id]),
            'photo' => AssetPhoto::factory()->create(['asset_id' => $asset->id]),
            'correction' => AssetCorrection::factory()->create(['asset_id' => $realAsset()->id, 'user_id' => $user->id]),
            'discharge' => AssetDischarge::factory()->create(['asset_id' => $realAsset()->id, 'user_id' => $user->id]),
            'configuration_author' => AssetConfigurationChange::factory()->create(['asset_id' => $realAsset()->id, 'user_id' => $user->id]),
            'configuration_annuller' => AssetConfigurationChange::factory()->create(['asset_id' => $realAsset()->id, 'user_id' => User::factory()])->annul($user, 'engano'),
            'subcategory' => Category::factory()->create(['parent_id' => $category->id]),
            'user_sector' => User::factory()->create(['sector_id' => $sector->id]),
        };

        $before = $this->snapshot();

        $this->artisan('demo:clear --force')
            ->expectsOutputToContain('Nada foi apagado')
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertEquals($before, $this->snapshot());
        AssetPhoto::where('is_demo', true)->pluck('url')->each(fn ($url) => Storage::disk('local')->assertExists($url));
    }

    public function test_clear_lists_every_conflict(): void
    {
        app(DemoDataService::class)->load();
        $sector = Sector::where('is_demo', true)->firstOrFail();

        $first = User::factory()->create(['sector_id' => $sector->id]);
        $second = User::factory()->create(['sector_id' => $sector->id]);

        $this->assertSame([
            "Usuário #{$first->id} está em um setor de exemplo (#{$sector->id}).",
            "Usuário #{$second->id} está em um setor de exemplo (#{$sector->id}).",
        ], app(DemoDataService::class)->clear());
    }

    public function test_commands_ask_for_confirmation(): void
    {
        $this->artisan('demo:load')
            ->expectsConfirmation('Carregar os dados de exemplo?', 'no')
            ->assertFailed();
        $this->assertSame(0, User::count());

        app(DemoDataService::class)->load();

        $this->artisan('demo:clear')
            ->expectsConfirmation('Apagar todos os dados de exemplo?', 'no')
            ->assertFailed();
        $this->assertGreaterThan(0, User::count());
    }

    public function test_commands_refuse_production_unless_forced(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('demo:load')->expectsOutputToContain('Recusado em produção')->assertFailed();
        $this->assertSame(0, User::count());

        $this->artisan('demo:load --force')->assertSuccessful();

        $this->artisan('demo:clear')->expectsOutputToContain('Recusado em produção')->assertFailed();
        $this->assertGreaterThan(0, User::count());

        $this->artisan('demo:clear --force')->assertSuccessful();
        $this->assertSame(0, User::count());
    }

    /**
     * Um pouco de cada coisa, com histórico, para provar que a limpeza não encosta.
     */
    private function createRealData(): User
    {
        $admin = $this->adminUser();
        $sector = Sector::factory()->create();
        $category = Category::factory()->create();
        $asset = Asset::factory()->create(['sector_id' => $sector->id, 'category_id' => $category->id]);
        $custody = CustodyLog::factory()->create(['user_id' => $admin->id]);
        $custody->assets()->attach($asset);
        $inventory = InventoryRecord::factory()->create(['sector_id' => $sector->id, 'responsible_user_id' => $admin->id]);
        $inventory->assets()->attach($asset);
        $inventory->commissionMembers()->attach($admin);
        UncataloguedItem::factory()->create(['inventory_id' => $inventory->id, 'created_by_user_id' => $admin->id]);
        MaintenanceRecord::factory()->create(['asset_id' => $asset->id]);
        Storage::disk('local')->put('asset-photos/real.png', 'x');
        AssetPhoto::factory()->create(['asset_id' => $asset->id, 'url' => 'asset-photos/real.png']);
        AssetCorrection::factory()->create(['asset_id' => $asset->id, 'user_id' => $admin->id]);
        AssetDischarge::factory()->create(['asset_id' => $asset->id, 'user_id' => $admin->id]);
        AssetConfigurationChange::factory()->create(['asset_id' => $asset->id, 'user_id' => $admin->id]);
        $admin->createToken('real');
        $admin->notify(new InventoryAssignedNotification($inventory));

        return $admin;
    }

    private function snapshot(): array
    {
        return collect(self::ALL_TABLES)->mapWithKeys(fn (string $table) => [
            $table => DB::table($table)->get()->map(fn ($row) => json_encode($row))->sort()->values()->all(),
        ])->all();
    }
}
