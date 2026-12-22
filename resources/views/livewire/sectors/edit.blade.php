<div>
    <x-ui.page-header :title="__('Editar Setor')" />

            <x-ui.card>
                <form wire:submit="save" class="space-y-6">
                        <div>
                            <x-input-label for="name" :value="__('Nome')" />
                            <x-text-input wire:model="name" id="name" class="block mt-1 w-full" type="text" name="name" required autofocus autocomplete="name" />
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="description" :value="__('Descrição')" />
                            <x-textarea wire:model="description" id="description" rows="3" class="block mt-1 w-full" />
                            <x-input-error :messages="$errors->get('description')" class="mt-2" />
                        </div>

                        <div class="block mt-4">
                            <label for="is_active" class="inline-flex items-center">
                                <input wire:model="is_active" id="is_active" type="checkbox" class="rounded border-gray-300 text-fab-blue shadow-sm focus:ring-fab-blue" name="is_active">
                                <span class="ms-2 text-sm text-gray-600">{{ __('Ativo') }}</span>
                            </label>
                        </div>

                        <div class="flex items-center justify-end gap-4 pt-4 border-t">
                            <x-secondary-button :href="route('sectors.index')">{{ __('Cancelar') }}</x-secondary-button>
                            <x-primary-button>{{ __('Salvar') }}</x-primary-button>
                        </div>
                    </form>
            </x-ui.card>
</div>
