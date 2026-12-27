<div class="space-y-8">
    @if (session()->has('configuration-message'))
        <x-ui.alert type="success">{{ session('configuration-message') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <section id="configuracao-oficial" class="rounded-md border border-gray-200 p-4">
            <h2 class="mb-3 text-sm font-semibold text-fab-blue">{{ __('Oficial') }}</h2>
            <dl class="space-y-2 text-sm">
                @foreach([
                    'Descrição' => $asset->name,
                    'Marca' => $asset->brand,
                    'Modelo' => $asset->model,
                    'Número de Série' => $asset->serial_number,
                    'BMP (patrimônio)' => $asset->patrimony_number,
                ] as $label => $value)
                    <div>
                        <dt class="text-gray-500">{{ $label }}</dt>
                        <dd class="font-medium text-gray-900 break-words">{{ $value ?: 'não informado' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section id="configuracao-real" class="rounded-md border border-gray-200 p-4 lg:col-span-2">
            <h2 class="mb-3 text-sm font-semibold text-fab-blue">{{ __('Configuração de fábrica e atual') }}</h2>
            <x-ui.table>
                <x-slot name="head">
                    <x-ui.th>Componente</x-ui.th>
                    <x-ui.th>De fábrica</x-ui.th>
                    <x-ui.th>Atual</x-ui.th>
                </x-slot>
                @foreach($components as $item)
                    @php($line = $state[$item->value])
                    <tr wire:key="estado-{{ $item->value }}" data-componente="{{ $item->value }}" @class(['bg-orange-50' => $line['changed']])>
                        <x-ui.td label="Componente" class="font-medium text-gray-900">{{ $item->label() }}</x-ui.td>
                        <x-ui.td label="De fábrica" class="break-words" data-coluna="fabrica">{{ $line['factory'] ?? 'não informada' }}</x-ui.td>
                        <x-ui.td label="Atual" class="break-words" data-coluna="atual">
                            <span @class(['font-semibold text-gray-900' => $line['changed']])>{{ $line['current'] ?? 'não informada' }}</span>
                            @if($line['changed'])
                                <x-ui.badge color="orange" class="ml-1">Alterado</x-ui.badge>
                            @endif
                        </x-ui.td>
                    </tr>
                @endforeach
            </x-ui.table>
        </section>
    </div>

    @can('update', $asset)
        <form wire:submit="save" class="rounded-md border border-gray-200 p-4 space-y-4">
            <h2 class="text-sm font-semibold text-fab-blue">{{ __('Registrar configuração') }}</h2>
            <p class="text-sm text-gray-500">{{ __('Levantamento é o que foi encontrado na máquina hoje. Preencha só os componentes conhecidos.') }}</p>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-input-label for="configuration_source" :value="__('Origem')" />
                    <x-select wire:model.live="source" id="configuration_source" class="block mt-1 w-full">
                        @foreach($sources as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-input-error :messages="$errors->get('source')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="configuration_date" :value="__('Data')" />
                    <x-text-input wire:model="date" id="configuration_date" type="date" class="block mt-1 w-full" />
                    <x-input-error :messages="$errors->get('date')" class="mt-2" />
                </div>
                @foreach($components as $item)
                    <div wire:key="campo-{{ $item->value }}">
                        <x-input-label for="value_{{ $item->value }}" :value="$item->label()" />
                        <x-text-input wire:model="values.{{ $item->value }}" id="value_{{ $item->value }}" type="text" class="block mt-1 w-full" />
                        <x-input-error :messages="$errors->get('values.'.$item->value)" class="mt-2" />
                    </div>
                @endforeach
            </div>
            <x-input-error :messages="$errors->get('values')" />
            <x-input-error :messages="$errors->get('asset')" />

            @if($source === \App\Enums\ConfigurationSource::LEVANTAMENTO->value)
                <x-ui.photo-input model="photos" label="Fotos do que foi encontrado (recomendadas)" :files="$photos" />
            @endif

            <div class="flex justify-end">
                <x-primary-button wire:loading.attr="disabled" wire:target="photos, save">{{ __('Registrar') }}</x-primary-button>
            </div>
        </form>
    @endcan

    <section>
        <h2 class="mb-3 text-sm font-semibold text-fab-blue">{{ __('Histórico da configuração') }}</h2>
        <x-ui.table>
            <x-slot name="head">
                <x-ui.th>Data e origem</x-ui.th>
                <x-ui.th>Componente</x-ui.th>
                <x-ui.th>Alteração</x-ui.th>
                <x-ui.th>Autor</x-ui.th>
                <x-ui.th align="right">Situação</x-ui.th>
            </x-slot>
            @forelse($history as ['change' => $change, 'before' => $before])
                <tr wire:key="configuracao-{{ $change->id }}">
                    <x-ui.td label="Data e origem">{{ $change->date->format('d/m/Y') }}<br>{{ $change->source->label() }} <x-ui.demo-badge :record="$change" /></x-ui.td>
                    <x-ui.td label="Componente">{{ $change->component->label() }}</x-ui.td>
                    <x-ui.td label="Alteração" class="break-words">
                        @if($change->annulled_at)
                            <del>{{ $change->value }}</del>
                        @else
                            {{ $before ?? 'não informada' }} → {{ $change->value }}
                        @endif
                        @if($change->photos->isNotEmpty())
                            <div class="mt-2 flex flex-wrap gap-3">
                                @foreach($change->photos->sortBy('id') as $photo)
                                    <x-ui.evidence-photo wire:key="evidencia-{{ $photo->id }}" :photo="$photo" :index="$evidence->search(fn ($item) => $item->is($photo))" />
                                @endforeach
                            </div>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Autor">{{ $change->author->name }}</x-ui.td>
                    <x-ui.td label="Situação" class="md:text-right break-words">
                        @if($change->annulled_at)
                            <x-ui.badge color="red">Anulado</x-ui.badge>
                            <div class="text-xs">{{ $change->annulled_at->format('d/m/Y') }} por {{ $change->annuller->name }}: {{ $change->annulment_reason }}</div>
                        @else
                            @can('update', $asset)
                                <x-secondary-button type="button" wire:click="confirmAnnul({{ $change->id }})">{{ __('Anular') }}</x-secondary-button>
                            @else
                                <x-ui.badge color="green">Válido</x-ui.badge>
                            @endcan
                        @endif
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="5" message="Nenhum registro de configuração." />
            @endforelse
        </x-ui.table>
        <div class="mt-4">{{ $history->links() }}</div>
    </section>

    @if($evidence->isNotEmpty())
        <div wire:key="ampliada-{{ md5($evidence->pluck('id')->implode(',').$evidence->pluck('annulled_at')->implode(',')) }}">
            <x-photo-lightbox :photos="$evidence" />
        </div>
    @endif

    @can('update', $asset)
        <x-confirm-modal
            id="annul-configuration"
            title="Anular registro"
            message="O registro continua no histórico, marcado como anulado, e a configuração atual é recalculada."
        >
            <x-slot name="body">
                <x-input-label for="annulment_reason" :value="__('Motivo da anulação')" />
                <x-textarea wire:model="reason" id="annulment_reason" class="block mt-1 w-full" />
                <x-input-error :messages="$errors->get('reason')" class="mt-2" />
            </x-slot>
            <x-danger-button type="button" wire:click="annul" class="w-full justify-center sm:ml-3 sm:w-auto">
                {{ __('Anular registro') }}
            </x-danger-button>
        </x-confirm-modal>
    @endcan
</div>
