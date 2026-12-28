<?php

namespace Tests\Feature\Api;

use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\Sector;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_ONLY = ['admin'];

    private const CUSTODY_READ = ['admin', 'operator', 'auditor'];

    private const CUSTODY_WRITE = ['admin', 'operator'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public static function roles(): array
    {
        return [
            'admin' => ['admin'],
            'operator' => ['operator'],
            'auditor' => ['auditor'],
            'viewer' => ['viewer'],
            'sem papel' => [null],
        ];
    }

    #[DataProvider('roles')]
    public function test_sector_actions(?string $role): void
    {
        $this->actingAsRole($role);
        $sector = Sector::factory()->create();

        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->getJson('/api/sectors'));
        $this->assertAccess($role, self::ADMIN_ONLY, 201, $this->postJson('/api/sectors', ['name' => 'Setor novo']));
        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->getJson("/api/sectors/{$sector->id}"));
        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->putJson("/api/sectors/{$sector->id}", ['name' => 'Setor alterado']));
        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->deleteJson("/api/sectors/{$sector->id}"));
    }

    #[DataProvider('roles')]
    public function test_category_actions(?string $role): void
    {
        $this->actingAsRole($role);
        $category = Category::factory()->create();

        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->getJson('/api/categories'));
        $this->assertAccess($role, self::ADMIN_ONLY, 201, $this->postJson('/api/categories', ['name' => 'Categoria nova']));
        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->getJson("/api/categories/{$category->id}"));
        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->putJson("/api/categories/{$category->id}", ['name' => 'Categoria alterada']));
        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->deleteJson("/api/categories/{$category->id}"));
    }

    #[DataProvider('roles')]
    public function test_custody_actions(?string $role): void
    {
        $user = $this->actingAsRole($role);
        $custody = CustodyLog::factory()->create();
        $asset = Asset::factory()->create([
            'status' => 'DISPONIVEL',
            'sector_id' => Sector::factory(),
            'category_id' => Category::factory(),
        ]);

        $this->assertAccess($role, self::CUSTODY_READ, 200, $this->getJson('/api/custody'));
        $this->assertAccess($role, self::CUSTODY_READ, 200, $this->getJson("/api/custody/{$custody->id}"));
        $this->assertAccess($role, self::CUSTODY_WRITE, 200, $this->getJson('/api/custody/utils/next-number'));
        $this->assertAccess($role, self::CUSTODY_WRITE, 201, $this->postJson('/api/custody', [
            'userId' => (string) $user->id,
            'checkoutDate' => now()->toDateString(),
            'assetIds' => [$asset->id],
        ]));
        $this->assertAccess($role, self::CUSTODY_WRITE, 200, $this->putJson("/api/custody/{$custody->id}", ['notes' => 'Alterada']));
        $this->assertAccess($role, self::CUSTODY_WRITE, 200, $this->putJson("/api/custody/{$custody->id}/checkin", ['reason' => 'Fim da missão']));

        // A baixada acima não pode mais ser excluída; a permissão é provada com outra.
        $unused = CustodyLog::factory()->create();
        $this->assertAccess($role, self::ADMIN_ONLY, 200, $this->deleteJson("/api/custody/{$unused->id}"));
    }

    private function actingAsRole(?string $role): User
    {
        $user = User::factory()->create();

        if ($role) {
            $user->assignRole($role);
        }

        $this->actingAs($user, 'sanctum');

        return $user;
    }

    private function assertAccess(?string $role, array $allowed, int $success, $response): void
    {
        $response->assertStatus(in_array($role, $allowed, true) ? $success : 403);
    }
}
