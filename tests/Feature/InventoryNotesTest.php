<?php

namespace Tests\Feature;

use App\Livewire\Inventory\Show;
use App\Models\InventoryRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InventoryNotesTest extends TestCase
{
    use RefreshDatabase;

    public function test_notes_are_saved_without_finishing_the_inventory(): void
    {
        $this->actingAs($this->adminUser());
        $inventory = InventoryRecord::factory()->create(['status' => 'Em Andamento']);

        Livewire::test(Show::class, ['inventory' => $inventory])
            ->set('notes', 'Conferir o depósito amanhã')
            ->call('saveNotes')
            ->assertHasNoErrors()
            ->assertSee('Observações salvas.');

        $inventory->refresh();
        $this->assertSame('Conferir o depósito amanhã', $inventory->notes);
        $this->assertSame('Em Andamento', $inventory->status);
    }

    public function test_concluded_inventory_keeps_its_notes(): void
    {
        $this->actingAs($this->adminUser());
        $inventory = InventoryRecord::factory()->create(['status' => 'Concluído', 'notes' => 'Texto final']);

        Livewire::test(Show::class, ['inventory' => $inventory])
            ->set('notes', 'Outro texto')
            ->call('saveNotes');

        $this->assertSame('Texto final', $inventory->refresh()->notes);
    }

    public function test_notes_longer_than_the_limit_are_refused(): void
    {
        $this->actingAs($this->adminUser());
        $inventory = InventoryRecord::factory()->create(['status' => 'Em Andamento', 'notes' => null]);

        Livewire::test(Show::class, ['inventory' => $inventory])
            ->set('notes', str_repeat('a', 2001))
            ->call('saveNotes')
            ->assertHasErrors('notes');

        $this->assertNull($inventory->refresh()->notes);
    }
}
