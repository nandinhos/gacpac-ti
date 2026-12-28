<div>
    <x-ui.page-header :title="__('Inventário')">
        @can('create', \App\Models\InventoryRecord::class)
            <x-slot name="actions">
                <x-primary-button :href="route('inventory.create')">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                    {{ __('Novo Inventário') }}
                </x-primary-button>
            </x-slot>
        @endcan
    </x-ui.page-header>

    <x-ui.card>
        @if (session()->has('message'))
            <x-ui.alert type="info" data-aviso="success" aria-live="off" class="mb-6">{{ session('message') }}</x-ui.alert>
        @endif

        <div class="mb-6 flex flex-wrap items-center gap-4">
            <x-text-input wire:model.live="search" type="text" class="w-full md:w-auto md:flex-1" placeholder="Buscar por comissão..." />
            <x-select wire:model.live="sector_id" aria-label="Filtrar por setor" class="w-full md:w-48">
                <option value="">Todos os Setores</option>
                @foreach($sectors as $sector)
                    <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                @endforeach
            </x-select>
        </div>

        <x-ui.table>
            <x-slot name="head">
                <x-ui.th sort="commission_number">Inventário</x-ui.th>
                <x-ui.th sort="sector_name">Setor</x-ui.th>
                <x-ui.th sort="responsible_user_name">Responsável</x-ui.th>
                <x-ui.th sort="start_date">Início</x-ui.th>
                <x-ui.th sort="status">Status</x-ui.th>
                <x-ui.th align="right">Ações</x-ui.th>
            </x-slot>

            @forelse ($inventories as $inventory)
                <tr wire:key="inventory-{{ $inventory->id }}">
                    <x-ui.td label="Inventário"><span class="font-bold text-gray-900">{{ $inventory->commission_number }}</span> <x-ui.demo-badge :record="$inventory" /></x-ui.td>
                    <x-ui.td label="Setor">
                        <div class="text-gray-900">{{ $inventory->sector->name ?? 'Geral (Todos)' }}</div>
                        @if($inventory->is_commission)
                            <x-ui.badge color="purple" class="mt-1">{{ __('Comissão') }}</x-ui.badge>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Responsável">{{ $inventory->responsibleUser->name ?? 'Não atribuído' }}</x-ui.td>
                    <x-ui.td label="Início">{{ $inventory->start_date->format('d/m/Y') }}</x-ui.td>
                    <x-ui.td label="Status">
                        <x-ui.badge :color="['Concluído' => 'green', 'Reaberto' => 'yellow'][$inventory->status] ?? 'blue'">{{ $inventory->status }}</x-ui.badge>
                    </x-ui.td>
                    <x-ui.td actions>
                        <x-ui.icon-button label="Ver Detalhes" :href="route('inventory.show', $inventory)">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                        </x-ui.icon-button>
                        @if($inventory->status === 'Concluído')
                            @can('inventory.approve')
                                <x-ui.icon-button label="Reabrir" wire:click="openReopenModal({{ $inventory->id }})">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                </x-ui.icon-button>
                            @endcan
                        @else
                            @can('delete', $inventory)
                                <x-ui.icon-button label="Excluir" danger wire:click="confirmDelete({{ $inventory->id }})">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </x-ui.icon-button>
                            @endcan
                        @endif
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="6" message="Nenhum inventário encontrado." />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $inventories->links() }}
        </div>
    </x-ui.card>

    <x-confirm-modal id="delete-modal" title="Excluir Inventário" message="Tem certeza que deseja excluir este inventário?">
        <x-danger-button type="button" wire:click="delete({{ (int) $confirmingDelete }})" class="w-full justify-center sm:ml-3 sm:w-auto">Excluir</x-danger-button>
    </x-confirm-modal>

    <x-confirm-modal id="reopen-modal" title="Reabrir Inventário" message="Por favor, informe uma justificativa para reabrir este inventário.">
        <x-slot name="body">
            <x-input-label for="justification" value="{{ __('Justificativa') }}" class="sr-only" />
            <x-textarea wire:model="reopenJustification" id="justification" class="w-full" placeholder="{{ __('Motivo da reabertura...') }}" />
            <x-input-error :messages="$errors->get('reopenJustification')" class="mt-2" />
        </x-slot>
        <x-primary-button type="button" wire:click="confirmReopen" class="w-full justify-center sm:ml-3 sm:w-auto">{{ __('Confirmar Reabertura') }}</x-primary-button>
    </x-confirm-modal>
</div>
