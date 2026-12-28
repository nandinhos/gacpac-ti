<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\SealStatus;
use App\Livewire\Custody\Create;
use App\Livewire\Custody\Edit;
use App\Livewire\Custody\Index;
use App\Livewire\Custody\PrintReturn;
use App\Livewire\Custody\Show;
use App\Models\Asset;
use App\Models\CustodyDocument;
use App\Models\CustodyLog;
use App\Models\CustodyReturn;
use App\Models\User;
use App\Services\CustodyDocumentService;
use App\Services\CustodyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Selo da devolução e papel assinado como contraprova.
 */
class CustodyReturnSealTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $holder;

    private Asset $notebook;

    private Asset $monitor;

    private CustodyLog $custody;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs($this->admin = $this->adminUser());
        $this->holder = User::factory()->create();
        $this->notebook = $this->available('Notebook');
        $this->monitor = $this->available('Monitor');
        $this->custody = app(CustodyService::class)->create(
            ['user_id' => $this->holder->id, 'checkout_date' => now()->toDateString()],
            [$this->notebook->id, $this->monitor->id],
        );
    }

    private function available(string $name): Asset
    {
        return Asset::factory()->create(['name' => $name, 'status' => AssetStatus::DISPONIVEL]);
    }

    private function giveBack(Asset ...$assets): CustodyReturn
    {
        app(CustodyService::class)->returnAssets($this->custody, array_map(fn (Asset $asset) => $asset->id, $assets), 'Fim da missão');

        return CustodyReturn::latest('id')->firstOrFail();
    }

    private function show()
    {
        return Livewire::test(Show::class, ['custodyLog' => $this->custody->fresh()]);
    }

    private function upload(string $name = 'termo.pdf', ?int $return = null)
    {
        return $this->show()->call('openUploadModal', $return)
            ->set('signedDocument', UploadedFile::fake()->createWithContent($name, "%PDF-1.4 {$name}"))
            ->set('uploadJustification', "Assinado: {$name}")
            ->call('uploadSignedDocument')
            ->assertHasNoErrors();
    }

    public function test_return_is_sealed_with_the_server_key(): void
    {
        $return = $this->giveBack($this->notebook, $this->monitor);

        $this->assertSame(1, CustodyReturn::count());
        $this->assertSame(hash_hmac('sha256', $return->payload, config('custody.seal_key')), $return->seal);
        $this->assertSame(SealStatus::AUTENTICO, $return->status());
        $this->assertSame(['Notebook', 'Monitor'], array_column($return->data()['itens'], 'nome'));
        $this->assertSame('Fim da missão', $return->data()['motivo']);
        $this->show()->assertSee('Autêntico')->assertSee($return->readableSeal());
    }

    public static function tampering(): array
    {
        return [
            'motivo' => ['custody_assets', ['return_reason' => 'Outro motivo']],
            'data' => ['custody_assets', ['returned_at' => '2020-01-01 00:00:00']],
            'quem recebeu' => ['custody_assets', ['returned_by' => null]],
            'item desligado' => ['custody_assets', ['custody_return_id' => null]],
            'texto selado' => ['custody_returns', ['payload' => '{}']],
            'código' => ['custody_returns', ['seal' => str_repeat('a', 64)]],
            'número da cautela' => ['custody_logs', ['cautela_number' => '999/GAC-PAC/2026']],
            'militar' => ['custody_logs', ['user_id' => 'admin']],
        ];
    }

    #[DataProvider('tampering')]
    public function test_any_change_in_the_database_shows_up(string $table, array $change): void
    {
        $return = $this->giveBack($this->notebook);
        $change = array_map(fn ($value) => $value === 'admin' ? $this->admin->id : $value, $change);

        DB::table($table)->when($table === 'custody_assets', fn ($query) => $query->where('asset_id', $this->notebook->id))->update($change);

        $this->assertSame(SealStatus::ALTERADO, $return->fresh()->status());
    }

    public function test_later_corrections_and_deletion_of_the_asset_do_not_break_the_seal(): void
    {
        $return = $this->giveBack($this->notebook);

        DB::table('assets')->where('id', $this->notebook->id)->update(['name' => 'Nome corrigido', 'patrimony_number' => 'BMP-NOVO']);
        $this->holder->update(['rank' => 'Capitão']);
        $this->notebook->fresh()->delete();

        $this->assertSame(SealStatus::AUTENTICO, $return->fresh()->status());
        Livewire::test(PrintReturn::class, ['custodyReturn' => $return->fresh()])->assertSee('Notebook')->assertDontSee('Nome corrigido');
    }

    public function test_seal_made_with_another_key_is_not_called_tampering(): void
    {
        $return = $this->giveBack($this->notebook);

        foreach (['chave-de-outra-maquina', '', null] as $key) {
            config(['custody.seal_key' => $key]);
            $this->assertSame(SealStatus::OUTRA_CHAVE, $return->fresh()->status());
        }
    }

    public function test_without_the_key_nothing_is_returned(): void
    {
        config(['custody.seal_key' => '']);

        Livewire::test(Edit::class, ['custodyLog' => $this->custody])
            ->call('confirmReturn', $this->notebook->id)->set('reason', 'Fim da missão')->call('returnAsset')
            ->assertHasErrors('custody');
        $this->putJson("/api/custody/{$this->custody->id}/checkin", ['reason' => 'Fim da missão'])->assertUnprocessable()->assertJsonValidationErrors('custody');

        $this->assertSame(2, $this->custody->heldAssets()->count());
        $this->assertNull($this->custody->fresh()->checkin_date);
        $this->assertSame(AssetStatus::EM_USO, $this->notebook->fresh()->status);
    }

    public function test_api_checkin_is_sealed_with_the_reason(): void
    {
        $this->putJson("/api/custody/{$this->custody->id}/checkin", ['reason' => 'Fim da missão'])->assertOk();

        $return = CustodyReturn::sole();
        $this->assertSame('Fim da missão', $return->data()['motivo']);
        $this->assertSame($this->admin->id, $return->data()['recebido_por_id']);
        $this->assertSame(SealStatus::AUTENTICO, $return->status());
    }

    public function test_sealed_return_cannot_be_changed_by_the_application(): void
    {
        $return = $this->giveBack($this->notebook);

        foreach ([fn () => $return->update(['payload' => '{}']), fn () => $return->delete()] as $change) {
            try {
                $change();
                $this->fail('A devolução selada foi alterada.');
            } catch (LogicException) {
                $this->assertSame(SealStatus::AUTENTICO, $return->fresh()->status());
            }
        }
    }

    public function test_receipt_prints_the_seal_and_needs_permission(): void
    {
        $return = $this->giveBack($this->notebook);
        $url = route('custody.return-print', $return);

        $this->get($url)->assertOk()
            ->assertSee('COMPROVANTE DE DEVOLUÇÃO DE MATERIAL')->assertSee($return->readableSeal())
            ->assertSee($this->custody->cautela_number)->assertSee('Fim da missão')->assertDontSee('Monitor');

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_signed_receipt_is_attached_to_its_return_even_after_closing(): void
    {
        $return = $this->giveBack($this->notebook, $this->monitor);
        $this->show()->assertSee('Comprovante assinado ainda não enviado.');

        $this->upload('comprovante.pdf', $return->id)->assertSee('Comprovante de devolução assinado enviado')->assertSee('Trocar assinado');

        $document = $return->documents()->sole();
        $this->assertSame(hash('sha256', '%PDF-1.4 comprovante.pdf'), $document->sha256);
        $this->assertSame($this->admin->id, $document->uploaded_by);
        $this->assertNull($this->custody->fresh()->signed_term_url);
    }

    public function test_receipt_cannot_be_attached_to_a_return_of_another_custody(): void
    {
        $return = $this->giveBack($this->notebook);
        $other = CustodyLog::factory()->create();

        Livewire::test(Show::class, ['custodyLog' => $other])->call('openUploadModal', $return->id)->assertNotFound();
    }

    public function test_replaced_and_removed_terms_stay_in_the_history(): void
    {
        $this->upload('primeiro.pdf');
        $this->upload('segundo.pdf')->assertSee('Termos anteriores')->assertSee('Substituído por um termo mais novo.');
        [$second, $first] = $this->custody->documents()->get()->all();
        $this->assertSame($second->path, $this->custody->fresh()->signed_term_url);

        $this->show()->call('openRemoveModal')->set('removeJustification', 'Arquivo trocado')->call('removeSignedDocument')
            ->assertHasNoErrors()->assertSee('Arquivo trocado')->assertSee('Documento Assinado Pendente');

        Storage::disk('local')->assertExists([$first->path, $second->path]);
        $this->assertSame($this->admin->id, $second->fresh()->removed_by);
        $this->show()->call('downloadDocument', $second->id)->assertFileDownloaded();

        // O removido só abre para quem cuida das cautelas.
        Permission::findOrCreate('custody.view', 'web');
        $this->actingAs(User::factory()->create()->givePermissionTo('custody.view'));
        $this->show()->call('downloadDocument', $first->id)->assertFileDownloaded();
        $this->show()->call('downloadDocument', $second->id)->assertForbidden();
    }

    public function test_term_sent_before_the_history_existed_is_kept_when_replaced(): void
    {
        Storage::disk('local')->put('signed-documents/antigo.pdf', 'antigo');
        $this->custody->update(['signed_term_url' => 'signed-documents/antigo.pdf', 'signed_document_uploaded_at' => now(), 'signed_document_justification' => 'Papel antigo']);

        $this->upload('novo.pdf')->assertSee('Papel antigo');

        $legacy = CustodyDocument::where('path', 'signed-documents/antigo.pdf')->sole();
        $this->assertNull($legacy->sha256);
        $this->assertNull($legacy->isIntact());
        Storage::disk('local')->assertExists('signed-documents/antigo.pdf');
    }

    public function test_changed_file_is_pointed_out(): void
    {
        $this->upload()->assertDontSee('não é mais o que foi enviado');

        Storage::disk('local')->put($this->custody->fresh()->signed_term_url, 'adulterado');

        $this->show()->assertSee('não é mais o que foi enviado');
    }

    public function test_term_is_outdated_when_the_items_change(): void
    {
        $this->upload()->assertDontSee('O termo assinado está desatualizado.');

        $this->giveBack($this->notebook);
        $this->show()->assertSee('O termo assinado está desatualizado.');
        $this->upload('novo.pdf')->assertDontSee('O termo assinado está desatualizado.');

        app(CustodyService::class)->addAsset($this->custody, $this->available('Teclado')->id, 'Faltou na emissão');
        $this->show()->assertSee('O termo assinado está desatualizado.');

        app(CustodyService::class)->checkin($this->custody, 'Fim da missão');
        $this->show()->assertDontSee('O termo assinado está desatualizado.');
    }

    public function test_old_term_is_outdated_only_by_a_later_change(): void
    {
        $this->giveBack($this->notebook);
        $this->custody->update(['signed_term_url' => 'signed-documents/antigo.pdf', 'signed_document_uploaded_at' => now()->addMinute()]);
        $this->assertFalse($this->custody->fresh()->isTermOutdated());

        $this->custody->update(['signed_document_uploaded_at' => now()->subMinute()]);
        $this->assertTrue($this->custody->fresh()->isTermOutdated());
    }

    public function test_new_custody_opens_where_the_signed_paper_is_sent(): void
    {
        $asset = $this->available('Teclado');

        Livewire::test(Create::class)->set('user_id', $this->holder->id)->set('selectedAssets', [$asset->id])->call('save')
            ->assertRedirect(route('custody.show', CustodyLog::latest('id')->first()));
        $this->assertStringContainsString('Imprima o termo', session('message'));
    }

    public function test_return_from_before_the_seal_says_so(): void
    {
        DB::table('custody_assets')->where('asset_id', $this->notebook->id)->update(['returned_at' => now()]);

        $this->show()->assertSee('Devolvido em')->assertSee('Sem selo')->assertDontSee('Autêntico');
    }

    /** @return array<string, array{string}> */
    public static function histories(): array
    {
        return ['devolução' => ['return'], 'devolução sem selo de ativo excluído' => ['legacy'], 'papel assinado' => ['term'], 'papel removido' => ['removed'], 'termo antigo sem data, removido' => ['undated'], 'baixa' => ['closed']];
    }

    #[DataProvider('histories')]
    public function test_custody_with_history_cannot_be_deleted(string $history): void
    {
        match ($history) {
            'return' => $this->giveBack($this->notebook),
            'legacy' => DB::table('custody_assets')->where('asset_id', $this->notebook->id)->update(['returned_at' => now()]),
            'term', 'removed' => $this->upload(),
            'undated' => $this->custody->update(['signed_term_url' => 'signed-documents/antigo.pdf']),
            'closed' => app(CustodyService::class)->checkin($this->custody, 'Fim da missão'),
        };

        if (in_array($history, ['removed', 'undated'], true)) {
            app(CustodyDocumentService::class)->removeTerm($this->custody, 'Arquivo errado');
        }

        if ($history === 'legacy') {
            $this->notebook->fresh()->delete();
        }

        $status = $this->monitor->fresh()->status;

        $this->deleteJson("/api/custody/{$this->custody->id}")->assertUnprocessable()->assertJsonValidationErrors('custody');

        Livewire::test(Index::class)
            ->assertDontSeeHtml("confirmDelete({$this->custody->id})")
            ->call('confirmDelete', $this->custody->id)
            ->call('delete')
            ->assertDispatched('close-confirm-delete-modal')
            ->assertSee(CustodyLog::HISTORY_MESSAGE);

        $this->assertModelExists($this->custody);
        $this->assertSame(2, DB::table('custody_assets')->where('custody_log_id', $this->custody->id)->count());
        $this->assertSame($status, $this->monitor->fresh()->status);

        $this->expectException(LogicException::class);
        $this->custody->fresh()->delete();
    }

    public function test_custody_without_history_can_be_deleted(): void
    {
        Livewire::test(Index::class)
            ->assertSeeHtml("confirmDelete({$this->custody->id})")
            ->call('confirmDelete', $this->custody->id)
            ->call('delete')
            ->assertHasNoErrors();

        $this->assertSoftDeleted($this->custody);
        $this->assertSame(AssetStatus::DISPONIVEL, $this->monitor->fresh()->status);
    }
}
