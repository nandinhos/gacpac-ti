<?php

namespace Tests\Feature\Api;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Sector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvalidInputTest extends TestCase
{
    use RefreshDatabase;

    private const LISTINGS = [
        '/api/assets', '/api/categories', '/api/sectors', '/api/users', '/api/users/active', '/api/users/sector/1',
        '/api/custody', '/api/inventory', '/api/notifications', '/api/maintenance/upcoming',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs($this->adminUser());
        Asset::factory()->count(3)->create();
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filter_answers_422_naming_the_field(string $url, string $field): void
    {
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidFilters(): array
    {
        return [
            ['/api/assets?sector_id=abc', 'sector_id'],
            ['/api/assets?category_id=abc', 'category_id'],
            ['/api/custody?user_id=abc', 'user_id'],
            ['/api/custody?sector_id=abc', 'sector_id'],
            ['/api/custody?status=perdida', 'status'],
            ['/api/inventory?sector_id=abc', 'sector_id'],
            ['/api/inventory?status[]=x', 'status'],
            ['/api/users?sector_id=abc', 'sector_id'],
            ['/api/assets?search[]=x', 'search'],
            ['/api/categories?search=a%00b', 'search'],
            ['/api/maintenance/upcoming?days=99999999999', 'days'],
            ['/api/notifications?read=talvez', 'read'],
            ['/api/assets?page=999999999999999999', 'page'],
        ];
    }

    public function test_per_page_goes_from_1_to_100_in_every_listing(): void
    {
        $maintenance = '/api/assets/'.Asset::value('id').'/maintenance';

        foreach ([...self::LISTINGS, $maintenance] as $listing) {
            $this->getJson("{$listing}?per_page=1")->assertOk();
            $this->getJson("{$listing}?per_page=100")->assertOk();

            foreach (['0', '101', 'abc'] as $value) {
                $this->getJson("{$listing}?per_page={$value}")
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors('per_page');
            }
        }

        $this->getJson('/api/assets?per_page=2')->assertJsonCount(2, 'data');
    }

    public function test_user_body_with_a_non_numeric_sector_answers_422(): void
    {
        $body = ['name' => 'Pessoa', 'email' => 'pessoa@example.com', 'password' => 'senha-segura', 'sector_id' => 'abc'];

        $this->postJson('/api/users', $body)->assertUnprocessable()->assertJsonValidationErrors('sector_id');

        unset($body['sector_id']);
        $id = $this->postJson('/api/users', $body)->assertCreated()->json('data.id');

        $this->putJson("/api/users/{$id}", ['sector_id' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sector_id');
    }

    public function test_cost_is_limited_to_what_the_column_holds(): void
    {
        $asset = Asset::factory()->create(['sector_id' => Sector::factory(), 'category_id' => Category::factory(), 'status' => 'DISPONIVEL']);
        $body = ['type' => 'corretiva', 'date' => '2026-01-10', 'description' => 'Troca de fonte'];
        $url = "/api/assets/{$asset->id}/maintenance";

        $this->postJson($url, $body + ['cost' => 100000000])->assertUnprocessable()->assertJsonValidationErrors('cost');
        $this->postJson($url, $body + ['cost' => -1])->assertUnprocessable()->assertJsonValidationErrors('cost');
        $this->postJson($url, $body + ['cost' => 99999999.99])->assertCreated();
    }

    public function test_validation_answers_json_even_without_the_accept_header(): void
    {
        $this->get('/api/assets?sector_id=abc')->assertUnprocessable()->assertJsonValidationErrors('sector_id');
    }
}
