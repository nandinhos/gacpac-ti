<?php

namespace Tests\Feature;

use App\Livewire\Sectors\Create;
use App\Livewire\Sectors\Edit;
use App\Livewire\Sectors\Index;
use App\Models\Sector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SectorModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_sectors_list_page_is_accessible_by_auth_users()
    {
        $user = $this->adminUser();

        $this->actingAs($user)
            ->get('/sectors')
            ->assertStatus(200);
    }

    public function test_can_create_sector()
    {
        $user = $this->adminUser();

        Livewire::actingAs($user)
            ->test(Create::class)
            ->set('name', 'IT Department')
            ->set('description', 'Information Technology')
            ->set('is_active', true)
            ->call('save')
            ->assertRedirect(route('sectors.index'));

        $this->assertDatabaseHas('sectors', ['name' => 'IT Department']);
    }

    public function test_can_edit_sector()
    {
        $user = $this->adminUser();
        $sector = Sector::factory()->create();

        Livewire::actingAs($user)
            ->test(Edit::class, ['sector' => $sector])
            ->set('name', 'Updated Logistics')
            ->call('save')
            ->assertRedirect(route('sectors.index'));

        $this->assertDatabaseHas('sectors', ['id' => $sector->id, 'name' => 'Updated Logistics']);
    }

    public function test_can_delete_sector()
    {
        $user = $this->adminUser();
        $sector = Sector::factory()->create();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->call('confirmDelete', $sector->id)
            ->assertSet('confirmingDelete', $sector->id)
            ->call('delete');

        $this->assertSoftDeleted('sectors', ['id' => $sector->id]);
    }
}
