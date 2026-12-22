<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UsuariosDeTesteSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('UsuariosDeTesteSeeder não roda em produção. Use: php artisan app:criar-admin');
        }

        $superadmin = config('usuarios_teste.superadmin_senha');
        $usuario = config('usuarios_teste.usuario_senha');

        if (blank($superadmin) || blank($usuario)) {
            throw new RuntimeException('Defina TESTE_SUPERADMIN_SENHA e TESTE_USUARIO_SENHA no .env antes de rodar este seeder.');
        }

        $this->call(RolesAndPermissionsSeeder::class);

        $this->criar('superadmin@gacpac.test', 'Superadmin de Teste', $superadmin, 'admin');
        $this->criar('usuario@gacpac.test', 'Usuário de Teste', $usuario, 'operator');
    }

    private function criar(string $email, string $nome, string $senha, string $papel): void
    {
        User::updateOrCreate(
            ['email' => $email],
            ['name' => $nome, 'password' => $senha, 'is_active' => true],
        )->syncRoles($papel);
    }
}
