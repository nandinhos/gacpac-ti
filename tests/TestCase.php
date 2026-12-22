<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    /**
     * As migrations do RefreshDatabase rodam aqui, por isso a guarda vem antes.
     */
    protected function setUpTraits()
    {
        $database = DB::connection()->getDatabaseName();

        if ($database !== 'testing') {
            throw new RuntimeException("Testes abortados: o banco ativo é [{$database}], e só [testing] é permitido.");
        }

        return parent::setUpTraits();
    }

    /**
     * Quem age nos testes de tela precisa de papel; o admin passa em qualquer checagem.
     */
    protected function adminUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        return $user;
    }
}
