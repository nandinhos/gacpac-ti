<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TestDatabaseGuardTest extends TestCase
{
    public function test_aborta_quando_o_banco_ativo_nao_e_o_de_testes(): void
    {
        // Só troca o nome na configuração: nenhuma conexão é aberta com esse banco.
        config(['database.connections.pgsql.database' => 'outro_banco']);
        DB::purge('pgsql');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('o banco ativo é [outro_banco]');

        $this->setUpTraits();
    }
}
