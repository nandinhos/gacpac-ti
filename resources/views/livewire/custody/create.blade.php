<div>
    <x-ui.page-header :title="__('Nova Cautela')" />

    @if($previousNumber)
        <x-ui.alert type="info" class="mb-6">
            <p>Dados trazidos da cautela {{ $previousNumber }}. Confira o militar e os itens antes de criar.</p>
            @if($previousAssets->isNotEmpty())
                <p class="mt-1">Selecionados: {{ $previousAssets->implode(', ') }}.</p>
            @endif
            @if($unavailableNames)
                <p class="mt-1">Ficou de fora, por não estar disponível: {{ implode(', ', $unavailableNames) }}.</p>
            @endif
        </x-ui.alert>
    @endif

    <x-ui.card>
        <form wire:submit="save">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- User Selection -->
                <div>
                    <x-input-label for="user_id" :value="__('Usuário Militar')" />
                    <x-select wire:model="user_id" id="user_id" class="block mt-1 w-full">
                        <option value="">{{ __('Selecione um usuário') }}</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->rank }} {{ $user->name }}{{ $user->military_id ? " ({$user->military_id})" : '' }}</option>
                        @endforeach
                    </x-select>
                    <x-input-error :messages="$errors->get('user_id')" class="mt-2" />
                </div>

                <!-- Checkout Date -->
                <div>
                    <x-input-label for="checkout_date" :value="__('Data de Saída')" />
                    <x-text-input wire:model="checkout_date" id="checkout_date" class="block mt-1 w-full" type="date" required />
                    <x-input-error :messages="$errors->get('checkout_date')" class="mt-2" />
                </div>
            </div>

            <!-- Asset Selection -->
            <div class="mt-6 border-t pt-4">
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-lg font-medium text-gray-900">{{ __('Seleção de Ativos') }}</h2>
                    <div class="text-sm text-gray-500">
                        {{ count($selectedAssets) }} {{ count($selectedAssets) === 1 ? 'item' : 'itens' }} {{ __('selecionado(s)') }}
                    </div>
                </div>

                <!-- Search & Filter -->
                <div class="mb-4">
                    <x-text-input wire:model.live.debounce.300ms="searchAsset" placeholder="Buscar ativo por nome, BMP (patrimônio) ou QR code..." class="w-full" />
                </div>

                <!-- Assets Table -->
                <div class="border rounded-md">
                    <x-ui.table scroll="max-h-96">
                        <x-slot name="head">
                            <x-ui.th class="w-10"><span class="sr-only">{{ __('Selecionar') }}</span></x-ui.th>
                            <x-ui.th>{{ __('Ativo') }}</x-ui.th>
                            <x-ui.th>{{ __('BMP (patrimônio)') }}</x-ui.th>
                            <x-ui.th>{{ __('Localização') }}</x-ui.th>
                        </x-slot>

                        @forelse($this->availableAssets as $asset)
                            <tr wire:key="available-{{ $asset->id }}" class="hover:bg-gray-50 cursor-pointer" wire:click="toggleAsset({{ $asset->id }})">
                                <x-ui.td label="Selecionar">
                                    <label x-on:click.stop class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center">
                                        <input type="checkbox" x-on:click.stop wire:model.live="selectedAssets" value="{{ $asset->id }}" aria-label="Selecionar {{ $asset->name }}" class="rounded border-gray-300 text-fab-blue shadow-sm focus:ring-fab-blue">
                                    </label>
                                </x-ui.td>
                                <x-ui.td label="Ativo">
                                    <div class="font-medium text-gray-900">{{ $asset->name }}</div> <x-ui.demo-badge :record="$asset" />
                                    <div class="text-xs">{{ $asset->qr_code }}</div>
                                </x-ui.td>
                                <x-ui.td label="BMP (patrimônio)">{{ $asset->patrimony_number }}</x-ui.td>
                                <x-ui.td label="Localização">{{ $asset->location ?: $asset->sector?->name }}</x-ui.td>
                            </tr>
                        @empty
                            <x-ui.empty-row :colspan="4" message="Nenhum ativo disponível encontrado." />
                        @endforelse
                    </x-ui.table>
                </div>
                <x-input-error :messages="$errors->get('selectedAssets')" class="mt-2" />

                @if(count($selectedAssets) > 0)
                    <div class="mt-2 text-right">
                        <x-secondary-button wire:click="$set('selectedAssets', [])">{{ __('Limpar Seleção') }}</x-secondary-button>
                    </div>
                @endif
            </div>

            <!-- Notes -->
            <div class="mt-6">
                <x-input-label for="notes" :value="__('Observações')" />
                <x-textarea wire:model="notes" id="notes" class="block mt-1 w-full" />
                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
            </div>

            <div class="flex items-center justify-end gap-4 pt-4 border-t">
                <x-secondary-button :href="route('custody.index')">
                    {{ __('Cancelar') }}
                </x-secondary-button>
                <x-primary-button>
                    {{ __('Criar Cautela') }}
                </x-primary-button>
            </div>
        </form>
    </x-ui.card>
</div>
