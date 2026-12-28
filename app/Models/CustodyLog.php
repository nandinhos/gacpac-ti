<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class CustodyLog extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'custody_logs';

    /**
     * Alias for user_id to maintain compatibility with unit tests.
     */
    public function getResponsibleIdAttribute()
    {
        return $this->user_id;
    }

    public function setResponsibleIdAttribute($value)
    {
        $this->user_id = $value;
    }

    protected $fillable = [
        'cautela_number',
        'user_id',
        'checkout_date',
        'checkin_date',
        'term_url',
        'signed_term_url',
        'signed_document_uploaded_at',
        'signed_document_justification',
        'signed_document_removed_at',
        'signed_document_removal_justification',
        'notes',
    ];

    protected $casts = [
        'checkout_date' => 'datetime',
        'checkin_date' => 'datetime',
        'signed_document_uploaded_at' => 'datetime',
        'signed_document_removed_at' => 'datetime',
    ];

    /**
     * Caminho do termo no disco privado. Registros antigos podem ter texto livre em
     * signed_term_url, por isso só vale o que está dentro da pasta dos termos.
     */
    public function signedTermPath(): ?string
    {
        $path = (string) $this->signed_term_url;

        return str_starts_with($path, 'signed-documents/') && ! str_contains($path, '..') ? $path : null;
    }

    // Relationships
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assets()
    {
        return $this->belongsToMany(Asset::class, 'custody_assets')
            ->withPivot('configuration', 'returned_at', 'returned_by', 'return_reason', 'added_by', 'add_reason', 'custody_return_id')
            ->withTimestamps();
    }

    /** Itens ainda em poder do militar, enquanto a cautela está aberta. */
    public function heldAssets()
    {
        return $this->assets()->wherePivotNull('returned_at');
    }

    /** O que as telas e o termo relacionam: na cautela aberta, só o que está com o militar; na baixada, tudo. */
    public function listedAssets()
    {
        return ($this->checkin_date ? $this->assets : $this->assets->whereNull('pivot.returned_at'))->sortBy('id')->values();
    }

    /** O que já saiu de uma cautela ainda aberta. */
    public function returnedAssets()
    {
        return $this->assets->diff($this->listedAssets())->sortBy('id')->values();
    }

    public function returns()
    {
        return $this->hasMany(CustodyReturn::class)->orderByDesc('id');
    }

    /** Termos e comprovantes assinados, inclusive os trocados e removidos. */
    public function documents()
    {
        return $this->hasMany(CustodyDocument::class)->orderByDesc('id');
    }

    /** Nulo também quando o termo é anterior a custody_documents. */
    public function currentTerm(): ?CustodyDocument
    {
        return $this->signedTermPath()
            ? $this->documents()->whereNull('custody_return_id')->where('path', $this->signedTermPath())->first()
            : null;
    }

    /** O papel assinado já não corresponde ao que o militar tem. */
    public function isTermOutdated(): bool
    {
        if ($this->checkin_date || ! $this->signedTermPath()) {
            return false;
        }

        if ($signed = $this->currentTerm()?->asset_ids) {
            $held = $this->listedAssets()->modelKeys();

            return array_diff($signed, $held) || array_diff($held, $signed);
        }

        // Termo antigo não diz o que cobria: vale a ordem dos acontecimentos.
        $lastChange = $this->assets->map(fn (Asset $asset) => max(
            (string) $asset->pivot->returned_at,
            $asset->pivot->added_by ? (string) $asset->pivot->created_at : '',
        ))->max();

        return (bool) $lastChange && $this->signed_document_uploaded_at?->lt($lastChange);
    }

    /** @return Collection<int, string> nome de quem devolveu ou incluiu itens, por id */
    public function itemAuthors()
    {
        $ids = $this->assets()->get()->flatMap(fn (Asset $asset) => [$asset->pivot->returned_by, $asset->pivot->added_by])->filter()->unique();

        return User::whereIn('id', $ids)->pluck('name', 'id');
    }

    public const HISTORY_MESSAGE = 'Esta cautela tem devolução, baixa ou papel assinado e não pode ser excluída: o histórico precisa ser mantido.';

    /**
     * Já aconteceu algo que precisa continuar provado? A lista traz has_returned_items pronto.
     */
    public function hasHistory(): bool
    {
        return $this->checkin_date
            || $this->signed_term_url
            || $this->signed_document_uploaded_at
            || $this->signed_document_removed_at
            // Direto na tabela: ativo excluído depois continua contando.
            || ($this->has_returned_items ?? DB::table('custody_assets')->where('custody_log_id', $this->id)->whereNotNull('returned_at')->exists());
    }

    public function delete()
    {
        if ($this->hasHistory()) {
            throw new LogicException(self::HISTORY_MESSAGE);
        }

        return parent::delete();
    }

    // Scopes
    public function scopeOpen($query)
    {
        return $query->whereNull('checkin_date');
    }

    public function scopeClosed($query)
    {
        return $query->whereNotNull('checkin_date');
    }

    // Accessors
    public function getStatusAttribute()
    {
        return $this->checkin_date ? 'Baixada' : 'Aberta';
    }
}
