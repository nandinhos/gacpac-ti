<div>
    <x-ui.page-header :title="__('Detalhes da Cautela')" />

    @if(session()->has('message'))
        <x-ui.alert type="success" class="mb-6">{{ session('message') }}</x-ui.alert>
    @endif

    <x-ui.card>
        <!-- Status Header -->
        <div class="mb-6 flex flex-wrap justify-between items-center gap-4">
            <h3 class="text-lg font-bold text-gray-900">
                {{ $cautela_number }}
                @if($checkin_date)
                    <x-ui.badge class="ml-2">{{ __('BAIXADA') }} - {{ $checkin_date }}</x-ui.badge>
                @else
                    <x-ui.badge color="green" class="ml-2">{{ __('ABERTA') }}</x-ui.badge>
                @endif
            </h3>

            <x-input-error :messages="$errors->get('custody')" />
            @if(!$checkin_date)
                <x-primary-button type="button" wire:click="confirmClose">
                    {{ __('Baixar Cautela (Check-in)') }}
                </x-primary-button>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <x-input-label :value="__('Usuário Militar')" />
                <div class="text-gray-900 font-medium mt-1">{{ $user_name }}</div>
            </div>

            <div>
                <x-input-label :value="__('Data de Saída')" />
                <div class="text-gray-900 font-medium mt-1">{{ $checkout_date }}</div>
            </div>
        </div>

        <!-- Assets List -->
        <div class="border-t pt-4">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-medium text-gray-900">{{ $checkin_date ? __('Itens da cautela') : __('Itens com o militar') }} ({{ $assets->count() }})</h3>
            </div>

            @if(!$checkin_date)
                <div class="mb-6 bg-gray-50 p-4 rounded-md border text-sm">
                    <h4 class="font-medium text-gray-700 mb-2">{{ __('Adicionar Ativo') }}</h4>
                    <div class="relative">
                        <x-text-input wire:model.live.debounce.300ms="searchAsset" placeholder="Buscar para adicionar..." class="w-full" />

                        @if(strlen($searchAsset) > 2)
                            <div class="absolute z-10 w-full bg-white border border-gray-300 mt-1 rounded-md shadow-lg max-h-60 overflow-y-auto">
                                @forelse($availableAssets as $avail)
                                    <x-secondary-button wire:key="avail-{{ $avail->id }}" wire:click="confirmAdd({{ $avail->id }})" class="w-full justify-between gap-4 text-left !normal-case !tracking-normal !border-0 !shadow-none">
                                        <span>
                                            <span class="block text-sm font-medium text-gray-900">{{ $avail->name }}</span>
                                            @if($avail->patrimony_number)<span class="block text-xs font-normal text-gray-500">BMP (patrimônio): {{ $avail->patrimony_number }}</span>@endif
                                        </span>
                                        <span class="text-fab-blue">{{ __('Adicionar') }}</span>
                                    </x-secondary-button>
                                @empty
                                    <div class="px-4 py-2 text-gray-500 text-xs">{{ __('Nenhum ativo disponível encontrado. Item já devolvido desta cautela só volta em uma cautela nova.') }}</div>
                                @endforelse
                            </div>
                        @endif
                    </div>
                    <x-input-error :messages="[...$errors->get('searchAsset'), ...$errors->get('assetIds')]" class="mt-2" />
                </div>
            @endif

            <x-ui.table>
                <x-slot name="head">
                    <x-ui.th>{{ __('Nome') }}</x-ui.th>
                    <x-ui.th>{{ __('QR Code') }}</x-ui.th>
                    <x-ui.th>{{ __('BMP (patrimônio)') }}</x-ui.th>
                    @if(!$checkin_date)
                        <x-ui.th align="right">{{ __('Ação') }}</x-ui.th>
                    @endif
                </x-slot>

                @forelse($assets as $asset)
                    <tr wire:key="asset-{{ $asset->id }}">
                        <x-ui.td label="Nome"><span class="font-medium text-gray-900">{{ $asset->name }}</span> <x-ui.demo-badge :record="$asset" />@include('livewire.custody.partials.item-history')</x-ui.td>
                        <x-ui.td label="QR Code">{{ $asset->qr_code }}</x-ui.td>
                        <x-ui.td label="BMP (patrimônio)">{{ $asset->patrimony_number }}</x-ui.td>
                        @if(!$checkin_date)
                            <x-ui.td actions>
                                <x-secondary-button type="button" wire:click="confirmReturn({{ $asset->id }})">{{ __('Devolver') }}</x-secondary-button>
                            </x-ui.td>
                        @endif
                    </tr>
                @empty
                    <x-ui.empty-row :colspan="$checkin_date ? 3 : 4" message="Nenhum ativo nesta cautela atualmente." />
                @endforelse
            </x-ui.table>
            @include('livewire.custody.partials.returned-items')
        </div>

        <!-- Notes -->
        @if($notes)
        <div class="border-t pt-4 mt-6">
            <x-input-label :value="__('Observações')" />
            <div class="mt-1 text-gray-700 bg-gray-50 p-3 rounded-md">{{ $notes }}</div>
        </div>
        @endif

        <div class="mt-6 flex items-center justify-end">
            <x-secondary-button href="javascript:history.back()">{{ __('Voltar') }}</x-secondary-button>
        </div>
    </x-ui.card>

    <x-confirm-modal id="close-modal" title="Baixar Cautela" message="Todos os itens que ainda estão com o militar voltam a ficar DISPONÍVEIS. Para receber só um deles, use Devolver no item." confirmColor="green">
        <x-slot name="body">
            @if($item)
                <p class="text-sm font-medium text-gray-700">{{ $item->name }} ({{ $item->qr_code }})</p>
            @endif
            <x-input-label for="close_reason" :value="__('Justificativa')" class="mt-3 mb-2" />
            <x-textarea id="close_reason" wire:model="reason" class="w-full" placeholder="Ex: Fim de uso, transferência de setor..." />
            <x-input-error :messages="[...$errors->get('reason'), ...$errors->get('assetIds'), ...$errors->get('custody')]" class="mt-2" />
        </x-slot>
        <x-primary-button type="button" wire:click="closeCustody" class="w-full justify-center sm:ml-3 sm:w-auto">Confirmar</x-primary-button>
    </x-confirm-modal>

    <x-confirm-modal id="return-item" title="Devolver item" :message="$assets->count() > 1 ? 'Só este item volta a ficar disponível. Os outros continuam com o militar, na mesma cautela.' : 'Este é o último item com o militar: ao devolvê-lo, a cautela será baixada.'" confirmColor="green">
        <x-slot name="body">
            @if($item)
                <p class="text-sm font-medium text-gray-700">{{ $item->name }} ({{ $item->qr_code }})</p>
            @endif
            <x-input-label for="return_reason" :value="__('Justificativa')" class="mt-3 mb-2" />
            <x-textarea id="return_reason" wire:model="reason" class="w-full" placeholder="Ex: Item entregue por engano, substituição..." />
            <x-input-error :messages="[...$errors->get('reason'), ...$errors->get('assetIds'), ...$errors->get('custody')]" class="mt-2" />
        </x-slot>
        <x-primary-button type="button" wire:click="returnAsset" wire:loading.attr="disabled" class="w-full justify-center sm:ml-3 sm:w-auto">{{ __('Confirmar devolução') }}</x-primary-button>
    </x-confirm-modal>

    <x-confirm-modal id="add-item" title="Incluir item na cautela" message="O item passa para o militar. O termo já assinado não o inclui: imprima de novo e colha a assinatura." confirmColor="green">
        <x-slot name="body">
            @if($item)
                <p class="text-sm font-medium text-gray-700">{{ $item->name }} ({{ $item->qr_code }})</p>
            @endif
            <x-input-label for="add_reason" :value="__('Justificativa')" class="mt-3 mb-2" />
            <x-textarea id="add_reason" wire:model="reason" class="w-full" placeholder="Ex: Item entregue e não relacionado na emissão..." />
            <x-input-error :messages="[...$errors->get('reason'), ...$errors->get('assetIds'), ...$errors->get('custody')]" class="mt-2" />
        </x-slot>
        <x-primary-button type="button" wire:click="addAsset" wire:loading.attr="disabled" class="w-full justify-center sm:ml-3 sm:w-auto">{{ __('Incluir item') }}</x-primary-button>
    </x-confirm-modal>
</div>
