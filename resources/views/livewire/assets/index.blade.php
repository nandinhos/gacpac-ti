<div>
    <x-ui.page-header :title="__('Ativos')">
        @can('create', \App\Models\Asset::class)
            <x-slot name="actions">
                <x-primary-button :href="route('assets.create')">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    {{ __('Novo Ativo') }}
                </x-primary-button>
            </x-slot>
        @endcan
    </x-ui.page-header>

    <x-ui.card>
        <div class="mb-6 flex flex-wrap items-center gap-4">
            <x-text-input wire:model.live.debounce.300ms="search" type="text" placeholder="Buscar ativos..." class="w-full md:flex-1" />
            <x-select wire:model.live="status" id="status" aria-label="Filtrar por status" class="w-full md:w-auto">
                <option value="">{{ __('Na carga') }}</option>
                <option value="{{ \App\Models\Asset::ANY_STATUS }}">{{ __('Todos, com baixados') }}</option>
                @foreach($statuses as $statusOption)
                    <option value="{{ $statusOption->value }}">{{ $statusOption->label() }}</option>
                @endforeach
            </x-select>
            <x-select wire:model.live="modified" id="modified" aria-label="Filtrar por modificação" class="w-full md:w-auto">
                <option value="">{{ __('Modificados ou não') }}</option>
                <option value="1">{{ __('Somente modificados') }}</option>
            </x-select>
        </div>

        <x-input-error :messages="$errors->get('ids')" class="mb-4" />

        <div class="mb-4 flex flex-wrap items-center gap-3">
            <x-secondary-button wire:click="selectPage({{ $assets->pluck('id') }})">{{ __('Selecionar esta página') }}</x-secondary-button>
            <p role="status" class="text-sm text-gray-600">{{ count($selectedIds) }} {{ __('selecionado(s) para etiqueta') }}</p>
            @if($selectedIds)
                <x-secondary-button wire:click="clearSelection">{{ __('Limpar seleção') }}</x-secondary-button>
                @if(count($selectedIds) <= $maxLabels)
                    <x-primary-button :href="route('assets.labels', ['ids' => implode(',', $selectedIds)])" target="_blank" rel="noopener">{{ __('Imprimir etiquetas') }}</x-primary-button>
                @else
                    <p role="alert" class="text-sm text-red-700">{{ __('Imprima no máximo :max etiquetas por vez.', ['max' => $maxLabels]) }}</p>
                @endif
            @endif
        </div>

        <x-ui.table>
            <x-slot name="head">
                <x-ui.th sort="name">{{ __('Nome/Modelo') }}</x-ui.th>
                <x-ui.th sort="patrimony_number">{{ __('Ident.') }}</x-ui.th>
                <x-ui.th sort="type">{{ __('Tipo') }}</x-ui.th>
                <x-ui.th sort="sector_id">{{ __('Setor') }}</x-ui.th>
                <x-ui.th sort="status">{{ __('Status') }}</x-ui.th>
                <x-ui.th align="right">{{ __('Ações') }}</x-ui.th>
            </x-slot>

            @forelse ($assets as $asset)
                <tr wire:key="asset-{{ $asset->id }}">
                    <x-ui.td label="Nome/Modelo">
                        <div class="flex items-start gap-2">
                            <label class="-m-2 inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center">
                                <input type="checkbox" wire:model.live="selected" value="{{ $asset->id }}" aria-label="Selecionar {{ $asset->name }} para etiqueta"
                                    class="h-5 w-5 rounded border-gray-300 text-fab-blue focus:ring-fab-blue">
                            </label>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-gray-900">{{ $asset->name }}</span> <x-ui.demo-badge :record="$asset" />
                                    @if($asset->is_modified)
                                        <x-ui.badge color="orange" title="Máquina Modificada / Upgrade">Mod</x-ui.badge>
                                    @endif
                                </div>
                                <div class="text-xs">{{ $asset->brand }} {{ $asset->model }}</div>
                                @if($asset->is_modified)
                                    <div class="text-xs">Custo de upgrades: R$ {{ number_format((float) $asset->upgrade_cost, 2, ',', '.') }}</div>
                                @endif
                            </div>
                        </div>
                    </x-ui.td>
                    <x-ui.td label="Ident.">
                        <div class="text-xs">SN: {{ $asset->serial_number ?? 'N/A' }}</div>
                        <div class="text-xs">BMP (patrimônio): {{ $asset->patrimony_number ?? 'N/A' }}</div>
                    </x-ui.td>
                    <x-ui.td label="Tipo">
                        <x-ui.badge color="blue">{{ $asset->type ?? '-' }}</x-ui.badge>
                        <div class="text-xs">{{ $asset->category_name }}</div>
                    </x-ui.td>
                    <x-ui.td label="Setor">{{ $asset->sector->name ?? '-' }}</x-ui.td>
                    <x-ui.td label="Status">
                        <x-ui.badge :status="$asset->status" />
                    </x-ui.td>
                    <x-ui.td actions>
                        @can('view', $asset)
                            <x-ui.icon-button label="Ficha em PDF" :href="route('assets.sheet', $asset)" target="_blank" rel="noopener">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3M17 21H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </x-ui.icon-button>
                        @endcan
                        @can('update', $asset)
                            <x-ui.icon-button label="Editar" :href="route('assets.edit', $asset)" wire:navigate>
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </x-ui.icon-button>
                        @endcan
                        @if($asset->isComputer() && auth()->user()->cannot('update', $asset))
                            <x-ui.icon-button label="Ver configuração" :href="route('assets.edit', ['asset' => $asset, 'tab' => 'configuracao'])" wire:navigate>
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </x-ui.icon-button>
                        @endif
                        @if(! $asset->isDischarged() && auth()->user()->can('delete', $asset))
                            <x-ui.icon-button label="Descarregar" danger :href="route('assets.discharge', $asset)">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-7 3v6m0 0l-3-3m3 3l3-3" />
                                </svg>
                            </x-ui.icon-button>
                        @endif
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="6" :message="__('Nenhum ativo encontrado.')" />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $assets->links() }}
        </div>
    </x-ui.card>
</div>
