<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessScreensTest extends TestCase
{
    use RefreshDatabase;

    public static function telasDeSenha(): array
    {
        return [
            'recuperar' => ['/forgot-password', 'Recuperar Acesso', false],
            'redefinir' => ['/reset-password/exemplo', 'Redefinir Senha', false],
            'confirmar' => ['/confirm-password', 'Confirmar Senha', true],
            'verificar' => ['/verify-email', 'Verificar E-mail', true],
        ];
    }

    #[DataProvider('telasDeSenha')]
    public function test_password_screen_uses_the_login_frame_with_its_own_title(string $url, string $title, bool $signedIn): void
    {
        if ($signedIn) {
            $this->actingAs(User::factory()->unverified()->create());
        }

        $this->get($url)
            ->assertOk()
            ->assertSee('aria-label="SGTI-GAC"', false)
            ->assertSee('Sistema de Gestão de TI - GAC-PAC')
            ->assertSee('bg-gradient-to-br', false)
            ->assertSee($title.'</h1>', false);
    }

    public function test_login_keeps_the_frame_without_a_screen_title(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sistema de Gestão de TI - GAC-PAC')
            ->assertSee('Manter conectado')
            // Sem título visível: o único h1 é o que só o leitor de tela recebe
            ->assertSee('<h1 class="sr-only">Entrar no sistema</h1>', false)
            ->assertSee('<label for="remember_me"', false);

        $this->assertSame(1, substr_count($this->get('/login')->getContent(), '<h1'));
    }
}
