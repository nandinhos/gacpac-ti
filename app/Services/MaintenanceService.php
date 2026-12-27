<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Enums\ConfigurationSource;
use App\Enums\MaintenanceType;
use App\Enums\PhotoMoment;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Support\InputRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MaintenanceService
{
    public function __construct(
        private readonly AssetConfigurationService $configurations,
        private readonly AssetPhotoService $photos,
    ) {}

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

    private const UPGRADE_ON_SCREEN_ONLY = 'Upgrade não se registra nem se altera pela API. Use a tela: abra o ativo, aba "Manutenções", "Nova Manutenção".';

    /**
     * As regras da API na criação: upgrade só nasce na tela, com os componentes trocados.
     *
     * @return array{0: array<string, array<mixed>>, 1: array<string, string>} regras e mensagens
     */
    public static function apiRules(): array
    {
        $rules = self::rules();
        // `declined` também vale para campo ausente: `sometimes` deixa passar quem não o envia.
        $rules['is_upgrade'] = ['sometimes', ...$rules['is_upgrade'], 'declined'];

        return [$rules, ['is_upgrade.declined' => self::UPGRADE_ON_SCREEN_ONLY]];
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
     * No upgrade, `components` (componente => valor novo) vira linhas da configuração, na mesma transação,
     * e `photos` (momento => arquivos) vira evidência: sem ao menos uma `DEPOIS`, nada é gravado.
     * `$author` é o usuário logado, salvo na carga de exemplo, que também marca com `$attributes`
     * as linhas de configuração e as fotos.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $data, ?User $author = null, array $attributes = []): MaintenanceRecord
    {
        return $this->photos->transaction(function () use ($data, $author, $attributes) {
            $author ??= auth()->user();

            // A mesma trava da cautela: uma não passa enquanto a outra decide sobre o ativo.
            $asset = Asset::lockForUpdate()->findOrFail($data['asset_id']);

            if (in_array($asset->status, [AssetStatus::BAIXADO, AssetStatus::EXTRAVIADO], true)) {
                throw ValidationException::withMessages([
                    'asset' => "Este ativo está com o status {$asset->status->label()} e não recebe manutenção.",
                ]);
            }

            $upgrade = ! empty($data['is_upgrade']);

            if ($upgrade && ! $asset->isComputer()) {
                throw ValidationException::withMessages([
                    'is_upgrade' => 'Só computador, notebook e servidor recebem upgrade.',
                ]);
            }

            if ($asset->custodyLogs()->open()->exists()) {
                throw ValidationException::withMessages([
                    'asset' => $upgrade
                        ? 'Este ativo está em uma cautela aberta. Para o upgrade, registre a devolução (baixa da cautela), registre o upgrade e emita uma cautela nova, para o militar assinar pelo que recebe.'
                        : 'Este ativo está em uma cautela aberta. Baixe a cautela ou remova o ativo dela antes de registrar a manutenção.',
                ]);
            }

            // Conferido antes de o registro existir: o "antes" não pode enxergar o próprio upgrade.
            $components = $upgrade
                ? $this->configurations->upgradeValues($asset, $data['components'] ?? [], $data['date'])
                : [];

            if ($upgrade && empty($data['photos'][PhotoMoment::DEPOIS->value])) {
                throw ValidationException::withMessages([
                    'photosAfter' => 'Envie ao menos uma foto de depois do upgrade.',
                ]);
            }

            $record = MaintenanceRecord::create(Arr::except($data, ['sector_id', 'components', 'photos']));

            $asset->status = AssetStatus::MANUTENCAO;

            // Sem setor escolhido, o ativo permanece onde está.
            if (! empty($data['sector_id'])) {
                $asset->sector_id = $data['sector_id'];
            }

            $asset->save();

            if ($upgrade) {
                $this->configurations->record($asset, ConfigurationSource::UPGRADE, $components, $data['date'], $author, $record->id, $attributes);

                foreach ([[PhotoMoment::ANTES, 'photosBefore'], [PhotoMoment::DEPOIS, 'photosAfter']] as [$moment, $field]) {
                    $this->photos->store($asset, $data['photos'][$moment->value] ?? [], $attributes + [
                        'user_id' => $author->id,
                        'moment' => $moment,
                        'maintenance_record_id' => $record->id,
                    ], $field);
                }
            }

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

        if ($record->isDirty('is_upgrade')) {
            throw ValidationException::withMessages(['is_upgrade' => self::UPGRADE_ON_SCREEN_ONLY]);
        }

        // As linhas da configuração guardam a data do upgrade e não se editam.
        if ($record->is_upgrade && $record->isDirty('date')) {
            throw ValidationException::withMessages([
                'date' => 'A data de um upgrade não se altera. Anule o upgrade e registre de novo.',
            ]);
        }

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
        if ($record->is_upgrade) {
            throw ValidationException::withMessages([
                'record' => 'Upgrade não é excluído. Anule-o na tela, informando o motivo.',
            ]);
        }

        $record->delete();
    }

    /**
     * Anula o upgrade e as linhas de configuração dele; a configuração atual se recalcula.
     */
    public function annul(MaintenanceRecord $record, User $author, ?string $reason): void
    {
        $reason = Str::trim((string) $reason);

        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Informe o motivo da anulação.',
        ], ['reason' => 'motivo'])->validate();

        DB::transaction(function () use ($record, $author, $reason) {
            $asset = Asset::withTrashed()->lockForUpdate()->findOrFail($record->asset_id);
            // Relido com o ativo travado: duas anulações ao mesmo tempo não passam as duas.
            $current = MaintenanceRecord::findOrFail($record->id);

            if (! $current->is_upgrade || $current->annulled_at) {
                throw ValidationException::withMessages(['reason' => 'Só um upgrade ainda válido pode ser anulado.']);
            }

            $current->annul($author, $reason);

            AssetConfigurationChange::where('maintenance_record_id', $current->id)
                ->whereNull('annulled_at')
                ->get()
                ->each(fn (AssetConfigurationChange $change) => $change->annul($author, $reason));

            $this->configurations->refreshModified($asset);
        });
    }

    public function getUpcoming(int $days = 30)
    {
        return MaintenanceRecord::upcoming($days)->with('asset')->get();
    }
}
