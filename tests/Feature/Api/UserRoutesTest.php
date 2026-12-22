<?php

namespace Tests\Feature\Api;

use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_route_lists_only_active_users(): void
    {
        Sanctum::actingAs($admin = $this->adminUser());
        $unverified = User::factory()->unverified()->create();
        $inactive = User::factory()->create(['is_active' => false]);

        $ids = $this->getJson('/api/users/active')->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing([$admin->id, $unverified->id], $ids);
        $this->assertNotContains($inactive->id, $ids);
    }

    public function test_sector_route_lists_the_users_of_the_sector(): void
    {
        Sanctum::actingAs($this->adminUser());
        $sector = Sector::factory()->create();
        $member = User::factory()->create(['sector_id' => $sector->id]);

        $this->getJson("/api/users/sector/{$sector->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $member->id);
    }

    public function test_malformed_identifiers_answer_404(): void
    {
        Sanctum::actingAs($this->adminUser());

        foreach (['users/abc', 'users/sector/abc', 'assets/abc', 'custody/abc', 'inventory/abc', 'sectors/99999999999999999999'] as $uri) {
            $this->getJson("/api/{$uri}")->assertNotFound();
        }

        $this->patchJson('/api/notifications/abc/read')->assertNotFound();
    }
}
