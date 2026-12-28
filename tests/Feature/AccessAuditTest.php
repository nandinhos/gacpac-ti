<?php

namespace Tests\Feature;

use App\Livewire\Admin\AuditLogs;
use App\Models\AuditLog;
use App\Models\CustodyLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Entrar e sair do sistema também fica na auditoria.
 */
class AccessAuditTest extends TestCase
{
    use RefreshDatabase;

    private function logged(string $event): array
    {
        return AuditLog::where('event', $event)->get()->map(fn ($log) => [$log->user_id, $log->auditable_type, $log->auditable_id])->all();
    }

    public function test_screen_login_and_logout_are_audited_once(): void
    {
        $user = User::factory()->create();
        $row = [$user->id, User::class, $user->id];

        $this->post('/login', ['email' => $user->email, 'password' => 'errada']);
        $this->assertSame([], $this->logged('login'));

        // Navegador com identificação maior que a coluna não pode impedir a entrada.
        $this->withHeader('User-Agent', str_repeat('á', 400))->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $this->assertSame([$row], $this->logged('login'));

        $this->post('/logout');
        $this->assertGuest();
        $this->assertSame([$row], $this->logged('logout'));
    }

    public function test_api_login_and_logout_are_audited(): void
    {
        $user = User::factory()->military()->create();
        $row = [$user->id, User::class, $user->id];

        $token = $this->postJson('/api/login', ['military_id' => $user->military_id, 'password' => 'password'])->assertOk()->json('token');
        $this->assertSame([$row], $this->logged('login'));

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->assertSame([$row], $this->logged('logout'));
        $this->assertStringNotContainsString($token, AuditLog::all()->toJson());
    }

    public function test_audit_screen_shows_and_filters_the_access(): void
    {
        $user = User::factory()->create(['name' => 'Militar que entrou']);
        $user->auditAccess('login');
        $this->actingAs($this->adminUser());

        Livewire::test(AuditLogs::class)
            ->set('event', 'login')
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 1)
            ->assertSee('Militar que entrou')->assertSee('Entrada')->assertDontSee('Ver Dados')
            ->set('event', 'logout')->assertSet('event', 'logout')
            ->assertViewHas('logs', fn ($logs) => $logs->total() === 0);
    }

    public function test_dates_are_shown_in_the_system_time_before_and_after_the_change(): void
    {
        $this->travelTo('2026-12-28 22:15:30');
        $custody = CustodyLog::factory()->create(['checkout_date' => '2026-12-20 21:40:05']);
        $custody->update(['checkout_date' => '2026-12-21 08:00:01']);

        $log = AuditLog::where('auditable_type', CustodyLog::class)->where('event', 'updated')->sole();
        $this->assertSame('2026-12-20 21:40:05', $log->old_values['checkout_date']);
        $this->assertSame('2026-12-21 08:00:01', $log->new_values['checkout_date']);

        $this->actingAs($this->adminUser());
        Livewire::test(AuditLogs::class)
            ->set('model_type', CustodyLog::class)
            ->assertSee('28/12/2026 22:15:30')
            ->assertSee('20/12/2026 21:40:05')
            ->assertSee('21/12/2026 08:00:01');
    }

    public function test_dates_already_recorded_in_utc_are_converted_on_screen(): void
    {
        $this->assertSame('27/12/2026 22:19:57', AuditLog::display('2026-12-28T01:19:57.000000Z'));
        $this->assertSame('22/12/2024', AuditLog::display('2024-12-22T03:00:00.000000Z'));
        $this->assertSame('22/12/2024', AuditLog::display('2024-12-22 00:00:00'));
        $this->assertSame('BMP 2024-12-22', AuditLog::display('BMP 2024-12-22'));
    }

    public function test_text_that_only_looks_like_a_date_is_shown_as_typed(): void
    {
        $typed = ['9999-99-99 99:99:99', '2026-02-31 10:00:00', '2026-12-28 24:00:00', '2026-13-01T10:00:00.000000Z'];

        foreach ($typed as $text) {
            CustodyLog::factory()->create(['notes' => $text]);
        }

        $this->actingAs($this->adminUser());
        $screen = Livewire::test(AuditLogs::class)->set('model_type', CustodyLog::class)->assertOk();

        foreach ($typed as $text) {
            $screen->assertSee($text);
        }
    }
}
