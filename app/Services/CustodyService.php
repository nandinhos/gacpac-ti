<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\CustodyReturn;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Única fonte das regras de cautela, para a web e para a API. Toda escrita roda em transação e
 * trava primeiro a cautela e depois os ativos.
 */
class CustodyService
{
    public function __construct(private readonly AssetConfigurationService $configurations) {}

    public function list(array $filters = []): LengthAwarePaginator
    {
        return CustodyLog::query()
            ->with(['assets', 'user'])
            ->when(isset($filters['sector_id']), fn ($q) => $q->whereHas(
                'user', fn ($u) => $u->where('sector_id', $filters['sector_id'])
            ))
            ->when(isset($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when(($filters['status'] ?? null) === 'open', fn ($q) => $q->open())
            ->when(($filters['status'] ?? null) === 'closed', fn ($q) => $q->closed())
            ->latest()
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @param  array{user_id: int|string, checkout_date: string, term_url?: ?string, notes?: ?string}  $data
     * @param  array<int, int|string>  $assetIds
     */
    public function create(array $data, array $assetIds): CustodyLog
    {
        return DB::transaction(function () use ($data, $assetIds) {
            $assets = $this->lockAvailableAssets($assetIds);

            // Criações simultâneas esperam aqui até o commit, então o número não se repete.
            DB::statement("select pg_advisory_xact_lock(hashtext('custody_logs.cautela_number'))");

            $custody = CustodyLog::create(['cautela_number' => $this->getNextNumber()] + $data);
            $this->handOver($custody, $assets);

            return $custody;
        });
    }

    public function update(CustodyLog $custodyLog, array $data): CustodyLog
    {
        return DB::transaction(function () use ($custodyLog, $data) {
            // Depois da baixa, as observações guardam a justificativa e não mudam mais.
            $custody = $this->lockOpen($custodyLog);
            $custody->update($data);

            return $custody;
        });
    }

    /**
     * Retifica a cautela aberta com um item que faltou. Autor e motivo ficam no item.
     */
    public function addAsset(CustodyLog $custodyLog, int $assetId, ?string $reason): void
    {
        $reason = $this->validReason($reason);

        DB::transaction(function () use ($custodyLog, $assetId, $reason) {
            $custody = $this->lockOpen($custodyLog);

            if ($custody->assets()->whereKey($assetId)->exists()) {
                throw ValidationException::withMessages([
                    'assetIds' => 'Este item já consta nesta cautela. Se foi devolvido, entregue-o em uma cautela nova.',
                ]);
            }

            $this->handOver($custody, $this->lockAvailableAssets([$assetId]), ['added_by' => auth()->id(), 'add_reason' => $reason]);
        });
    }

    /**
     * Devolve só os itens escolhidos; os outros continuam com o militar. O item devolvido permanece
     * na cautela, com data, autor e motivo. Sem nenhum item em poder do militar, a cautela é baixada.
     *
     * @param  array<int, mixed>  $assetIds
     */
    public function returnAssets(CustodyLog $custodyLog, array $assetIds, ?string $reason): CustodyLog
    {
        $reason = $this->validReason($reason);

        return DB::transaction(function () use ($custodyLog, $assetIds, $reason) {
            $custody = $this->lockOpen($custodyLog);
            $held = $custody->heldAssets()->orderBy('assets.id')->lockForUpdate()->get();
            $chosen = $held->filter(fn (Asset $asset) => in_array((string) $asset->id, array_map(fn ($id) => is_scalar($id) ? (string) $id : '', $assetIds), true));

            if ($chosen->isEmpty() || $chosen->count() !== count($assetIds)) {
                throw ValidationException::withMessages([
                    'assetIds' => $assetIds ? 'Um ou mais itens já não estão nesta cautela. Recarregue a página e confira.' : 'Escolha ao menos um item para devolver.',
                ]);
            }

            return $chosen->count() === $held->count()
                ? $this->close($custody, $held, $reason)
                : tap($custody, fn () => $this->giveBack($custody, $chosen, $reason));
        });
    }

    public function checkin(CustodyLog $custodyLog, ?string $reason = null): CustodyLog
    {
        return DB::transaction(function () use ($custodyLog, $reason) {
            $custody = $this->lockOpen($custodyLog);

            return $this->close($custody, $custody->heldAssets()->orderBy('assets.id')->lockForUpdate()->get(), $reason);
        });
    }

    private function close(CustodyLog $custody, $held, ?string $reason): CustodyLog
    {
        $data = ['checkin_date' => now()];

        if ($reason !== null) {
            $entry = '[BAIXA] '.now()->format('d/m/Y H:i').': '.$reason;
            $data['notes'] = $custody->notes ? $custody->notes."\n\n".$entry : $entry;
        }

        $custody->update($data);
        $this->giveBack($custody, $held, $reason);

        return $custody;
    }

    /**
     * Único ponto que recebe ativo de volta, por isso é aqui que a devolução é selada. Uma só data
     * para o grupo: é ela que diz quais itens voltaram juntos. Sem frações, que o banco descarta.
     */
    private function giveBack(CustodyLog $custody, $assets, ?string $reason): void
    {
        if ($assets->isEmpty()) {
            return;
        }

        $returnedAt = now()->startOfSecond();
        $return = CustodyReturn::record($custody, $assets, $returnedAt, auth()->user(), $reason);

        $this->auditItems($custody, fn () => DB::table('custody_assets')->where('custody_log_id', $custody->id)->whereIn('asset_id', $assets->modelKeys())->update([
            'custody_return_id' => $return->id,
            'returned_at' => $returnedAt,
            'returned_by' => auth()->id(),
            'return_reason' => $reason,
        ]));

        $assets->each($this->release(...));
    }

    private function validReason(?string $reason): string
    {
        $reason = Str::trim((string) $reason);

        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'min:5', 'max:1000']], [
            'reason.required' => 'Informe a justificativa.',
            'reason.min' => 'A justificativa deve ter pelo menos 5 caracteres.',
            'reason.max' => 'A justificativa deve ter no máximo 1000 caracteres.',
        ])->validate();

        return $reason;
    }

    public function delete(CustodyLog $custodyLog): void
    {
        DB::transaction(function () use ($custodyLog) {
            $custody = $this->lock($custodyLog);

            if ($custody->hasHistory()) {
                throw ValidationException::withMessages(['custody' => CustodyLog::HISTORY_MESSAGE]);
            }

            $custody->heldAssets()->orderBy('assets.id')->lockForUpdate()->get()->each($this->release(...));
            // Os itens continuam ligados à cautela excluída: é o que diz o que ela continha.
            $custody->auditList('itens', $this->heldLabels($custody), []);
            $custody->delete();
        });
    }

    /**
     * Formato único: 001/GAC-PAC/2026, com sequência por ano.
     */
    public function getNextNumber(): string
    {
        $suffix = '/GAC-PAC/'.now()->year;

        // Número de cautela excluída não volta: o termo dela pode ter sido impresso.
        $last = CustodyLog::withTrashed()->where('cautela_number', 'like', '%'.$suffix)
            ->pluck('cautela_number')
            ->max(fn (string $number) => (int) $number);

        return str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT).$suffix;
    }

    private function lock(CustodyLog $custodyLog): CustodyLog
    {
        return CustodyLog::lockForUpdate()->findOrFail($custodyLog->id);
    }

    private function lockOpen(CustodyLog $custodyLog): CustodyLog
    {
        $custody = $this->lock($custodyLog);

        if ($custody->checkin_date) {
            throw ValidationException::withMessages(['custody' => 'Esta cautela já foi baixada.']);
        }

        return $custody;
    }

    private function lockAvailableAssets(array $assetIds)
    {
        $ids = array_unique($assetIds);

        // Trava todos e confere em PHP: o PostgreSQL recusa FOR UPDATE com agregação.
        $assets = Asset::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

        if ($assets->count() !== count($ids) || $assets->contains(fn (Asset $a) => $a->status !== AssetStatus::DISPONIVEL)) {
            throw ValidationException::withMessages([
                'assetIds' => 'Um ou mais itens selecionados não estão mais disponíveis.',
            ]);
        }

        return $assets;
    }

    /**
     * Único ponto que entrega ativo. A configuração vai junto, como está agora: é o que o militar
     * assina, e um upgrade posterior não a muda.
     */
    private function handOver(CustodyLog $custody, $assets, array $pivot = []): void
    {
        $this->auditItems($custody, fn () => $custody->assets()->attach($assets->mapWithKeys(function (Asset $asset) use ($pivot) {
            $current = $asset->isComputer()
                ? array_filter(array_map(fn (array $component) => $component['current'], $this->configurations->state($asset)), filled(...))
                : [];

            return [$asset->id => $pivot + ['configuration' => $current ? json_encode($current) : null]];
        })->all()));

        $assets->each->update(['status' => AssetStatus::EM_USO, 'custodian_user_id' => $custody->user_id]);
    }

    /** A ligação cautela-ativo não gera evento: registra quais itens estavam e quais ficaram com o militar. */
    private function auditItems(CustodyLog $custody, Closure $change): void
    {
        $before = $this->heldLabels($custody);
        $change();
        $custody->auditList('itens', $before, $this->heldLabels($custody));
    }

    /** @return array<int, string> */
    private function heldLabels(CustodyLog $custody): array
    {
        return $custody->heldAssets()->get()->map(fn (Asset $asset) => "#{$asset->id} {$asset->name}")->all();
    }

    private function release(Asset $asset): void
    {
        $asset->update(['status' => AssetStatus::DISPONIVEL, 'custodian_user_id' => null]);
    }
}
