<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Custody\PrintCautela;
use App\Livewire\Custody\Show;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustodyShowTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected CustodyLog $custody;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'admin']);
        $this->user = User::factory()->create();
        $this->user->assignRole('admin');

        $this->custody = CustodyLog::factory()
            ->for($this->user, 'user')
            ->has(Asset::factory()->count(2))
            ->create();
    }

    public function test_show_page_displays_custody_details(): void
    {
        $this->actingAs($this->user);

        $response = $this->get(route('custody.show', $this->custody));

        $response->assertStatus(200);
        $response->assertSee($this->custody->cautela_number);
        $response->assertSee($this->user->name);
    }

    public function test_show_component_renders_correctly(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Show::class, ['custodyLog' => $this->custody])
            ->assertStatus(200)
            ->assertSee($this->custody->cautela_number)
            ->assertSee($this->custody->assets->first()->name);
    }

    public function test_print_page_renders_correctly(): void
    {
        $this->actingAs($this->user);

        $response = $this->get(route('custody.print', $this->custody));

        $response->assertStatus(200);
        $response->assertSee('TERMO DE RESPONSABILIDADE');
        $response->assertSee($this->custody->cautela_number);
    }

    public function test_print_component_renders_correctly(): void
    {
        $this->actingAs($this->user);

        Livewire::test(PrintCautela::class, ['custodyLog' => $this->custody])
            ->assertStatus(200)
            ->assertSee($this->custody->cautela_number)
            ->assertSee('COMANDO DA AERONÁUTICA');
    }

    public function test_can_upload_signed_document(): void
    {
        $this->actingAs($this->user);
        Storage::fake('local');

        $file = UploadedFile::fake()->create('signed_document.pdf', 1024, 'application/pdf');

        Livewire::test(Show::class, ['custodyLog' => $this->custody])
            ->call('openUploadModal')
            ->set('signedDocument', $file)
            ->set('uploadJustification', 'Documento assinado pelo responsável')
            ->call('uploadSignedDocument')
            ->assertHasNoErrors()
            ->assertSee('Documento assinado enviado com sucesso!');

        $this->custody->refresh();
        $this->assertNotNull($this->custody->signed_term_url);
    }

    public function test_upload_requires_justification(): void
    {
        $this->actingAs($this->user);
        Storage::fake('local');

        $file = UploadedFile::fake()->create('signed_document.pdf', 1024, 'application/pdf');

        Livewire::test(Show::class, ['custodyLog' => $this->custody])
            ->call('openUploadModal')
            ->set('signedDocument', $file)
            ->set('uploadJustification', '')
            ->call('uploadSignedDocument')
            ->assertHasErrors(['uploadJustification']);
    }

    public function test_can_remove_signed_document(): void
    {
        $this->actingAs($this->user);
        Storage::fake('local');

        // First upload a document
        $this->custody->update(['signed_term_url' => 'signed-documents/test.pdf']);

        Livewire::test(Show::class, ['custodyLog' => $this->custody])
            ->call('openRemoveModal')
            ->set('removeJustification', 'Documento enviado incorretamente')
            ->call('removeSignedDocument')
            ->assertHasNoErrors()
            ->assertSee('Documento removido com sucesso.');

        $this->custody->refresh();
        $this->assertNull($this->custody->signed_term_url);
    }

    public function test_can_perform_checkin(): void
    {
        $this->actingAs($this->user);

        $asset = $this->custody->assets->first();
        $asset->update(['status' => 'EM_USO']);

        Livewire::test(Show::class, ['custodyLog' => $this->custody])
            ->call('openCheckinModal')
            ->set('checkinJustification', 'Devolução programada dos equipamentos')
            ->call('performCheckin')
            ->assertHasNoErrors()
            ->assertSee('Cautela baixada com sucesso!');

        $this->custody->refresh();
        $asset->refresh();

        $this->assertNotNull($this->custody->checkin_date);
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->status);
    }

    public function test_checkin_requires_justification(): void
    {
        $this->actingAs($this->user);

        Livewire::test(Show::class, ['custodyLog' => $this->custody])
            ->call('openCheckinModal')
            ->set('checkinJustification', '')
            ->call('performCheckin')
            ->assertHasErrors(['checkinJustification']);
    }
}
