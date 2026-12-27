<?php

namespace App\Services;

use App\Enums\ConfigurationComponent;
use App\Enums\ConfigurationSource;
use App\Enums\PhotoMoment;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\User;
use App\Support\InputRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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
    public function __construct(private readonly AssetPhotoService $photos) {}

    /**
     * Acrescenta uma linha por componente preenchido.
     *
     * @param  array<string, ?string>  $values  componente => valor; vazio é ignorado
     * @param  array<string, mixed>  $attributes  colunas extras das linhas (usadas pela carga de exemplo)
     * @param  array<int, UploadedFile>  $photos  evidência do que foi encontrado; só no levantamento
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
        array $photos = [],
    ): Collection {
        $values = $this->filled($values);
        $this->validate($values, $date);

        if (($source === ConfigurationSource::UPGRADE) !== ($maintenanceRecordId !== null)) {
            throw ValidationException::withMessages([
                'source' => 'A manutenção de origem é obrigatória no upgrade e só existe nele.',
            ]);
        }

        if ($photos && $source !== ConfigurationSource::LEVANTAMENTO) {
            throw ValidationException::withMessages([
                'photos' => 'Foto do que foi encontrado só acompanha um levantamento.',
            ]);
        }

        return $this->photos->transaction(function () use ($asset, $source, $values, $date, $author, $maintenanceRecordId, $attributes, $photos) {
            $locked = Asset::lockForUpdate()->findOrFail($asset->id);

            // Conferido com o ativo travado: o tipo pode ter mudado depois que a tela abriu.
            if (! $locked->isComputer()) {
                throw ValidationException::withMessages([
                    'asset' => 'Só computador, notebook e servidor têm configuração.',
                ]);
            }

            $surveyId = null;

            $changes = collect($values)->map(function (string $value, string $component) use ($locked, $source, $date, $author, $maintenanceRecordId, $attributes, &$surveyId) {
                $change = new AssetConfigurationChange($attributes + [
                    'asset_id' => $locked->id,
                    'component' => $component,
                    'value' => $value,
                    'source' => $source,
                    'date' => $date,
                    'user_id' => $author->id,
                    'maintenance_record_id' => $maintenanceRecordId,
                ]);
                $change->survey_change_id = $surveyId;
                $change->save();

                if ($source === ConfigurationSource::LEVANTAMENTO) {
                    $surveyId ??= $change->id;
                }

                return $change;
            })->values();

            $this->photos->store($locked, $photos, [
                'moment' => PhotoMoment::ENCONTRADO,
                'asset_configuration_change_id' => $changes->first()->id,
                'user_id' => $author->id,
            ]);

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
     * Os componentes que um upgrade troca: pelo menos um, e cada um diferente do valor em vigor.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public function upgradeValues(Asset $asset, array $values, ?string $date): array
    {
        $values = $this->filled($values);
        $this->validate($values, $date);

        $same = array_intersect_assoc($values, $this->inForce($asset, $date));

        if ($same) {
            throw ValidationException::withMessages(collect($same)->mapWithKeys(fn (string $value, string $component) => [
                "values.{$component}" => 'Este já é o valor em vigor nesta data. Informe só o que foi trocado.',
            ])->all());
        }

        return $values;
    }

    /**
     * O "antes" de uma mudança feita na data informada.
     *
     * @return array<string, string> componente => valor em vigor
     */
    public function inForce(Asset $asset, string $date): array
    {
        $day = Carbon::parse($date)->format('Y-m-d');

        return $this->sequence($asset->configurationChanges()->whereNull('annulled_at')->get())
            ->filter(fn (AssetConfigurationChange $change) => $change->source === ConfigurationSource::FABRICA
                || $change->date->format('Y-m-d') <= $day)
            ->mapWithKeys(fn (AssetConfigurationChange $change) => [$change->component->value => $change->value])
            ->all();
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
     * Todas as linhas, da mais recente para a mais antiga. Anulada não tem "antes".
     *
     * @return Collection<int, array{change: AssetConfigurationChange, before: ?string}>
     */
    public function history(Asset $asset): Collection
    {
        return $this->walk($asset->configurationChanges()->with(['author', 'annuller', 'photos.author'])->get())
            ->map(fn (array $line) => $line['change']->annulled_at ? ['before' => null] + $line : $line)
            ->reverse()
            ->values();
    }

    /**
     * As linhas de cada upgrade, com o "antes" também nas anuladas: o histórico continua mostrando
     * o que o upgrade anulado dizia ter trocado.
     *
     * @return Collection<int, Collection<int, array{change: AssetConfigurationChange, before: ?string}>> por manutenção
     */
    public function upgradeLines(Asset $asset): Collection
    {
        return $this->walk($asset->configurationChanges()->get())
            ->filter(fn (array $line) => $line['change']->maintenance_record_id !== null)
            ->groupBy(fn (array $line) => $line['change']->maintenance_record_id);
    }

    /**
     * O "antes" é o valor em vigor na posição da linha; anulada não serve de "antes" para as outras.
     *
     * @return Collection<int, array{change: AssetConfigurationChange, before: ?string}> em ordem de vigência
     */
    private function walk(Collection $changes): Collection
    {
        $inForce = [];

        return $this->sequence($changes)->map(function (AssetConfigurationChange $change) use (&$inForce) {
            $before = $inForce[$change->component->value] ?? null;

            if (! $change->annulled_at) {
                $inForce[$change->component->value] = $change->value;
            }

            return ['change' => $change, 'before' => $before];
        });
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

    /**
     * O que quem dá baixa num ativo modificado precisa conferir: os componentes que não são os de
     * fábrica e o que cada upgrade válido registrou, inclusive os antigos, em texto livre.
     *
     * @return list<string>
     */
    public function partsToCheck(Asset $asset): array
    {
        $state = $this->state($asset);

        $components = collect(ConfigurationComponent::cases())
            ->map(fn (ConfigurationComponent $component) => ['label' => $component->label()] + $state[$component->value])
            // Sem fábrica conhecida, o que está instalado pode ter sido trocado: entra na conferência.
            ->filter(fn (array $line) => $line['current'] !== null && $line['current'] !== $line['factory'])
            ->map(fn (array $line) => "{$line['label']}: {$line['current']} (de fábrica: ".($line['factory'] ?? 'não informada').')');

        $upgrades = $asset->maintenanceRecords()
            ->where('is_upgrade', true)
            ->whereNull('annulled_at')
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->map(fn ($record) => "Upgrade de {$record->date->format('d/m/Y')}: {$record->description}"
                .($record->parts_replaced ? " (outras peças: {$record->parts_replaced})" : ''));

        return $components->concat($upgrades)->values()->all();
    }

    /** Ativo modificado: tem upgrade válido, ou algum componente difere da fábrica conhecida. */
    public function refreshModified(Asset $asset): void
    {
        $asset->is_modified = $asset->maintenanceRecords()->where('is_upgrade', true)->whereNull('annulled_at')->exists()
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
