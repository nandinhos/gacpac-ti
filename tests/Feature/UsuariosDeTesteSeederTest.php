<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UsuariosDeTesteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class UsuariosDeTesteSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $senhaSuperadmin;

    private string $senhaUsuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->senhaSuperadmin = Str::random(16);
        $this->senhaUsuario = Str::random(16);

        config([
            'usuarios_teste.superadmin_senha' => $this->senhaSuperadmin,
            'usuarios_teste.usuario_senha' => $this->senhaUsuario,
        ]);
    }

    public function test_creates_both_users_with_their_roles(): void
    {
        $this->seed(UsuariosDeTesteSeeder::class);

        $superadmin = User::where('email', 'superadmin@gacpac.test')->sole();
        $usuario = User::where('email', 'usuario@gacpac.test')->sole();

        $this->assertSame(['admin'], $superadmin->getRoleNames()->all());
        $this->assertSame(['operator'], $usuario->getRoleNames()->all());
        $this->assertTrue($superadmin->is_active);
        $this->assertTrue($usuario->is_active);
        $this->assertTrue(Hash::check($this->senhaSuperadmin, $superadmin->password));
        $this->assertTrue(Hash::check($this->senhaUsuario, $usuario->password));
    }

    public function test_running_again_does_not_duplicate(): void
    {
        $this->seed(UsuariosDeTesteSeeder::class);
        $this->seed(UsuariosDeTesteSeeder::class);

        $this->assertSame(2, User::count());
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            (new UsuariosDeTesteSeeder)->run();
            $this->fail('O seeder deveria recusar produção.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('produção', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(0, User::count());
    }

    #[DataProvider('senhas')]
    public function test_refuses_to_run_without_the_passwords(string $chave): void
    {
        config([$chave => '']);

        try {
            (new UsuariosDeTesteSeeder)->run();
            $this->fail('O seeder deveria exigir as senhas.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('TESTE_', $e->getMessage());
        }

        $this->assertSame(0, User::count());
    }

    public static function senhas(): array
    {
        return [
            'superadmin' => ['usuarios_teste.superadmin_senha'],
            'usuário' => ['usuarios_teste.usuario_senha'],
        ];
    }
}
