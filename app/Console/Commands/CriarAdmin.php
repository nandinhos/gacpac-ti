<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CriarAdmin extends Command
{
    protected $signature = 'app:criar-admin';

    protected $description = 'Cria um usuário ativo com o papel admin';

    public function handle(): int
    {
        if (! Role::where('name', 'admin')->where('guard_name', 'web')->exists()) {
            $this->error('O papel admin não existe. Rode antes: php artisan db:seed');

            return self::FAILURE;
        }

        $dados = [
            'name' => $this->ask('Nome'),
            'email' => $this->ask('E-mail'),
            'password' => $this->secret('Senha'),
        ];

        $validator = Validator::make($dados, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
        ], attributes: ['name' => 'nome', 'email' => 'e-mail', 'password' => 'senha']);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        User::create([...$dados, 'is_active' => true])->changeRoles(['admin']);

        $this->info("Administrador criado: {$dados['email']}");

        return self::SUCCESS;
    }
}
