<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustodyLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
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

    public function addAsset(CustodyLog $custodyLog, int $assetId): void
    {
        DB::transaction(function () use ($custodyLog, $assetId) {
            $custody = $this->lockOpen($custodyLog);

            $this->handOver($custody, $this->lockAvailableAssets([$assetId]));
        });
    }

    public function removeAsset(CustodyLog $custodyLog, int $assetId): void
    {
        DB::transaction(function () use ($custodyLog, $assetId) {
            $custody = $this->lockOpen($custodyLog);
            $asset = $custody->assets()->lockForUpdate()->findOrFail($assetId);

            $custody->assets()->detach($asset->id);
            $this->release($asset);
        });
    }

    public function checkin(CustodyLog $custodyLog, ?string $reason = null): CustodyLog
    {
        return DB::transaction(function () use ($custodyLog, $reason) {
            $custody = $this->lockOpen($custodyLog);
            $data = ['checkin_date' => now()];

            if ($reason !== null) {
                $entry = '[BAIXA] '.now()->format('d/m/Y H:i').': '.$reason;
                $data['notes'] = $custody->notes ? $custody->notes."\n\n".$entry : $entry;
            }

            $custody->update($data);
            $custody->assets()->lockForUpdate()->get()->each($this->release(...));

            return $custody;
        });
    }

    public function delete(CustodyLog $custodyLog): void
    {
        DB::transaction(function () use ($custodyLog) {
            $custody = $this->lock($custodyLog);

            // Cautela baixada já devolveu os ativos, que hoje podem estar com outra pessoa.
            if (! $custody->checkin_date) {
                $custody->assets()->lockForUpdate()->get()->each($this->release(...));
            }

            $custody->assets()->detach();
            $custody->delete();
        });
    }

    /**
     * Formato único: 001/GAC-PAC/2026, com sequência por ano.
     */
    public function getNextNumber(): string
    {
        $suffix = '/GAC-PAC/'.now()->year;

        $last = CustodyLog::where('cautela_number', 'like', '%'.$suffix)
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
    private function handOver(CustodyLog $custody, $assets): void
    {
        $custody->assets()->attach($assets->mapWithKeys(function (Asset $asset) {
            $current = $asset->isComputer()
                ? array_filter(array_map(fn (array $component) => $component['current'], $this->configurations->state($asset)), filled(...))
                : [];

            return [$asset->id => ['configuration' => $current ? json_encode($current) : null]];
        })->all());

        $assets->each->update(['status' => AssetStatus::EM_USO, 'custodian_user_id' => $custody->user_id]);
    }

    private function release(Asset $asset): void
    {
        $asset->update(['status' => AssetStatus::DISPONIVEL, 'custodian_user_id' => null]);
    }
}
