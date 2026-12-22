<?php

namespace Tests\Feature\Api;

use App\Models\InventoryRecord;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\InventoryAssignedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    private function done(): InventoryRecord
    {
        return InventoryRecord::factory()->create(['status' => 'Concluído', 'end_date' => now()]);
    }

    public function test_lists_and_shows_inventories(): void
    {
        $this->actingAsRole('admin');
        $record = InventoryRecord::factory()->create();

        $this->getJson('/api/inventory')->assertOk()->assertJsonPath('data.0.id', $record->id);
        $this->getJson("/api/inventory/{$record->id}")
            ->assertOk()
            ->assertJsonPath('data.commission_number', $record->commission_number)
            ->assertJsonPath('data.responsible_user.id', $record->responsible_user_id);
    }

    public function test_creates_inventory_with_commission(): void
    {
        Notification::fake();
        $this->actingAsRole('operator');
        $responsible = User::factory()->create();
        $member = User::factory()->create();

        $response = $this->postJson('/api/inventory', [
            'start_date' => '2026-12-22',
            'sector_id' => Sector::factory()->create()->id,
            'responsible_user_id' => $responsible->id,
            'is_commission' => true,
            'selected_members' => [$member->id],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'Em Andamento')
            ->assertJsonPath('data.commission_members.0.id', $member->id);

        $this->assertStringStartsWith('INV-', $response->json('data.commission_number'));
        Notification::assertSentTo($responsible, InventoryAssignedNotification::class);
    }

    public function test_create_validates_responsible_and_commission_members(): void
    {
        $this->actingAsRole('admin');

        $this->postJson('/api/inventory', ['start_date' => '2026-12-22', 'is_commission' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['responsible_user_id', 'selected_members']);
    }

    public function test_updates_open_inventory_but_not_status_or_sector(): void
    {
        $this->actingAsRole('operator');
        $record = InventoryRecord::factory()->create();

        $this->putJson("/api/inventory/{$record->id}", ['notes' => 'Revisado', 'commission_number' => $record->commission_number])
            ->assertOk()
            ->assertJsonPath('data.notes', 'Revisado');

        $this->putJson("/api/inventory/{$record->id}", ['status' => 'Concluído', 'sector_id' => $record->sector_id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'sector_id']);
    }

    public function test_completed_inventory_cannot_be_updated_completed_or_deleted(): void
    {
        $this->actingAsRole('admin');
        $record = $this->done();

        $this->putJson("/api/inventory/{$record->id}", ['notes' => 'x'])->assertUnprocessable();
        $this->putJson("/api/inventory/{$record->id}/complete")->assertUnprocessable();
        $this->deleteJson("/api/inventory/{$record->id}")->assertUnprocessable();

        $this->assertDatabaseHas('inventory_records', ['id' => $record->id, 'notes' => $record->notes]);
    }

    public function test_completes_inventory(): void
    {
        $this->actingAsRole('operator');
        $record = InventoryRecord::factory()->create();

        $this->putJson("/api/inventory/{$record->id}/complete", ['notes' => 'Tudo conferido'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Concluído')
            ->assertJsonPath('data.end_date', now()->toDateString())
            ->assertJsonPath('data.notes', 'Tudo conferido');
    }

    public function test_reopens_completed_inventory_and_records_history(): void
    {
        $admin = $this->actingAsRole('admin');
        $record = $this->done();

        $this->putJson("/api/inventory/{$record->id}/reopen")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('justification');

        $this->putJson("/api/inventory/{$record->id}/reopen", ['justification' => 'Erro na contagem'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Reaberto')
            ->assertJsonPath('data.end_date', null);

        $this->assertDatabaseHas('reopen_history', [
            'inventory_id' => $record->id,
            'reopened_by_user_id' => $admin->id,
            'justification' => 'Erro na contagem',
        ]);

        $this->putJson("/api/inventory/{$record->id}/reopen", ['justification' => 'De novo agora'])
            ->assertUnprocessable();
    }

    public function test_deletes_open_inventory(): void
    {
        $this->actingAsRole('admin');
        $record = InventoryRecord::factory()->create();

        $this->deleteJson("/api/inventory/{$record->id}")->assertOk();

        $this->assertDatabaseMissing('inventory_records', ['id' => $record->id]);
    }

    public function test_reopen_and_delete_keep_the_screen_permissions(): void
    {
        $this->actingAsRole('operator');

        $this->putJson("/api/inventory/{$this->done()->id}/reopen", ['justification' => 'Erro na contagem'])
            ->assertForbidden();
        $this->deleteJson('/api/inventory/'.InventoryRecord::factory()->create()->id)->assertForbidden();
    }

    public function test_viewer_cannot_use_inventory(): void
    {
        $this->actingAsRole('viewer');
        $record = InventoryRecord::factory()->create();

        $this->getJson('/api/inventory')->assertForbidden();
        $this->getJson("/api/inventory/{$record->id}")->assertForbidden();
        $this->postJson('/api/inventory', ['start_date' => '2026-12-22', 'responsible_user_id' => $record->responsible_user_id])->assertForbidden();
        $this->putJson("/api/inventory/{$record->id}", ['notes' => 'x'])->assertForbidden();
        $this->putJson("/api/inventory/{$record->id}/complete")->assertForbidden();
    }
}
