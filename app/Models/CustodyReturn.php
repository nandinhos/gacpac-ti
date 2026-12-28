<?php

namespace App\Models;

use App\Enums\SealStatus;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Uma devolução selada: o texto do que aconteceu e o HMAC-SHA256 dele, com chave só do servidor.
 * Só se acrescenta.
 */
class CustodyReturn extends Model
{
    use Auditable;

    public const UPDATED_AT = null;

    protected $fillable = ['custody_log_id', 'payload', 'seal', 'key_id'];

    /**
     * Nomes e BMP vão no texto para o comprovante sair como era no dia. A conferência com o banco
     * usa só o que nunca muda: corrigir um BMP não pode parecer fraude.
     *
     * @param  Collection<int, Asset>  $assets
     */
    public static function record(CustodyLog $custody, Collection $assets, Carbon $returnedAt, ?User $receiver, ?string $reason): self
    {
        if (blank(config('custody.seal_key'))) {
            throw ValidationException::withMessages([
                'custody' => 'A devolução não foi registrada: falta a chave do selo (CUSTODY_SEAL_KEY) no servidor. Avise o administrador.',
            ]);
        }

        $payload = json_encode([
            'versao' => 1,
            'cautela_id' => $custody->id,
            'cautela' => $custody->cautela_number,
            'militar_id' => $custody->user_id,
            'militar' => trim($custody->user?->rank.' '.$custody->user?->name),
            'id_militar' => $custody->user?->military_id,
            'devolvido_em' => $returnedAt->format('Y-m-d H:i:s'),
            'recebido_por_id' => $receiver?->id,
            'recebido_por' => trim($receiver?->rank.' '.$receiver?->name),
            'motivo' => $reason,
            'itens' => $assets->sortBy('id')->map(fn (Asset $asset) => [
                'id' => $asset->id,
                'nome' => $asset->name,
                'bmp' => $asset->patrimony_number,
                'codigo' => $asset->qr_code,
                'serie' => $asset->serial_number,
            ])->values()->all(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return self::create([
            'custody_log_id' => $custody->id,
            'payload' => $payload,
            'seal' => self::sign($payload),
            'key_id' => self::keyId(),
        ]);
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) config('custody.seal_key'));
    }

    /** Diz qual chave selou, sem revelar a chave. */
    private static function keyId(): string
    {
        return substr(hash('sha256', 'custody-seal:'.config('custody.seal_key')), 0, 8);
    }

    public function status(): SealStatus
    {
        if (blank(config('custody.seal_key')) || ! hash_equals(self::keyId(), $this->key_id)) {
            return SealStatus::OUTRA_CHAVE;
        }

        return hash_equals(self::sign($this->payload), $this->seal) && $this->matchesDatabase()
            ? SealStatus::AUTENTICO
            : SealStatus::ALTERADO;
    }

    private function matchesDatabase(): bool
    {
        $sealed = $this->data();
        $custody = $this->custodyLog;
        // Direto na tabela: ativo excluído depois continua contando.
        $rows = DB::table('custody_assets')->where('custody_return_id', $this->id)->orderBy('asset_id')->get();

        return $sealed['cautela_id'] === $this->custody_log_id
            && $sealed['cautela'] === $custody->cautela_number
            && $sealed['militar_id'] === $custody->user_id
            && array_column($sealed['itens'], 'id') === $rows->pluck('asset_id')->all()
            && $rows->every(fn (object $row) => $row->custody_log_id === $this->custody_log_id
                && $row->returned_at === $sealed['devolvido_em']
                && $row->returned_by === $sealed['recebido_por_id']
                && $row->return_reason === $sealed['motivo']);
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return json_decode($this->payload, true) ?? [];
    }

    public function returnedAt(): Carbon
    {
        return Carbon::parse($this->data()['devolvido_em']);
    }

    /** Código em grupos de 8, para conferir a olho contra o papel. */
    public function readableSeal(): string
    {
        return implode(' ', str_split($this->seal, 8));
    }

    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new LogicException('Uma devolução selada não pode ser alterada.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('Uma devolução selada não pode ser excluída.');
    }

    public function custodyLog()
    {
        return $this->belongsTo(CustodyLog::class);
    }

    public function documents()
    {
        return $this->hasMany(CustodyDocument::class)->orderByDesc('id');
    }
}
