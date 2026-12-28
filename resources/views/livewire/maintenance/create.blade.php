<div>
    <x-ui.page-header :title="__('Registrar Manutenção')" :subtitle="'Ativo: '.$asset->name.' ('.$asset->qr_code.')'" />

            @if($openCustody)
                <x-ui.alert type="warning" class="mb-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="font-medium">Este ativo está em uma cautela aberta.</p>
                            <p>{{ $openCustody->cautela_number }}, com {{ trim($openCustody->user?->rank.' '.$openCustody->user?->name) ?: 'usuário não encontrado' }}. Para registrar a manutenção, registre a devolução deste ativo. Os outros itens podem continuar com o militar.</p>
                            @cannot('update', $openCustody)
                                <p class="mt-1">Você não tem permissão para registrar a devolução: peça a quem cuida das cautelas.</p>
                            @endcannot
                        </div>
                        @can('update', $openCustody)
                            <x-secondary-button type="button" wire:click="openCustodyCheckin" class="shrink-0 justify-center">{{ __('Registrar devolução') }}</x-secondary-button>
                        @endcan
                    </div>
                </x-ui.alert>
            @endif
            @if(session()->has('custody-message'))
                <x-ui.alert type="success" class="mb-6">
                    {{ session('custody-message') }}
                    @if(session('custody-receipt'))
                        <a href="{{ route('custody.return-print', session('custody-receipt')) }}" target="_blank" class="inline-flex items-center max-md:min-h-11 font-medium underline">{{ __('Imprimir comprovante de devolução') }}</a>
                    @endif
                </x-ui.alert>
            @endif

            <x-ui.card>
                <form wire:submit="save" class="space-y-6">
                        @unless($openCustody)
                            <x-input-error :messages="$errors->get('asset')" />
                        @endunless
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
                                <label class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center -ml-3 -mt-3">
                                    <input wire:model.live="is_upgrade" id="is_upgrade" type="checkbox" class="focus:ring-fab-blue h-4 w-4 text-fab-blue border-gray-300 rounded">
                                </label>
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

            @can('custody.edit')
            <x-confirm-modal
                id="custody-checkin"
                title="Registrar devolução"
                message="O que você já preencheu na manutenção continua na tela."
                cancelText="Manter a cautela"
                confirmColor="green"
            >
                <x-slot name="body">
                    @if($checkinCustody)
                        <p class="text-sm text-gray-700"><span class="font-medium">{{ $checkinCustody->cautela_number }}</span>, com {{ trim($checkinCustody->user?->rank.' '.$checkinCustody->user?->name) ?: 'usuário não encontrado' }}</p>
                        @php($others = $checkinCustody->heldAssets->where('id', '!=', $asset->id)->sortBy('id'))
                        @php($returning = $others->whereIn('id', $returnIds)->count())
                        <p class="mt-3 text-sm font-medium text-gray-700">{{ __('Itens que serão devolvidos') }}</p>
                        <div class="mt-2 space-y-2 text-sm text-gray-700">
                            <label class="flex min-h-11 items-center gap-2">
                                <input type="checkbox" checked disabled class="rounded border-gray-300 text-fab-blue opacity-60">
                                <span>{{ $asset->name }} ({{ $asset->qr_code }}): este ativo</span>
                            </label>
                            @foreach($others as $item)
                                <label wire:key="devolve-{{ $item->id }}" class="flex min-h-11 items-center gap-2">
                                    <input type="checkbox" wire:model.live="returnIds" value="{{ $item->id }}" class="rounded border-gray-300 text-fab-blue shadow-sm focus:ring-fab-blue">
                                    <span>{{ $item->name }} ({{ $item->qr_code }})</span>
                                </label>
                            @endforeach
                        </div>
                        @if($others->isNotEmpty())
                            <x-ui.alert type="warning" class="mt-3">
                                <p class="font-medium">Atenção: esta cautela tem mais {{ $others->count() }} {{ $others->count() === 1 ? 'item' : 'itens' }}.</p>
                                <p class="mt-1">{{ $returning === $others->count()
                                    ? 'Tudo será devolvido e a cautela será baixada.'
                                    : 'O que não estiver marcado continua com o militar, nesta mesma cautela.' }} Ao concluir a manutenção, emita uma cautela nova para o que foi devolvido, para ele assinar.</p>
                            </x-ui.alert>
                        @else
                            <p class="mt-3 text-sm text-gray-600">É o único item com o militar: a cautela será baixada. Ao concluir a manutenção, emita uma cautela nova.</p>
                        @endif
                    @endif
                    <x-input-label for="checkinReason" :value="__('Motivo da devolução')" class="mt-4" />
                    <x-textarea wire:model="checkinReason" id="checkinReason" rows="2" class="block mt-1 w-full" />
                    <x-input-error :messages="$errors->get('checkinReason')" class="mt-2" />
                    <x-input-error :messages="[...$errors->get('custody'), ...$errors->get('assetIds'), ...$errors->get('reason')]" class="mt-2" />
                </x-slot>
                <x-primary-button type="button" wire:click="checkinCustody" wire:loading.attr="disabled" class="w-full justify-center sm:ml-3 sm:w-auto">{{ ($returning ?? 0) > 0 ? 'Devolver os '.($returning + 1).' itens e continuar' : __('Devolver este item e continuar') }}</x-primary-button>
            </x-confirm-modal>
            @endcan
</div>
