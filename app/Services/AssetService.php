<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Models\Asset;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetService
{
    public function list(array $filters = []): LengthAwarePaginator
    {
        return Asset::query()
            ->with(['assetCategory', 'sector'])
            ->when(isset($filters['sector_id']), fn ($q) => $q->where('sector_id', $filters['sector_id']))
            ->when(isset($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            ->when(isset($filters['search']), function ($q) use ($filters) {
                $driver = $q->getConnection()->getDriverName();
                $operator = $driver === 'sqlite' ? 'like' : 'ilike';

                return $q->where('name', $operator, "%{$filters['search']}%");
            })
            ->paginate($filters['per_page'] ?? 15);
    }

    public function findByQrCode(string $qrCode): Asset
    {
        return Asset::where('qr_code', $qrCode)->firstOrFail();
    }

    public function create(array $data): Asset
    {
        return Asset::create($data);
    }

    public const PARTS_NOT_CHECKED = 'Este ativo foi modificado. Confira as peças e confirme a conferência antes de dar baixa.';

    /**
     * `upgrade_parts_checked` não é coluna: é a confirmação exigida para baixar um ativo modificado.
     */
    public function update(Asset $asset, array $data): Asset
    {
        $partsChecked = filter_var(Arr::pull($data, 'upgrade_parts_checked'), FILTER_VALIDATE_BOOL);

        return DB::transaction(function () use ($asset, $data, $partsChecked) {
            $locked = $this->lock($asset);
            $locked->fill($data);

            if ($locked->isDirty('status')) {
                $this->ensureNotInOpenCustody($locked, 'status', 'mudar o status');

                // Conferido com o ativo travado: um upgrade pode ter entrado depois que a tela abriu.
                if ($locked->status === AssetStatus::BAIXADO && $locked->is_modified) {
                    $this->recordPartsCheck($locked, $partsChecked);
                }
            }

            $locked->save();

            return $locked->fresh();
        });
    }

    private function recordPartsCheck(Asset $asset, bool $checked): void
    {
        if (! $checked) {
            throw ValidationException::withMessages(['upgrade_parts_checked' => self::PARTS_NOT_CHECKED]);
        }

        $asset->forceFill(['upgrade_parts_checked_at' => now(), 'upgrade_parts_checked_by' => auth()->id()]);
    }

    public function delete(Asset $asset): void
    {
        DB::transaction(function () use ($asset) {
            $locked = $this->lock($asset);
            $this->ensureNotInOpenCustody($locked, 'asset', 'excluir');

            $locked->delete();
        });
    }

    /**
     * A mesma trava da cautela: uma não passa enquanto a outra decide sobre o ativo.
     */
    private function lock(Asset $asset): Asset
    {
        return Asset::lockForUpdate()->findOrFail($asset->id);
    }

    private function ensureNotInOpenCustody(Asset $asset, string $field, string $action): void
    {
        if ($asset->custodyLogs()->open()->exists()) {
            throw ValidationException::withMessages([
                $field => "Este ativo está em uma cautela aberta. Baixe a cautela ou remova o ativo dela antes de {$action}.",
            ]);
        }
    }

    public function getNextQrCode(): string
    {
        $last = Asset::orderByDesc('qr_code')->value('qr_code');

        if (! $last) {
            return 'QR-00001';
        }

        $number = (int) str_replace('QR-', '', $last);

        return 'QR-'.str_pad($number + 1, 5, '0', STR_PAD_LEFT);
    }
}
