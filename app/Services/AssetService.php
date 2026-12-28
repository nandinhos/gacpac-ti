<?php

namespace App\Services;

use App\Models\Asset;
use App\Support\InputRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    /**
     * O que se lê na etiqueta ou se digita: BMP, código interno ou número de série. A mesma busca da
     * tela e da API. Servindo a mais de um ativo, não escolhe nenhum.
     */
    public function findByQrCode(string $code): Asset
    {
        $code = Str::trim($code);

        // Um QR qualquer pode trazer o que o banco recusa.
        $matches = $code === '' || ! InputRules::isText($code)
            ? new Collection
            : Asset::where(fn ($query) => $query->where('patrimony_number', $code)
                ->orWhere('qr_code', $code)
                ->orWhere('serial_number', $code))
                ->orderBy('id')
                ->get();

        if ($matches->isEmpty()) {
            throw (new ModelNotFoundException)->setModel(Asset::class);
        }

        if ($matches->count() > 1) {
            $names = $matches->map(fn (Asset $asset) => "{$asset->name} ({$asset->qr_code})")->join(', ', ' e ');

            throw ValidationException::withMessages([
                'code' => "O código {$code} serve a mais de um ativo: {$names}. Confira pelo código interno.",
            ]);
        }

        return $matches->first();
    }

    public function create(array $data): Asset
    {
        $asset = new Asset($data);

        if ($asset->isDischarged()) {
            throw ValidationException::withMessages(['status' => self::ONLY_BY_DISCHARGE]);
        }

        $asset->save();

        return $asset;
    }

    public const ONLY_BY_DISCHARGE = 'O ativo só sai da carga pela tela "Descarregar", com motivo, justificativa e documento.';

    public const ALREADY_DISCHARGED = 'Este ativo foi descarregado e não volta para a carga.';

    public function update(Asset $asset, array $data): Asset
    {
        return DB::transaction(function () use ($asset, $data) {
            $locked = $this->lock($asset);
            $wasDischarged = $locked->isDischarged();
            $locked->fill($data);

            if ($locked->isDirty('status')) {
                $this->ensureNotInOpenCustody($locked, 'status', 'mudar o status');

                if ($wasDischarged || $locked->isDischarged()) {
                    throw ValidationException::withMessages([
                        'status' => $wasDischarged ? self::ALREADY_DISCHARGED : self::ONLY_BY_DISCHARGE,
                    ]);
                }
            }

            // Vazio, o número poderia ser preenchido uma vez: no descarregado ele pode já ser de outro ativo.
            if ($wasDischarged) {
                foreach (Asset::UNIQUE_NUMBERS as $field) {
                    if (filled($locked->{$field}) && blank($locked->getRawOriginal($field))) {
                        throw ValidationException::withMessages([$field => 'Este ativo foi descarregado e não recebe mais este número.']);
                    }
                }
            }

            $locked->save();

            return $locked->fresh();
        });
    }

    /**
     * A mesma trava da cautela: uma não passa enquanto a outra decide sobre o ativo.
     */
    private function lock(Asset $asset): Asset
    {
        return Asset::lockForUpdate()->findOrFail($asset->id);
    }

    public function ensureNotInOpenCustody(Asset $asset, string $field, string $action): void
    {
        if ($asset->openCustodies()->exists()) {
            throw ValidationException::withMessages([
                $field => "Este ativo está em uma cautela aberta. Registre a devolução dele na cautela antes de {$action}.",
            ]);
        }
    }
}
