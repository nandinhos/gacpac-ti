<?php

namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

trait Auditable
{
    public static function bootAuditable()
    {
        static::created(function ($model) {
            self::logAudit('created', $model);
        });

        static::updated(function ($model) {
            self::logAudit('updated', $model);
        });

        static::deleted(function ($model) {
            self::logAudit('deleted', $model);
        });
    }

    protected static function logAudit($event, $model)
    {
        $oldValues = null;
        $newValues = null;

        if ($event === 'updated') {
            // Bruto, como o valor novo: convertidas, as datas seriam gravadas em UTC.
            $oldValues = $model->getRawOriginal();
            $newValues = $model->getChanges();
        } elseif ($event === 'created') {
            $newValues = $model->getAttributes();
        } elseif ($event === 'deleted') {
            $oldValues = $model->getAttributes();
        }

        // Senha e demais atributos ocultos do modelo nunca vão para a auditoria
        $hidden = array_flip($model->getHidden());
        $oldValues = $oldValues === null ? null : array_diff_key($oldValues, $hidden);
        $newValues = $newValues === null ? null : array_diff_key($newValues, $hidden);

        // O valor não é gravado, mas a troca de senha precisa aparecer
        if ($event === 'updated' && $model->wasChanged('password')) {
            $newValues['senha'] = 'alterada';
        }

        self::writeAudit($event, $model, $oldValues, $newValues);
    }

    /**
     * Para o que não passa pelos eventos do modelo: itens da cautela, papéis, comissão.
     *
     * @param  array<int, string>  $old
     * @param  array<int, string>  $new
     */
    public function auditList(string $field, array $old, array $new): void
    {
        sort($old);
        sort($new);

        if ($old !== $new) {
            self::writeAudit('updated', $this, [$field => $old], [$field => $new]);
        }
    }

    private static function writeAudit(string $event, $model, ?array $oldValues, ?array $newValues, ?int $userId = null): void
    {
        AuditLog::create([
            'user_id' => $userId ?? Auth::id(),
            'event' => $event,
            'auditable_type' => get_class($model),
            'auditable_id' => $model->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'url' => request()->fullUrl(),
            'ip_address' => request()->ip(),
            // Vem do navegador: texto maior que a coluna ou inválido não pode impedir a gravação.
            'user_agent' => mb_substr(mb_scrub((string) request()->userAgent()), 0, 255) ?: null,
        ]);
    }
}
