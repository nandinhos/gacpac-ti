<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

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
}
