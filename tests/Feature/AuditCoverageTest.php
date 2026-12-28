<?php

namespace Tests\Feature;

use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\Users\Edit as UserEdit;
use App\Livewire\Assets\Edit as AssetEdit;
use App\Livewire\Inventory\Show as InventoryShow;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CustodyDocument;
use App\Models\CustodyLog;
use App\Models\CustodyReturn;
use App\Models\InventoryAsset;
use App\Models\InventoryRecord;
use App\Models\Notification;
use App\Models\User;
use App\Services\AssetPhotoService;
use App\Services\CustodyService;
use App\Services\InventoryService;
use App\Traits\Auditable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Toda gravação de dado fica na auditoria, inclusive a que não passa pelos eventos do modelo.
 */
class AuditCoverageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin = $this->adminUser());
    }

    private function audits(string $model, int $id, string $event = 'updated')
    {
        return AuditLog::where(['auditable_type' => $model, 'auditable_id' => $id, 'event' => $event])->orderBy('id')->get();
    }

    /** Modelo novo sem auditoria, ou sem nome na tela de auditoria, quebra aqui. */
    public function test_every_model_is_audited_and_named_on_the_screen(): void
    {
        $models = collect(File::files(app_path('Models')))
            ->map(fn ($file) => 'App\\Models\\'.$file->getFilenameWithoutExtension())
            ->reject(fn (string $model) => in_array($model, [AuditLog::class, Notification::class], true)); // o aviso é auditado no usuário

        foreach ($models as $model) {
            $this->assertContains(Auditable::class, class_uses_recursive($model), "{$model} não é auditado");
            $this->assertArrayHasKey($model, AuditLog::MODELS, "{$model} não tem nome na tela de auditoria");
        }
    }

    public function test_custody_items_leave_a_trace_when_handed_over_returned_and_deleted(): void
    {
        $service = app(CustodyService::class);
        [$notebook, $monitor, $mouse] = Asset::factory()->count(3)->create(['status' => 'DISPONIVEL'])->all();
        $data = ['user_id' => User::factory()->create()->id, 'checkout_date' => now()->toDateString()];
        $label = fn (Asset $asset) => "#{$asset->id} {$asset->name}";

        $custody = $service->create($data, [$notebook->id, $monitor->id]);
        $service->returnAssets($custody, [$notebook->id], 'Fim da missão');

        $logs = $this->audits(CustodyLog::class, $custody->id);
        $this->assertSame([[], [$label($notebook), $label($monitor)]], $logs->pluck('old_values.itens')->all());
        $this->assertSame([[$label($notebook), $label($monitor)], [$label($monitor)]], $logs->pluck('new_values.itens')->all());
        $this->assertCount(1, $this->audits(CustodyReturn::class, $custody->returns()->sole()->id, 'created'));

        $mistake = $service->create($data, [$mouse->id]);
        $service->delete($mistake);

        $last = $this->audits(CustodyLog::class, $mistake->id)->last();
        $this->assertSame([$label($mouse)], $last->old_values['itens']);
        $this->assertSame([], $last->new_values['itens']);
        $this->assertCount(1, $this->audits(CustodyLog::class, $mistake->id, 'deleted'));
    }

    public function test_bulk_inventory_actions_are_audited_item_by_item(): void
    {
        $inventory = InventoryRecord::factory()->create(['sector_id' => null, 'status' => 'Em Andamento']);
        $assets = Asset::factory()->count(2)->create();

        $screen = Livewire::test(InventoryShow::class, ['inventory' => $inventory])
            ->set('selectedPending', $assets->modelKeys())
            ->call('bulkFind');
        $this->assertSame(2, AuditLog::where(['auditable_type' => InventoryAsset::class, 'event' => 'created', 'user_id' => $this->admin->id])->count());

        $screen->set('selectedFound', $assets->modelKeys())->call('bulkRemove');
        $this->assertSame(0, InventoryAsset::count());
        $this->assertSame(2, AuditLog::where(['auditable_type' => InventoryAsset::class, 'event' => 'deleted'])->count());
    }

    public function test_commission_members_are_audited(): void
    {
        $member = User::factory()->create();

        $inventory = app(InventoryService::class)->create([
            'commission_number' => 'COM-1', 'start_date' => now(), 'is_commission' => true, 'responsible_user_id' => $this->admin->id,
        ], [$member->id]);

        $this->assertSame(["#{$member->id} {$member->name}"], $this->audits(InventoryRecord::class, $inventory->id)->sole()->new_values['comissao']);
    }

    public function test_primary_photo_and_caption_are_audited(): void
    {
        $asset = Asset::factory()->create();
        [$first, $second] = [
            AssetPhoto::factory()->create(['asset_id' => $asset->id, 'is_primary' => true]),
            AssetPhoto::factory()->create(['asset_id' => $asset->id, 'is_primary' => false]),
        ];

        app(AssetPhotoService::class)->setPrimary($asset, $second->id);
        $this->assertFalse($first->fresh()->is_primary);
        $this->assertTrue($second->fresh()->is_primary);
        $this->assertCount(1, $this->audits(AssetPhoto::class, $first->id));
        $this->assertCount(1, $this->audits(AssetPhoto::class, $second->id));

        Livewire::test(AssetEdit::class, ['asset' => $asset])->call('updateCaption', $second->id, 'Lado direito')->assertDispatched('caption-saved', id: $second->id);
        $this->assertSame('Lado direito', $this->audits(AssetPhoto::class, $second->id)->last()->new_values['caption']);
    }

    public function test_role_and_password_changes_are_audited_without_the_password(): void
    {
        Role::findOrCreate('operator', 'web');
        Role::findOrCreate('viewer', 'web');
        $user = User::factory()->create(['is_active' => true, 'is_military' => true, 'force' => 'FAB', 'rank' => 'Sargento', 'military_id' => '1234567', 'organization' => 'GAC-PAC']);
        $user->assignRole('viewer');

        $save = fn (array $changes) => Livewire::test(UserEdit::class, ['user' => $user->fresh()])->set($changes)->call('update')->assertHasNoErrors();

        $save(['selectedRoles' => ['operator']]);
        $log = $this->audits(User::class, $user->id)->last();
        $this->assertSame(['viewer'], $log->old_values['papeis']);
        $this->assertSame(['operator'], $log->new_values['papeis']);
        $this->assertTrue($user->fresh()->hasRole('operator'));

        $save(['resetPassword' => true, 'newPassword' => 'Nova-senha-123', 'newPasswordConfirmation' => 'Nova-senha-123']);
        $log = $this->audits(User::class, $user->id)->last();
        $this->assertSame('alterada', $log->new_values['senha']);
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertCount(1, $this->audits(User::class, $user->id)->filter(fn ($log) => isset($log->new_values['papeis'])));
    }

    public function test_screen_shows_values_that_were_empty_before_or_became_empty(): void
    {
        $category = Category::factory()->create(['description' => null]);
        $category->update(['description' => 'Material de rede']);
        $category->update(['description' => null]);

        Livewire::test(AuditLogs::class)
            ->set('model_type', Category::class)
            ->set('event', 'updated')
            ->assertSee('Categoria')
            ->assertSeeInOrder(['description:', 'Material de rede', '(vazio)', 'description:', '(vazio)', 'Material de rede'])
            ->assertDontSee('updated_at');
    }

    public function test_custody_document_has_a_name_on_the_screen(): void
    {
        AuditLog::create(['event' => 'created', 'auditable_type' => CustodyDocument::class, 'auditable_id' => 1]);

        Livewire::test(AuditLogs::class)->set('model_type', CustodyDocument::class)->assertSee('Papel assinado')->assertDontSee('CustodyDocument #');
    }
}
