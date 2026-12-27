<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Enums\MaintenanceType;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Support\InputRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MaintenanceService
{
    /**
     * As mesmas regras de campo para a tela e para a API.
     *
     * @return array<string, array<mixed>>
     */
    public static function rules(): array
    {
        return [
            'type' => ['bail', 'required', Rule::enum(MaintenanceType::class)],
            'date' => ['required', ...InputRules::DATE],
            'description' => ['required', 'string', 'max:1000'],
            'performed_by' => ['nullable', 'string', 'max:255'],
            'cost' => ['nullable', ...InputRules::MONEY],
            'next_maintenance_date' => ['nullable', ...InputRules::DATE, 'after:date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_upgrade' => ['boolean'],
            'parts_replaced' => ['nullable', 'string', 'max:2000'],
            'sector_id' => ['bail', 'nullable', 'integer', 'exists:sectors,id'],
        ];
    }

    public function list(array $filters = []): LengthAwarePaginator
    {
        return MaintenanceRecord::query()
            ->with('asset')
            ->when(isset($filters['asset_id']), fn ($q) => $q->where('asset_id', $filters['asset_id']))
            ->when(isset($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(isset($filters['search']), function ($q) use ($filters) {
                $q->where(fn ($q) => $q->where('description', 'ilike', "%{$filters['search']}%")
                    ->orWhere('performed_by', 'ilike', "%{$filters['search']}%"));
            })
            ->latest('date')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Registra a manutenção e aplica o efeito sobre o ativo. `sector_id` é o setor de destino, opcional.
     */
    public function create(array $data): MaintenanceRecord
    {
        return DB::transaction(function () use ($data) {
            // A mesma trava da cautela: uma não passa enquanto a outra decide sobre o ativo.
            $asset = Asset::lockForUpdate()->findOrFail($data['asset_id']);

            if (in_array($asset->status, [AssetStatus::BAIXADO, AssetStatus::EXTRAVIADO], true)) {
                throw ValidationException::withMessages([
                    'asset' => "Este ativo está com o status {$asset->status->label()} e não recebe manutenção.",
                ]);
            }

            if ($asset->custodyLogs()->open()->exists()) {
                throw ValidationException::withMessages([
                    'asset' => 'Este ativo está em uma cautela aberta. Baixe a cautela ou remova o ativo dela antes de registrar a manutenção.',
                ]);
            }

            $record = MaintenanceRecord::create(Arr::except($data, 'sector_id'));

            $asset->status = AssetStatus::MANUTENCAO;

            // Sem setor escolhido, o ativo permanece onde está.
            if (! empty($data['sector_id'])) {
                $asset->sector_id = $data['sector_id'];
            }

            if (! empty($data['is_upgrade'])) {
                $asset->is_modified = true;
            }

            $asset->save();

            return $record;
        });
    }

    /**
     * Devolve o ativo ao uso. Os registros de manutenção ficam como estão.
     */
    public function conclude(Asset $asset): void
    {
        DB::transaction(function () use ($asset) {
            $locked = Asset::lockForUpdate()->findOrFail($asset->id);

            if ($locked->status !== AssetStatus::MANUTENCAO) {
                throw ValidationException::withMessages([
                    'asset' => 'Este ativo não está em manutenção.',
                ]);
            }

            if ($locked->custodyLogs()->open()->exists()) {
                throw ValidationException::withMessages([
                    'asset' => 'Este ativo está em uma cautela aberta. Baixe a cautela ou remova o ativo dela antes de concluir a manutenção.',
                ]);
            }

            $locked->update(['status' => AssetStatus::DISPONIVEL]);
        });
    }

    public function update(MaintenanceRecord $record, array $data): MaintenanceRecord
    {
        $record->fill($data);

        // A alteração pode trazer só uma das datas: a comparação é feita com o registro já preenchido.
        if ($record->isDirty(['date', 'next_maintenance_date'])
            && $record->next_maintenance_date?->lte($record->date)) {
            throw ValidationException::withMessages([
                'next_maintenance_date' => 'A próxima manutenção deve ser posterior à data da manutenção.',
            ]);
        }

        $record->save();

        return $record->fresh();
    }

    public function delete(MaintenanceRecord $record): void
    {
        $record->delete();
    }

    public function getUpcoming(int $days = 30)
    {
        return MaintenanceRecord::upcoming($days)->with('asset')->get();
    }
}
