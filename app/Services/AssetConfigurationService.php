<?php

namespace App\Services;

use App\Enums\ConfigurationComponent;
use App\Enums\ConfigurationSource;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\User;
use App\Support\InputRules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Configuração real do computador: de fábrica, atual e o histórico entre as duas.
 */
class AssetConfigurationService
{
    /**
     * Acrescenta uma linha por componente preenchido.
     *
     * @param  array<string, ?string>  $values  componente => valor; vazio é ignorado
     * @param  array<string, mixed>  $attributes  colunas extras das linhas (usadas pela carga de exemplo)
     * @return Collection<int, AssetConfigurationChange>
     */
    public function record(
        Asset $asset,
        ConfigurationSource $source,
        array $values,
        ?string $date,
        User $author,
        ?int $maintenanceRecordId = null,
        array $attributes = [],
    ): Collection {
        $values = $this->filled($values);
        $this->validate($values, $date);

        if (($source === ConfigurationSource::UPGRADE) !== ($maintenanceRecordId !== null)) {
            throw ValidationException::withMessages([
                'source' => 'A manutenção de origem é obrigatória no upgrade e só existe nele.',
            ]);
        }

        return DB::transaction(function () use ($asset, $source, $values, $date, $author, $maintenanceRecordId, $attributes) {
            $locked = Asset::lockForUpdate()->findOrFail($asset->id);

            // Conferido com o ativo travado: o tipo pode ter mudado depois que a tela abriu.
            if (! $locked->isComputer()) {
                throw ValidationException::withMessages([
                    'asset' => 'Só computador, notebook e servidor têm configuração.',
                ]);
            }

            $changes = collect($values)->map(function (string $value, string $component) use ($locked, $source, $date, $author, $maintenanceRecordId, $attributes) {
                $change = new AssetConfigurationChange($attributes + [
                    'asset_id' => $locked->id,
                    'component' => $component,
                    'value' => $value,
                    'source' => $source,
                    'date' => $date,
                    'user_id' => $author->id,
                    'maintenance_record_id' => $maintenanceRecordId,
                ]);
                $change->save();

                return $change;
            })->values();

            $this->refreshModified($locked);

            return $changes;
        });
    }

    public function annul(AssetConfigurationChange $change, User $author, ?string $reason): void
    {
        $reason = Str::trim((string) $reason);

        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Informe o motivo da anulação.',
        ], ['reason' => 'motivo'])->validate();

        DB::transaction(function () use ($change, $author, $reason) {
            $asset = Asset::lockForUpdate()->findOrFail($change->asset_id);
            // Relido com o ativo travado: duas anulações ao mesmo tempo não passam as duas.
            $current = AssetConfigurationChange::findOrFail($change->id);

            if ($current->annulled_at) {
                throw ValidationException::withMessages(['reason' => 'Este registro já foi anulado.']);
            }

            $current->annul($author, $reason);
            $this->refreshModified($asset);
        });
    }

    /**
     * @return array<string, array{factory: ?string, current: ?string, changed: bool}> por componente
     */
    public function state(Asset $asset): array
    {
        $sequence = $this->sequence($asset->configurationChanges()->whereNull('annulled_at')->get());

        return collect(ConfigurationComponent::cases())->mapWithKeys(function (ConfigurationComponent $component) use ($sequence) {
            $lines = $sequence->where('component', $component);
            $factory = $lines->where('source', ConfigurationSource::FABRICA)->last()?->value;
            $current = $lines->last()?->value;

            return [$component->value => [
                'factory' => $factory,
                'current' => $current,
                // Sem fábrica conhecida não há com o que comparar.
                'changed' => $factory !== null && $factory !== $current,
            ]];
        })->all();
    }

    /**
     * Todas as linhas, da mais recente para a mais antiga. O "antes" é o valor em vigor na data
     * da linha; anulada não tem "antes" nem serve de "antes" para as outras.
     *
     * @return Collection<int, array{change: AssetConfigurationChange, before: ?string}>
     */
    public function history(Asset $asset): Collection
    {
        $inForce = [];

        return $this->sequence($asset->configurationChanges()->with(['author', 'annuller'])->get())
            ->map(function (AssetConfigurationChange $change) use (&$inForce) {
                if ($change->annulled_at) {
                    return ['change' => $change, 'before' => null];
                }

                $before = $inForce[$change->component->value] ?? null;
                $inForce[$change->component->value] = $change->value;

                return ['change' => $change, 'before' => $before];
            })
            ->reverse()
            ->values();
    }

    /** Fábrica sempre antes; depois por data e por id. */
    private function sequence(Collection $changes): Collection
    {
        $key = fn (AssetConfigurationChange $change) => [
            $change->source !== ConfigurationSource::FABRICA,
            $change->date->format('Y-m-d'),
            $change->id,
        ];

        return $changes->sort(fn ($a, $b) => $key($a) <=> $key($b))->values();
    }

    /** Ativo modificado: tem upgrade, ou algum componente difere da fábrica conhecida. */
    private function refreshModified(Asset $asset): void
    {
        $asset->is_modified = $asset->maintenanceRecords()->where('is_upgrade', true)->exists()
            || collect($this->state($asset))->contains('changed', true);
        $asset->save();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function filled(array $values): array
    {
        return collect($values)
            ->only(array_column(ConfigurationComponent::cases(), 'value'))
            ->map(fn ($value) => is_string($value) ? Str::trim($value) : $value)
            ->reject(fn ($value) => $value === null || $value === '')
            ->all();
    }

    private function validate(array $values, ?string $date): void
    {
        Validator::make(['values' => $values, 'date' => $date], [
            'values' => ['required', 'array'],
            'values.*' => ['string', 'max:255'],
            'date' => ['required', ...InputRules::DATE, 'before_or_equal:today'],
        ], [
            'values.required' => 'Informe pelo menos um componente.',
            'date.before_or_equal' => 'A data não pode ser futura.',
        ], collect(ConfigurationComponent::cases())
            ->mapWithKeys(fn ($component) => ["values.{$component->value}" => mb_strtolower($component->label())])
            ->put('date', 'data')
            ->all())->validate();
    }
}
