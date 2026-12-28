<div>
    <x-ui.page-header :title="__('Cautelas')">
        @can('create', \App\Models\CustodyLog::class)
            <x-slot name="actions">
                <x-primary-button :href="route('custody.create')">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                    {{ __('Nova Cautela') }}
                </x-primary-button>
            </x-slot>
        @endcan
    </x-ui.page-header>

    <x-input-error :messages="$errors->get('custody')" class="mb-4" />

    <x-ui.card>
        <div class="mb-6 flex flex-wrap items-center gap-4">
            <x-text-input wire:model.live.debounce.300ms="search" type="text" placeholder="Buscar por número, usuário ou ID militar..." class="w-full md:w-auto md:flex-1" />
            <x-select wire:model.live="status" aria-label="Filtrar por status" class="w-full md:w-48">
                <option value="">{{ __('Todos Status') }}</option>
                <option value="open">{{ __('Aberta') }}</option>
                <option value="closed">{{ __('Baixada') }}</option>
            </x-select>
        </div>

        <x-ui.table>
            <x-slot name="head">
                <x-ui.th sort="cautela_number">{{ __('Número') }}</x-ui.th>
                <x-ui.th sort="user_name">{{ __('Usuário') }}</x-ui.th>
                <x-ui.th sort="assets_count">{{ __('Itens') }}</x-ui.th>
                <x-ui.th sort="checkout_date">{{ __('Período') }}</x-ui.th>
                <x-ui.th sort="checkin_date">{{ __('Status') }}</x-ui.th>
                <x-ui.th align="right">{{ __('Ações') }}</x-ui.th>
            </x-slot>

            @forelse ($custodyLogs as $log)
                <tr wire:key="custody-{{ $log->id }}">
                    <x-ui.td label="Número">
                        <span class="font-medium text-gray-900">{{ $log->cautela_number }}</span> <x-ui.demo-badge :record="$log" />
                    </x-ui.td>
                    <x-ui.td label="Usuário">
                        <div class="font-medium text-gray-900">{{ $log->user->name ?? 'N/A' }}</div>
                        <div class="text-xs">{{ $log->user->rank ?? '' }}</div>
                    </x-ui.td>
                    <x-ui.td label="Itens">
                        <div>{{ $log->assets_count }} {{ $log->assets_count === 1 ? 'item' : 'itens' }}</div>
                        <div class="text-xs text-gray-400 truncate max-w-xs">{{ $log->listedAssets()->pluck('name')->join(', ') }}</div>
                        @if($returned = $log->returnedAssets()->count())
                            <div class="text-xs text-gray-600">{{ $returned }} já {{ $returned === 1 ? 'devolvido' : 'devolvidos' }}</div>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Período">
                        <div class="text-gray-900">{{ $log->checkout_date ? $log->checkout_date->format('d/m/Y') : '-' }}</div>
                        @if($log->checkin_date)
                            <div class="text-xs">Dev: {{ $log->checkin_date->format('d/m/Y') }}</div>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Status">
                        <x-ui.badge :color="$log->checkin_date ? 'gray' : 'green'">{{ __($log->status) }}</x-ui.badge>
                        @if($log->signed_term_url)
                            <span title="Documento assinado" class="inline-block align-middle text-fab-blue">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                            </span>
                        @endif
                    </x-ui.td>
                    <x-ui.td actions>
                        <x-ui.icon-button label="Detalhes" :href="route('custody.show', $log)" wire:navigate>
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                        </x-ui.icon-button>
                        <x-ui.icon-button label="Imprimir" :href="route('custody.print', $log)" target="_blank">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                        </x-ui.icon-button>
                        @if(! $log->hasHistory() && auth()->user()->can('delete', $log))
                            <x-ui.icon-button label="Excluir" danger wire:click="confirmDelete({{ $log->id }})">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                            </x-ui.icon-button>
                        @endif
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="6" message="Nenhuma cautela encontrada." />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $custodyLogs->links() }}
        </div>
    </x-ui.card>

    <x-confirm-modal id="delete-modal" title="Excluir Cautela" message="Tem certeza? Isso fará com que os ativos voltem para o status DISPONÍVEL.">
        <x-danger-button type="button" wire:click="delete" class="w-full justify-center sm:ml-3 sm:w-auto">Excluir</x-danger-button>
    </x-confirm-modal>
</div>
