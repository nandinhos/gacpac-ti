<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Admin\Users;
use App\Livewire\Assets;
use App\Livewire\Categories;
use App\Livewire\Custody;
use App\Livewire\Inventory;
use App\Livewire\Maintenance;
use App\Livewire\Sectors;
use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\UncataloguedItem;
use App\Models\User;
use Closure;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function userWithRole(?string $role): User
    {
        $user = User::factory()->create();

        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public static function roles(): array
    {
        return [
            'viewer' => ['viewer'],
            'auditor' => ['auditor'],
            'operator' => ['operator'],
            'sem papel' => [null],
        ];
    }

    /**
     * Monta o componente como admin e troca o usuário antes da chamada: assim a prova
     * é da autorização do próprio método, não só a do mount().
     */
    private function callAs(?string $role, string $component, array $params, Closure $action)
    {
        $test = Livewire::actingAs($this->userWithRole('admin'))->test($component, $params);

        $this->actingAs($this->userWithRole($role));

        return $action($test);
    }

    #[DataProvider('roles')]
    public function test_delete_custody_is_admin_only(?string $role): void
    {
        $custody = CustodyLog::factory()->create();

        $this->callAs($role, Custody\Index::class, [], fn ($test) => $test
            ->set('confirmingDelete', $custody->id)
            ->call('delete'))
            ->assertForbidden();

        $this->assertModelExists($custody);
    }

    #[DataProvider('roles')]
    public function test_checkin_custody_requires_edit_permission(?string $role): void
    {
        $custody = CustodyLog::factory()->create(['checkin_date' => null]);

        $test = $this->callAs($role, Custody\Show::class, ['custodyLog' => $custody], fn ($test) => $test
            ->set('checkinJustification', 'Devolução do material')
            ->call('performCheckin'));

        if ($role === 'operator') {
            $test->assertHasNoErrors();
            $this->assertNotNull($custody->fresh()->checkin_date);

            return;
        }

        $test->assertForbidden();
        $this->assertNull($custody->fresh()->checkin_date);

        $this->callAs($role, Custody\Edit::class, ['custodyLog' => $custody], fn ($test) => $test->call('closeCustody'))
            ->assertForbidden();
        $this->assertNull($custody->fresh()->checkin_date);
    }

    #[DataProvider('roles')]
    public function test_delete_asset_is_admin_only(?string $role): void
    {
        $asset = Asset::factory()->create();

        $this->callAs($role, Assets\Index::class, [], fn ($test) => $test
            ->set('confirmingDelete', $asset->id)
            ->call('delete'))
            ->assertForbidden();

        $this->assertNotNull(Asset::find($asset->id));
    }

    #[DataProvider('roles')]
    public function test_edit_asset_requires_edit_permission(?string $role): void
    {
        $asset = Asset::factory()->create(['name' => 'Original', 'status' => AssetStatus::DISPONIVEL, 'condition' => 'BOM', 'category_id' => Category::factory()]);

        $test = $this->callAs($role, Assets\Edit::class, ['asset' => $asset], fn ($test) => $test
            ->set('notes', 'Alterado')
            ->call('save'));

        if ($role === 'operator') {
            $test->assertHasNoErrors();
            $this->assertSame('Alterado', $asset->fresh()->notes);

            return;
        }

        $test->assertForbidden();
        $this->assertSame('Original', $asset->fresh()->name);
        $this->assertNotSame('Alterado', $asset->fresh()->notes);
    }

    #[DataProvider('roles')]
    public function test_delete_inventory_is_admin_only(?string $role): void
    {
        $inventory = InventoryRecord::factory()->create();

        $this->callAs($role, Inventory\Index::class, [], fn ($test) => $test->call('delete', $inventory->id))
            ->assertForbidden();

        $this->assertModelExists($inventory);
    }

    #[DataProvider('roles')]
    public function test_reopen_inventory_requires_approval_permission(?string $role): void
    {
        $inventory = InventoryRecord::factory()->create(['status' => 'Concluído']);

        $this->callAs($role, Inventory\Index::class, [], fn ($test) => $test
            ->set('reopenId', $inventory->id)
            ->set('reopenJustification', 'Conferência incompleta')
            ->call('confirmReopen'))
            ->assertForbidden();

        $this->callAs($role, Inventory\Show::class, ['inventory' => $inventory], fn ($test) => $test
            ->set('reopenJustification', 'Conferência incompleta')
            ->call('confirmReopen'))
            ->assertForbidden();

        $this->assertSame('Concluído', $inventory->fresh()->status);
        $this->assertDatabaseCount('reopen_history', 0);
    }

    #[DataProvider('roles')]
    public function test_finalize_inventory_requires_inventory_create(?string $role): void
    {
        $inventory = InventoryRecord::factory()->create();

        $test = $this->callAs($role, Inventory\Show::class, ['inventory' => $inventory], fn ($test) => $test->call('finalize'));

        if ($role === 'operator') {
            $this->assertSame('Concluído', $inventory->fresh()->status);

            return;
        }

        $test->assertForbidden();
        $this->assertSame('Em Andamento', $inventory->fresh()->status);
    }

    #[DataProvider('roles')]
    public function test_delete_maintenance_is_admin_only(?string $role): void
    {
        $record = MaintenanceRecord::factory()->create();

        $this->callAs($role, Maintenance\Index::class, ['asset' => $record->asset], fn ($test) => $test->call('delete', $record->id))
            ->assertForbidden();

        $this->assertNotNull(MaintenanceRecord::find($record->id));
    }

    #[DataProvider('roles')]
    public function test_delete_sector_is_admin_only(?string $role): void
    {
        $sector = Sector::factory()->create();

        $this->callAs($role, Sectors\Index::class, [], fn ($test) => $test
            ->set('confirmingDelete', $sector->id)
            ->call('delete'))
            ->assertForbidden();

        $this->assertNotNull(Sector::find($sector->id));
    }

    #[DataProvider('roles')]
    public function test_delete_category_is_admin_only(?string $role): void
    {
        $category = Category::factory()->create();

        $this->callAs($role, Categories\Index::class, [], fn ($test) => $test->call('delete', $category->id))
            ->assertForbidden();

        $this->assertNotNull(Category::find($category->id));
    }

    #[DataProvider('roles')]
    public function test_delete_and_toggle_user_are_admin_only(?string $role): void
    {
        $target = User::factory()->create(['is_active' => true]);

        foreach (['delete', 'toggleStatus'] as $method) {
            $this->callAs($role, Users\Index::class, [], fn ($test) => $test->call($method, $target->id))
                ->assertForbidden();
        }

        $this->assertTrue($target->fresh()->is_active);
    }

    #[DataProvider('roles')]
    public function test_create_user_is_admin_only(?string $role): void
    {
        $this->callAs($role, Users\Create::class, [], fn ($test) => $test
            ->set('name', 'Novo Militar')
            ->set('email', 'novo@gacpac.test')
            ->set('rank', 'Sargento')
            ->set('military_id', '1234567-8')
            ->set('selectedRoles', ['admin'])
            ->call('save'))
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'novo@gacpac.test']);
    }

    public function test_admin_can_delete_what_others_cannot(): void
    {
        $sector = Sector::factory()->create();
        $record = MaintenanceRecord::factory()->create();

        Livewire::actingAs($this->userWithRole('admin'))->test(Sectors\Index::class)
            ->set('confirmingDelete', $sector->id)
            ->call('delete')
            ->assertHasNoErrors();
        Livewire::test(Maintenance\Index::class, ['asset' => $record->asset])
            ->call('delete', $record->id)
            ->assertHasNoErrors();

        $this->assertNull(Sector::find($sector->id));
        $this->assertNull(MaintenanceRecord::find($record->id));
    }

    public function test_return_only_reaches_assets_of_the_custody(): void
    {
        $custody = CustodyLog::factory()->create(['checkin_date' => null]);
        $foreign = Asset::factory()->create(['status' => AssetStatus::EM_USO]);

        Livewire::actingAs($this->userWithRole('operator'))
            ->test(Custody\Edit::class, ['custodyLog' => $custody])
            ->call('confirmReturn', $foreign->id)
            ->set('reason', 'Fim de uso')
            ->call('returnAsset')
            ->assertHasErrors('assetIds');

        $this->assertSame(AssetStatus::EM_USO, $foreign->fresh()->status);
    }

    public function test_uncatalogued_item_of_another_inventory_is_not_reachable(): void
    {
        $inventory = InventoryRecord::factory()->create();
        $item = UncataloguedItem::create([
            'inventory_id' => InventoryRecord::factory()->create()->id,
            'description' => 'Item alheio',
            'found_date' => now(),
        ]);

        Livewire::actingAs($this->userWithRole('admin'))
            ->test(Inventory\Show::class, ['inventory' => $inventory])
            ->set('editingUncataloguedId', $item->id)
            ->set('editingDescription', 'Alterado')
            ->call('updateUncatalogued')
            ->assertStatus(404);

        $this->assertSame('Item alheio', $item->fresh()->description);
    }

    public function test_commission_members_must_be_existing_users(): void
    {
        $admin = $this->userWithRole('admin');

        Livewire::actingAs($admin)->test(Inventory\Create::class)
            ->set('responsible_user_id', $admin->id)
            ->set('is_commission', true)
            ->set('selected_members', [$admin->id, 999999])
            ->call('save')
            ->assertHasErrors(['selected_members.1' => 'exists']);

        $this->assertDatabaseCount('inventory_records', 0);
    }

    #[DataProvider('roles')]
    public function test_reports_and_pdfs_require_permission(?string $role): void
    {
        $inventory = InventoryRecord::factory()->create();
        $allowed = in_array($role, ['auditor', 'operator'], true);
        $this->actingAs($this->userWithRole($role));

        foreach ([
            route('reports.index'),
            route('reports.assets'),
            route('reports.maintenance'),
            route('reports.term', ['user_id' => auth()->id()]),
            route('inventory.pdf', $inventory),
        ] as $url) {
            $this->get($url)->assertStatus($allowed ? 200 : 403);
        }
    }

    public function test_user_without_role_sees_a_clear_message_on_every_page(): void
    {
        $asset = Asset::factory()->create();
        $custody = CustodyLog::factory()->create();
        $inventory = InventoryRecord::factory()->create();
        $sector = Sector::factory()->create();
        $category = Category::factory()->create();
        $user = $this->userWithRole(null);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        foreach ([
            route('dashboard'),
            route('notifications.index'),
            route('assets.index'),
            route('assets.create'),
            route('assets.edit', $asset),
            route('maintenance.index', $asset),
            route('maintenance.create', $asset),
            route('custody.index'),
            route('custody.create'),
            route('custody.show', $custody),
            route('custody.edit', $custody),
            route('custody.print', $custody),
            route('inventory.index'),
            route('inventory.create'),
            route('inventory.show', $inventory),
            route('sectors.index'),
            route('sectors.create'),
            route('sectors.show', $sector),
            route('sectors.edit', $sector),
            route('categories.index'),
            route('categories.create'),
            route('categories.edit', $category),
            route('reports.index'),
            route('admin.users.index'),
            route('admin.audit-logs'),
        ] as $url) {
            $this->get($url)
                ->assertForbidden()
                ->assertSee('Você não tem acesso')
                ->assertSee('Sair');
        }
    }

    public function test_menu_and_buttons_follow_permissions(): void
    {
        Asset::factory()->create();

        $this->actingAs($this->userWithRole('viewer'))
            ->get(route('assets.index'))
            ->assertOk()
            ->assertSee(route('assets.index'))
            ->assertDontSee(route('custody.index'))
            ->assertDontSee(route('reports.index'))
            ->assertDontSee(route('admin.users.index'))
            ->assertDontSee(route('assets.create'))
            ->assertDontSee('confirmDelete(');

        $this->actingAs($this->userWithRole('operator'))
            ->get(route('assets.index'))
            ->assertSee(route('custody.index'))
            ->assertSee(route('assets.create'))
            ->assertDontSee(route('sectors.index'))
            ->assertDontSee('confirmDelete(');

        $this->actingAs($this->userWithRole('admin'))
            ->get(route('assets.index'))
            ->assertSee(route('admin.users.index'))
            ->assertSee('confirmDelete(');
    }

    #[DataProvider('roles')]
    public function test_dashboard_shows_only_what_the_role_can_see(?string $role): void
    {
        $response = $this->actingAs($this->userWithRole($role))->get(route('dashboard'));

        match ($role) {
            null => $response->assertForbidden(),
            'viewer' => $response->assertOk()->assertDontSee('Cautelas Recentes'),
            default => $response->assertOk()->assertSee('Cautelas Recentes'),
        };
    }
}
