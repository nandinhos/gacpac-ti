<div>
    <x-ui.page-header :title="__('Corrigir dado oficial')" :subtitle="$asset->name.' · '.$asset->qr_code">
        <x-slot name="actions">
            <x-secondary-button :href="route('assets.edit', $asset)">{{ __('Voltar') }}</x-secondary-button>
        </x-slot>
    </x-ui.page-header>

    <x-ui.card>
        <form wire:submit="save" class="space-y-6">
            <x-ui.alert type="warning">
                {{ __('Use somente para erro de digitação. A correção exige documento comprobatório e fica registrada: não pode ser alterada nem excluída.') }}
            </x-ui.alert>

            <x-input-error :messages="$errors->get('changes')" />

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                @foreach($labels as $field => $label)
                    <div wire:key="campo-{{ $field }}">
                        <x-input-label :for="$field" :value="__($label)" />
                        <x-text-input wire:model.blur="values.{{ $field }}" :id="$field" type="text" maxlength="255" class="block mt-1 w-full" />
                        <x-input-error :messages="$errors->get($field)" class="mt-2" />
                    </div>
                @endforeach
            </div>

            @if(trim($values['patrimony_number']) !== trim($original['patrimony_number']))
                <x-ui.alert type="warning">
                    {{ __('Ao mudar o BMP, a etiqueta precisará ser reimpressa.') }}
                </x-ui.alert>
            @endif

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

            <div class="flex items-center justify-end gap-4 pt-4 border-t">
                <x-secondary-button :href="route('assets.edit', $asset)">{{ __('Cancelar') }}</x-secondary-button>
                <x-primary-button wire:loading.attr="disabled" wire:target="document, save">{{ __('Registrar correção') }}</x-primary-button>
            </div>
        </form>
    </x-ui.card>
</div>
