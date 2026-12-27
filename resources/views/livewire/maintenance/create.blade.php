<div>
    <x-ui.page-header :title="__('Registrar Manutenção')" :subtitle="'Ativo: '.$asset->name.' ('.$asset->qr_code.')'" />

            <x-ui.card>
                <form wire:submit="save" class="space-y-6">
                        <x-input-error :messages="$errors->get('asset')" />
                        <!-- Tipo e Data -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="type" :value="__('Tipo de Manutenção')" />
                                <x-select wire:model="type" id="type" class="block mt-1 w-full" required>
                                    @foreach(\App\Enums\MaintenanceType::cases() as $option)
                                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('type')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="date" :value="__('Data da Manutenção')" />
                                <x-text-input wire:model.live="date" id="date" class="block mt-1 w-full" type="date" required />
                                <x-input-error :messages="$errors->get('date')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Descrição -->
                        <div>
                            <x-input-label for="description" :value="__('Descrição do Serviço')" />
                            <x-textarea wire:model="description" id="description" rows="3" required placeholder="Descreva o serviço realizado..." class="block mt-1 w-full" />
                            <x-input-error :messages="$errors->get('description')" class="mt-2" />
                        </div>

                        <!-- Responsável e Destino (Setor) -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="performed_by" :value="__('Realizado por')" />
                                <x-text-input wire:model="performed_by" id="performed_by" class="block mt-1 w-full" type="text" required placeholder="Nome do técnico ou empresa" />
                                <x-input-error :messages="$errors->get('performed_by')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="sector_id" :value="__('Encaminhar para Setor')" />
                                <x-select wire:model="sector_id" id="sector_id" class="block mt-1 w-full">
                                    <option value="">Manter o setor atual</option>
                                    @foreach($sectors as $sector)
                                        <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                                    @endforeach
                                </x-select>
                                <p class="text-xs text-gray-500 mt-1">Opcional. Se escolher um setor, o ativo será movido para ele.</p>
                                <x-input-error :messages="$errors->get('sector_id')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Upgrade e Modificação -->
                        <x-input-error :messages="$errors->get('is_upgrade')" />
                        @if($asset->isComputer())
                        <div class="border-t pt-4 space-y-4">
                            <div class="flex items-start">
                                <div class="flex items-center h-5">
                                    <input wire:model.live="is_upgrade" id="is_upgrade" type="checkbox" class="focus:ring-fab-blue h-4 w-4 text-fab-blue border-gray-300 rounded">
                                </div>
                                <div class="ml-3 text-sm">
                                    <label for="is_upgrade" class="font-medium text-gray-700">É upgrade (troca de componente)?</label>
                                    <p class="text-gray-500 text-xs">O upgrade atualiza a configuração do computador e fica no histórico. Não se exclui: só se anula, com motivo.</p>
                                </div>
                            </div>

                            @if($is_upgrade)
                                <p class="text-sm text-gray-500">Preencha o valor novo só do que foi trocado. O "antes" é o valor em vigor na data da manutenção.</p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    @foreach($components as $item)
                                        <div wire:key="upgrade-{{ $item->value }}">
                                            <x-input-label for="upgrade_{{ $item->value }}" :value="$item->label()" />
                                            <p id="antes_{{ $item->value }}" class="text-xs text-gray-500 break-words">Antes: {{ $before[$item->value] ?? 'não informado' }}</p>
                                            <x-text-input wire:model="values.{{ $item->value }}" id="upgrade_{{ $item->value }}" type="text" class="block mt-1 w-full" placeholder="Valor novo" aria-describedby="antes_{{ $item->value }}" />
                                            <x-input-error :messages="$errors->get('values.'.$item->value)" class="mt-2" />
                                        </div>
                                    @endforeach
                                </div>
                                <x-input-error :messages="$errors->get('values')" />

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <x-ui.photo-input model="photosBefore" label="Fotos de antes (recomendadas)" :files="$photosBefore" />
                                    <x-ui.photo-input model="photosAfter" label="Fotos de depois (obrigatória ao menos uma)" :files="$photosAfter" />
                                </div>

                                <div>
                                    <x-input-label for="parts_replaced" :value="__('Outras peças (opcional)')" />
                                    <x-textarea wire:model="parts_replaced" id="parts_replaced" rows="2" placeholder="Peças que não são componentes da configuração" class="block mt-1 w-full" />
                                    <x-input-error :messages="$errors->get('parts_replaced')" class="mt-2" />
                                </div>
                            @endif
                        </div>
                        @endif

                        <!-- Próxima Manutenção -->
                        <div class="border-t pt-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <x-input-label for="next_maintenance_date" :value="__('Próxima Manutenção Agendada')" />
                                    <x-text-input wire:model="next_maintenance_date" id="next_maintenance_date" class="block mt-1 w-full" type="date" />
                                    <p class="text-xs text-gray-500 mt-1">Opcional. Data prevista para a próxima manutenção.</p>
                                    <x-input-error :messages="$errors->get('next_maintenance_date')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="cost" :value="__('Custo (R$)')" />
                                    <x-text-input wire:model="cost" id="cost" class="block mt-1 w-full" type="number" step="0.01" min="0" inputmode="decimal" placeholder="0,00" />
                                    <p class="text-xs text-gray-500 mt-1">Opcional. Valor gasto nesta manutenção.</p>
                                    <x-input-error :messages="$errors->get('cost')" class="mt-2" />
                                </div>
                            </div>
                        </div>

                        <!-- Observações -->
                        <div>
                            <x-input-label for="notes" :value="__('Observações')" />
                            <x-textarea wire:model="notes" id="notes" rows="2" placeholder="Observações adicionais (opcional)" class="block mt-1 w-full" />
                            <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-end gap-4 pt-4 border-t">
                            <x-secondary-button href="javascript:history.back()">{{ __('Voltar') }}</x-secondary-button>
                            <x-primary-button wire:loading.attr="disabled" wire:target="photosBefore, photosAfter, save">{{ __('Registrar Manutenção') }}</x-primary-button>
                        </div>
                    </form>
            </x-ui.card>
</div>
