<?php

namespace Tests\Feature;

use App\Livewire\Admin\Users\Index as UsersIndex;
use App\Livewire\Assets\Create as AssetCreate;
use App\Livewire\Assets\Index as AssetsIndex;
use App\Livewire\Custody\Create as CustodyCreate;
use App\Livewire\Maintenance\Create as MaintenanceCreate;
use App\Models\Asset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvalidScreenFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->adminUser());
    }

    public function test_invalid_filter_is_ignored_and_the_listing_opens(): void
    {
        $asset = Asset::factory()->create(['name' => 'Computador da Seção']);

        $this->get('/assets?sector_id=abc&search[]=x&page=999999999999999999')->assertOk()->assertSee($asset->name);
        $this->get('/admin/users?filterSector=abc')->assertOk()->assertSee(auth()->user()->name);

        Livewire::withQueryParams(['sector_id' => 'abc'])->test(AssetsIndex::class)->assertSet('sector_id', '');
        Livewire::withQueryParams(['filterSector' => 'abc'])->test(UsersIndex::class)->assertSet('filterSector', '');
    }

    public function test_valid_filter_in_the_url_still_filters(): void
    {
        $kept = Asset::factory()->create(['name' => 'Fica na lista', 'serial_number' => '12345']);
        $gone = Asset::factory()->create(['name' => 'Sai da lista', 'serial_number' => 'XYZ']);

        $this->get("/assets?sector_id={$kept->sector_id}")->assertSee($kept->name)->assertDontSee($gone->name);
        $this->get('/assets?search=12345')->assertSee($kept->name)->assertDontSee($gone->name);
    }

    #[DataProvider('invalidReports')]
    public function test_report_with_an_invalid_filter_goes_back_with_a_message(string $url, string $field): void
    {
        $this->get($url)->assertRedirect(route('reports.index'))->assertSessionHasErrors($field);

        $this->followingRedirects()->get($url)->assertOk()->assertSee('role="alert"', false);
    }

    public static function invalidReports(): array
    {
        return [
            ['/reports/assets?category_id=abc', 'category_id'],
            ['/reports/assets?status=sumido', 'status'],
            ['/reports/maintenance?asset_id=abc', 'asset_id'],
            ['/reports/maintenance?start_date=ontem', 'start_date'],
            ['/reports/term?user_id=abc', 'user_id'],
        ];
    }

    public function test_screen_forms_refuse_a_non_numeric_key_and_money_above_the_column(): void
    {
        Livewire::test(CustodyCreate::class)
            ->set('user_id', 'abc')
            ->set('selectedAssets', ['abc'])
            ->call('save')
            ->assertHasErrors(['user_id' => 'integer', 'selectedAssets.0' => 'integer']);

        Livewire::test(AssetCreate::class)
            ->set('purchase_value', '100000000')
            ->call('save')
            ->assertHasErrors(['purchase_value' => 'max']);

        Livewire::test(MaintenanceCreate::class, ['asset' => Asset::factory()->create()])
            ->set('cost', '100000000')
            ->call('save')
            ->assertHasErrors(['cost' => 'max']);
    }
}
