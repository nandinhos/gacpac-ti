<?php

namespace Tests\Feature;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_seeder_creates_the_new_permissions(): void
    {
        $expected = [
            'custody.view', 'custody.create', 'custody.edit', 'custody.delete',
            'sectors.manage', 'categories.manage', 'maintenance.delete',
        ];

        $this->assertEqualsCanonicalizing(
            $expected,
            Permission::whereIn('name', $expected)->pluck('name')->all(),
        );
    }

    public function test_each_role_receives_exactly_its_permissions(): void
    {
        $expected = [
            'operator' => [
                'assets.view', 'assets.create', 'assets.edit',
                'inventory.view', 'inventory.create',
                'maintenance.view', 'maintenance.create', 'maintenance.edit',
                'custody.view', 'custody.create', 'custody.edit',
                'reports.view',
            ],
            'auditor' => [
                'assets.view', 'inventory.view', 'maintenance.view', 'custody.view', 'reports.view', 'audit.view',
            ],
            'viewer' => ['assets.view'],
            'admin' => Permission::pluck('name')->all(),
        ];

        foreach ($expected as $role => $permissions) {
            $this->assertEqualsCanonicalizing(
                $permissions,
                Role::findByName($role, 'web')->permissions->pluck('name')->all(),
                "Permissões do papel {$role}",
            );
        }
    }
}
