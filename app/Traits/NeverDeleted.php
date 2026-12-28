<?php

namespace App\Traits;

use LogicException;

/**
 * Para o que não tem exclusão nenhuma, nem lógica: desativa-se, anula-se ou apenas se acrescenta.
 */
trait NeverDeleted
{
    public function delete()
    {
        throw new LogicException('Este registro faz parte do histórico e não pode ser excluído.');
    }
}
