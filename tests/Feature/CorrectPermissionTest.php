<?php

namespace Tests\Feature;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CorrectPermissionTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_27_100000_add_assets_correct_permission.php';

    public function test_seeder_gives_assets_correct_only_to_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(['admin'], Permission::findByName('assets.correct', 'web')->roles->pluck('name')->all());
    }

    public function test_migration_gives_the_permission_to_an_existing_installation_without_resetting_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Permission::findByName('assets.correct', 'web')->delete();
        Role::findByName('operator', 'web')->givePermissionTo('assets.delete');

        (require base_path(self::MIGRATION))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertSame(['admin'], Permission::findByName('assets.correct', 'web')->roles->pluck('name')->all());
        $this->assertTrue(Role::findByName('operator', 'web')->hasPermissionTo('assets.delete'));
    }
}
