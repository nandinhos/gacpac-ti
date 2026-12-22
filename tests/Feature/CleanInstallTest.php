<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CleanInstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_only_roles_and_permissions(): void
    {
        $this->seed();

        $this->assertEqualsCanonicalizing(['admin', 'operator', 'auditor', 'viewer'], Role::pluck('name')->all());
        $this->assertNotSame(0, Permission::count());

        foreach ([User::class, Sector::class, Category::class, Asset::class, CustodyLog::class, InventoryRecord::class, MaintenanceRecord::class] as $model) {
            $this->assertSame(0, $model::count(), "{$model} deveria estar vazio");
        }
    }

    public function test_admin_user_seeder_no_longer_exists(): void
    {
        $this->assertFileDoesNotExist(database_path('seeders/AdminUserSeeder.php'));
    }

    public function test_env_example_declares_the_test_passwords_empty(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^TESTE_SUPERADMIN_SENHA=$/m', $env);
        $this->assertMatchesRegularExpression('/^TESTE_USUARIO_SENHA=$/m', $env);
    }
}
