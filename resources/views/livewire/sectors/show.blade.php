<div>
    <x-ui.page-header :title="__('Detalhes do Setor').': '.$sector->name">
        <x-slot name="actions">
            <x-secondary-button href="javascript:history.back()">{{ __('Voltar') }}</x-secondary-button>
        </x-slot>
    </x-ui.page-header>

            <!-- Informações do Setor -->
            <div class="mb-6">
                <x-ui.card>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <p class="text-sm text-gray-500 uppercase font-bold">{{ __('Código') }}</p>
                            <p class="text-lg">{{ $sector->code ?: 'N/A' }}</p>
                        </div>
                        <div class="md:col-span-2">
                            <p class="text-sm text-gray-500 uppercase font-bold">{{ __('Descrição') }}</p>
                            <p class="text-lg">{{ $sector->description ?: __('Sem descrição.') }}</p>
                        </div>
                    </div>
                </x-ui.card>
            </div>


            <!-- Listagem de Usuários e Ativos -->
            <x-ui.card>
                    <h3 class="text-lg font-medium mb-4">{{ __('Militares e Equipamentos') }}</h3>

                    <div class="space-y-4" x-data="{ activeUser: null }">
                        @forelse($usersData as $data)
                            @php
                                $user = $data['user'];
                                $sectorAssets = $data['sectorAssets'];
                                $custodyAssets = $data['custodyAssets'];
                                $totalItems = $sectorAssets->count() + $custodyAssets->count();
                            @endphp
                            <div class="border rounded-lg overflow-hidden border-gray-200" wire:key="user-{{ $user->id }}">
                                <!-- Cabeçalho do Usuário -->
                                <div 
                                    @click="activeUser = (activeUser === {{ $user->id }} ? null : {{ $user->id }})"
                                    class="bg-gray-50 p-4 flex justify-between items-center cursor-pointer hover:bg-gray-100 transition-colors"
                                >
                                    <div class="flex items-center space-x-3">
                                        <div class="flex-shrink-0 w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center text-fab-blue font-bold uppercase">
                                            {{ substr($user->rank ?: 'M', 0, 2) }}
                                        </div>
                                        <div>
                                            <div class="flex items-center">
                                                <p role="button" tabindex="0" x-on:keydown.enter.self="$el.click()" x-on:keydown.space.self.prevent="$el.click()" class="rounded-md font-bold text-gray-900" x-bind:aria-expanded="activeUser === {{ $user->id }}">{{ $user->rank }} {{ $user->name }}</p> <x-ui.demo-badge :record="$user" />
                                                @can('users.manage')
                                                    <x-ui.icon-button label="Ver Perfil Completo" :href="route('admin.users.show', $user)" class="ml-1" x-on:click.stop="" wire:navigate>
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                                        </svg>
                                                    </x-ui.icon-button>
                                                @endcan
                                            </div>
                                            <p class="text-xs text-gray-500">ID: {{ $user->military_id ?? 'N/A' }} | {{ $totalItems }} {{ __('item(ns)') }}</p>
                                        </div>
                                    </div>
                                    <div>
                                        <svg 
                                            class="w-5 h-5 text-gray-400 transform transition-transform duration-200" 
                                            :class="{ 'rotate-180': activeUser === {{ $user->id }} }" 
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </div>
                                </div>

                                <!-- Conteúdo (Separado) -->
                                <div x-show="activeUser === {{ $user->id }}" x-collapse style="display: none;">
                                    <div class="p-4 bg-white grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <!-- Ativos de Setor -->
                                        <div>
                                            <h4 class="text-xs font-bold text-fab-blue uppercase tracking-widest mb-2 border-b pb-1">
                                                {{ __('Ativos do Setor') }}
                                            </h4>
                                            @if($sectorAssets->count() > 0)
                                                @include('livewire.sectors.partials.asset-table', ['assets' => $sectorAssets])
                                            @else
                                                <p class="text-xs text-gray-400 italic py-2">{{ __('Nenhum ativo de setor.') }}</p>
                                            @endif
                                        </div>

                                        <!-- Itens sob Cautela -->
                                        <div>
                                            <h4 class="text-xs font-bold text-orange-700 uppercase tracking-widest mb-2 border-b pb-1">
                                                {{ __('Itens sob Cautela') }}
                                            </h4>
                                            @if($custodyAssets->count() > 0)
                                                @include('livewire.sectors.partials.asset-table', ['assets' => $custodyAssets, 'isCustody' => true])
                                            @else
                                                <p class="text-xs text-gray-400 italic py-2">{{ __('Nenhuma cautela ativa.') }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center py-8 border-2 border-dashed border-gray-200 rounded-lg">
                                <p class="text-gray-400">{{ __('Não há militares ativos vinculados a este setor.') }}</p>
                            </div>
                        @endforelse
                    </div>
            </x-ui.card>
</div>
