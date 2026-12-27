<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CustodyLog extends Model
{
    use Auditable, HasFactory;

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
            ->withPivot('configuration', 'returned_at', 'returned_by', 'return_reason', 'added_by', 'add_reason')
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

    /** @return Collection<int, string> nome de quem devolveu ou incluiu itens, por id */
    public function itemAuthors()
    {
        $ids = $this->assets()->get()->flatMap(fn (Asset $asset) => [$asset->pivot->returned_by, $asset->pivot->added_by])->filter()->unique();

        return User::whereIn('id', $ids)->pluck('name', 'id');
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
