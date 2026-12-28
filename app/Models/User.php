<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Traits\Auditable;
use App\Traits\NeverDeleted;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasRoles, NeverDeleted, Notifiable;

    /**
     * Spatie guard pinned to web: Auth::shouldUse('sanctum') rewrites
     * config auth.defaults.guard at runtime, which would make role and
     * permission lookups miss the web-guarded records.
     */
    protected $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_military',
        'force',
        'rank',
        'military_id',
        'organization',
        'sector_id',
        'is_active',
        'profile_photo_path',
    ];

    /**
     * Rótulos de tela; o nome gravado do papel não muda.
     */
    public const ROLE_LABELS = [
        'admin' => 'Administrador',
        'operator' => 'Operador',
        'auditor' => 'Auditor',
        'viewer' => 'Consulta',
    ];

    public static function roleLabel(string $role): string
    {
        return self::ROLE_LABELS[$role] ?? ucfirst($role);
    }

    public const OPEN_CUSTODY_MESSAGE = 'Este usuário tem cautela aberta e não pode ser desativado. Dê baixa nas cautelas antes.';

    /**
     * A regra vale para qualquer caminho de desativação: tela, edição e API.
     */
    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty('is_active') && ! $user->is_active && $user->custodyLogs()->open()->exists()) {
                throw ValidationException::withMessages(['is_active' => self::OPEN_CUSTODY_MESSAGE]);
            }
        });
    }

    /**
     * Único caminho que troca papel pela aplicação: o pacote não gera auditoria.
     *
     * @param  array<int, string>  $roles
     */
    public function changeRoles(array $roles): void
    {
        $before = $this->roles()->pluck('name')->all();
        $this->syncRoles($roles);
        $this->auditList('papeis', $before, $this->roles()->pluck('name')->all());
    }

    public function getProfilePhotoUrlAttribute()
    {
        return $this->profile_photo_path
            ? Storage::url($this->profile_photo_path)
            : 'https://ui-avatars.com/api/?name='.urlencode($this->name).'&color=7F9CF5&background=EBF4FF';
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_military' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function assets()
    {
        return $this->hasMany(Asset::class, 'custodian_user_id');
    }

    public function inventoryRecords()
    {
        return $this->hasMany(InventoryRecord::class, 'responsible_user_id');
    }

    /** Troca o modelo do pacote pelo que tem exclusão lógica. */
    public function notifications()
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    public function custodyLogs()
    {
        return $this->hasMany(CustodyLog::class, 'user_id');
    }

    public function currentCustodyAssets()
    {
        return Asset::whereHas('custodyLogs', function ($query) {
            $query->where('user_id', $this->id)
                ->whereNull('checkin_date')
                ->whereNull('custody_assets.returned_at');
        });
    }

    /**
     * Scope: Active users
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: By Role (using Spatie Permissions)
     */
    public function scopeByRole($query, string $role)
    {
        return $query->role($role);
    }

    /** Entrada e saída do sistema (`login`, `logout`), pela tela ou pela API. */
    public function auditAccess(string $event): void
    {
        self::writeAudit($event, $this, null, null, $this->id);
    }
}
