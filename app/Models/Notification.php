<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\DatabaseNotification;

/**
 * O id é um UUID, que a auditoria não guarda: a exclusão fica registrada no usuário dono do aviso.
 */
class Notification extends DatabaseNotification
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::deleted(function (Notification $notification) {
            $title = trim(($notification->data['title'] ?? 'Notificação').': '.($notification->data['message'] ?? ''), ': ');

            $notification->notifiable?->auditList('notificacoes', [$title], []);
        });
    }
}
