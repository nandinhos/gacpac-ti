<?php

namespace Tests\Feature;

use App\Livewire\Admin\AuditLogs;
use App\Models\AuditLog;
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
}
