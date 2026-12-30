<div>
    <div class="max-w-3xl mx-auto">
        <x-ui.page-header :title="__('Nova Categoria')" subtitle="Cadastrar Classificação">
            <x-slot name="actions">
                <x-secondary-button :href="route('categories.index')" wire:navigate>{{ __('Voltar') }}</x-secondary-button>
            </x-slot>
        </x-ui.page-header>

        <x-ui.card>
            @if (session()->has('error'))
                        <x-ui.alert type="error" class="mb-4">{{ session('error') }}</x-ui.alert>
                    @endif

                    <form wire:submit="save" class="space-y-6">
                        <div>
                            <x-input-label for="name" :value="__('Nome da Categoria')" />
                            <x-text-input id="name" type="text" class="mt-1 block w-full" wire:model="name" required />
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="description" :value="__('Descrição')" />
                            <x-textarea wire:model="description"  id="description"  rows="3" class="block mt-1 w-full" />
                            <x-input-error :messages="$errors->get('description')" class="mt-2" />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="parent_id" :value="__('Categoria Pai')" />
                                <x-select wire:model="parent_id" 
                                        id="parent_id" class="block mt-1 w-full">
                                    <option value="">Nenhuma (Categoria Raiz)</option>
                                    @foreach($availableParents as $parent)
                                        <option value="{{ $parent->id }}">{{ $parent->name }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('parent_id')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="color" :value="__('Cor de Identificação')" />
                                <div class="mt-1 flex items-center space-x-3">
                                    <input type="color" 
                                           wire:model.live="color" 
                                           id="color"
                                           class="h-10 w-16 rounded cursor-pointer border-gray-300">
                                    <x-text-input id="color_hex" type="text" class="flex-1 font-mono uppercase text-sm" wire:model.live="color" placeholder="#HEXCODE" aria-label="Código hexadecimal da cor" />
                                </div>
                                <x-input-error :messages="$errors->get('color')" class="mt-2" data-erro="color color_hex" />
                            </div>
                        </div>

                        <div class="p-4 bg-gray-50/50 rounded-md border border-gray-100 flex items-center">
                            <span class="text-xs font-bold uppercase tracking-tighter text-gray-500 mr-4 italic leading-tight">Pré-visualização:</span>
                            <x-ui.badge style="background-color: {{ $color ?: '#E5E7EB' }}; color: {{ $this->getContrastColor($color) }}">{{ $name ?: 'Nome da Categoria' }}</x-ui.badge>
                        </div>

                        <div class="flex items-center justify-end gap-4 pt-6 border-t border-gray-100">
                            <x-secondary-button :href="route('categories.index')" wire:navigate>{{ __('Cancelar') }}</x-secondary-button>
                            <x-primary-button>
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                </svg>
                                {{ __('Salvar Categoria') }}
                            </x-primary-button>
                        </div>
                    </form>
        </x-ui.card>
    </div>
</div>
