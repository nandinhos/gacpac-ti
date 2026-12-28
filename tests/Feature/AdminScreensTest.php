<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\Users\Index as UsersIndex;
use App\Livewire\Admin\Users\Show as UsersShow;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\InventoryRecord;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\InventoryAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

class AdminScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->adminUser();
        $this->actingAs($this->admin);
    }

    /**
     * @return list<SplFileInfo>
     */
    private function views(string ...$folders): array
    {
        return array_merge(...array_map(fn (string $folder) => array_values(File::allFiles(resource_path("views/{$folder}"))), $folders));
    }

    #[Test]
    public function no_view_has_indigo_dark_or_wire_confirm(): void
    {
        foreach ($this->views('livewire', 'auth', 'profile', 'layouts') as $view) {
            $this->assertDoesNotMatchRegularExpression('/indigo-|\bdark:|wire:confirm/', $view->getContents(), $view->getPathname());
        }
    }

    #[Test]
    public function screens_use_components_instead_of_native_markup(): void
    {
        foreach ($this->views('livewire/admin', 'livewire/reports', 'livewire/notifications', 'auth', 'profile') as $view) {
            $html = $view->getContents();
            $path = $view->getPathname();

            $this->assertDoesNotMatchRegularExpression('/<(select|textarea|table)\b|rounded-full text-xs|bg-(green|red)-100 border/', $html, $path);
            // Restam só as abas do perfil, que não têm componente
            $this->assertSame(str_ends_with($path, 'users/show.blade.php') ? 3 : 0, substr_count($html, '<button'), $path);
            // Campo de texto é componente; sobram caixas de marcação e o token oculto
            preg_match_all('/<input\b(?:->|[^>])*>/', $html, $inputs);
            foreach ($inputs[0] as $input) {
                $this->assertMatchesRegularExpression('/type="(checkbox|hidden)"/', $input, $path);
            }
        }
    }

    #[Test]
    public function screens_use_page_header_and_leave_spacing_to_the_layout(): void
    {
        foreach ($this->views('livewire/admin', 'livewire/reports', 'livewire/notifications', 'profile') as $view) {
            $this->assertDoesNotMatchRegularExpression('/\bpy-12\b|max-w-7xl|name="header"/', $view->getContents(), $view->getPathname());
        }

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSeeInOrder(['<main', 'Gestão de Usuários', route('admin.users.create'), 'Novo Usuário'], false);
    }

    #[Test]
    public function screens_render_without_raw_components_or_outside_resources(): void
    {
        $asset = Asset::factory()->create();
        $this->admin->notify(new InventoryAssignedNotification(InventoryRecord::factory()->create()));

        $urls = [
            route('admin.users.index'),
            route('admin.users.create'),
            route('admin.users.edit', $this->admin),
            route('admin.users.show', $this->admin),
            route('admin.users.show', ['user' => $this->admin, 'tab' => 'assets']),
            route('admin.users.show', ['user' => $this->admin, 'tab' => 'custody']),
            route('admin.audit-logs'),
            route('reports.index'),
            route('notifications.index'),
            route('profile.edit'),
        ];

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->assertDontSee('<x-', false)->assertSee('SGTI-GAC')->getContent();
            $this->assertNoOutsideResources($html, $url);
        }

        auth()->logout();

        foreach ([route('login'), route('password.request')] as $url) {
            $html = $this->get($url)->assertOk()->assertDontSee('<x-', false)->getContent();
            $this->assertNoOutsideResources($html, $url);
        }
    }

    private function assertNoOutsideResources(string $html, string $page): void
    {
        preg_match_all('/<(?:script|link)\b[^>]*(?:src|href)="(https?:\/\/[^"]+)"/', $html, $matches);

        foreach ($matches[1] as $resource) {
            $this->assertContains(parse_url($resource, PHP_URL_HOST), [parse_url(url('/'), PHP_URL_HOST), 'localhost'], "{$page}: {$resource}");
        }
    }

    #[Test]
    public function figtree_comes_from_the_pinned_npm_package(): void
    {
        $package = json_decode(File::get(base_path('package.json')), true);

        $this->assertSame('5.3.1', $package['dependencies']['@fontsource/figtree']);
        $this->assertStringContainsString("@import '@fontsource/figtree/400.css';", File::get(resource_path('css/app.css')));

        foreach ($this->views('layouts') as $view) {
            $this->assertStringNotContainsString('fonts.bunny.net', $view->getContents(), $view->getPathname());
        }
    }

    #[Test]
    public function the_shown_name_is_sgti_gac(): void
    {
        $this->assertStringContainsString("APP_NAME=SGTI-GAC\n", File::get(base_path('.env.example')));

        foreach ($this->views('.') as $view) {
            $this->assertDoesNotMatchRegularExpression('/SGAITI|GACPAC-TI|GacpacTI/', $view->getContents(), $view->getPathname());
        }
    }

    public static function userSorts(): array
    {
        return [[''], ['name'], ['military_id'], ['organization'], ['sector_id'], ['is_active']];
    }

    #[Test]
    #[DataProvider('userSorts')]
    public function user_pages_neither_repeat_nor_skip_items(string $sort): void
    {
        // Empatados em tudo que se ordena: só o desempate por id separa as páginas
        $sector = Sector::factory()->create();
        User::factory()->count(31)->create(['name' => 'Igual', 'organization' => 'GAC-PAC', 'sector_id' => $sector->id, 'is_active' => true]);

        $this->assertPagesCoverExactly(Livewire::test(UsersIndex::class)->set('sortField', $sort), 'users', User::pluck('id')->all());
    }

    #[Test]
    public function users_are_ordered_by_name_by_default_and_headers_sort(): void
    {
        $this->admin->update(['name' => 'Maria']);
        User::factory()->create(['name' => 'Zuleica']);
        User::factory()->create(['name' => 'Ana']);

        $list = Livewire::test(UsersIndex::class);
        $this->assertSame(['Ana', 'Maria', 'Zuleica'], $list->viewData('users')->pluck('name')->all());

        $list->call('sortBy', 'name');
        $this->assertSame(['Zuleica', 'Maria', 'Ana'], $list->viewData('users')->pluck('name')->all());
    }

    #[Test]
    public function audit_and_notifications_paginate_fifteen_without_repeating(): void
    {
        $this->freezeTime();
        Asset::factory()->count(32)->create();
        $inventory = InventoryRecord::factory()->create();
        foreach (range(1, 32) as $i) {
            $this->admin->notify(new InventoryAssignedNotification($inventory));
        }

        $this->assertPagesCoverExactly(Livewire::test(AuditLogs::class), 'logs', AuditLog::pluck('id')->all());
        $this->assertPagesCoverExactly(Livewire::test(NotificationsIndex::class), 'notifications', $this->admin->notifications()->pluck('id')->all());
    }

    private function assertPagesCoverExactly(Testable $list, string $key, array $expected): void
    {
        $seen = [];

        for ($page = 1; $page <= (int) ceil(count($expected) / 15); $page++) {
            $items = $list->call('gotoPage', $page)->viewData($key);
            $this->assertSame(15, $items->perPage());
            array_push($seen, ...$items->pluck('id')->all());
        }

        $this->assertCount(count($expected), $seen);
        $this->assertEqualsCanonicalizing($expected, $seen);
    }

    #[Test]
    public function status_badge_is_informative_and_toggle_asks_for_confirmation(): void
    {
        $active = User::factory()->create(['is_active' => true]);
        $inactive = User::factory()->create(['is_active' => false]);

        $list = Livewire::test(UsersIndex::class)
            ->assertSeeHtml("\$dispatch('open-confirm-deactivate-user', { id: {$active->id} })")
            ->assertSeeHtml("\$dispatch('open-confirm-activate-user', { id: {$inactive->id} })")
            ->assertSeeHtml('aria-label="Desativar"')
            ->assertSeeHtml('aria-label="Ativar"')
            ->assertDontSeeHtml('x-on:click="$wire.toggleStatus');

        // Nenhum clique da tela muda o status sem passar pelo modal: só os dois botões de confirmação chamam
        $this->assertSame(2, substr_count($list->html(), 'wire:click="toggleStatus'));
        $this->assertSame(2, substr_count($list->html(), 'wire:click="toggleStatus($event.currentTarget.dataset.id)"'));

        $this->assertDoesNotMatchRegularExpression('/<x-ui\.badge[^>]*(wire:click|x-on:click)/', File::get(resource_path('views/livewire/admin/users/index.blade.php')));

        $list->call('toggleStatus', $active->id)->assertDispatched('close-confirm-deactivate-user');
        $this->assertFalse($active->fresh()->is_active);

        $list->call('toggleStatus', $inactive->id)->assertDispatched('close-confirm-activate-user');
        $this->assertTrue($inactive->fresh()->is_active);
    }

    #[Test]
    public function profile_shows_asset_status_with_the_enum_color(): void
    {
        $sector = Sector::factory()->create();
        $military = User::factory()->create(['sector_id' => $sector->id]);
        Asset::factory()->create(['sector_id' => $sector->id, 'status' => AssetStatus::MANUTENCAO]);

        Livewire::test(UsersShow::class, ['user' => $military])
            ->set('tab', 'assets')
            ->assertSee(AssetStatus::MANUTENCAO->label())
            ->assertSeeHtml(AssetStatus::MANUTENCAO->color());

        $this->assertStringContainsString('<x-ui.badge :status="$asset->status" />', File::get(resource_path('views/livewire/admin/users/show.blade.php')));
    }

    #[Test]
    public function audit_events_and_roles_have_portuguese_labels_and_keep_the_stored_value(): void
    {
        $asset = Asset::factory()->create();
        $asset->update(['location' => 'Outro']);
        $asset->delete();

        Livewire::test(AuditLogs::class)
            ->assertSee(['Criação', 'Alteração', 'Exclusão'])
            ->assertSeeHtml('<option value="updated">Alteração</option>')
            ->assertDontSee(['Created', 'Updated', 'Deleted'])
            ->set('event', 'deleted')
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 1 && $logs->first()->event === 'deleted');

        $operator = User::factory()->create();
        $operator->assignRole(Role::findOrCreate('operator', 'web'));

        Livewire::test(UsersIndex::class)
            ->assertSee(['Administrador', 'Operador'])
            ->assertSeeHtml('<option value="operator">Operador</option>')
            ->set('filterRole', 'operator')
            ->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$operator->id]);

        Livewire::test(UsersShow::class, ['user' => $operator])->assertSee('Operador')->assertDontSee('Operator');

        $this->assertSame(['operator'], $operator->getRoleNames()->all());
    }

    #[Test]
    public function deleting_a_notification_asks_for_confirmation(): void
    {
        $this->admin->notify(new InventoryAssignedNotification(InventoryRecord::factory()->create()));
        $id = $this->admin->notifications()->value('id');

        $html = Livewire::test(NotificationsIndex::class)
            ->assertSeeHtml("\$dispatch('open-confirm-delete-notification', { id: '{$id}' })")
            ->html();

        // Só o botão de confirmação do modal chama a exclusão
        $this->assertSame(1, substr_count($html, 'wire:click="deleteNotification'));
        $this->assertStringContainsString('wire:click="deleteNotification($event.currentTarget.dataset.id)"', $html);
    }

    #[Test]
    #[DataProvider('userFlashScreens')]
    public function user_screen_alerts_hide_after_four_seconds_and_keep_the_close_button(string $route, bool $closable): void
    {
        foreach (['message', 'error'] as $flash) {
            $response = $this->withSession([$flash => 'Aviso de teste'])
                ->get(route($route, $route === 'admin.users.index' ? [] : $this->admin))
                ->assertOk()
                ->assertSee('Aviso de teste')
                ->assertSee('setTimeout(() => show = false, 4000)', false);

            $closable
                ? $response->assertSee('aria-label="Fechar aviso"', false)
                : $response->assertDontSee('aria-label="Fechar aviso"', false);
        }
    }

    public static function userFlashScreens(): array
    {
        return [
            'lista' => ['admin.users.index', true],
            'perfil' => ['admin.users.show', true],
            'edição' => ['admin.users.edit', false],
        ];
    }
}
