<div>
    <x-ui.page-header :title="__('Novo Inventário')" />

    <div class="mx-auto max-w-3xl">
        <x-ui.card>
            <form wire:submit="save" class="space-y-6">
                <!-- Número da Comissão -->
                <div>
                    <x-input-label for="commission_number" :value="__('Número da Comissão')" />
                    <div class="flex gap-2">
                        <x-text-input
                            wire:model="commission_number"
                            id="commission_number"
                            class="block mt-1 w-full bg-gray-50"
                            type="text"
                            required
                        />
                        <x-secondary-button wire:click="generateCommissionNumber" class="mt-1 whitespace-nowrap">
                            {{ __('Gerar') }}
                        </x-secondary-button>
                    </div>
                    <x-input-error :messages="$errors->get('commission_number')" class="mt-2" />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Data de Início -->
                    <div>
                        <x-input-label for="start_date" :value="__('Data de Início')" />
                        <x-text-input
                            wire:model="start_date"
                            id="start_date"
                            class="block mt-1 w-full"
                            type="date"
                            required
                        />
                        <x-input-error :messages="$errors->get('start_date')" class="mt-2" />
                    </div>

                    <!-- Setor -->
                    <div>
                        <x-input-label for="sector_id" :value="__('Setor a Inventariar')" />
                        <x-select
                            wire:model="sector_id"
                            id="sector_id"
                            class="block mt-1 w-full"
                        >
                            <option value="">{{ __('TODOS OS SETORES (Geral)') }}</option>
                            @foreach($sectors as $sector)
                                <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                            @endforeach
                        </x-select>
                        <x-input-error :messages="$errors->get('sector_id')" class="mt-2" />
                    </div>
                </div>

                <!-- Responsável -->
                <div>
                    <x-input-label for="responsible_user_id" :value="__('Militar Responsável')" />
                    <x-select
                        wire:model="responsible_user_id"
                        id="responsible_user_id"
                        class="block mt-1 w-full"
                        required
                    >
                        <option value="">{{ __('Selecione o responsável') }}</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->rank }} {{ $user->name }}</option>
                        @endforeach
                    </x-select>
                    <x-input-error :messages="$errors->get('responsible_user_id')" class="mt-2" />
                </div>

                <!-- Comissão -->
                <div class="p-4 bg-gray-50 rounded-lg border border-gray-200">
                    <label class="flex min-h-11 items-center space-x-3 cursor-pointer mb-4">
                        <input type="checkbox" wire:model.live="is_commission" class="w-5 h-5 text-fab-blue border-gray-300 rounded focus:ring-fab-blue">
                        <span class="font-medium text-gray-900">{{ __('Realizar Inventário em Comissão') }}</span>
                    </label>

                    @if($is_commission)
                    <div>
                        <x-input-label for="selected_members" :value="__('Membros da Comissão')" />
                        <x-select
                            wire:model="selected_members"
                            id="selected_members"
                            class="block mt-1 w-full h-32"
                            multiple
                        >
                            @foreach($users as $user)
                                <option value="{{ $user->id }}">{{ $user->rank }} {{ $user->name }}</option>
                            @endforeach
                        </x-select>
                        <p class="text-xs text-gray-500 mt-1">Segure Ctrl (Windows) ou Cmd (Mac) para selecionar múltiplos.</p>
                        <x-input-error :messages="$errors->first('selected_members') ?: $errors->first('selected_members.*')" class="mt-2" />
                    </div>
                    @endif
                </div>

                <!-- Observações -->
                <div>
                    <x-input-label for="notes" :value="__('Observações (opcional)')" />
                    <x-textarea
                        wire:model="notes"
                        id="notes"
                        class="block mt-1 w-full"
                        placeholder="Instruções ou observações iniciais para a comissão..."
                    />
                    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                </div>

                <!-- Botões -->
                <div class="flex items-center justify-end gap-4 pt-4 border-t">
                    <x-secondary-button :href="route('inventory.index')">
                        {{ __('Cancelar') }}
                    </x-secondary-button>
                    <x-primary-button>
                        {{ __('Criar Inventário') }}
                    </x-primary-button>
                </div>
            </form>
        </x-ui.card>
    </div>
</div>
