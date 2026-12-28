<div>
    <x-ui.page-header :title="__('Setores')">
        @can('create', \App\Models\Sector::class)
            <x-slot name="actions">
                <x-primary-button :href="route('sectors.create')">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    {{ __('Criar Setor') }}
                </x-primary-button>
            </x-slot>
        @endcan
    </x-ui.page-header>

    <x-ui.card>
        <div class="mb-6 flex flex-wrap items-center gap-4">
            <x-text-input wire:model.live.debounce.300ms="search" type="text" placeholder="Buscar setores..." class="w-full md:w-1/3" />
        </div>

        <x-ui.table x-data="{ activeSector: null }">
            <x-slot name="head">
                <x-ui.th sort="name">{{ __('Nome') }}</x-ui.th>
                <x-ui.th sort="users_count" align="center">{{ __('Militares') }}</x-ui.th>
                <x-ui.th>{{ __('Descrição') }}</x-ui.th>
                <x-ui.th sort="is_active">{{ __('Status') }}</x-ui.th>
                <x-ui.th align="right"><span class="sr-only">{{ __('Ações') }}</span></x-ui.th>
            </x-slot>

            @forelse ($sectors as $sector)
                <tr wire:key="sector-{{ $sector->id }}" class="cursor-pointer hover:bg-gray-50" x-on:click="activeSector = (activeSector === {{ $sector->id }} ? null : {{ $sector->id }})" x-bind:aria-expanded="activeSector === {{ $sector->id }}">
                    <x-ui.td label="Nome">
                        {{-- O clique sobe até a linha; isto existe para o teclado alcançar --}}
                        <div role="button" tabindex="0" x-on:keydown.enter.self="$el.click()" x-on:keydown.space.self.prevent="$el.click()" class="flex items-center rounded-md" x-bind:aria-expanded="activeSector === {{ $sector->id }}">
                            <svg class="w-4 h-4 mr-2 shrink-0 text-gray-400 transition-transform" x-bind:class="{ 'rotate-90': activeSector === {{ $sector->id }} }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                            <span class="font-medium text-gray-900">{{ $sector->name }}</span> <x-ui.demo-badge :record="$sector" />
                        </div>
                    </x-ui.td>
                    <x-ui.td label="Militares" align="center">
                        <x-ui.badge color="blue">{{ $sector->users_count }}</x-ui.badge>
                    </x-ui.td>
                    <x-ui.td label="Descrição">
                        <div class="text-xs md:truncate md:max-w-xs">{{ $sector->description }}</div>
                    </x-ui.td>
                    <x-ui.td label="Status">
                        <x-ui.badge :color="$sector->is_active ? 'green' : 'red'">{{ $sector->is_active ? 'Ativo' : 'Inativo' }}</x-ui.badge>
                    </x-ui.td>
                    <x-ui.td actions x-on:click.stop="">
                        <x-ui.icon-button label="Ver Detalhes do Setor" :href="route('sectors.show', $sector)" wire:navigate>
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                        </x-ui.icon-button>
                        @can('update', $sector)
                            <x-ui.icon-button label="Editar" :href="route('sectors.edit', $sector)" wire:navigate>
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </x-ui.icon-button>
                        @endcan
                        @can('delete', $sector)
                            <x-ui.icon-button label="Excluir" danger wire:click="confirmDelete({{ $sector->id }})">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </x-ui.icon-button>
                        @endcan
                    </x-ui.td>
                </tr>
                {{-- Linha expansível (militares): no celular o CSS a emenda no cartão do setor acima --}}
                <tr wire:key="sector-{{ $sector->id }}-efetivo" data-expand x-show="activeSector === {{ $sector->id }}" style="display: none;" class="bg-gray-50/50">
                    <td colspan="5" class="px-4 py-4 md:px-12">
                        <div class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center">
                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            {{ __('Efetivo do Setor') }}
                        </div>
                        @if($sector->users->count() > 0)
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                                @foreach($sector->users as $user)
                                    <a @can('users.manage') href="{{ route('admin.users.show', $user) }}" wire:navigate @endcan class="flex items-center p-2 rounded-md hover:bg-white hover:shadow-sm border border-transparent hover:border-gray-200 transition-all group/user">
                                        <div class="w-8 h-8 shrink-0 bg-blue-100 rounded-full flex items-center justify-center text-fab-blue text-xs font-bold uppercase mr-2 group-hover/user:bg-fab-blue group-hover/user:text-white transition-colors">
                                            {{ substr($user->rank ?: 'M', 0, 2) }}
                                        </div>
                                        <div class="text-xs text-gray-700 font-medium truncate">{{ $user->rank }} {{ $user->name }}</div> <x-ui.demo-badge :record="$user" />
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-gray-400 italic">{{ __('Não há militares ativos vinculados a este setor.') }}</p>
                        @endif
                    </td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="5" :message="__('Nenhum setor encontrado.')" />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $sectors->links() }}
        </div>
    </x-ui.card>

    <!-- Modal de Confirmação -->
    <x-confirm-modal
        id="delete-modal"
        title="Excluir Setor"
        message="Tem certeza que deseja excluir este setor? Esta ação não pode ser desfeita."
        confirmText="Excluir"
        cancelText="Cancelar"
        confirmColor="red"
    >
        <x-danger-button type="button" wire:click="delete" class="w-full justify-center sm:ml-3 sm:w-auto">
            Excluir
        </x-danger-button>
    </x-confirm-modal>
</div>
