<?php

namespace App\Traits;

use Illuminate\Support\Facades\Validator;

/**
 * Os filtros das telas vêm da URL: o inválido volta ao valor inicial e a listagem abre.
 */
trait IgnoresInvalidFilters
{
    /**
     * @return array<string, array<mixed>> propriedade => regras
     */
    abstract protected function filterRules(): array;

    /**
     * Chamado no começo do render(), antes de qualquer consulta.
     */
    protected function ignoreInvalidFilters(): void
    {
        foreach ($this->filterRules() as $property => $rules) {
            if (Validator::make([$property => $this->{$property}], [$property => $rules])->fails()) {
                $this->reset($property);
            }
        }
    }
}
