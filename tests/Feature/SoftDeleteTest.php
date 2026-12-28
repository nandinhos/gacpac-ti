<?php

namespace Tests\Feature;

use App\Livewire\Assets\Edit as AssetEdit;
use App\Livewire\Inventory\Show as InventoryShow;
use App\Livewire\Notifications\Dropdown;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\AuditLog;
use App\Models\CustodyLog;
use App\Models\InventoryAsset;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Notification;
use App\Models\UncataloguedItem;
use App\Models\User;
use App\Notifications\InventoryAssignedNotification;
use App\Services\CustodyService;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

/**
 * Nada sai do banco pela aplicação: a exclusão é lógica, ou não existe.
 */
class SoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs($this->admin = $this->adminUser());
    }

    private function assertDeletionAudited(string $model, int $id): void
    {
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => $model, 'auditable_id' => $id, 'event' => 'deleted', 'user_id' => $this->admin->id]);
    }

    /** Modelo novo com exclusão física quebra aqui. */
    public function test_no_model_can_be_physically_deleted(): void
    {
        foreach (File::files(app_path('Models')) as $file) {
            $class = 'App\\Models\\'.$file->getFilenameWithoutExtension();

            if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                continue;
            }

            try {
                (new $class)->forceFill(['id' => 1])->delete();
                $this->fail("{$class} aceita exclusão física");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** Consulta direta apaga sem soft delete e sem auditoria. Só a limpeza dos exemplos pode. */
    public function test_only_the_demo_cleanup_deletes_rows_directly(): void
    {
        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getFilename() === 'DemoDataService.php') {
                continue;
            }

            $this->assertDoesNotMatchRegularExpression('/->forceDelete\(|->truncate\(|DB::table\([^;]*->delete\(/', $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_deleted_custody_keeps_its_items_and_its_number(): void
    {
        $service = app(CustodyService::class);
        $asset = Asset::factory()->create(['status' => 'DISPONIVEL']);
        $data = ['user_id' => User::factory()->create()->id, 'checkout_date' => now()->toDateString()];
        $custody = $service->create($data, [$asset->id]);

        $this->deleteJson("/api/custody/{$custody->id}")->assertOk();

        $this->assertSoftDeleted($custody);
        $this->assertDeletionAudited(CustodyLog::class, $custody->id);
        $this->assertDatabaseHas('custody_assets', ['custody_log_id' => $custody->id, 'asset_id' => $asset->id]);
        $this->getJson("/api/custody/{$custody->id}")->assertNotFound();
        $this->get(route('custody.show', $custody))->assertNotFound();
        $this->get(route('custody.index'))->assertOk()->assertDontSee($custody->cautela_number);

        // O ativo está livre de fato: pode ser entregue de novo e até excluído.
        $this->assertFalse($asset->openCustodies()->exists());
        $this->assertCount(0, User::find($data['user_id'])->currentCustodyAssets()->get());
        $next = $service->create($data, [$asset->id]);
        $this->assertNotSame($custody->cautela_number, $next->cautela_number);
        $this->assertSame((int) $custody->cautela_number + 1, (int) $next->cautela_number);
    }

    public function test_deleted_inventory_keeps_everything_that_was_checked(): void
    {
        $inventory = InventoryRecord::factory()->create(['status' => 'Em Andamento', 'responsible_user_id' => $this->admin->id]);
        InventoryAsset::create(['inventory_id' => $inventory->id, 'asset_id' => Asset::factory()->create()->id]);
        UncataloguedItem::factory()->create(['inventory_id' => $inventory->id]);
        app(InventoryService::class)->complete($inventory);
        app(InventoryService::class)->reopen($inventory->fresh(), 'Conferência refeita');

        $this->deleteJson("/api/inventory/{$inventory->id}")->assertOk();

        $this->assertSoftDeleted($inventory);
        $this->assertDeletionAudited(InventoryRecord::class, $inventory->id);
        foreach (['inventory_assets', 'uncatalogued_items', 'reopen_history'] as $table) {
            $this->assertSame(1, DB::table($table)->where('inventory_id', $inventory->id)->count(), $table);
        }
        $this->get(route('inventory.show', $inventory))->assertNotFound();
    }

    public function test_unticked_item_is_kept_and_can_be_ticked_again(): void
    {
        $inventory = InventoryRecord::factory()->create(['sector_id' => null, 'status' => 'Em Andamento']);
        $asset = Asset::factory()->create();

        $screen = Livewire::test(InventoryShow::class, ['inventory' => $inventory])->set('selectedPending', [$asset->id])->call('bulkFind');
        $link = InventoryAsset::sole();
        $screen->set('selectedFound', [$asset->id])->call('bulkRemove');

        $this->assertSoftDeleted($link);
        $this->assertDeletionAudited(InventoryAsset::class, $link->id);
        $this->assertSame(0, $inventory->assets()->count());
        $this->assertSame(0, $inventory->fresh()->summary['found']);

        $screen->set('qrCodeInput', $asset->qr_code)->call('findAsset')->assertHasNoErrors();
        $this->assertSame(1, $inventory->assets()->count());
        $this->assertSame(2, InventoryAsset::withTrashed()->count());
    }

    public function test_uncatalogued_item_and_maintenance_are_kept(): void
    {
        $item = UncataloguedItem::factory()->create(['inventory_id' => InventoryRecord::factory()->create(['status' => 'Em Andamento'])->id]);
        $record = MaintenanceRecord::factory()->create(['asset_id' => Asset::factory()->create()->id, 'cost' => 100]);

        Livewire::test(InventoryShow::class, ['inventory' => $item->inventory])->call('removeUncatalogued', $item->id)->assertDontSee($item->description);
        $this->deleteJson("/api/assets/{$record->asset_id}/maintenance/{$record->id}")->assertOk();

        $this->assertSoftDeleted($item);
        $this->assertSoftDeleted($record);
        $this->assertDeletionAudited(UncataloguedItem::class, $item->id);
        $this->assertDeletionAudited(MaintenanceRecord::class, $record->id);
        $this->assertSame([], $this->getJson("/api/assets/{$record->asset_id}/maintenance")->json('data'));
    }

    public function test_deleted_photo_leaves_the_screens_but_the_file_stays(): void
    {
        $asset = Asset::factory()->create();
        Livewire::test(AssetEdit::class, ['asset' => $asset])
            ->set('uploadPhotos', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])->call('savePhotos');
        [$first, $second] = $asset->photos()->orderBy('id')->get()->all();

        Livewire::test(AssetEdit::class, ['asset' => $asset])->call('deletePhoto', $first->id)->assertHasNoErrors();

        $this->assertSoftDeleted($first);
        $this->assertDeletionAudited(AssetPhoto::class, $first->id);
        Storage::disk('local')->assertExists($first->url);
        $this->get($first->storage_url)->assertNotFound();
        $this->assertTrue($second->fresh()->is_primary);
        $this->assertSame([$second->id], $asset->photos()->pluck('id')->all());
    }

    public function test_deleted_notification_is_kept_and_audited_on_its_owner(): void
    {
        $this->admin->notify(new InventoryAssignedNotification(InventoryRecord::factory()->create()));
        $notification = $this->admin->notifications()->sole();
        $this->assertInstanceOf(Notification::class, $notification);

        Livewire::test(NotificationsIndex::class)->call('deleteNotification', $notification->id)->assertDontSee('Inventário Atribuído');

        $this->assertSoftDeleted($notification);
        Livewire::test(Dropdown::class)->assertSet('unreadCount', 0);
        // Usuário relido: o da memória ainda tem os avisos carregados antes da exclusão.
        $this->actingAs($this->admin->fresh())->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('count', 0);
        $log = AuditLog::where(['auditable_type' => User::class, 'auditable_id' => $this->admin->id])->latest('id')->first();
        $this->assertStringStartsWith('Inventário Atribuído', $log->old_values['notificacoes'][0]);
        $this->assertSame([], $log->new_values['notificacoes']);
    }

    public function test_migration_refuses_to_bring_deleted_records_back(): void
    {
        CustodyLog::factory()->create()->delete();

        $this->expectExceptionMessage('custody_logs tem registros excluídos');
        (require database_path('migrations/2026_12_28_100000_add_soft_deletes_to_remaining_tables.php'))->down();
    }
}
