<div>
    <x-ui.page-header :title="__('Novo Ativo')" />

            <x-ui.card>
                <form wire:submit="save" class="space-y-6">
                        <!-- Basic Info -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="name" :value="__('Nome do Ativo / Descrição')" />
                                <x-text-input wire:model="name" id="name" class="block mt-1 w-full" type="text" required autofocus />
                                <x-input-error :messages="$errors->get('name')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="qr_code" :value="__('Código QR')" />
                                <div class="flex gap-2">
                                    <x-text-input wire:model="qr_code" id="qr_code" class="block mt-1 w-full bg-gray-50" type="text" readonly />
                                    <x-secondary-button wire:click="generateQrCode" class="mt-1">
                                        {{ __('Gerar') }}
                                    </x-secondary-button>
                                </div>
                                <x-input-error :messages="$errors->get('qr_code')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="brand" :value="__('Marca')" />
                                <x-text-input wire:model="brand" id="brand" class="block mt-1 w-full" type="text" />
                                <x-input-error :messages="$errors->get('brand')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="model" :value="__('Modelo')" />
                                <x-text-input wire:model="model" id="model" class="block mt-1 w-full" type="text" />
                                <x-input-error :messages="$errors->get('model')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Identification -->
                        <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="serial_number" :value="__('Número de Série')" />
                                <x-text-input wire:model="serial_number" id="serial_number" class="block mt-1 w-full" type="text" />
                                <x-input-error :messages="$errors->get('serial_number')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="patrimony_number" :value="__('BMP (patrimônio)')" />
                                <x-text-input wire:model="patrimony_number" id="patrimony_number" class="block mt-1 w-full" type="text" />
                                <x-input-error :messages="$errors->get('patrimony_number')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Classification & Status -->
                        <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="category_id" :value="__('Categoria')" />
                                <x-select wire:model="category_id" id="category_id" class="block mt-1 w-full" required>
                                    <option value="">{{ __('Selecione uma Categoria') }}</option>
                                    @foreach($categories as $categoryOption)
                                        <option value="{{ $categoryOption->id }}">{{ $categoryOption->name }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('category_id')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="type" :value="__('Tipo')" />
                                <x-select wire:model.live="type" id="type" class="block mt-1 w-full">
                                    @foreach($types as $typeOption)
                                        <option value="{{ $typeOption }}">{{ $typeOption }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('type')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="status" :value="__('Status')" />
                                <x-select wire:model="status" id="status" class="block mt-1 w-full">
                                    @foreach($statuses as $statusOption)
                                        <option value="{{ $statusOption->value }}">{{ $statusOption->label() }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('status')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="condition" :value="__('Condição')" />
                                <x-select wire:model="condition" id="condition" class="block mt-1 w-full">
                                    @foreach($conditions as $conditionOption)
                                        <option value="{{ $conditionOption }}">{{ $conditionOption }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('condition')" class="mt-2" />
                            </div>
                        </div>

                        @if($isComputer)
                            <fieldset class="rounded-md border border-gray-200 p-4">
                                <legend class="px-2 text-sm font-semibold text-fab-blue">{{ __('Configuração de fábrica (opcional)') }}</legend>
                                <p class="mb-4 text-sm text-gray-500">{{ __('Como o computador veio. O que não for conhecido fica em branco.') }}</p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    @foreach($components as $item)
                                        <div wire:key="factory-{{ $item->value }}">
                                            <x-input-label for="factory_{{ $item->value }}" :value="$item->label()" />
                                            <x-text-input wire:model="factory.{{ $item->value }}" id="factory_{{ $item->value }}" class="block mt-1 w-full" type="text" />
                                            <x-input-error :messages="$errors->get('factory.'.$item->value)" class="mt-2" />
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif

                        <!-- Location -->
                        <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="sector_id" :value="__('Setor')" />
                                <x-select wire:model="sector_id" id="sector_id" class="block mt-1 w-full">
                                    <option value="">{{ __('Selecione um Setor') }}</option>
                                    @foreach($sectors as $sector)
                                        <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('sector_id')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="location" :value="__('Localização Específica (Sala/Mesa)')" />
                                <x-text-input wire:model="location" id="location" class="block mt-1 w-full" type="text" placeholder="Ex: Sala 101, Mesa 3" />
                                <x-input-error :messages="$errors->get('location')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Financial & Notes -->
                        <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <x-input-label for="acquisition_date" :value="__('Data de Aquisição')" />
                                <x-text-input wire:model="acquisition_date" id="acquisition_date" class="block mt-1 w-full" type="date" />
                                <x-input-error :messages="$errors->get('acquisition_date')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="warranty_expiry" :value="__('Expiração da Garantia')" />
                                <x-text-input wire:model="warranty_expiry" id="warranty_expiry" class="block mt-1 w-full" type="date" />
                                <x-input-error :messages="$errors->get('warranty_expiry')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="purchase_value" :value="__('Valor de Compra (R$)' )" />
                                <x-text-input wire:model="purchase_value" id="purchase_value" class="block mt-1 w-full" type="number" step="0.01" />
                                <x-input-error :messages="$errors->get('purchase_value')" class="mt-2" />
                            </div>

                            <div class="md:col-span-2">
                                <x-input-label for="notes" :value="__('Observações')" />
                                <x-textarea wire:model="notes" id="notes" rows="3" class="block mt-1 w-full" />
                                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-4 pt-4 border-t">
                            <x-secondary-button :href="route('assets.index')">{{ __('Cancelar') }}</x-secondary-button>
                            <x-primary-button>{{ __('Salvar') }}</x-primary-button>
                        </div>
                    </form>
            </x-ui.card>
</div>
