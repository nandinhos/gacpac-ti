<div>
    <x-ui.page-header :title="__('Descarregar ativo')" :subtitle="$asset->name.' · '.$asset->qr_code.($asset->patrimony_number ? ' · BMP: '.$asset->patrimony_number : '')">
        <x-slot name="actions">
            <x-secondary-button :href="route('assets.edit', $asset)">{{ __('Voltar') }}</x-secondary-button>
        </x-slot>
    </x-ui.page-header>

    <x-ui.card>
        @if($openCustody)
            <x-ui.alert type="warning">
                {{ __('Este ativo está em uma cautela aberta. Registre a devolução dele antes de descarregar.') }}
                @can('view', $openCustody)
                    <a href="{{ route('custody.show', $openCustody) }}" class="font-medium underline">{{ __('Abrir a cautela nº') }} {{ $openCustody->cautela_number }}</a>
                @endcan
            </x-ui.alert>
        @else
            <form wire:submit="save" class="space-y-6">
                <x-ui.alert type="warning">
                    {{ __('A descarga tira o ativo da carga e não tem volta: ele não pode mais ser entregue, inventariado nem receber manutenção. O histórico e o documento ficam guardados.') }}
                </x-ui.alert>

                <x-input-error :messages="$errors->get('asset')" />

                <div>
                    <x-input-label for="reason" :value="__('Motivo')" />
                    <x-select wire:model="reason" id="reason" class="block mt-1 w-full">
                        <option value="">{{ __('Escolha o motivo') }}</option>
                        @foreach($reasons as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                    <p class="mt-2 text-sm text-gray-500">{{ __('No cadastro indevido, o BMP e o número de série ficam livres para o cadastro certo. Os números antigos continuam no histórico deste ativo.') }}</p>
                    <x-input-error :messages="$errors->get('reason')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="justification" :value="__('Justificativa (mínimo de 10 caracteres)')" />
                    <x-textarea wire:model="justification" id="justification" class="block mt-1 w-full" />
                    <x-input-error :messages="$errors->get('justification')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="document" :value="__('Documento comprobatório (PDF, JPG ou PNG, até 10 MB)')" />
                    <input wire:model="document" id="document" type="file" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full text-sm text-gray-700" />
                    <p wire:loading wire:target="document" class="mt-2 text-sm text-gray-500">{{ __('Enviando o arquivo...') }}</p>
                    <x-input-error :messages="$errors->get('document')" class="mt-2" />
                </div>

                @if($asset->is_modified)
                    <div>
                        <p class="text-sm font-medium text-gray-700">{{ __('Ativo modificado: confira as peças antes de descarregar.') }}</p>
                        <ul class="mt-2 list-disc pl-5 text-sm text-gray-700 space-y-1 break-words">
                            @foreach($partsToCheck as $part)
                                <li>{{ $part }}</li>
                            @endforeach
                        </ul>
                        <label for="upgrade_parts_checked" class="mt-4 flex items-start gap-2 text-sm text-gray-900">
                            <input wire:model="upgrade_parts_checked" id="upgrade_parts_checked" type="checkbox" class="mt-0.5 rounded border-gray-300 text-fab-blue focus:ring-fab-blue">
                            <span>{{ __('Conferi as peças listadas') }}</span>
                        </label>
                        <x-input-error :messages="$errors->get('upgrade_parts_checked')" class="mt-2" />
                    </div>
                @endif

                <div class="flex items-center justify-end gap-4 pt-4 border-t">
                    <x-secondary-button :href="route('assets.edit', $asset)">{{ __('Cancelar') }}</x-secondary-button>
                    <x-danger-button wire:loading.attr="disabled" wire:target="document, save">{{ __('Registrar descarga') }}</x-danger-button>
                </div>
            </form>
        @endif
    </x-ui.card>
</div>
