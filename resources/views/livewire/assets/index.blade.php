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

    @error('asset')
        <x-ui.alert type="error" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <x-ui.card>
        <div class="mb-6 flex flex-wrap items-center gap-4">
            <x-text-input wire:model.live.debounce.300ms="search" type="text" placeholder="Buscar ativos..." class="w-full md:flex-1" />
            <x-select wire:model.live="modified" id="modified" aria-label="Filtrar por modificação" class="w-full md:w-auto">
                <option value="">{{ __('Todos os ativos') }}</option>
                <option value="1">{{ __('Somente modificados') }}</option>
            </x-select>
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
                        @can('delete', $asset)
                            <x-ui.icon-button label="Excluir" danger wire:click="confirmDelete({{ $asset->id }})">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </x-ui.icon-button>
                        @endcan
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

    <!-- Modal de Confirmação -->
    <x-confirm-modal
        id="delete-modal"
        title="Excluir Ativo"
        message="Tem certeza que deseja excluir este ativo? Esta ação não pode ser desfeita."
        confirmText="Excluir"
        cancelText="Cancelar"
        confirmColor="red"
    >
        <x-danger-button type="button" wire:click="delete" class="w-full justify-center sm:ml-3 sm:w-auto">
            Excluir
        </x-danger-button>
    </x-confirm-modal>
</div>
