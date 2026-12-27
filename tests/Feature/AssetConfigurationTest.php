<?php

namespace Tests\Feature;

use App\Enums\ConfigurationComponent;
use App\Enums\ConfigurationSource;
use App\Livewire\Assets\Configuration;
use App\Livewire\Assets\Create;
use App\Livewire\Assets\Edit;
use App\Livewire\Assets\Index;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\Category;
use App\Models\User;
use App\Services\AssetConfigurationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssetConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AssetConfigurationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
        $this->service = app(AssetConfigurationService::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function computer(array $attributes = []): Asset
    {
        return Asset::factory()->create($attributes + ['type' => 'COMPUTADOR', 'status' => 'DISPONIVEL', 'condition' => 'BOM']);
    }

    private function record(Asset $asset, ConfigurationSource $source, string $memory, int $daysAgo = 0): AssetConfigurationChange
    {
        return $this->service->record(
            $asset, $source, ['MEMORIA' => $memory], today()->subDays($daysAgo)->toDateString(), $this->admin,
        )->sole();
    }

    /** @return array{factory: ?string, current: ?string, changed: bool} */
    private function memory(Asset $asset): array
    {
        return $this->service->state($asset)['MEMORIA'];
    }

    /** @return array<string, ?string> valor => antes */
    private function befores(Asset $asset): array
    {
        return $this->service->history($asset)
            ->mapWithKeys(fn (array $line) => [$line['change']->value => $line['before']])
            ->all();
    }

    public function test_components_and_sources_have_portuguese_labels(): void
    {
        $this->assertSame(
            ['Processador', 'Memória', 'Armazenamento', 'Vídeo', 'Sistema operacional'],
            array_map(fn ($case) => $case->label(), ConfigurationComponent::cases()),
        );
        $this->assertSame(
            ['De fábrica', 'Levantamento', 'Upgrade'],
            array_map(fn ($case) => $case->label(), ConfigurationSource::cases()),
        );
    }

    public function test_each_line_keeps_the_fields_of_the_contract(): void
    {
        $asset = $this->computer();
        $change = $this->record($asset, ConfigurationSource::FABRICA, '  4 GB  ', 3)->fresh();

        $this->assertSame($asset->id, $change->asset_id);
        $this->assertSame(ConfigurationComponent::MEMORIA, $change->component);
        $this->assertSame('4 GB', $change->value);
        $this->assertSame(ConfigurationSource::FABRICA, $change->source);
        $this->assertSame(today()->subDays(3)->toDateString(), $change->date->toDateString());
        $this->assertSame($this->admin->id, $change->user_id);
        $this->assertNull($change->maintenance_record_id);
        $this->assertNull($change->annulled_at);
    }

    public function test_factory_comes_first_and_a_retroactive_line_does_not_become_current(): void
    {
        $asset = $this->computer();
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '16 GB', 2);
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '8 GB', 10);
        // Fábrica registrada depois, com data de hoje: continua no começo da sequência.
        $this->record($asset, ConfigurationSource::FABRICA, '4 GB');

        $this->assertSame(['factory' => '4 GB', 'current' => '16 GB', 'changed' => true], $this->memory($asset));
        $this->assertSame(['16 GB' => '8 GB', '8 GB' => '4 GB', '4 GB' => null], $this->befores($asset));
    }

    public function test_two_changes_on_the_same_day_are_ordered_by_id(): void
    {
        $asset = $this->computer();
        $this->record($asset, ConfigurationSource::FABRICA, '4 GB', 5);
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '8 GB', 1);
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '12 GB', 1);

        $this->assertSame('12 GB', $this->memory($asset)['current']);
        $this->assertSame(['12 GB' => '8 GB', '8 GB' => '4 GB', '4 GB' => null], $this->befores($asset));
    }

    public function test_annulling_recalculates_factory_current_and_before(): void
    {
        $asset = $this->computer();
        $this->record($asset, ConfigurationSource::FABRICA, '4 GB', 9);
        $wrongFactory = $this->record($asset, ConfigurationSource::FABRICA, '6 GB', 8);
        $middle = $this->record($asset, ConfigurationSource::LEVANTAMENTO, '8 GB', 5);
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '16 GB', 1);

        $this->service->annul($wrongFactory, $this->admin, 'Fábrica digitada errada');
        $this->service->annul($middle, $this->admin, 'Peça de outra máquina');

        $this->assertSame(['factory' => '4 GB', 'current' => '16 GB', 'changed' => true], $this->memory($asset));
        $this->assertSame(['16 GB' => '4 GB', '8 GB' => null, '6 GB' => null, '4 GB' => null], $this->befores($asset));
    }

    public function test_unknown_factory_stays_unknown_and_nothing_is_marked(): void
    {
        $asset = $this->computer();
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '16 GB');

        $this->assertSame(['factory' => null, 'current' => '16 GB', 'changed' => false], $this->memory($asset));
        $this->assertSame(['16 GB' => null], $this->befores($asset));
        $this->assertFalse($asset->fresh()->is_modified);
        $this->assertSame(['factory' => null, 'current' => null, 'changed' => false], $this->service->state($asset)['VIDEO']);
    }

    public function test_a_different_survey_marks_the_asset_and_annulling_unmarks(): void
    {
        $asset = $this->computer();
        $this->record($asset, ConfigurationSource::FABRICA, '4 GB', 3);
        $this->assertFalse($asset->fresh()->is_modified);

        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '4 GB', 2);
        $this->assertFalse($asset->fresh()->is_modified, 'igual à fábrica não é modificação');

        $survey = $this->record($asset, ConfigurationSource::LEVANTAMENTO, '8 GB', 1);
        $this->assertTrue($asset->fresh()->is_modified);

        $this->service->annul($survey, $this->admin, 'Levantamento errado');
        $this->assertFalse($asset->fresh()->is_modified);
    }

    public function test_an_old_upgrade_keeps_the_asset_marked(): void
    {
        $asset = $this->computer();
        $asset->maintenanceRecords()->create([
            'type' => 'corretiva', 'date' => today(), 'description' => 'Upgrade antigo', 'is_upgrade' => true,
        ]);
        $factory = $this->record($asset, ConfigurationSource::FABRICA, '4 GB');
        $this->service->annul($factory, $this->admin, 'Registro errado');

        $this->assertTrue($asset->fresh()->is_modified);
    }

    public static function invalidRecords(): array
    {
        return [
            'nenhum componente' => [['MEMORIA' => '  '], '2026-01-01', 'values'],
            'componente desconhecido' => [['PLACA' => 'x'], '2026-01-01', 'values'],
            'valor longo' => [['MEMORIA' => str_repeat('a', 256)], '2026-01-01', 'values.MEMORIA'],
            'lista no lugar de texto' => [['MEMORIA' => ['x']], '2026-01-01', 'values.MEMORIA'],
            'sem data' => [['MEMORIA' => '8 GB'], null, 'date'],
            'data futura' => [['MEMORIA' => '8 GB'], '2999-01-01', 'date'],
            'data inválida' => [['MEMORIA' => '8 GB'], 'ontem-não', 'date'],
        ];
    }

    #[DataProvider('invalidRecords')]
    public function test_invalid_record_writes_nothing(array $values, ?string $date, string $error): void
    {
        try {
            $this->service->record($this->computer(), ConfigurationSource::LEVANTAMENTO, $values, $date, $this->admin);
            $this->fail('devia recusar');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($error, $e->errors());
        }

        $this->assertSame(0, AssetConfigurationChange::count());
    }

    public function test_maintenance_origin_exists_only_on_upgrade(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->record($this->computer(), ConfigurationSource::UPGRADE, ['MEMORIA' => '8 GB'], today()->toDateString(), $this->admin);
    }

    public static function forbiddenChanges(): array
    {
        return [
            'update' => [fn (AssetConfigurationChange $c) => $c->update(['value' => '32 GB'])],
            'save' => [function (AssetConfigurationChange $c) {
                $c->value = '32 GB';
                $c->save();
            }],
            'saveQuietly' => [function (AssetConfigurationChange $c) {
                $c->value = '32 GB';
                $c->saveQuietly();
            }],
            'delete' => [fn (AssetConfigurationChange $c) => $c->delete()],
            'destroy' => [fn (AssetConfigurationChange $c) => AssetConfigurationChange::destroy($c->id)],
            'anulação com outra mudança' => [function (AssetConfigurationChange $c) {
                $c->value = '32 GB';
                $c->annul(User::firstOrFail(), 'motivo');
            }],
            'anulação sem motivo' => [fn (AssetConfigurationChange $c) => $c->annul(User::firstOrFail(), '  ')],
        ];
    }

    #[DataProvider('forbiddenChanges')]
    public function test_a_line_is_never_changed_or_deleted(callable $attempt): void
    {
        $change = $this->record($this->computer(), ConfigurationSource::FABRICA, '4 GB');

        try {
            $attempt($change);
            $this->fail('devia recusar');
        } catch (LogicException) {
        }

        $this->assertSame('4 GB', $change->fresh()->value);
        $this->assertNull($change->fresh()->annulled_at);
    }

    public function test_a_line_is_annulled_once_with_reason_author_and_date(): void
    {
        $change = $this->record($this->computer(), ConfigurationSource::FABRICA, '4 GB');
        $other = $this->userWithRole('operator');

        $this->service->annul($change, $other, '  Registro errado  ');

        $annulled = $change->fresh();
        $this->assertSame('4 GB', $annulled->value);
        $this->assertSame($other->id, $annulled->annulled_by);
        $this->assertSame('Registro errado', $annulled->annulment_reason);
        $this->assertNotNull($annulled->annulled_at);

        $this->assertThrows(fn () => $this->service->annul($annulled, $this->admin, 'De novo'), ValidationException::class);
        $this->assertThrows(fn () => $annulled->annul($this->admin, 'De novo'), LogicException::class);
        $this->assertSame('Registro errado', $change->fresh()->annulment_reason);
    }

    public function test_annulment_requires_a_reason(): void
    {
        $change = $this->record($this->computer(), ConfigurationSource::FABRICA, '4 GB');

        $this->assertThrows(fn () => $this->service->annul($change, $this->admin, '   '), ValidationException::class);
        $this->assertNull($change->fresh()->annulled_at);
    }

    private function newAssetScreen(string $type)
    {
        return Livewire::test(Create::class)
            ->set('name', 'Computador novo')
            ->set('type', $type)
            ->set('category_id', Category::factory()->create()->id);
    }

    public function test_registration_records_the_factory_configuration(): void
    {
        $this->newAssetScreen('COMPUTADOR')
            ->assertSee('Configuração de fábrica')
            ->set('factory.MEMORIA', '8 GB')
            ->set('factory.PROCESSADOR', 'Core i5')
            ->set('factory.VIDEO', '')
            ->call('save')
            ->assertHasNoErrors();

        $asset = Asset::where('name', 'Computador novo')->sole();
        $this->assertSame(2, $asset->configurationChanges()->where('source', ConfigurationSource::FABRICA)->count());
        $this->assertSame('8 GB', $this->memory($asset)['factory']);
        $this->assertFalse($asset->is_modified);
    }

    public function test_registration_does_not_require_the_factory_configuration(): void
    {
        $this->newAssetScreen('COMPUTADOR')->call('save')->assertHasNoErrors();

        $this->assertSame(1, Asset::count());
        $this->assertSame(0, AssetConfigurationChange::count());
    }

    public function test_registration_ignores_factory_typed_before_changing_to_another_type(): void
    {
        $this->newAssetScreen('COMPUTADOR')
            ->set('factory.MEMORIA', '8 GB')
            ->set('type', 'MONITOR')
            ->assertDontSee('Configuração de fábrica')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(0, AssetConfigurationChange::count());
    }

    public function test_registration_with_invalid_factory_creates_nothing(): void
    {
        $this->newAssetScreen('COMPUTADOR')
            ->set('factory.MEMORIA', str_repeat('a', 256))
            ->call('save')
            ->assertHasErrors('factory.MEMORIA');

        $this->assertSame(0, Asset::count());
    }

    public function test_the_screen_shows_official_factory_and_current_and_highlights_by_text_and_color(): void
    {
        $asset = $this->computer(['name' => 'Desktop oficial']);
        $this->record($asset, ConfigurationSource::FABRICA, '4 GB', 2);
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '16 GB', 1);

        $this->get(route('assets.edit', ['asset' => $asset, 'tab' => 'configuracao']))
            ->assertOk()
            ->assertSeeInOrder(['Oficial', 'Desktop oficial', 'Configuração de fábrica e atual', '4 GB', '16 GB', 'Alterado'])
            ->assertSee('bg-orange-50')
            ->assertSee('não informada')
            ->assertSee('Modificado');
    }

    public function test_an_editor_records_and_annuls_on_the_screen(): void
    {
        $this->actingAs($this->userWithRole('operator'));
        $asset = $this->computer();

        $screen = Livewire::test(Configuration::class, ['asset' => $asset])
            ->set('source', 'FABRICA')->set('values.MEMORIA', '4 GB')->call('save')->assertHasNoErrors()
            ->set('source', 'LEVANTAMENTO')->set('values.MEMORIA', '8 GB')->call('save')->assertHasNoErrors()
            ->assertDispatched('configuration-changed');
        $this->assertTrue($asset->fresh()->is_modified);

        $survey = $asset->configurationChanges()->where('source', 'LEVANTAMENTO')->sole();

        $screen->call('confirmAnnul', $survey->id)
            ->call('annul')
            ->assertHasErrors('reason')
            ->set('reason', 'Levantamento errado')
            ->call('annul')
            ->assertHasNoErrors()
            ->assertSee('Levantamento errado')
            ->assertSee('Anulado');

        $this->assertNotNull($survey->fresh()->annulled_at);
        $this->assertFalse($asset->fresh()->is_modified);
    }

    public function test_the_screen_does_not_accept_upgrade_as_source(): void
    {
        Livewire::test(Configuration::class, ['asset' => $this->computer()])
            ->set('source', 'UPGRADE')->set('values.MEMORIA', '4 GB')->call('save')
            ->assertHasErrors('source');

        $this->assertSame(0, AssetConfigurationChange::count());
    }

    public function test_a_line_of_another_asset_cannot_be_annulled_here(): void
    {
        $other = $this->record($this->computer(), ConfigurationSource::FABRICA, '4 GB');

        Livewire::test(Configuration::class, ['asset' => $this->computer()])
            ->call('confirmAnnul', $other->id)
            ->assertNotFound();
    }

    public function test_who_only_views_sees_and_changes_nothing(): void
    {
        $asset = $this->computer();
        $change = $this->record($asset, ConfigurationSource::FABRICA, '4 GB');
        $this->actingAs($this->userWithRole('viewer'));

        $this->get(route('assets.index'))->assertOk()->assertSee('Ver configuração');
        $this->get(route('assets.edit', $asset))
            ->assertOk()
            ->assertSee('Configuração de fábrica e atual')
            ->assertSee('4 GB')
            ->assertDontSee('Registrar configuração')
            ->assertDontSee('confirmAnnul')
            ->assertDontSee('Dados do sistema oficial');

        Livewire::test(Edit::class, ['asset' => $asset])
            ->set('activeTab', 'dados')->assertSet('activeTab', 'configuracao')
            ->call('save')->assertForbidden();
        Livewire::test(Configuration::class, ['asset' => $asset])->set('values.MEMORIA', '8 GB')->call('save')->assertForbidden();
        Livewire::test(Configuration::class, ['asset' => $asset])->call('confirmAnnul', $change->id)->assertForbidden();
        Livewire::test(Configuration::class, ['asset' => $asset])->call('annul')->assertForbidden();

        $this->assertSame(1, AssetConfigurationChange::count());
        $this->assertNull($change->fresh()->annulled_at);
    }

    public static function computerTypes(): array
    {
        return ['COMPUTADOR' => ['COMPUTADOR'], 'NOTEBOOK' => ['NOTEBOOK'], 'SERVIDOR' => ['SERVIDOR']];
    }

    #[DataProvider('computerTypes')]
    public function test_each_computer_type_has_the_tab_and_accepts_records(string $type): void
    {
        $asset = $this->computer(['type' => $type]);
        $this->record($asset, ConfigurationSource::FABRICA, '4 GB');

        $this->assertSame('4 GB', $this->memory($asset)['factory']);
        $this->get(route('assets.edit', ['asset' => $asset, 'tab' => 'configuracao']))
            ->assertOk()->assertSee('Configuração de fábrica e atual');
        $this->newAssetScreen($type)->assertSee('Configuração de fábrica');
    }

    public function test_the_computer_types_are_exactly_these(): void
    {
        $this->assertSame(array_keys(self::computerTypes()), Asset::COMPUTER_TYPES);
        $this->assertSame([], array_diff(Asset::COMPUTER_TYPES, Asset::TYPES));
    }

    public function test_other_types_have_no_tab_and_accept_no_record(): void
    {
        $monitor = $this->computer(['type' => 'MONITOR']);

        $this->get(route('assets.edit', ['asset' => $monitor, 'tab' => 'configuracao']))
            ->assertOk()->assertSee('Dados do sistema oficial')->assertDontSee('Configuração de fábrica e atual')
            ->assertDontSee("'configuracao'", false);
        Livewire::test(Configuration::class, ['asset' => $monitor])->assertNotFound();
        $this->assertThrows(fn () => $this->record($monitor, ConfigurationSource::FABRICA, '4 GB'), ValidationException::class);
        $this->assertSame(0, AssetConfigurationChange::count());

        $this->actingAs($this->userWithRole('viewer'));
        $this->get(route('assets.edit', $monitor))->assertForbidden();
    }

    public function test_the_type_list_is_the_same_on_registration_edit_and_filter(): void
    {
        $asset = $this->computer();

        foreach ([
            Livewire::test(Create::class),
            Livewire::test(Edit::class, ['asset' => $asset]),
            Livewire::test(Index::class),
        ] as $screen) {
            $this->assertSame(Asset::TYPES, collect($screen->viewData('types'))->all());
        }
    }

    public function test_the_edit_screen_shows_the_saved_type_even_outside_the_list(): void
    {
        $asset = $this->computer(['type' => 'SCANNER', 'category_id' => Category::factory()]);

        $screen = Livewire::test(Edit::class, ['asset' => $asset])->assertSet('type', 'SCANNER');
        $this->assertContains('SCANNER', $screen->viewData('types'));

        $screen->set('notes', 'conferido')->call('save')->assertHasNoErrors();
        $this->assertSame('SCANNER', $asset->fresh()->type);
    }

    public function test_an_asset_without_type_is_not_shown_nor_saved_as_computer(): void
    {
        $asset = $this->computer(['type' => null, 'category_id' => Category::factory()]);

        Livewire::test(Edit::class, ['asset' => $asset])
            ->assertSet('type', '')
            ->assertSee('Não informado')
            ->call('save')->assertHasNoErrors();

        $this->assertNull($asset->fresh()->type);
    }

    public function test_api_shows_both_configurations_read_only(): void
    {
        $asset = $this->computer(['type' => 'SERVIDOR', 'category_id' => Category::factory()]);
        $this->record($asset, ConfigurationSource::FABRICA, '4 GB', 2);
        $this->record($asset, ConfigurationSource::LEVANTAMENTO, '16 GB', 1);
        Sanctum::actingAs($this->userWithRole('viewer'));

        foreach (["/api/assets/{$asset->id}", "/api/assets/qr/{$asset->qr_code}"] as $url) {
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.configuration.factory.MEMORIA', '4 GB')
                ->assertJsonPath('data.configuration.current.MEMORIA', '16 GB')
                ->assertJsonPath('data.configuration.factory.VIDEO', null);
        }

        $this->assertArrayNotHasKey('configuration', $this->getJson('/api/assets')->json('data.0'));
        $monitor = $this->computer(['type' => 'MONITOR']);
        $this->assertArrayNotHasKey('configuration', $this->getJson("/api/assets/{$monitor->id}")->json('data'));

        Sanctum::actingAs($this->admin);
        $this->putJson("/api/assets/{$asset->id}", ['configuration' => ['current' => ['MEMORIA' => '64 GB']]])->assertOk();
        $this->assertSame(2, AssetConfigurationChange::count());
    }
}
