<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\Sector;
use App\Models\User;
use App\Policies\CategoryPolicy;
use App\Policies\CustodyLogPolicy;
use App\Policies\SectorPolicy;
use App\Policies\UserPolicy;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public static function policies(): array
    {
        return [
            'cautela' => [CustodyLog::class, CustodyLogPolicy::class, ['custody.view', 'custody.create', 'custody.edit', 'custody.delete']],
            'setor' => [Sector::class, SectorPolicy::class, array_fill(0, 4, 'sectors.manage')],
            'categoria' => [Category::class, CategoryPolicy::class, array_fill(0, 4, 'categories.manage')],
            'usuário' => [User::class, UserPolicy::class, array_fill(0, 4, 'users.manage')],
        ];
    }

    #[DataProvider('policies')]
    public function test_policy_maps_each_ability_to_its_permission(string $model, string $policy, array $permissions): void
    {
        $this->assertInstanceOf($policy, Gate::getPolicyFor($model));

        [$view, $create, $edit, $delete] = $permissions;
        $record = $model::factory()->create();

        foreach ([
            'viewAny' => [$view, $model],
            'view' => [$view, $record],
            'create' => [$create, $model],
            'update' => [$edit, $record],
            'delete' => [$delete, $record],
        ] as $ability => [$permission, $argument]) {
            $user = User::factory()->create();
            $this->assertFalse($user->can($ability, $argument), "{$ability} sem permissão");

            $user->givePermissionTo($permission);
            $this->assertTrue($user->can($ability, $argument), "{$ability} com {$permission}");
        }
    }

    public function test_permission_checks_do_not_write_to_the_log(): void
    {
        $user = User::factory()->create();
        $user->assignRole('viewer');
        Log::spy();

        $this->assertTrue($user->can('assets.view'));
        $this->assertFalse($user->can('assets.delete'));
        $this->assertFalse($user->can('ability.inexistente'));

        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('warning');
    }
}
