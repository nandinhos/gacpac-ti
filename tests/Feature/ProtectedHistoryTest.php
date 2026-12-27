<?php

namespace Tests\Feature;

use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\Users\Edit;
use App\Livewire\Admin\Users\Index;
use App\Livewire\Assets\Edit as AssetEdit;
use App\Livewire\Custody\Show as CustodyShow;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\CustodyLog;
use App\Models\InventoryRecord;
use App\Models\ReopenHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProtectedHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_refuses_to_delete_user_with_custody_history(): void
    {
        $custody = CustodyLog::factory()->create(['checkin_date' => now()]);

        try {
            DB::transaction(fn () => DB::table('users')->where('id', $custody->user_id)->delete());
            $this->fail('A exclusão deveria ser recusada pelo banco.');
        } catch (QueryException) {
            $this->assertDatabaseHas('custody_logs', ['id' => $custody->id]);
        }
    }

    public function test_database_refuses_to_delete_commission_member(): void
    {
        $member = User::factory()->create();
        $inventory = InventoryRecord::factory()->create();
        $inventory->commissionMembers()->attach($member);

        $this->expectException(QueryException::class);

        DB::table('users')->where('id', $member->id)->delete();
    }

    public function test_reopen_history_survives_user_deletion(): void
    {
        $author = User::factory()->create();
        $history = ReopenHistory::create([
            'inventory_id' => InventoryRecord::factory()->create()->id,
            'reopened_by_user_id' => $author->id,
            'reopened_at' => now(),
            'justification' => 'Conferência refeita',
        ]);

        DB::table('users')->where('id', $author->id)->delete();

        $this->assertNull($history->fresh()->reopened_by_user_id);
    }

    public function test_delete_on_screen_deactivates_instead_of_deleting(): void
    {
        $target = User::factory()->create(['is_active' => true]);

        Livewire::actingAs($this->adminUser())
            ->test(Index::class)
            ->call('delete', $target->id)
            ->assertSee('Usuário desativado com sucesso.');

        $this->assertFalse($target->fresh()->is_active);
    }

    public function test_delete_on_api_deactivates_instead_of_deleting(): void
    {
        $target = User::factory()->create(['is_active' => true]);

        $this->actingAs($this->adminUser(), 'sanctum')
            ->deleteJson("/api/users/{$target->id}")
            ->assertOk();

        $this->assertFalse($target->fresh()->is_active);
    }

    public function test_user_with_open_custody_cannot_be_deactivated(): void
    {
        $admin = $this->adminUser();
        $holder = CustodyLog::factory()->create()->user;
        $holder->assignRole(Role::findOrCreate('viewer', 'web'));
        $holder->update(['is_active' => true, 'force' => 'FAB', 'rank' => 'Sargento', 'military_id' => '1234567', 'organization' => 'GAC-PAC']);

        foreach (['delete', 'toggleStatus'] as $method) {
            Livewire::actingAs($admin)
                ->test(Index::class)
                ->call($method, $holder->id)
                ->assertSee(User::OPEN_CUSTODY_MESSAGE);
        }

        Livewire::actingAs($admin)
            ->test(Edit::class, ['user' => $holder->fresh()])
            ->set('is_active', false)
            ->call('update')
            ->assertHasErrors('is_active')
            ->assertSee(User::OPEN_CUSTODY_MESSAGE);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/users/{$holder->id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.is_active.0', User::OPEN_CUSTODY_MESSAGE);

        $this->assertTrue($holder->fresh()->is_active);
    }

    public function test_api_cannot_deactivate_own_user(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/users/{$admin->id}")->assertUnprocessable();

        $this->assertNotFalse($admin->fresh()->is_active);
    }

    public function test_audit_ignores_hidden_attributes(): void
    {
        $user = User::factory()->create();
        $user->update(['password' => 'outra-senha-123', 'name' => 'Nome Novo']);
        $user->delete();

        $logs = AuditLog::where('auditable_type', User::class)->where('auditable_id', $user->id)->get();

        $this->assertCount(3, $logs);
        foreach ($logs as $log) {
            foreach (['password', 'remember_token'] as $attribute) {
                $this->assertArrayNotHasKey($attribute, $log->old_values ?? []);
                $this->assertArrayNotHasKey($attribute, $log->new_values ?? []);
            }
        }
        $this->assertSame('Nome Novo', $logs->firstWhere('event', 'updated')->new_values['name']);
    }

    public function test_migration_removes_secrets_from_old_audit_records(): void
    {
        $log = AuditLog::create([
            'event' => 'updated',
            'auditable_type' => User::class,
            'auditable_id' => 1,
            'old_values' => ['name' => 'Antes', 'password' => 'hash', 'remember_token' => 'abc'],
            'new_values' => ['password' => 'hash2'],
        ]);
        $empty = AuditLog::create(['event' => 'created', 'auditable_type' => User::class, 'auditable_id' => 1]);

        (require database_path('migrations/2026_12_22_100100_remove_secrets_from_audit_logs.php'))->up();

        $this->assertSame(['name' => 'Antes'], $log->fresh()->old_values);
        $this->assertSame([], $log->fresh()->new_values);
        $this->assertNull($empty->fresh()->old_values);
    }

    public function test_custody_log_is_audited_and_filterable(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);

        $custody = CustodyLog::factory()->create();
        $custody->update(['notes' => 'Devolvido com avaria']);

        foreach (['created', 'updated'] as $event) {
            $this->assertDatabaseHas('audit_logs', [
                'auditable_type' => CustodyLog::class,
                'auditable_id' => $custody->id,
                'event' => $event,
                'user_id' => $admin->id,
            ]);
        }

        Livewire::test(AuditLogs::class)
            ->set('model_type', CustodyLog::class)
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 2);
    }

    public function test_signed_term_is_private_and_needs_authorization(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $custody = CustodyLog::factory()->create();

        Livewire::actingAs($this->adminUser())
            ->test(CustodyShow::class, ['custodyLog' => $custody])
            ->set('signedDocument', UploadedFile::fake()->create('termo.pdf', 100, 'application/pdf'))
            ->set('uploadJustification', 'Assinado pelo responsável')
            ->call('uploadSignedDocument')
            ->assertHasNoErrors();

        Storage::disk('local')->assertExists($custody->fresh()->signed_term_url);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->assertProtectedFile(route('custody.signed-document', $custody));
    }

    public function test_asset_photo_is_private_and_needs_authorization(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $asset = Asset::factory()->create();

        Livewire::actingAs($this->adminUser())
            ->test(AssetEdit::class, ['asset' => $asset])
            ->set('uploadPhotos', [UploadedFile::fake()->image('foto.jpg')])
            ->call('savePhotos')
            ->assertHasNoErrors();

        $photo = $asset->photos()->sole();
        Storage::disk('local')->assertExists($photo->url);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->assertProtectedFile($photo->storage_url);
    }

    public function test_signed_term_route_does_not_serve_files_outside_its_folder(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('outro/segredo.txt', 'x');
        $custody = CustodyLog::factory()->create(['signed_term_url' => 'signed-documents/../outro/segredo.txt']);

        $this->actingAs($this->adminUser())
            ->get(route('custody.signed-document', $custody))
            ->assertNotFound();
    }

    public function test_command_moves_existing_files_to_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('signed-documents/termo.pdf', 'termo');
        Storage::disk('public')->put('asset-photos/7/foto.jpg', 'foto');
        Storage::disk('public')->put('profile-photos/avatar.jpg', 'avatar');

        $this->artisan('files:privatize')->assertSuccessful();
        $this->artisan('files:privatize')->assertSuccessful();

        $this->assertSame('termo', Storage::disk('local')->get('signed-documents/termo.pdf'));
        $this->assertSame('foto', Storage::disk('local')->get('asset-photos/7/foto.jpg'));
        $this->assertSame(['profile-photos/avatar.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_upload_and_removal_justifications_are_stored(): void
    {
        Storage::fake('local');
        $custody = CustodyLog::factory()->create();

        $screen = Livewire::actingAs($this->adminUser())
            ->test(CustodyShow::class, ['custodyLog' => $custody])
            ->set('signedDocument', UploadedFile::fake()->create('termo.pdf', 100, 'application/pdf'))
            ->set('uploadJustification', 'Assinado pelo responsável')
            ->call('uploadSignedDocument');

        $path = $custody->fresh()->signed_term_url;
        $this->assertSame('Assinado pelo responsável', $custody->fresh()->signed_document_justification);
        $this->assertNotNull($custody->fresh()->signed_document_uploaded_at);

        $screen->set('removeJustification', 'Arquivo da cautela errada')->call('removeSignedDocument');

        $custody->refresh();
        $this->assertSame('Arquivo da cautela errada', $custody->signed_document_removal_justification);
        $this->assertNotNull($custody->signed_document_removed_at);
        $this->assertSame('Assinado pelo responsável', $custody->signed_document_justification);
        // O papel removido continua guardado, com o motivo.
        Storage::disk('local')->assertExists($path);
        $this->assertSame('Arquivo da cautela errada', $custody->documents()->sole()->removal_reason);
    }

    private function assertProtectedFile(string $url): void
    {
        Auth::logout();
        $this->get($url)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->actingAs($this->adminUser())->get($url)->assertOk();
    }
}
