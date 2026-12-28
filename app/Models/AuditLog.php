<?php

namespace App\Models;

use App\Traits\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class AuditLog extends Model
{
    use NeverDeleted;

    /**
     * Rótulo e cor de tela por evento; o valor gravado não muda.
     */
    public const EVENTS = [
        'created' => ['Criação', 'green'],
        'updated' => ['Alteração', 'blue'],
        'deleted' => ['Exclusão', 'red'],
        'restored' => ['Restauração', 'yellow'],
        'login' => ['Entrada', 'gray'],
        'logout' => ['Saída', 'gray'],
    ];

    /**
     * Nome de tela de cada objeto auditado.
     */
    public const MODELS = [
        Asset::class => 'Ativo',
        AssetPhoto::class => 'Foto do ativo',
        AssetConfigurationChange::class => 'Configuração do ativo',
        AssetCorrection::class => 'Correção de dado oficial',
        AssetDischarge::class => 'Descarga do ativo',
        Category::class => 'Categoria',
        CustodyLog::class => 'Cautela',
        CustodyReturn::class => 'Devolução',
        CustodyDocument::class => 'Papel assinado',
        InventoryRecord::class => 'Inventário',
        InventoryAsset::class => 'Item conferido no inventário',
        UncataloguedItem::class => 'Item não catalogado',
        ReopenHistory::class => 'Reabertura de inventário',
        MaintenanceRecord::class => 'Manutenção',
        Sector::class => 'Setor',
        User::class => 'Usuário',
    ];

    protected $fillable = [
        'user_id',
        'event',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'url',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function objectLabel(): string
    {
        return self::MODELS[$this->auditable_type] ?? class_basename($this->auditable_type);
    }

    public static function display(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '', $value === [] => '(vazio)',
            is_bool($value) => $value ? 'sim' : 'não',
            is_string($value) && preg_match('/^\d{4}-\d\d-\d\d( \d\d:\d\d:\d\d|T\d\d:\d\d:\d\d\.\d+Z)$/', $value) === 1 => self::displayDate($value),
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
    }

    /** Registros antigos guardam o valor anterior em UTC; a tela mostra tudo no fuso do sistema. */
    private static function displayDate(string $value): string
    {
        $date = rescue(fn () => Carbon::parse($value), report: false);

        // Texto livre com cara de data, mas impossível (31/02, 99:99), aparece como foi digitado.
        if ($date?->format('Y-m-d H:i:s') !== str_replace('T', ' ', substr($value, 0, 19))) {
            return $value;
        }

        $date = $date->setTimezone(config('app.timezone'));

        return $date->format($date->isStartOfDay() ? 'd/m/Y' : 'd/m/Y H:i:s');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function auditable()
    {
        return $this->morphTo();
    }
}
