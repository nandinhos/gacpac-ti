<?php

namespace App\Models;

use App\Enums\AssetStatus;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Asset extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /** Vêm do sistema oficial (o código interno está na etiqueta colada): preenchidos, não mudam. */
    public const OFFICIAL_FIELDS = ['name', 'patrimony_number', 'serial_number', 'brand', 'model', 'qr_code'];

    /** Pertencem a um equipamento só. */
    public const UNIQUE_NUMBERS = ['patrimony_number', 'serial_number'];

    /** Os tipos que as telas oferecem. Registro antigo pode ter outro texto, que é mantido. */
    public const TYPES = ['COMPUTADOR', 'NOTEBOOK', 'SERVIDOR', 'MONITOR', 'IMPRESSORA', 'PERIFERICO', 'REDE', 'NOBREAK', 'OUTRO'];

    /** Só estes têm configuração real e upgrade. */
    public const COMPUTER_TYPES = ['COMPUTADOR', 'NOTEBOOK', 'SERVIDOR'];

    private const LOCKED_FIELD = 'Este dado vem do sistema oficial e não pode ser alterado. Erro de digitação só o administrador corrige, na tela "Corrigir dado oficial" do ativo, com documento comprobatório.';

    private const DUPLICATE_PATRIMONY = 'Este BMP (patrimônio) já está cadastrado em outro ativo';

    /** @var list<string> campos liberados só durante `saveCorrection` */
    private array $correcting = [];

    protected $fillable = [
        // Identificação Principal
        'qr_code',
        'name',
        'patrimony_number',
        'serial_number',

        // Classificação e Detalhes
        'brand',
        'model',
        'type',
        'category',
        'category_id',
        'description', // Mantido pois é útil, mesmo se não obrigatório

        // Estado e Localização
        'status',
        'condition',
        'sector_id',
        'location',
        'custodian_user_id',
        'notes',

        // Financeiro
        'acquisition_date',
        'warranty_expiry',
        'purchase_value',

        // --- Campos Legados / Compatibilidade (Manter enquanto houver dependência) ---
        'patrimony_id',      // = patrimony_number
        'manufacturer',      // = brand
        'subcategory',       // (sem uso direto no novo, mas mantido)
        'purchase_price',    // = purchase_value
        'condition_rating',  // = condition (int vs string)
        'conta',
        'categoria_inventario',
        'bmp',
        'componente',
        'situacao',
        'qtd',
        'valor_atualizado',
        'deprec_acumulada',
        'valor_liquido',
        'is_modified',
    ];

    protected $casts = [
        'status' => AssetStatus::class,
        'acquisition_date' => 'date',
        'warranty_expiry' => 'date',
        'purchase_value' => 'decimal:2',

        // Casts de compatibilidade
        'purchase_price' => 'decimal:2',
        'condition_rating' => 'integer',
        'qtd' => 'integer',
        'valor_atualizado' => 'decimal:2',
        'deprec_acumulada' => 'decimal:2',
        'valor_liquido' => 'decimal:2',
        'is_modified' => 'boolean',
        'upgrade_parts_checked_at' => 'datetime',
    ];

    /**
     * A coluna de texto `category` (obrigatória no banco) acompanha a categoria escolhida.
     */
    protected static function booted(): void
    {
        static::saving(function (Asset $asset) {
            if ($asset->category_id && $asset->isDirty('category_id')) {
                $asset->category = Category::findOrFail($asset->category_id)->name;
            }
        });
    }

    /**
     * A trava fica aqui, e não num evento, para valer também em `saveQuietly` e `withoutEvents`.
     */
    public function save(array $options = [])
    {
        if ($this->exists) {
            $this->guardOfficialFields();
        }

        $this->guardUniquePatrimony();

        if (! $this->exists && blank($this->qr_code)) {
            $this->qr_code = self::nextInternalCode();
        }

        try {
            return parent::save($options);
        } catch (UniqueConstraintViolationException $e) {
            // Dois cadastros ao mesmo tempo passam pela consulta; quem decide é o índice.
            if (! str_contains($e->getMessage(), 'assets_patrimony_number_unique')) {
                throw $e;
            }

            throw ValidationException::withMessages(['patrimony_number' => self::DUPLICATE_PATRIMONY.'.']);
        }
    }

    /**
     * Única passagem pela trava: grava o ativo junto com o registro que prova a mudança.
     * Só o `AssetCorrectionService` e a descarga por cadastro indevido chamam, dentro da transação deles.
     */
    public function saveCorrection(AssetCorrection $correction): void
    {
        $this->correcting = array_keys($correction->corrected_fields);

        try {
            $this->save();
        } finally {
            $this->correcting = [];
        }

        $correction->asset()->associate($this)->save();
    }

    /**
     * Único lugar que gera o código interno. A sequência entrega números diferentes a cadastros
     * simultâneos e nunca volta atrás; o laço só pula o que alguém já informou à mão.
     */
    private static function nextInternalCode(): string
    {
        do {
            $code = sprintf('TI-%06d', DB::scalar("select nextval('asset_code_seq')"));
        } while (static::withTrashed()->where('qr_code', $code)->exists());

        return $code;
    }

    private function guardOfficialFields(): void
    {
        $errors = [];

        foreach (self::OFFICIAL_FIELDS as $field) {
            if (! $this->isDirty($field) || in_array($field, $this->correcting, true)) {
                continue;
            }

            $original = Str::trim((string) $this->getRawOriginal($field));

            // Reenviar o mesmo valor (ou vazio sobre vazio) não é mudança: fica o que está gravado.
            if (Str::trim((string) ($this->attributes[$field] ?? '')) === $original) {
                $this->attributes[$field] = $this->getRawOriginal($field);
            } elseif ($original !== '') {
                $errors[$field] = self::LOCKED_FIELD;
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function guardUniquePatrimony(): void
    {
        // `deleted_at` entra porque restaurar um ativo também pode repetir o número.
        if (! $this->patrimony_number || $this->trashed() || ($this->exists && ! $this->isDirty(['patrimony_number', 'deleted_at']))) {
            return;
        }

        if ($holder = static::where('patrimony_number', $this->patrimony_number)->whereKeyNot($this->getKey())->first()) {
            // O descarregado não aparece na lista padrão: sem dizer qual é, ninguém o acharia.
            throw ValidationException::withMessages([
                'patrimony_number' => self::DUPLICATE_PATRIMONY.": {$holder->name} ({$holder->qr_code})".($holder->isDischarged() ? ', já descarregado.' : '.'),
            ]);
        }
    }

    /** O BMP é gravado sem espaços nas pontas; vazio vira nulo. */
    protected function patrimonyNumber(): Attribute
    {
        return Attribute::set(fn (?string $value) => Str::trim((string) $value) ?: null);
    }

    /**
     * O que vai dentro do QR da etiqueta: o BMP ou, em item sem carga, o código interno. Só aqui se decide.
     */
    public function labelCode(): string
    {
        return $this->patrimony_number ?: $this->qr_code;
    }

    /** Descarregado: saiu da carga e só fica para consulta. */
    public function isDischarged(): bool
    {
        return $this->status === AssetStatus::BAIXADO;
    }

    public function scopeInCharge($query)
    {
        return $query->where('status', '!=', AssetStatus::BAIXADO);
    }

    /** Filtro de status das telas: vazio é o que está na carga; `TODOS` inclui os baixados. */
    public const ANY_STATUS = 'TODOS';

    public function scopeWithStatus($query, ?string $status)
    {
        return match ($status ?: null) {
            null => $query->inCharge(),
            self::ANY_STATUS => $query,
            default => $query->where('status', $status),
        };
    }

    public function discharge()
    {
        return $this->hasOne(AssetDischarge::class);
    }

    public function isComputer(): bool
    {
        return in_array($this->type, self::COMPUTER_TYPES, true);
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function custodian()
    {
        return $this->belongsTo(User::class, 'custodian_user_id');
    }

    public function photos()
    {
        return $this->hasMany(AssetPhoto::class);
    }

    public function maintenanceRecords()
    {
        return $this->hasMany(MaintenanceRecord::class);
    }

    public function custodyLogs()
    {
        return $this->belongsToMany(CustodyLog::class, 'custody_assets')->withPivot('returned_at');
    }

    /** Cautela aberta em que o ativo ainda está com o militar: devolvido, ele não consta mais como preso a ela. */
    public function openCustodies()
    {
        return $this->custodyLogs()->open()->wherePivotNull('returned_at');
    }

    public function configurationChanges()
    {
        return $this->hasMany(AssetConfigurationChange::class);
    }

    public function corrections()
    {
        return $this->hasMany(AssetCorrection::class);
    }

    // Nome diferente da coluna `category`: com o mesmo nome a coluna vence e a relação não é lida
    public function assetCategory()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * Ativo antigo sem category_id mostra o texto gravado na coluna.
     */
    public function getCategoryNameAttribute(): ?string
    {
        return $this->assetCategory?->name ?? $this->category;
    }
}
