<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Models\AssetDischarge;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\CustodyReturn;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\InventoryAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Nenhuma entrada inválida vira erro 500. As rotas vêm do roteador: rota nova entra sozinha.
 */
class InvalidInputRoutesTest extends TestCase
{
    use RefreshDatabase;

    /** Todo filtro lido da URL por uma rota GET. Filtro novo entra aqui. */
    private const FILTERS = [
        'page', 'per_page', 'search', 'sector_id', 'category_id', 'user_id', 'asset_id', 'status', 'type', 'read',
        'days', 'start_date', 'end_date', 'sortField', 'sortDirection', 'filterSector', 'filterForce',
        'filterOrganization', 'filterRole', 'filterStatus', 'parentId', 'typeFilter', 'tab', 'email',
    ];

    private User $admin;

    /** @var array<string, int|string> */
    private array $parameters;

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->admin = $this->adminUser();
        $sector = Sector::factory()->create();
        $this->admin->update(['sector_id' => $sector->id, 'military_id' => '1234567']);
        $category = Category::factory()->create();
        $asset = Asset::factory()->create(['sector_id' => $sector->id, 'category_id' => $category->id]);
        $maintenance = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'next_maintenance_date' => now()->addWeek()]);
        $custody = CustodyLog::factory()->create(['user_id' => $this->admin->id]);
        $custody->assets()->attach($asset);
        $inventory = InventoryRecord::factory()->create(['sector_id' => $sector->id, 'responsible_user_id' => $this->admin->id]);
        $this->admin->notify(new InventoryAssignedNotification($inventory));

        $this->ids = [
            'asset' => $asset->id,
            'sector' => $sector->id,
            'category' => $category->id,
            'user' => $this->admin->id,
        ];

        $this->parameters = [
            'asset' => $asset->id,
            'qrCode' => $asset->qr_code,
            'sector' => $sector->id,
            'sectorId' => $sector->id,
            'category' => $category->id,
            'user' => $this->admin->id,
            'maintenanceRecord' => $maintenance->id,
            'custodyLog' => $custody->id,
            'custodyReturn' => CustodyReturn::record($custody, collect([$asset]), now(), $this->admin, 'Fim de uso')->id,
            'inventoryRecord' => $inventory->id,
            'inventory' => $inventory->id,
            'assetCorrection' => AssetCorrection::factory()->create(['asset_id' => $asset->id, 'user_id' => $this->admin->id])->id,
            'assetDischarge' => AssetDischarge::factory()->create(['user_id' => $this->admin->id])->id,
            'assetPhoto' => 1,
            'id' => $this->admin->notifications()->value('id'),
            'hash' => 'abc',
            'token' => 'abc',
            'path' => 'abc',
            'filename' => 'abc',
            'component' => 'abc',
        ];
    }

    public function test_no_get_route_answers_500_to_an_invalid_filter(): void
    {
        $routes = $this->routes(['GET']);
        $this->assertGreaterThan(40, count($routes));

        $values = [
            'texto' => 'abc',
            'enorme' => '99999999999999999999',
            'grande' => '999999999999999999',
            'lista' => ['x'],
            'nulo' => "a\0b",
            'utf8' => "\xC3\x28",
        ];
        $failures = [];

        foreach ($routes as $route) {
            $uri = $this->uri($route);
            $guest = $this->isGuestOnly($route);

            // Rota de visitante visitada com sessão só redireciona e não exercita filtro nenhum
            if ($guest) {
                $this->assertSame(200, $this->visit($uri, [], true)->getStatusCode(), "{$uri} não abriu sem autenticação");
            }

            foreach ($values as $label => $value) {
                $together = $this->visit($uri, array_fill_keys(self::FILTERS, $value), $guest);

                if ($together->getStatusCode() >= 500) {
                    $failures[] = "{$uri} [{$label}]";
                }

                // Quem recusa o conjunto esconderia os demais filtros: vai um por vez
                if (in_array($together->getStatusCode(), [302, 422], true)) {
                    foreach (self::FILTERS as $filter) {
                        if ($this->visit($uri, [$filter => $value], $guest)->getStatusCode() >= 500) {
                            $failures[] = "{$uri}?{$filter} [{$label}]";
                        }
                    }
                }
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_reset_password_opens_with_an_invalid_email(): void
    {
        foreach (['email[]=x', 'email[a][b]=x', 'email=a%00b', 'email=%C3%28'] as $query) {
            $this->get("/reset-password/abc?{$query}")
                ->assertOk()
                ->assertSee('name="email" value=""', false);
        }

        $this->get('/reset-password/abc?email=pessoa%40example.com')
            ->assertOk()
            ->assertSee('value="pessoa@example.com"', false);
    }

    public function test_no_api_write_route_answers_500_to_an_invalid_body(): void
    {
        Sanctum::actingAs($this->admin);

        $routes = array_filter($this->routes(['POST', 'PUT', 'PATCH']), fn (LaravelRoute $r) => str_starts_with($r->uri(), 'api/'));
        $this->assertGreaterThan(12, count($routes));

        $bad = [
            'texto' => 'abc',
            'enorme' => 99999999999999999999,
            'grande' => '999999999999999999',
            'negativo' => -1,
            'longo' => str_repeat('a', 300),
            'lista' => ['x'],
            'lista_dupla' => [['x']],
            'booleano' => true,
            'nulo' => null,
            'byte_nulo' => "a\0b",
            'expoente' => '1e100000',
            'ano_zero' => '0000-01-01',
        ];
        $failures = [];

        foreach ($routes as $route) {
            $method = array_values(array_intersect($route->methods(), ['POST', 'PUT', 'PATCH']))[0];
            $uri = $this->uri($route);
            $base = $this->validBody($route->getName());
            $fields = array_unique([...array_keys($base), ...$this->knownFields()]);

            foreach ($bad as $label => $value) {
                $bodies = ['todos' => array_fill_keys($fields, $value)];

                foreach ($fields as $field) {
                    // Valor único por tentativa, para o corpo válido chegar até o banco
                    $bodies[$field] = [$field => $value] + $this->validBody($route->getName());
                }

                foreach ($bodies as $field => $body) {
                    // Cada tentativa parte do mesmo estado e um erro de SQL não contamina a seguinte
                    DB::beginTransaction();
                    $status = $this->json($method, $uri, $body)->getStatusCode();
                    DB::rollBack();

                    if ($status >= 500) {
                        $failures[] = "{$method} {$uri} {$field} [{$label}]";
                    }
                }
            }
        }

        $this->assertSame([], $failures);
    }

    /** @return list<LaravelRoute> */
    private function routes(array $methods): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $route) => array_intersect($methods, $route->methods()) !== [])
            ->values()
            ->all();
    }

    private function uri(LaravelRoute $route): string
    {
        $uri = preg_replace_callback('/\{(\w+)\??\}/', function (array $match) {
            $this->assertArrayHasKey($match[1], $this->parameters, "Falta um valor para {{$match[1]}}");

            return (string) $this->parameters[$match[1]];
        }, $route->uri());

        return '/'.ltrim($uri, '/');
    }

    private function isGuestOnly(LaravelRoute $route): bool
    {
        return in_array('guest', $route->gatherMiddleware(), true);
    }

    private function visit(string $uri, array $query, bool $guest = false): TestResponse
    {
        $url = $uri.'?'.http_build_query($query);

        DB::beginTransaction();

        try {
            return $this->open($url, $guest);
        } finally {
            DB::rollBack();
        }
    }

    private function open(string $url, bool $guest): TestResponse
    {
        if (str_starts_with($url, '/api/')) {
            Sanctum::actingAs($this->admin);

            return $this->getJson($url);
        }

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        if ($guest) {
            return $this->get($url);
        }

        return $this->actingAs($this->admin, 'web')->get($url);
    }

    /** @return list<string> */
    private function knownFields(): array
    {
        return [
            'military_id', 'password', 'qr_code', 'name', 'model', 'brand', 'serial_number', 'patrimony_number', 'category_id', 'sector_id',
            'status', 'description', 'email', 'type', 'date', 'performed_by', 'cost', 'next_maintenance_date', 'notes',
            'is_upgrade', 'parts_replaced', 'userId', 'checkoutDate', 'assetIds', 'termUrl', 'signedTermUrl',
            'commission_number', 'start_date', 'responsible_user_id', 'is_commission', 'selected_members', 'justification',
        ];
    }

    /** Corpo que passa na validação; rota nova sem entrada aqui ainda recebe os campos inválidos. */
    private function validBody(?string $route): array
    {
        static $sequence = 0;
        $n = ++$sequence;

        return match ($route) {
            'api.assets.store' => [
                'qr_code' => "QR-T{$n}", 'name' => 'Ativo', 'category_id' => $this->ids['category'],
                'sector_id' => $this->ids['sector'], 'status' => 'DISPONIVEL',
            ],
            'api.categories.store' => ['name' => "Categoria {$n}"],
            'api.sectors.store' => ['name' => "Setor {$n}"],
            'api.users.store' => ['name' => 'Pessoa', 'email' => "pessoa{$n}@example.com", 'password' => 'senha-segura'],
            'api.maintenance.store' => ['type' => 'corretiva', 'date' => '2026-01-10', 'description' => 'Troca de fonte'],
            'api.custody.store' => [
                'userId' => $this->ids['user'], 'checkoutDate' => '2026-01-10',
                'assetIds' => [Asset::factory()->create(['status' => 'DISPONIVEL'])->id],
            ],
            'api.inventory.store' => [
                'start_date' => '2026-01-10', 'responsible_user_id' => $this->ids['user'],
                'is_commission' => true, 'selected_members' => [$this->ids['user']],
            ],
            default => [],
        };
    }
}
