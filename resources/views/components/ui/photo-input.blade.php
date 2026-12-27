{{-- Seleção de fotos num componente Livewire, com prévia e erros do campo --}}
@props(['model', 'label', 'files' => null, 'hint' => null, 'multiple' => true])

@php($id = 'fotos_'.$model)

<div {{ $attributes }}>
    <x-input-label :for="$id" :value="$label" />
    <input id="{{ $id }}" type="file" wire:model="{{ $model }}" @if($multiple) multiple @endif accept="image/jpeg,image/png,image/webp"
        class="mt-1 block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-fab-blue file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white" />
    <p class="mt-1 text-xs text-gray-500">{{ $hint ? $hint.' ' : '' }}JPG, PNG ou WEBP, até 10 MB por foto.</p>
    <p wire:loading wire:target="{{ $model }}" class="mt-1 text-xs text-fab-blue">Enviando...</p>
    <x-input-error :messages="$errors->get($model)" class="mt-2" />
    <x-input-error :messages="collect($errors->get($model.'.*'))->flatten()->all()" class="mt-2" />

    @if($files)
        <div class="mt-2 flex flex-wrap gap-2" data-previa="{{ $model }}">
            @foreach(\Illuminate\Support\Arr::wrap($files) as $file)
                @if($file->isPreviewable())
                    <img src="{{ $file->temporaryUrl() }}" alt="Prévia da foto selecionada" class="h-20 w-20 rounded-md border border-gray-200 object-cover" />
                @endif
            @endforeach
        </div>
    @endif
</div>
